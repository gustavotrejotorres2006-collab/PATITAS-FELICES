<?php

namespace App\Services;

use App\Models\AnticipoCita;
use App\Models\Atencion;
use App\Models\Caja;
use App\Models\Cita;
use App\Models\Pago;
use App\Models\PagoEnLinea;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\VentaDetalleLote;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * Ventas de mostrador y en línea: las primeras se cobran en la caja abierta
 * del usuario; las segundas proceden de pedidos pagados mediante Checkout Pro.
 *
 * Reglas de negocio:
 *
 * - Precios solo de la base de datos: producto = `productos.precio_venta`
 *   para mostrador y precio guardado en el pedido para ventas en línea;
 *   servicio de la cita cobrada = `cita_servicios.precio` guardado al agendar;
 *   cualquier otro servicio = `servicios.precio` del catálogo.
 * - Sin descuentos, sin crédito y sin pago parcial: la suma de los pagos debe
 *   ser exactamente el total. El cambio solo se muestra en pantalla.
 * - Métodos de pago: efectivo, tarjeta, transferencia y anticipo de la cita.
 * - Si la cita cobrada tiene un anticipo pagado y aún sin aplicar, la venta
 *   debe incluir el método `anticipo`, y su total no puede ser menor que el
 *   anticipo (se piden más servicios o productos).
 * - La venta de mostrador descuenta las reservas activas de pedidos al
 *   calcular las existencias disponibles.
 * - La Recepcionista solo ve sus ventas; el Administrador, todas.
 * - En v1 no hay cancelación de ventas: la única reversión es la devolución
 *   (`DevolucionService`), que genera reembolsos con su caja.
 *
 * Los importes se calculan en centavos enteros con `Dinero` y las cantidades
 * de producto en milésimas, igual que `InventarioService::consume()`.
 */
class VentaService
{
    public const ESTADO_PAGADA = 'pagada';

    /**
     * Estado de una venta totalmente devuelta (`DevolucionService`). Es el
     * único estado que libera la cita o la atención para cobrarla de nuevo;
     * cualquier otro (`pagada`, `devuelta_parcial`) la mantiene cobrada.
     */
    public const ESTADO_DEVUELTA = 'devuelta';

    /**
     * Estado de una venta con al menos una devolución que no la cubre toda.
     */
    public const ESTADO_DEVUELTA_PARCIAL = 'devuelta_parcial';

    /**
     * Estados de cita que se pueden cobrar: confirmada (cobro al llegar el
     * cliente) y completada (ya atendida). Se excluyen `pendiente` (aún sin
     * confirmar: podría cancelarse o reprogramarse y el cobro quedaría sin
     * servicio), `cancelada` y `no_asistio`.
     *
     * @var list<string>
     */
    public const ESTADOS_CITA_COBRABLES = ['confirmada', 'completada'];

    public const TIPO_PRODUCTO = 'producto';

    public const TIPO_SERVICIO = 'servicio';

    public const TIPO_CARGO = 'cargo';

    public const DESCRIPCION_CARGO_ANTICIPO = 'Anticipo no reembolsable';

    /**
     * Métodos de pago admitidos.
     *
     * @var list<string>
     */
    public const METODO_ANTICIPO = 'anticipo';

    public const METODOS_PAGO = [CajaService::METODO_EFECTIVO, CajaService::METODO_TARJETA, CajaService::METODO_TRANSFERENCIA, self::METODO_ANTICIPO];

    /**
     * Máximo de líneas (productos + servicios) por venta.
     */
    public const MAX_LINEAS = 50;

    /**
     * Cantidad máxima por línea: con precios de `decimal(12,2)` mantiene el
     * producto en milésimas de centavo dentro de un entero de 64 bits.
     */
    public const CANTIDAD_MAXIMA = '9999.999';

    /**
     * Ventas por página en el listado.
     */
    public const VENTAS_POR_PAGINA = 15;

    /**
     * Citas y atenciones ofrecidas como referencia al elegir un propietario.
     */
    public const REFERENCIAS_POR_TIPO = 20;

    public const MENSAJE_SIN_CAJA = 'Abre tu caja antes de registrar una venta.';

    public function __construct(
        private InventarioService $inventarioService = new InventarioService,
        private AuditoriaService $auditoriaService = new AuditoriaService,
        private ReservaInventarioService $reservas = new ReservaInventarioService,
    ) {}

