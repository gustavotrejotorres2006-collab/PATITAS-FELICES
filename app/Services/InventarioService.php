<?php

namespace App\Services;

use App\Models\CategoriaProducto;
use App\Models\Compra;
use App\Models\CompraDetalle;
use App\Models\Especie;
use App\Models\LoteInventario;
use App\Models\Marca;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de productos, existencias por lote (FEFO), recepción de compras,
 * salidas y kardex por producto.
 *
 * Los productos no se eliminan desde el portal: se desactivan con
 * `estado = 'inactivo'`, igual que los servicios, para conservar el historial
 * de lotes y movimientos. Un producto inactivo no admite compras ni salidas.
 */
class InventarioService
{
    /**
     * Campos que no pueden cambiar cuando el producto ya tiene lotes: alterarían
     * la interpretación de las existencias registradas (unidad) o los datos que
     * se exigieron al recibirlas (lote y caducidad).
     */
    public const CAMPOS_BLOQUEADOS_CON_LOTES = ['unidad_base', 'maneja_lote', 'maneja_caducidad'];

    /**
     * Mensaje cuando se intenta cambiar un campo bloqueado de un producto con lotes.
     */
    public const MENSAJE_CAMPO_BLOQUEADO = 'No se puede cambiar este dato porque el producto ya tiene lotes registrados.';

    /**
     * Movimientos del kardex por página.
     */
    public const MOVIMIENTOS_POR_PAGINA = 25;

    /**
     * Número máximo de líneas de una compra.
     */
    public const MAX_LINEAS_COMPRA = 100;