    /**
     * Crea una venta con los datos indicados, sin reglas de negocio.
     *
     * @deprecated Sin uso en controladores; usa `registrar()`, que bloquea la caja, calcula precios, consume inventario y audita.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Venta
    {
        return Venta::query()->create($data);
    }

    public function findById(int $id): ?Venta
    {
        return Venta::query()->find($id);
    }

    /**
     * Ventas cuya `fecha` cae en el día actual de la zona horaria de la
     * aplicación, mediante un rango semiabierto [00:00:00 de hoy, 00:00:00 de
     * mañana): equivale a `whereDate()` sin envolver la columna en una función.
     *
     * @return Collection<int, Venta>
     */
    public function listToday(): Collection
    {
        $inicioDeHoy = CarbonImmutable::today();

        return Venta::query()
            ->where('fecha', '>=', $inicioDeHoy)
            ->where('fecha', '<', $inicioDeHoy->addDay())
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addDetail(Venta $venta, array $data): VentaDetalle
    {
        $data['venta_id'] = $venta->id;

        return VentaDetalle::query()->create($data);
    }

    /**
     * Indica si el usuario puede ver la venta: el Administrador cualquiera;
     * los demás, solo las que registraron.
     */
    public function puedeVer(User $user, Venta $venta): bool
    {
        return $user->esAdministrador() || $venta->usuario_id === $user->id;
    }

    /**
     * Registra una venta pagada en la caja abierta del usuario.
     *
     * Todo ocurre en una transacción (`attempts: 3`) con el orden de bloqueo
     * de la casa: caja → cita → atención → propietario → anticipo → productos
     * (id ascendente) → lotes.
     *
     * 1. La primera lectura bloquea la caja abierta del usuario y comprueba
     *    `estado = 'abierta'` sobre la fila bloqueada; nunca se usa la caja de
     *    otro usuario.
     * 2. Bloquea la cita (la indicada o la de la atención) y la atención, y
     *    las valida: cita en estado cobrable, del propietario (indicado o
     *    deducido, siempre activo), atención de esa cita, y ninguna venta
     *    previa no devuelta del todo de la misma cita o atención. Si se aplica
     *    un anticipo, también lo bloquea y toma el monto de la base de datos.
     *    El bloqueo serializa dos cobros simultáneos de la misma cita (no hay
     *    índice único: tras una devolución total se podrá volver a cobrar).
     * 3. Bloquea los productos (activos y de venta al público) y lee los
     *    servicios: los de la cita se cobran a su precio guardado, una sola
     *    vez y con cantidad 1; los demás, al precio del catálogo y activos.
     * 4. Calcula precios y total en centavos solo con datos de la base.
     * 5. Exige aplicar el anticipo pagado y disponible de la cita, sustituye el
     *    monto del método anticipo por el persistido, rechaza un total menor
     *    que el anticipo y exige que los pagos sumen exactamente el total.
     * 6. Crea la venta y sus líneas; cada producto se descuenta con
     *    `InventarioService::consume()` (FEFO) y sus lotes quedan en
     *    `venta_detalle_lotes`.
     * 7. Crea los pagos (la caja se deduce de `ventas.caja_id`), marca el
     *    anticipo como aplicado y registra `venta_registrada` (folio, total,
     *    líneas y métodos; sin nombres).
     *
     * Los errores de una línea se informan en `productos.N.*` o
     * `servicios.N.*`, con el índice recibido.
     *
     * @param  array{propietario_id?: ?int, cita_id?: ?int, atencion_id?: ?int, observaciones?: ?string, productos?: list<array{producto_id: int, cantidad: string}>, servicios?: list<array{servicio_id: int, cantidad: int}>, pagos: list<array{metodo: string, monto: string}>}  $datos
     *
     * @throws ValidationException
     */
    public function registrar(array $datos, User $user, ?string $ip = null, ?string $userAgent = null): Venta
    {
        $lineasProducto = array_values($datos['productos'] ?? []);
        $lineasServicio = array_values($datos['servicios'] ?? []);
        $pagos = array_values($datos['pagos'] ?? []);
        $this->validarEstructura($lineasProducto, $lineasServicio, $pagos);

        return DB::transaction(function () use ($datos, $lineasProducto, $lineasServicio, $pagos, $user, $ip, $userAgent): Venta {
            $caja = $this->bloquearCajaAbiertaDe($user);
            [$cita, $atencion, $propietarioId] = $this->bloquearReferencias($datos);
            $anticipo = $this->bloquearAnticipoParaVenta($cita, $pagos);
            $this->validarEstructura($lineasProducto, $lineasServicio, $pagos);
            $productos = $this->bloquearProductosVendibles($lineasProducto);
            $preciosCita = $this->preciosDeCita($cita);
            $servicios = $this->serviciosCobrables($lineasServicio, $preciosCita);

            $lineas = [];

            foreach ($lineasProducto as $indice => $linea) {
                $producto = $productos->get($linea['producto_id']);
                $milesimas = $this->milesimas($linea['cantidad'], "productos.{$indice}.cantidad");
                $precio = Dinero::aCentavos((string) $producto->getRawOriginal('precio_venta'));
                $lineas[] = [
                    'tipo' => self::TIPO_PRODUCTO,
                    'indice' => $indice,
                    'producto' => $producto,
                    'servicio' => null,
                    'descripcion' => $producto->nombre,
                    'milesimas' => $milesimas,
                    'precio' => $precio,
                    'total' => intdiv($precio * $milesimas + 500, 1000),
                ];
            }

            foreach ($lineasServicio as $indice => $linea) {
                $servicio = $servicios->get($linea['servicio_id']);
                $cantidad = (int) $linea['cantidad'];
                $precio = $preciosCita->get($servicio->id) ?? Dinero::aCentavos((string) $servicio->getRawOriginal('precio'));
                $lineas[] = [
                    'tipo' => self::TIPO_SERVICIO,
                    'indice' => $indice,
                    'producto' => null,
                    'servicio' => $servicio,
                    'descripcion' => $servicio->nombre,
                    'milesimas' => $cantidad * 1000,
                    'precio' => $precio,
                    'total' => $precio * $cantidad,
                ];
            }

            $total = array_sum(array_column($lineas, 'total'));

            if ($anticipo !== null && $total < Dinero::aCentavos((string) $anticipo->getRawOriginal('monto'))) {
                throw ValidationException::withMessages([
                    'pagos' => 'El total de la venta ('.Dinero::formatear($total).') es menor que el anticipo pagado de la cita ('
                        .Dinero::formatear(Dinero::aCentavos((string) $anticipo->getRawOriginal('monto')))
                        .'). Agrega los servicios o productos cobrados para cubrir el anticipo.',
                ]);
            }

            $pagosCentavos = array_map(fn (array $pago): int => Dinero::aCentavos((string) $pago['monto']), $pagos);
            $sumaPagos = array_sum($pagosCentavos);

            if ($sumaPagos !== $total) {
                throw ValidationException::withMessages([
                    'pagos' => 'Los pagos suman '.Dinero::formatear($sumaPagos).' y el total de la venta es '.Dinero::formatear($total).'. Deben coincidir exactamente.',
                ]);
            }

            $venta = Venta::query()->create([
                'folio' => 'VTA-'.Str::upper((string) Str::ulid()),
                'propietario_id' => $propietarioId,
                'caja_id' => $caja->id,
                'usuario_id' => $user->id,
                'cita_id' => $cita?->id,
                'atencion_id' => $atencion?->id,
                'fecha' => now(),
                'subtotal' => Dinero::deCentavos($total),
                'descuento' => '0.00',
                'total' => Dinero::deCentavos($total),
                'estado' => self::ESTADO_PAGADA,
                'observaciones' => filled($datos['observaciones'] ?? null) ? $datos['observaciones'] : null,
            ]);

            foreach ($lineas as $linea) {
                $this->crearLinea($venta, $linea, $user);
            }

            foreach ($pagos as $posicion => $pago) {
                Pago::query()->create([
                    'venta_id' => $venta->id,
                    'metodo' => $pago['metodo'],
                    'monto' => Dinero::deCentavos($pagosCentavos[$posicion]),
                ]);
            }

            if ($anticipo !== null) {
                $anticipo->update([
                    'estado' => 'aplicado',
                    'venta_aplicada_id' => $venta->id,
                ]);
            }

            $this->auditoriaService->registrar(
                'venta_registrada',
                'venta',
                $venta->id,
                null,
                [
                    'folio' => $venta->folio,
                    'caja_id' => $caja->id,
                    'total' => Dinero::deCentavos($total),
                    'lineas' => count($lineas),
                    'metodos' => array_values(array_unique(array_column($pagos, 'metodo'))),
                ],
                $user->id,
                $ip,
                $userAgent,
            );

            return $venta;
        }, attempts: 3);
    }

    /**
     * Registra el anticipo retenido como un cargo en una venta en línea.
     *
     * @throws LogicException Si el anticipo aún no está pagado y retenido.
     */
    public function registrarCargoAnticipo(AnticipoCita $anticipo, string $paymentId): Venta
    {
        return DB::transaction(function () use ($anticipo, $paymentId): Venta {
            $anticipoBloqueado = AnticipoCita::query()
                ->whereKey($anticipo->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($anticipoBloqueado->estado !== 'retenido') {
                throw new LogicException('Solo se puede registrar como cargo un anticipo retenido.');
            }

            $cita = Cita::query()->whereKey($anticipoBloqueado->cita_id)->firstOrFail();
            $total = Dinero::aCentavos((string) $anticipoBloqueado->monto);
            $ventaExistente = Venta::query()
                ->where('cita_id', $cita->id)
                ->where('canal', 'en_linea')
                ->where('estado', '!=', self::ESTADO_DEVUELTA)
                ->first();

            if ($ventaExistente !== null) {
                if (Dinero::aCentavos((string) $ventaExistente->total) !== $total) {
                    throw new LogicException('La venta en línea existente no coincide con el anticipo retenido.');
                }

                return $ventaExistente;
            }

            $venta = Venta::query()->create([
                'folio' => 'VTA-'.Str::upper((string) Str::ulid()),
                'propietario_id' => $cita->propietario_id,
                'caja_id' => null,
                'usuario_id' => null,
                'cita_id' => $cita->id,
                'fecha' => now(),
                'subtotal' => Dinero::deCentavos($total),
                'descuento' => '0.00',
                'total' => Dinero::deCentavos($total),
                'estado' => self::ESTADO_PAGADA,
                'canal' => 'en_linea',
            ]);

            VentaDetalle::query()->create([
                'venta_id' => $venta->id,
                'tipo' => self::TIPO_CARGO,
                'descripcion' => self::DESCRIPCION_CARGO_ANTICIPO,
                'cantidad' => '1.000',
                'precio_unitario' => Dinero::deCentavos($total),
                'descuento' => '0.00',
                'total' => Dinero::deCentavos($total),
            ]);

            Pago::query()->create([
                'venta_id' => $venta->id,
                'metodo' => 'mercado_pago',
                'monto' => Dinero::deCentavos($total),
                'referencia' => $paymentId,
            ]);

            $this->auditoriaService->registrar(
                'venta_en_linea_registrada',
                'venta',
                $venta->id,
                null,
                [
                    'folio' => $venta->folio,
                    'canal' => 'en_linea',
                    'total' => Dinero::deCentavos($total),
                    'lineas' => 1,
                    'metodos' => ['mercado_pago'],
                ],
                null,
                null,
                null,
            );

            return $venta;
        }, attempts: 3);
    }

    /**
     * Registra un pedido pagado como venta en línea y consume el inventario FEFO.
     *
     * @param  list<array{producto_id: int, cantidad: string, precio_unitario: string, total: string}>  $lineas
     *
     * @throws ValidationException
     */
    public function registrarEnLinea(array $lineas, ?int $propietarioId, PagoEnLinea $pago): Venta
    {
        if ($lineas === [] || $pago->pagable_type !== (new Pedido)->getMorphClass()) {
            throw new LogicException('La venta en línea debe tener líneas y pertenecer a un pedido.');
        }

        if ($pago->estado_mp !== 'approved' || $pago->mp_payment_id === null) {
            throw new LogicException('Solo se puede registrar una venta con un pago de Mercado Pago aprobado.');
        }

        return DB::transaction(function () use ($lineas, $propietarioId, $pago): Venta {
            $pedido = Pedido::query()->whereKey($pago->pagable_id)->firstOrFail();
            $productos = $this->bloquearProductosVendibles($lineas, (int) $pedido->getKey());
            $lineasVenta = [];

            foreach ($lineas as $indice => $linea) {
                $producto = $productos->get((int) $linea['producto_id']);

                if ($producto === null) {
                    throw ValidationException::withMessages([
                        "productos.{$indice}.producto_id" => 'El producto de la línea '.($indice + 1).' ya no está disponible.',
                    ]);
                }

                $milesimas = $this->milesimas((string) $linea['cantidad'], "productos.{$indice}.cantidad");
                $precio = Dinero::aCentavos((string) $linea['precio_unitario']);
                $totalLinea = Dinero::aCentavos((string) $linea['total']);

                if ($totalLinea !== intdiv($precio * $milesimas + 500, 1000)) {
                    throw new LogicException('El importe de una línea del pedido no coincide con el precio reservado.');
                }

                $lineasVenta[] = [
                    'tipo' => self::TIPO_PRODUCTO,
                    'indice' => $indice,
                    'producto' => $producto,
                    'servicio' => null,
                    'descripcion' => $producto->nombre,
                    'milesimas' => $milesimas,
                    'precio' => $precio,
                    'total' => $totalLinea,
                ];
            }

            $total = array_sum(array_column($lineasVenta, 'total'));

            if ($total !== $pago->monto || $total !== Dinero::aCentavos((string) $pedido->total)) {
                throw new LogicException('El total del pedido no coincide con el pago aprobado.');
            }

            $ventaExistente = Venta::query()
                ->where('canal', 'en_linea')
                ->whereHas('pagos', fn (Builder $query) => $query->where('referencia', $pago->mp_payment_id))
                ->first();

            if ($ventaExistente !== null) {
                return $ventaExistente;
            }

            $venta = Venta::query()->create([
                'folio' => 'VTA-'.Str::upper((string) Str::ulid()),
                'propietario_id' => $propietarioId,
                'caja_id' => null,
                'usuario_id' => null,
                'fecha' => now(),
                'subtotal' => Dinero::deCentavos($total),
                'descuento' => '0.00',
                'total' => Dinero::deCentavos($total),
                'estado' => self::ESTADO_PAGADA,
                'canal' => 'en_linea',
            ]);

            foreach ($lineasVenta as $linea) {
                $this->crearLinea($venta, $linea, null);
            }

            Pago::query()->create([
                'venta_id' => $venta->id,
                'metodo' => 'mercado_pago',
                'monto' => Dinero::deCentavos($total),
                'referencia' => $pago->mp_payment_id,
            ]);

            $this->auditoriaService->registrar(
                'venta_en_linea_registrada',
                'venta',
                $venta->id,
                null,
                [
                    'folio' => $venta->folio,
                    'canal' => 'en_linea',
                    'total' => Dinero::deCentavos($total),
                    'lineas' => count($lineasVenta),
                    'metodos' => ['mercado_pago'],
                ],
                null,
                null,
                null,
            );

            return $venta;
        }, attempts: 3);
    }

    /**
     * Listado paginado de ventas, de la más reciente a la más antigua.
     *
     * El Administrador ve todas y puede filtrar por usuario; los demás solo
     * las propias (el filtro de usuario se ignora). Rango de `fecha`
     * semiabierto `[desde, hasta + 1 día)`. También admite `buscar` (folio,
     * cliente, o producto o servicio vendido, sin acentos), `estado`, `canal`, `orden` (recientes, antiguas,
     * total_desc, total_asc) y `por_pagina`; ninguno amplía el alcance por rol.
     *
     * @param  array{usuario_id?: ?int, desde?: ?CarbonImmutable, hasta?: ?CarbonImmutable, buscar?: string, estado?: ?string, canal?: ?string, orden?: ?string, por_pagina?: int}  $filtros
     * @return LengthAwarePaginator<int, Venta>
     */
    public function listar(array $filtros, User $user): LengthAwarePaginator
    {
        $usuarioId = $user->esAdministrador() ? ($filtros['usuario_id'] ?? null) : $user->id;
        $desde = $filtros['desde'] ?? null;
        $hasta = $filtros['hasta'] ?? null;

        return Venta::query()
            ->with([
                'usuario:id,name',
                'propietario' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'codigo', 'nombre', 'apellido']),
            ])
            ->withCount('detalles')
            ->when($usuarioId !== null, fn (Builder $query) => $query->where('usuario_id', $usuarioId))
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, [
                'ventas.folio',
                'propietario' => [
                    '__restriccion' => fn (Builder $propietario) => $propietario->withTrashed(),
                    'propietarios.codigo',
                    'propietarios.nombre',
                    'propietarios.apellido',
                ],
                'detalles' => [
                    'venta_detalles.descripcion',
                    'producto' => [
                        '__restriccion' => fn (Builder $producto) => $producto->withTrashed(),
                        'productos.nombre',
                        'productos.codigo',
                    ],
                ],
            ], $filtros['buscar'] ?? ''))
            ->when($filtros['estado'] ?? null, fn (Builder $query, string $estado) => $query->where('ventas.estado', $estado))
            ->when($filtros['canal'] ?? null, fn (Builder $query, string $canal) => $query->where('ventas.canal', $canal))
            ->when($desde !== null, fn (Builder $query) => $query->where('fecha', '>=', $desde->startOfDay()))
            ->when($hasta !== null, fn (Builder $query) => $query->where('fecha', '<', $hasta->startOfDay()->addDay()))
            ->tap(fn (Builder $query) => match ($filtros['orden'] ?? null) {
                'antiguas' => $query->orderBy('fecha')->orderBy('id'),
                'total_desc' => $query->orderByDesc('total'),
                'total_asc' => $query->orderBy('total'),
                default => $query->orderByDesc('fecha'),
            })
            ->orderByDesc('id')
            ->paginate($filtros['por_pagina'] ?? self::VENTAS_POR_PAGINA)
            ->withQueryString();
    }

    /**
     * Carga el detalle de la venta: propietario, usuario, cita y atención,
     * líneas con su producto o servicio (aunque se hayan eliminado) y los
     * lotes consumidos, los pagos y las devoluciones con sus reembolsos.
     */
    public function detalle(Venta $venta): Venta
    {
        return $venta->load([
            'usuario:id,name',
            'propietario' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'codigo', 'nombre', 'apellido']),
            'cita:id,folio,inicio',
            'atencion:id,folio,fecha_atencion',
            'detalles' => fn (HasMany $query) => $query->orderBy('id'),
            'detalles.producto' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'codigo', 'nombre', 'unidad_base']),
            'detalles.servicio' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'codigo', 'nombre']),
            'detalles.lotes' => fn (HasMany $query) => $query->orderBy('id'),
            'detalles.lotes.lote:id,numero_lote,fecha_caducidad',
            'pagos' => fn (HasMany $query) => $query->orderBy('id'),
            'devoluciones' => fn (HasMany $query) => $query->orderBy('id'),
            'devoluciones.usuario:id,name',
            'devoluciones.autorizador:id,name',
            'devoluciones.detalles' => fn (HasMany $query) => $query->orderBy('id'),
            'devoluciones.reembolsos' => fn (HasMany $query) => $query->orderBy('id'),
        ]);
    }

    /**
     * Citas cobrables (`ESTADOS_CITA_COBRABLES`) y atenciones recientes del
     * propietario que aún no tienen una venta vigente, para elegir qué se
     * cobra; `registrar()` lo vuelve a comprobar con la cita bloqueada. Cada cita incluye los
     * precios guardados de sus servicios y el anticipo pagado disponible
     * (centavos por servicio e importe de anticipo).
     *
     * @return array{citas: BaseCollection<int, array{id: int, folio: string, inicio: ?string, servicios: array<int, int>, anticipo: ?int}>, atenciones: BaseCollection<int, array{id: int, folio: string, fecha: ?string, cita_id: ?int}>}
     */
    public function referenciasDe(Propietario $propietario): array
    {
        $citas = Cita::query()
            ->where('propietario_id', $propietario->id)
            ->whereIn('estado', self::ESTADOS_CITA_COBRABLES)
            ->whereNotIn('id', Venta::query()->whereNotNull('cita_id')->where('estado', '!=', self::ESTADO_DEVUELTA)->select('cita_id'))
            ->with([
                'servicios:id',
                'anticipo' => fn (HasOne $query) => $query
                    ->where('estado', 'pagado')
                    ->whereNull('venta_aplicada_id'),
            ])
            ->orderByDesc('inicio')
            ->limit(self::REFERENCIAS_POR_TIPO)
            ->get(['id', 'folio', 'inicio']);

        $atenciones = Atencion::query()
            ->where('propietario_id', $propietario->id)
            ->whereNotIn('id', Venta::query()->whereNotNull('atencion_id')->where('estado', '!=', self::ESTADO_DEVUELTA)->select('atencion_id'))
            ->orderByDesc('fecha_atencion')
            ->limit(self::REFERENCIAS_POR_TIPO)
            ->get(['id', 'folio', 'fecha_atencion', 'cita_id']);

        return [
            'citas' => $citas->map(fn (Cita $cita): array => [
                'id' => $cita->id,
                'folio' => $cita->folio,
                'inicio' => $cita->inicio?->format('d/m/Y H:i'),
                'servicios' => $cita->servicios->mapWithKeys(fn (Servicio $servicio): array => [
                    $servicio->id => Dinero::aCentavos((string) $servicio->pivot->getRawOriginal('precio')),
                ])->all(),
                'anticipo' => $cita->anticipo === null
                    ? null
                    : Dinero::aCentavos((string) $cita->anticipo->getRawOriginal('monto')),
            ])->values(),
            'atenciones' => $atenciones->map(fn (Atencion $atencion): array => [
                'id' => $atencion->id,
                'folio' => $atencion->folio,
                'fecha' => $atencion->fecha_atencion?->format('d/m/Y H:i'),
                'cita_id' => $atencion->cita_id,
            ])->values(),
        ];
    }

    /**
     * Comprobaciones previas a la transacción: al menos una línea y un pago,
     * máximo de líneas, productos y servicios sin repetir y métodos válidos.
     *
     * @param  list<array<string, mixed>>  $lineasProducto
     * @param  list<array<string, mixed>>  $lineasServicio
     * @param  list<array<string, mixed>>  $pagos
     *
     * @throws ValidationException
     */
    private function validarEstructura(array $lineasProducto, array $lineasServicio, array $pagos): void
    {
        $numeroLineas = count($lineasProducto) + count($lineasServicio);

        if ($numeroLineas === 0 || $numeroLineas > self::MAX_LINEAS) {
            throw ValidationException::withMessages([
                'productos' => 'La venta debe tener entre 1 y '.self::MAX_LINEAS.' líneas.',
            ]);
        }

        if (count(array_unique(array_map('intval', array_column($lineasProducto, 'producto_id')))) !== count($lineasProducto)) {
            throw ValidationException::withMessages(['productos' => 'Cada producto debe aparecer una sola vez.']);
        }

        if (count(array_unique(array_map('intval', array_column($lineasServicio, 'servicio_id')))) !== count($lineasServicio)) {
            throw ValidationException::withMessages(['servicios' => 'Cada servicio debe aparecer una sola vez.']);
        }

        if ($pagos === []) {
            throw ValidationException::withMessages(['pagos' => 'Registra al menos un pago.']);
        }

        $metodos = [];

        foreach ($pagos as $posicion => $pago) {
            $metodo = $pago['metodo'] ?? null;

            if (! is_string($metodo) || ! in_array($metodo, self::METODOS_PAGO, true)) {
                throw ValidationException::withMessages(["pagos.{$posicion}.metodo" => 'El método de pago no es válido.']);
            }

            if (in_array($metodo, $metodos, true)) {
                throw ValidationException::withMessages(['pagos' => 'Cada método de pago debe usarse una sola vez.']);
            }

            $metodos[] = $metodo;

            if ($metodo === self::METODO_ANTICIPO) {
                continue;
            }

            try {
                $centavos = Dinero::aCentavos((string) ($pago['monto'] ?? ''));
            } catch (InvalidArgumentException) {
                $centavos = 0;
            }

            if ($centavos <= 0) {
                throw ValidationException::withMessages(["pagos.{$posicion}.monto" => 'El monto del pago debe ser mayor que cero y tener como máximo dos decimales.']);
            }
        }
    }

    /**
     * Bloquea el anticipo de la cita y sustituye cualquier monto recibido del
     * formulario por el importe persistido.
     *
     * Si la cita tiene un anticipo pagado y disponible, exige que los pagos
     * incluyan el método `anticipo`: la cita no se cobra sin aplicarlo.
     *
     * @param  list<array{metodo: string, monto: string}>  $pagos
     *
     * @throws ValidationException
     */
    private function bloquearAnticipoParaVenta(?Cita $cita, array &$pagos): ?AnticipoCita
    {
        $posicion = array_search(self::METODO_ANTICIPO, array_column($pagos, 'metodo'), true);

        if ($posicion === false && $cita === null) {
            return null;
        }

        if ($cita === null) {
            throw ValidationException::withMessages([
                'pagos' => 'Selecciona la cita cuyo anticipo se aplicará.',
            ]);
        }

        $anticipo = AnticipoCita::query()
            ->where('cita_id', $cita->id)
            ->lockForUpdate()
            ->first();

        if ($posicion === false) {
            if ($anticipo !== null && $anticipo->estado === 'pagado' && $anticipo->venta_aplicada_id === null) {
                throw ValidationException::withMessages([
                    'pagos' => 'La cita tiene un anticipo pagado de '
                        .Dinero::formatear(Dinero::aCentavos((string) $anticipo->getRawOriginal('monto')))
                        .'. Agrega el método «Anticipo de cita» a los pagos para aplicarlo.',
                ]);
            }

            return null;
        }

        if ($anticipo === null || $anticipo->estado !== 'pagado' || $anticipo->venta_aplicada_id !== null) {
            throw ValidationException::withMessages([
                'pagos' => 'La cita no tiene un anticipo pagado y disponible para aplicar.',
            ]);
        }

        $pagos[$posicion]['monto'] = (string) $anticipo->getRawOriginal('monto');

        return $anticipo;
    }

    /**
     * Bloquea (primera lectura de la transacción) la caja abierta del usuario.
     *
     * @throws ValidationException Si el usuario no tiene caja abierta.
     */
    private function bloquearCajaAbiertaDe(User $user): Caja
    {
        $caja = Caja::query()
            ->where('usuario_id', $user->id)
            ->where('estado', CajaService::ESTADO_ABIERTA)
            ->lockForUpdate()
            ->first();

        if ($caja === null || $caja->estado !== CajaService::ESTADO_ABIERTA) {
            throw ValidationException::withMessages(['caja' => self::MENSAJE_SIN_CAJA]);
        }

        return $caja;
    }

    /**
     * Bloquea en orden ascendente de `id` los productos de la venta y exige
     * que estén activos y a la venta al público.
     *
     * @param  list<array{producto_id: int, cantidad: string}>  $lineas
     * @return BaseCollection<int, Producto>
     *
     * @throws ValidationException
     */
    private function bloquearProductosVendibles(array $lineas, ?int $pedidoIdExcluir = null): BaseCollection
    {
        if ($lineas === []) {
            return collect();
        }

        $productos = Producto::query()
            ->whereKey(collect($lineas)->pluck('producto_id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($lineas as $indice => $linea) {
            $producto = $productos->get((int) $linea['producto_id']);

            if ($producto === null || $producto->estado !== 'activo' || ! $producto->venta_publico) {
                throw ValidationException::withMessages([
                    "productos.{$indice}.producto_id" => 'El producto de la línea '.($indice + 1).' no existe, está inactivo o no se vende al público.',
                ]);
            }
        }

        $existencias = $this->reservas->existenciaDisponibleTienda(
            $productos->modelKeys(),
            $pedidoIdExcluir,
        );

        foreach ($lineas as $indice => $linea) {
            $productoId = (int) $linea['producto_id'];
            $requeridas = $this->milesimas((string) $linea['cantidad'], "productos.{$indice}.cantidad");

            if (($existencias[$productoId] ?? 0) < $requeridas) {
                throw ValidationException::withMessages([
                    "productos.{$indice}.cantidad" => 'No hay existencias disponibles de «'.$productos->get($productoId)->nombre.'» para esa cantidad.',
                ]);
            }
        }

        return $productos->toBase();
    }

    /**
     * Bloquea y valida la cita y la atención, y determina el propietario.
     *
     * Si solo llega la atención, se bloquea su cita (si la tiene). Orden:
     * cita, atención y después el propietario. El propietario se lee con
     * `lockForUpdate()` para serializar la venta con la fusión de propietarios
     * (`FusionPropietarioService`): mientras una fusión está en curso la venta
     * espera y, al terminar, el duplicado ya está inactivo y se rechaza, de
     * modo que ninguna venta nueva queda colgando de él. La fusión bloquea en
     * orden inverso (propietario y después citas y atenciones), así que la
     * concurrencia también puede resolverse por interbloqueo: el motor aborta
     * una de las dos transacciones y esta se reintenta (`attempts: 3`), ya
     * con el estado confirmado por la otra.
     *
     * @param  array<string, mixed>  $datos
     * @return array{0: ?Cita, 1: ?Atencion, 2: ?int}
     *
     * @throws ValidationException
     */
    private function bloquearReferencias(array $datos): array
    {
        $citaIndicada = isset($datos['cita_id']) ? (int) $datos['cita_id'] : null;
        $atencionId = isset($datos['atencion_id']) ? (int) $datos['atencion_id'] : null;
        $citaId = $citaIndicada ?? $this->entero($atencionId === null ? null : Atencion::query()->whereKey($atencionId)->value('cita_id'));
        $campoCita = $citaIndicada !== null ? 'cita_id' : 'atencion_id';

        $cita = $citaId === null ? null : Cita::query()->whereKey($citaId)->lockForUpdate()->first();
        $atencion = $atencionId === null ? null : Atencion::query()->whereKey($atencionId)->lockForUpdate()->first();

        if ($citaIndicada !== null && $cita === null) {
            throw ValidationException::withMessages(['cita_id' => 'La cita seleccionada no existe.']);
        }

        if ($atencionId !== null && $atencion === null) {
            throw ValidationException::withMessages(['atencion_id' => 'La atención seleccionada no existe.']);
        }

        if ($atencion !== null && $cita !== null && $this->entero($atencion->cita_id) !== $cita->id) {
            throw ValidationException::withMessages(['atencion_id' => 'La atención no corresponde a la cita seleccionada.']);
        }

        if ($cita !== null && ! in_array($cita->estado, self::ESTADOS_CITA_COBRABLES, true)) {
            throw ValidationException::withMessages([$campoCita => 'Solo se cobran citas confirmadas o completadas.']);
        }

        $propietarioIndicado = isset($datos['propietario_id']) ? (int) $datos['propietario_id'] : null;
        $propietarioId = $propietarioIndicado ?? $this->entero($cita?->propietario_id ?? $atencion?->propietario_id);

        if ($cita !== null && $this->entero($cita->propietario_id) !== $propietarioId) {
            throw ValidationException::withMessages([$campoCita => 'La cita no pertenece al propietario seleccionado.']);
        }

        if ($atencion !== null && $this->entero($atencion->propietario_id) !== $propietarioId) {
            throw ValidationException::withMessages(['atencion_id' => 'La atención no pertenece al propietario seleccionado.']);
        }

        $propietario = $propietarioId === null
            ? null
            : Propietario::query()->whereKey($propietarioId)->lockForUpdate()->first(['id', 'estado']);

        if ($propietarioId !== null && ($propietario === null || $propietario->estado !== 'activo')) {
            throw ValidationException::withMessages([
                $propietarioIndicado !== null ? 'propietario_id' : $campoCita => 'El propietario no existe o está inactivo.',
            ]);
        }

        $ventaPrevia = ($cita === null && $atencion === null) ? null : Venta::query()
            ->where(fn (Builder $query) => $query
                ->when($cita !== null, fn (Builder $query) => $query->orWhere('cita_id', $cita->id))
                ->when($atencion !== null, fn (Builder $query) => $query->orWhere('atencion_id', $atencion->id)))
            ->where('estado', '!=', self::ESTADO_DEVUELTA)
            ->value('folio');

        if ($ventaPrevia !== null) {
            throw ValidationException::withMessages([
                $atencion !== null && $citaIndicada === null ? 'atencion_id' : 'cita_id' => "Esta cita o atención ya se cobró en la venta {$ventaPrevia}.",
            ]);
        }

        return [$cita, $atencion, $propietarioId];
    }

    /**
     * Normaliza un identificador leído de la base de datos.
     */
    private function entero(mixed $valor): ?int
    {
        return $valor === null ? null : (int) $valor;
    }

    /**
     * Precios (centavos) guardados al agendar los servicios de la cita.
     *
     * @return BaseCollection<int, int>
     */
    private function preciosDeCita(?Cita $cita): BaseCollection
    {
        if ($cita === null) {
            return collect();
        }

        return DB::table('cita_servicios')
            ->where('cita_id', $cita->id)
            ->get(['servicio_id', 'precio'])
            ->mapWithKeys(fn (object $fila): array => [(int) $fila->servicio_id => Dinero::aCentavos((string) $fila->precio)]);
    }

    /**
     * Servicios de la venta: deben estar activos, salvo los de la cita
     * cobrada, que se cobran aunque luego se hayan desactivado. Un servicio de
     * la cita se cobra una sola vez y con cantidad 1 (`cita_servicios` no
     * guarda cantidad; la repetición la impide la validación `distinct`).
     *
     * @param  list<array{servicio_id: int, cantidad: int}>  $lineas
     * @param  BaseCollection<int, int>  $preciosCita
     * @return BaseCollection<int, Servicio>
     *
     * @throws ValidationException
     */
    private function serviciosCobrables(array $lineas, BaseCollection $preciosCita): BaseCollection
    {
        if ($lineas === []) {
            return collect();
        }

        $servicios = Servicio::withTrashed()
            ->whereKey(array_map(fn (array $linea): int => (int) $linea['servicio_id'], $lineas))
            ->get()
            ->keyBy('id');

        foreach ($lineas as $indice => $linea) {
            $servicio = $servicios->get((int) $linea['servicio_id']);
            $deLaCita = $servicio !== null && $preciosCita->has($servicio->id);
            $activo = $servicio !== null && $servicio->activo && ! $servicio->trashed();

            if (! $deLaCita && ! $activo) {
                throw ValidationException::withMessages([
                    "servicios.{$indice}.servicio_id" => 'El servicio de la línea '.($indice + 1).' no existe o está inactivo.',
                ]);
            }

            $cantidad = (int) ($linea['cantidad'] ?? 0);

            if ($deLaCita && $cantidad !== 1) {
                throw ValidationException::withMessages([
                    "servicios.{$indice}.cantidad" => 'El servicio de la línea '.($indice + 1).' es de la cita cobrada: se cobra una sola vez, con cantidad 1.',
                ]);
            }

            if ($cantidad < 1 || $cantidad > 99) {
                throw ValidationException::withMessages([
                    "servicios.{$indice}.cantidad" => 'La cantidad del servicio debe estar entre 1 y 99.',
                ]);
            }
        }

        return $servicios->toBase();
    }

    /**
     * Convierte la cantidad (máximo tres decimales) a milésimas.
     *
     * @throws ValidationException
     */
    private function milesimas(string $cantidad, string $campo): int
    {
        if (preg_match('/^\d{1,4}(?:\.\d{1,3})?$/', trim($cantidad)) !== 1) {
            throw ValidationException::withMessages([$campo => 'La cantidad debe ser mayor que cero, con hasta tres decimales y no mayor que '.self::CANTIDAD_MAXIMA.'.']);
        }

        [$enteros, $decimales] = array_pad(explode('.', trim($cantidad)), 2, '');
        $milesimas = (int) $enteros * 1000 + (int) str_pad($decimales, 3, '0');

        if ($milesimas <= 0) {
            throw ValidationException::withMessages([$campo => 'La cantidad debe ser mayor que cero.']);
        }

        return $milesimas;
    }

    /**
     * Crea la línea de la venta y, si es un producto, consume su inventario
     * (FEFO) y registra los lotes consumidos. Un error de existencias se
     * informa en la cantidad de esa línea.
     *
     * @param  array{tipo: string, indice: int, producto: ?Producto, servicio: ?Servicio, descripcion: string, milesimas: int, precio: int, total: int}  $linea
     *
     * @throws ValidationException
     */
    private function crearLinea(Venta $venta, array $linea, ?User $user): void
    {
        $detalle = VentaDetalle::query()->create([
            'venta_id' => $venta->id,
            'tipo' => $linea['tipo'],
            'producto_id' => $linea['producto']?->id,
            'servicio_id' => $linea['servicio']?->id,
            'descripcion' => $linea['descripcion'],
            'cantidad' => number_format($linea['milesimas'] / 1000, 3, '.', ''),
            'precio_unitario' => Dinero::deCentavos($linea['precio']),
            'descuento' => '0.00',
            'total' => Dinero::deCentavos($linea['total']),
        ]);

        if ($linea['producto'] === null) {
            return;
        }

        try {
            $movimientos = $this->inventarioService->consume(
                $linea['producto'],
                $linea['milesimas'] / 1000,
                $user,
                'Venta '.$venta->folio,
                Venta::class,
                $venta->id,
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                "productos.{$linea['indice']}.cantidad" => 'No hay existencias suficientes de «'.$linea['descripcion'].'» para la línea '.($linea['indice'] + 1).'.',
            ]);
        }

        foreach ($movimientos as $movimiento) {
            VentaDetalleLote::query()->create([
                'venta_detalle_id' => $detalle->id,
                'lote_id' => $movimiento->lote_id,
                'cantidad' => $movimiento->cantidad,
            ]);
        }
    }
}