    /**
     * Productos del listado de inventario con su existencia vigente
     * (`stock_actual`, lotes disponibles y sin caducar) y filtros opcionales ya
     * validados: `buscar` (código, código de barras o nombre, sin acentos),
     * `categoria_id`, `estado`, `existencias` (sin_existencias, bajo_minimo,
     * disponible), `tienda` (publicado, no_publicado), `orden` y `por_pagina`.
     *
     * @param  array{buscar?: string, categoria_id?: ?int, estado?: ?string, existencias?: ?string, tienda?: ?string, orden?: ?string, por_pagina?: int}  $filtros
     * @return LengthAwarePaginator<int, Producto>
     */
    public function listarProductos(array $filtros = []): LengthAwarePaginator
    {
        $existencia = LoteInventario::query()
            ->vigente()
            ->whereColumn('lotes_inventario.producto_id', 'productos.id')
            ->selectRaw('COALESCE(SUM(lotes_inventario.cantidad_disponible), 0)');

        return Producto::query()
            ->with(['categoria:id,nombre', 'vacuna:id,nombre'])
            ->withSum([
                'lotes as stock_actual' => fn (Builder $query) => $query->vigente(),
            ], 'cantidad_disponible')
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, [
                'productos.codigo',
                'productos.codigo_barras',
                'productos.nombre',
            ], $filtros['buscar'] ?? ''))
            ->when($filtros['categoria_id'] ?? null, fn (Builder $query, int $categoriaId) => $query->where('productos.categoria_id', $categoriaId))
            ->when($filtros['estado'] ?? null, fn (Builder $query, string $estado) => $query->where('productos.estado', $estado))
            ->when($filtros['tienda'] ?? null, fn (Builder $query, string $tienda) => $query->where('productos.publicado_tienda', $tienda === 'publicado'))
            ->when($filtros['existencias'] ?? null, fn (Builder $query, string $estado) => match ($estado) {
                'sin_existencias' => $query->where($existencia, '<=', 0),
                'bajo_minimo' => $query->where($existencia, '>', 0)
                    ->whereRaw('('.$existencia->toSql().') <= productos.stock_minimo', $existencia->getBindings()),
                default => $query->where($existencia, '>', 0),
            })
            ->tap(fn (Builder $query) => match ($filtros['orden'] ?? null) {
                'nombre_desc' => $query->orderByDesc('productos.nombre'),
                'existencias_asc' => $query->orderBy('stock_actual'),
                'existencias_desc' => $query->orderByDesc('stock_actual'),
                'recientes' => $query->orderByDesc('productos.created_at'),
                default => $query->orderBy('productos.nombre'),
            })
            ->orderBy('productos.id')
            ->paginate($filtros['por_pagina'] ?? 15)
            ->withQueryString();
    }

    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * Opciones del formulario de producto: categorías en árbol (raíces activas
     * con sus subcategorías activas, más la categoría actual aunque esté
     * inactiva), marcas activas (más la actual), especies activas, etapas de
     * vida y tamaños de mascota.
     *
     * @return array{categoriasJerarquia: Collection<int, CategoriaProducto>, marcasProducto: array<int, string>, especiesProducto: array<int, string>, etapasVida: array<string, string>, tamanosMascota: array<string, string>}
     */
    public function opcionesFormularioProducto(?Producto $producto = null): array
    {
        $categoriaActual = $producto?->categoria_id;
        $activaOActual = fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where('activo', true)
            ->when($categoriaActual !== null, fn (Builder $query) => $query->orWhereKey($categoriaActual)));

        return [
            'categoriasJerarquia' => CategoriaProducto::query()
                ->raices()
                ->tap($activaOActual)
                ->with(['subcategorias' => fn (HasMany $query) => $activaOActual($query->getQuery())->select(['id', 'parent_id', 'nombre', 'slug', 'orden', 'activo'])])
                ->orderBy('orden')
                ->orderBy('nombre')
                ->get(['id', 'parent_id', 'nombre', 'slug', 'orden', 'activo']),
            'marcasProducto' => Marca::query()
                ->where(fn (Builder $query) => $query
                    ->where('activo', true)
                    ->when($producto?->marca_id !== null, fn (Builder $query) => $query->orWhereKey($producto->marca_id)))
                ->orderBy('nombre')
                ->pluck('nombre', 'id')
                ->all(),
            'especiesProducto' => Especie::query()->activas()->ordenadas()->pluck('nombre', 'id')->all(),
            'etapasVida' => Producto::ETIQUETAS_ETAPAS_VIDA,
            'tamanosMascota' => Producto::ETIQUETAS_TAMANOS_MASCOTA,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createProduct(array $data): Producto
    {
        return Producto::query()->create($data);
    }

    public function findProductById(int $id): ?Producto
    {
        return Producto::query()->find($id);
    }

    /**
     * Actualiza el producto bloqueándolo durante la transacción y, si cambió
     * algún campo, registra `producto_actualizado` (solo nombres de campos).
     *
     * Si el producto ya tiene lotes (de cualquier estado) se rechaza cambiar
     * `unidad_base`, `maneja_lote` o `maneja_caducidad`. Con `$especieIds`
     * (no nulo) sincroniza las especies de destino del producto.
     *
     * @param  list<int>|null  $especieIds
     * @param  array{categoria_id: ?int, codigo: string, codigo_barras: ?string, nombre: string, descripcion: ?string, unidad_base: string, costo_referencia: string, precio_venta: string, stock_minimo: string, stock_optimo: ?string, venta_publico: bool, uso_interno: bool, maneja_lote: bool, maneja_caducidad: bool, publicado_tienda: bool, descripcion_tienda: ?string, foto_path?: ?string}  $datos
     *
     * @throws ValidationException
     */
    public function actualizarProducto(
        Producto $producto,
        array $datos,
        int $userId,
        ?string $ip,
        ?string $userAgent,
        ?array $especieIds = null,
    ): Producto {
        return DB::transaction(function () use ($producto, $datos, $userId, $ip, $userAgent, $especieIds): Producto {
            $bloqueado = Producto::query()
                ->whereKey($producto->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $camposBloqueados = array_values(array_filter(
                self::CAMPOS_BLOQUEADOS_CON_LOTES,
                fn (string $campo): bool => array_key_exists($campo, $datos)
                    && $this->cambiaValor($bloqueado, $campo, $datos[$campo]),
            ));

            if ($camposBloqueados !== [] && $bloqueado->lotes()->exists()) {
                throw ValidationException::withMessages(array_fill_keys(
                    $camposBloqueados,
                    self::MENSAJE_CAMPO_BLOQUEADO,
                ));
            }

            $bloqueado->update($datos);

            if ($especieIds !== null) {
                $bloqueado->especies()->sync($especieIds);
            }

            $this->auditoriaService->registrarEdicion(
                'producto_actualizado',
                'producto',
                $bloqueado,
                $userId,
                $ip,
                $userAgent,
            );

            return $bloqueado;
        }, attempts: 3);
    }

    /**
     * Activa o desactiva el producto y registra `producto_estado_cambiado`.
     * Si el estado no cambia no se guarda ni se audita nada.
     *
     * @param  'activo'|'inactivo'  $estado
     */
    public function cambiarEstadoProducto(
        Producto $producto,
        string $estado,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): Producto {
        return DB::transaction(function () use ($producto, $estado, $userId, $ip, $userAgent): Producto {
            $bloqueado = Producto::query()
                ->whereKey($producto->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $estadoAnterior = $bloqueado->estado;

            if ($estadoAnterior === $estado) {
                return $bloqueado;
            }

            $bloqueado->update(['estado' => $estado]);

            $this->auditoriaService->registrar(
                'producto_estado_cambiado',
                'producto',
                $bloqueado->id,
                ['estado' => $estadoAnterior],
                ['estado' => $estado],
                $userId,
                $ip,
                $userAgent,
            );

            return $bloqueado;
        }, attempts: 3);
    }

    /**
     * Kardex del producto: movimientos en orden cronológico, paginados, con la
     * existencia actual y el saldo inicial del periodo.
     *
     * El rango es semiabierto: `[desde 00:00, hasta + 1 día 00:00)`. Sin
     * `desde`, el saldo inicial es cero (el periodo empieza con el historial).
     * El saldo inicial se calcula con los movimientos anteriores a `desde`; no
     * se calcula un saldo por fila.
     *
     * @return array{movimientos: LengthAwarePaginator<int, MovimientoInventario>, saldo_inicial: float, existencia_actual: float, existencia_vigente: float}
     */
    public function kardex(Producto $producto, ?CarbonImmutable $desde = null, ?CarbonImmutable $hasta = null, ?string $tipo = null): array
    {
        $inicio = $desde?->startOfDay();
        $finExclusivo = $hasta?->startOfDay()->addDay();

        $movimientos = MovimientoInventario::query()
            ->where('producto_id', $producto->getKey())
            ->when($tipo !== null, fn (Builder $query) => $query->where('tipo', $tipo))
            ->when($inicio !== null, fn (Builder $query) => $query->where('created_at', '>=', $inicio))
            ->when($finExclusivo !== null, fn (Builder $query) => $query->where('created_at', '<', $finExclusivo))
            ->with(['lote:id,numero_lote', 'usuario:id,name'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(self::MOVIMIENTOS_POR_PAGINA)
            ->withQueryString();

        $saldoInicial = 0.0;

        if ($inicio !== null) {
            $anteriores = MovimientoInventario::query()
                ->where('producto_id', $producto->getKey())
                ->where('created_at', '<', $inicio);
            $saldoInicial = round(
                (float) (clone $anteriores)->where('tipo', 'entrada')->sum('cantidad')
                - (float) (clone $anteriores)->where('tipo', 'salida')->sum('cantidad'),
                3,
            );
        }

        return [
            'movimientos' => $movimientos,
            'saldo_inicial' => $saldoInicial,
            'existencia_actual' => round((float) $producto->lotes()->sum('cantidad_disponible'), 3),
            'existencia_vigente' => round((float) $producto->lotes()->vigente()->sum('cantidad_disponible'), 3),
        ];
    }

    /**
     * Indica si el valor recibido difiere del actual del producto, comparando
     * los booleanos como booleanos y el resto como texto.
     */
    private function cambiaValor(Producto $producto, string $campo, mixed $valor): bool
    {
        $actual = $producto->getAttribute($campo);

        if (is_bool($actual)) {
            return $actual !== (bool) $valor;
        }

        return (string) $actual !== (string) $valor;
    }

    /**
     * Productos cuyo stock vigente es inferior a su stock mínimo.
     *
     * La subconsulta SQL aplica el mismo criterio que el scope
     * `LoteInventario::vigente()`; se conserva en crudo (con bindings) porque
     * se compara contra columnas de `productos` dentro de un `WHERE`, algo que
     * el scope no expresa sin cambiar la forma de la consulta.
     *
     * @return Collection<int, Producto>
     */
    public function lowStockProducts(): Collection
    {
        return Producto::query()
            ->whereRaw(
                '(SELECT COALESCE(SUM(lotes_inventario.cantidad_disponible), 0) FROM lotes_inventario WHERE lotes_inventario.producto_id = productos.id AND lotes_inventario.estado = ? AND (lotes_inventario.fecha_caducidad IS NULL OR lotes_inventario.fecha_caducidad >= ?)) < productos.stock_minimo',
                ['disponible', today()->toDateString()],
            )
            ->get();
    }

    /**
     * Productos de vacuna activos cuyo stock vigente es igual o inferior al 15 % de su stock óptimo.
     *
     * La subconsulta SQL aplica el mismo criterio que el scope
     * `LoteInventario::vigente()`; se conserva en crudo (con bindings) porque
     * se compara contra columnas de `productos` dentro de un `WHERE`, algo que
     * el scope no expresa sin cambiar la forma de la consulta.
     *
     * @return Collection<int, Producto>
     */
    public function criticalVaccineProducts(): Collection
    {
        return Producto::query()
            ->where('estado', 'activo')
            ->whereNotNull('stock_optimo')
            ->whereHas('vacuna')
            ->whereRaw(
                '(SELECT COALESCE(SUM(lotes_inventario.cantidad_disponible), 0) FROM lotes_inventario WHERE lotes_inventario.producto_id = productos.id AND lotes_inventario.estado = ? AND (lotes_inventario.fecha_caducidad IS NULL OR lotes_inventario.fecha_caducidad >= ?)) <= productos.stock_optimo * 0.15',
                ['disponible', today()->toDateString()],
            )
            ->with('vacuna')
            ->withSum([
                'lotes as stock_actual' => fn (Builder $query) => $query
                    ->vigente(),
            ], 'cantidad_disponible')
            ->orderBy('nombre')
            ->get();
    }

    /**
     * Recibe una compra de una o varias líneas (máximo `MAX_LINEAS_COMPRA`):
     * por cada línea crea el detalle, un lote y un movimiento de entrada, y
     * calcula en el servidor el subtotal de cada línea (redondeado a 2
     * decimales) y el total. Todo ocurre en una transacción: si una línea falla,
     * no queda ni la compra ni ningún lote o movimiento.
     *
     * Bloqueos: primero el proveedor y después todos los productos de la compra
     * en orden ascendente de `id` (en una sola consulta), el mismo orden en que
     * bloquean las ventas y consumos, para evitar interbloqueos. Las líneas se
     * procesan después en su orden original, por lo que los errores conservan
     * el índice `detalles.N` recibido. Un mismo producto puede aparecer en
     * varias líneas (por ejemplo, dos lotes con distinta caducidad).
     *
     * Registra `compra_recibida` en la auditoría con folio, total y número de
     * líneas (sin datos del proveedor).
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $details
     *
     * @throws ValidationException
     * @throws ModelNotFoundException Si algún producto no existe o está inactivo.
     */
    public function receivePurchase(
        array $data,
        array $details,
        User $user,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Compra {
        if ($details === [] || count($details) > self::MAX_LINEAS_COMPRA) {
            throw ValidationException::withMessages([
                'detalles' => 'La compra debe tener entre 1 y '.self::MAX_LINEAS_COMPRA.' líneas.',
            ]);
        }

        return DB::transaction(function () use ($data, $details, $user, $ip, $userAgent): Compra {
            $this->asegurarProveedorActivo($data['proveedor_id'] ?? null);
            $products = $this->bloquearProductosActivos(array_column($details, 'producto_id'));

            $purchase = Compra::query()->create([
                'folio' => 'COMP-'.Str::upper((string) Str::ulid()),
                'proveedor_id' => $data['proveedor_id'] ?? null,
                'folio_proveedor' => $data['folio_proveedor'] ?? null,
                'fecha' => $data['fecha'],
                'estado' => 'recibida',
                'subtotal' => 0,
                'total' => 0,
                'observaciones' => $data['observaciones'] ?? null,
                'creado_por' => $user->id,
            ]);
            $total = 0;

            foreach ($details as $index => $detail) {
                $product = $products->get((int) $detail['producto_id']);
                $quantity = round((float) $detail['cantidad'], 3);
                $unitCost = round((float) $detail['costo_unitario'], 4);

                if ($quantity <= 0 || $unitCost < 0) {
                    throw ValidationException::withMessages([
                        "detalles.{$index}.cantidad" => 'La cantidad y el costo deben ser válidos.',
                    ]);
                }

                if ($product->maneja_lote && empty($detail['numero_lote'])) {
                    throw ValidationException::withMessages([
                        "detalles.{$index}.numero_lote" => 'El número de lote es obligatorio para este producto.',
                    ]);
                }

                if ($product->maneja_caducidad && empty($detail['fecha_caducidad'])) {
                    throw ValidationException::withMessages([
                        "detalles.{$index}.fecha_caducidad" => 'La fecha de caducidad es obligatoria para este producto.',
                    ]);
                }

                $lineTotal = round($quantity * $unitCost, 2);
                $purchaseDetail = CompraDetalle::query()->create([
                    'compra_id' => $purchase->id,
                    'producto_id' => $product->id,
                    'cantidad' => $quantity,
                    'cantidad_base' => $quantity,
                    'costo_unitario' => $unitCost,
                    'subtotal' => $lineTotal,
                ]);
                $lot = LoteInventario::query()->create([
                    'producto_id' => $product->id,
                    'compra_detalle_id' => $purchaseDetail->id,
                    'numero_lote' => $detail['numero_lote'] ?? null,
                    'fecha_caducidad' => $detail['fecha_caducidad'] ?? null,
                    'cantidad_inicial' => $quantity,
                    'cantidad_disponible' => $quantity,
                    'costo_unitario' => $unitCost,
                    'estado' => 'disponible',
                ]);
                MovimientoInventario::query()->create([
                    'producto_id' => $product->id,
                    'lote_id' => $lot->id,
                    'tipo' => 'entrada',
                    'cantidad' => $quantity,
                    'costo_unitario' => $unitCost,
                    'referencia_tipo' => Compra::class,
                    'referencia_id' => $purchase->id,
                    'motivo' => 'Recepción de compra '.$purchase->folio,
                    'usuario_id' => $user->id,
                ]);
                $total += $lineTotal;
            }

            $total = round($total, 2);
            $purchase->update([
                'subtotal' => $total,
                'total' => $total,
            ]);

            $this->auditoriaService->registrar(
                'compra_recibida',
                'compra',
                $purchase->id,
                null,
                [
                    'folio' => $purchase->folio,
                    'total' => number_format($total, 2, '.', ''),
                    'lineas' => count($details),
                ],
                $user->id,
                $ip,
                $userAgent,
            );

            return $purchase->load('detalles.producto', 'proveedor');
        }, attempts: 3);
    }

    /**
     * Bloquea, en orden ascendente de `id` y en una sola consulta, los productos
     * activos indicados (los repetidos se bloquean una vez).
     *
     * @param  array<int, mixed>  $productoIds
     * @return BaseCollection<int, Producto>
     *
     * @throws ModelNotFoundException Si algún producto no existe o está inactivo.
     */
    private function bloquearProductosActivos(array $productoIds): BaseCollection
    {
        $ids = collect($productoIds)->map(fn (mixed $id): int => (int) $id)->unique()->sort()->values();
        $products = Producto::query()
            ->whereKey($ids->all())
            ->where('estado', 'activo')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $faltantes = $ids->diff($products->keys())->values()->all();

        if ($faltantes !== []) {
            throw (new ModelNotFoundException)->setModel(Producto::class, $faltantes);
        }

        return $products->toBase();
    }

    /**
     * Bloquea (`lockForUpdate`), en una sola consulta y en orden ascendente de
     * `id`, los productos indicados (los repetidos una vez), sin filtrar por
     * estado: cada flujo aplica después sus propias reglas y mensajes. Los
     * productos inexistentes o eliminados no aparecen en el resultado.
     *
     * Los flujos que consumen varios productos (ventas, cirugías, vacunas de
     * una atención) los bloquean así antes de llamar a `consume()`, que vuelve
     * a bloquear cada producto ya retenido y después sus lotes: todos adquieren
     * los productos en el mismo orden y se evitan interbloqueos.
     *
     * @param  array<int, mixed>  $productoIds
     * @return BaseCollection<int, Producto>
     */
    public function bloquearProductos(array $productoIds): BaseCollection
    {
        $ids = collect($productoIds)
            ->filter(fn (mixed $id): bool => $id !== null && $id !== '')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return Producto::query()
            ->whereKey($ids->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id')
            ->toBase();
    }

    /**
     * Comprueba, con bloqueo, que el proveedor de la compra (si lo hay) siga
     * activo; un proveedor desactivado no puede recibir compras.
     *
     * @throws ValidationException
     */
    private function asegurarProveedorActivo(mixed $proveedorId): void
    {
        if ($proveedorId === null || $proveedorId === '') {
            return;
        }

        $proveedor = Proveedor::query()
            ->whereKey($proveedorId)
            ->lockForUpdate()
            ->first(['id', 'estado']);

        if ($proveedor?->estado !== 'activo') {
            throw ValidationException::withMessages([
                'proveedor_id' => CompraService::MENSAJE_PROVEEDOR_INACTIVO,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createLote(array $data): LoteInventario
    {
        $initialQuantity = round((float) ($data['cantidad_inicial'] ?? 0), 3);
        $availableQuantity = round((float) ($data['cantidad_disponible'] ?? $initialQuantity), 3);

        if (
            (int) round($initialQuantity * 1000) <= 0
            || (int) round($availableQuantity * 1000) !== (int) round($initialQuantity * 1000)
        ) {
            throw ValidationException::withMessages([
                'cantidad_disponible' => 'Un lote nuevo debe ingresar con toda su cantidad inicial disponible.',
            ]);
        }

        return DB::transaction(function () use ($data, $initialQuantity): LoteInventario {
            Producto::query()
                ->whereKey($data['producto_id'])
                ->where('estado', 'activo')
                ->lockForUpdate()
                ->firstOrFail();

            $lot = LoteInventario::query()->create([
                'producto_id' => $data['producto_id'],
                'compra_detalle_id' => $data['compra_detalle_id'] ?? null,
                'numero_lote' => $data['numero_lote'] ?? null,
                'fecha_caducidad' => $data['fecha_caducidad'] ?? null,
                'cantidad_inicial' => $initialQuantity,
                'cantidad_disponible' => $initialQuantity,
                'costo_unitario' => $data['costo_unitario'] ?? 0,
                'estado' => 'disponible',
            ]);

            MovimientoInventario::query()->create([
                'producto_id' => $lot->producto_id,
                'lote_id' => $lot->id,
                'tipo' => 'entrada',
                'cantidad' => $initialQuantity,
                'costo_unitario' => $lot->costo_unitario,
                'referencia_tipo' => $data['referencia_tipo'] ?? null,
                'referencia_id' => $data['referencia_id'] ?? null,
                'motivo' => $data['motivo'] ?? 'Registro inicial de existencias',
                'usuario_id' => $data['usuario_id'] ?? null,
            ]);

            return $lot;
        });
    }

    /**
     * @return Collection<int, MovimientoInventario>
     */
    public function consume(
        Producto $producto,
        float $cantidad,
        ?User $user,
        string $motivo,
        ?string $referenciaTipo = null,
        ?int $referenciaId = null,
    ): Collection {
        return DB::transaction(function () use ($producto, $cantidad, $user, $motivo, $referenciaTipo, $referenciaId): Collection {
            $lockedProduct = Producto::query()
                ->whereKey($producto->id)
                ->where('estado', 'activo')
                ->lockForUpdate()
                ->firstOrFail();
            $requestedUnits = (int) round($cantidad * 1000);

            if ($requestedUnits <= 0) {
                throw ValidationException::withMessages([
                    'cantidad' => 'La cantidad debe ser mayor que cero.',
                ]);
            }

            $lots = LoteInventario::query()
                ->where('producto_id', $lockedProduct->id)
                ->vigente()
                ->where('cantidad_disponible', '>', 0)
                ->orderByRaw('CASE WHEN fecha_caducidad IS NULL THEN 1 ELSE 0 END')
                ->orderBy('fecha_caducidad')
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $availableUnits = $lots->sum(
                fn (LoteInventario $lot): int => (int) round((float) $lot->cantidad_disponible * 1000),
            );

            if ($availableUnits < $requestedUnits) {
                throw ValidationException::withMessages([
                    'cantidad' => 'No hay existencias suficientes disponibles para completar la salida.',
                ]);
            }

            $remainingUnits = $requestedUnits;
            $movements = new Collection;

            foreach ($lots as $lot) {
                if ($remainingUnits === 0) {
                    break;
                }

                $lotUnits = (int) round((float) $lot->cantidad_disponible * 1000);
                $consumedUnits = min($lotUnits, $remainingUnits);
                $remainingUnits -= $consumedUnits;
                $newQuantity = ($lotUnits - $consumedUnits) / 1000;
                $lot->update([
                    'cantidad_disponible' => $newQuantity,
                    'estado' => $lotUnits === $consumedUnits ? 'agotado' : 'disponible',
                ]);
                $movement = MovimientoInventario::query()->create([
                    'producto_id' => $lockedProduct->id,
                    'lote_id' => $lot->id,
                    'tipo' => 'salida',
                    'cantidad' => $consumedUnits / 1000,
                    'costo_unitario' => $lot->costo_unitario,
                    'referencia_tipo' => $referenciaTipo,
                    'referencia_id' => $referenciaId,
                    'motivo' => $motivo,
                    'usuario_id' => $user?->id,
                ]);
                $movement->setRelation('lote', $lot);
                $movements->push($movement);
            }

            return $movements;
        }, attempts: 3);
    }

    /**
     * Reingresa al lote indicado una cantidad devuelta (en milésimas) y
     * registra el movimiento de `entrada` con su referencia.
     *
     * Bloquea el lote y comprueba sobre la fila bloqueada que la existencia
     * resultante no supere `cantidad_inicial`. Un lote `agotado` vuelve a
     * `disponible`; cualquier otro estado se conserva. Quien llama debe haber
     * bloqueado antes el producto (`bloquearProductos()`), para respetar el
     * orden productos → lotes de `consume()`.
     *
     * @throws ValidationException Si el reingreso excede la cantidad inicial del lote.
     */
    public function reingresarALote(
        LoteInventario $lote,
        int $milesimas,
        ?User $user,
        string $motivo,
        ?string $referenciaTipo = null,
        ?int $referenciaId = null,
    ): MovimientoInventario {
        if ($milesimas <= 0) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad a reingresar debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($lote, $milesimas, $user, $motivo, $referenciaTipo, $referenciaId): MovimientoInventario {
            $bloqueado = LoteInventario::query()->whereKey($lote->getKey())->lockForUpdate()->firstOrFail();
            $disponibles = (int) round((float) $bloqueado->cantidad_disponible * 1000);
            $iniciales = (int) round((float) $bloqueado->cantidad_inicial * 1000);

            if ($disponibles + $milesimas > $iniciales) {
                throw ValidationException::withMessages([
                    'cantidad' => 'El reingreso supera la cantidad inicial del lote.',
                ]);
            }

            $bloqueado->update([
                'cantidad_disponible' => ($disponibles + $milesimas) / 1000,
                'estado' => $bloqueado->estado === 'agotado' ? 'disponible' : $bloqueado->estado,
            ]);

            return MovimientoInventario::query()->create([
                'producto_id' => $bloqueado->producto_id,
                'lote_id' => $bloqueado->id,
                'tipo' => 'entrada',
                'cantidad' => $milesimas / 1000,
                'costo_unitario' => $bloqueado->costo_unitario,
                'referencia_tipo' => $referenciaTipo,
                'referencia_id' => $referenciaId,
                'motivo' => $motivo,
                'usuario_id' => $user?->id,
            ]);
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerMovement(array $data): MovimientoInventario
    {
        if (($data['tipo'] ?? null) !== 'entrada') {
            throw ValidationException::withMessages([
                'tipo' => 'Las salidas deben procesarse mediante consumo FIFO.',
            ]);
        }

        $quantity = round((float) ($data['cantidad'] ?? 0), 3);

        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'cantidad' => 'La cantidad de entrada debe ser mayor que cero.',
            ]);
        }

        $lot = $this->createLote([
            'producto_id' => $data['producto_id'],
            'numero_lote' => $data['numero_lote'] ?? null,
            'fecha_caducidad' => $data['fecha_caducidad'] ?? null,
            'cantidad_inicial' => $quantity,
            'cantidad_disponible' => $quantity,
            'costo_unitario' => $data['costo_unitario'] ?? 0,
            'estado' => 'disponible',
            'referencia_tipo' => $data['referencia_tipo'] ?? null,
            'referencia_id' => $data['referencia_id'] ?? null,
            'motivo' => $data['motivo'] ?? null,
            'usuario_id' => $data['usuario_id'] ?? null,
        ]);

        return $lot->movimientos()->firstOrFail();
    }
}
