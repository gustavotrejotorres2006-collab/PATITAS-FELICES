<?php

namespace App\Services;

use App\Models\PagoEnLinea;
use App\Models\Pedido;
use App\Models\PedidoDetalle;
use App\Models\Producto;
use App\Models\Propietario;
use App\Models\User;
use App\Services\Pagos\MercadoPagoClient;
use App\Services\Pagos\PagoEnLineaService;
use App\Services\Pagos\PedidoPagoProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use UnexpectedValueException;

class PedidoService
{
    public const MAX_LINEAS = 50;

    public const CANTIDAD_MAXIMA = '9999.999';

    public const PEDIDOS_POR_PAGINA = 15;

    public function __construct(
        private PagoEnLineaService $pagoEnLineaService,
        private ReservaInventarioService $reservas,
        private AuditoriaService $auditoriaService,
        private PedidoPagoProcessor $pedidoPagoProcessor,
    ) {}

    /**
     * Crea el pedido y su reserva; solicita Checkout Pro después de confirmar la transacción.
     *
     * @param  array<int|string, int|string>  $carrito  Producto => cantidad
     */
    public function crear(User $cuenta, array $carrito): Pedido
    {
        if (! MercadoPagoClient::habilitado()) {
            abort(503, 'Pagos en línea no disponibles.');
        }

        if ($carrito === [] || count($carrito) > self::MAX_LINEAS) {
            throw ValidationException::withMessages([
                'carrito' => 'El carrito debe contener entre 1 y '.self::MAX_LINEAS.' productos.',
            ]);
        }

        $this->liberarReservasVencidas();
        $minutosRetencion = (int) config('mercadopago.minutos_retencion', 30);

        if ($minutosRetencion < 1) {
            throw new LogicException('La retención de pagos debe ser de al menos un minuto.');
        }

        $pedido = DB::transaction(function () use ($cuenta, $carrito, $minutosRetencion): Pedido {
            $cuentaBloqueada = User::query()
                ->whereKey($cuenta->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $this->exigirSinPedidoPendiente($cuentaBloqueada);
            $cantidades = $this->normalizarCarrito($carrito);
            $productos = Producto::query()
                ->whereKey(array_keys($cantidades))
                ->where('estado', 'activo')
                ->where('venta_publico', true)
                ->where('uso_interno', false)
                ->where('publicado_tienda', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($productos->count() !== count($cantidades)) {
                throw ValidationException::withMessages([
                    'carrito' => 'Uno o más productos dejaron de estar disponibles en la tienda. Actualiza el carrito.',
                ]);
            }

            $existencias = $this->reservas->existenciaDisponibleTienda(array_keys($cantidades));
            $detalles = [];
            $totalCentavos = 0;

            foreach ($cantidades as $productoId => $milesimas) {
                $producto = $productos->get($productoId);

                if (($existencias[$productoId] ?? 0) < $milesimas) {
                    throw ValidationException::withMessages([
                        'carrito' => 'No hay existencias disponibles suficientes de «'.$producto->nombre.'».',
                    ]);
                }

                $precioCentavos = Dinero::aCentavos((string) $producto->getRawOriginal('precio_venta'));
                $totalLinea = intdiv($precioCentavos * $milesimas + 500, 1000);

                $detalles[] = [
                    'producto_id' => $productoId,
                    'cantidad' => number_format($milesimas / 1000, 3, '.', ''),
                    'precio_unitario' => Dinero::deCentavos($precioCentavos),
                    'total' => Dinero::deCentavos($totalLinea),
                ];
                $totalCentavos += $totalLinea;
            }

            if ($totalCentavos <= 0) {
                throw ValidationException::withMessages([
                    'carrito' => 'El total del pedido debe ser mayor que cero.',
                ]);
            }

            $reservadoHasta = CarbonImmutable::now()->addMinutes($minutosRetencion);
            $propietarioId = Propietario::query()
                ->where('user_id', $cuentaBloqueada->getKey())
                ->where('estado', 'activo')
                ->orderBy('id')
                ->value('id');
            $pedido = Pedido::query()->create([
                'folio' => 'PED-'.Str::upper((string) Str::ulid()),
                'user_id' => $cuentaBloqueada->getKey(),
                'propietario_id' => $propietarioId,
                'estado' => Pedido::ESTADO_PENDIENTE_PAGO,
                'total' => Dinero::deCentavos($totalCentavos),
                'reservado_hasta' => $reservadoHasta,
            ]);

            foreach ($detalles as $detalle) {
                $pedido->detalles()->create($detalle);
            }

            $this->pagoEnLineaService->registrarPago($pedido, $totalCentavos);
            $this->auditoriaService->registrar(
                'pedido_creado',
                'pedido',
                $pedido->id,
                null,
                [
                    'estado' => Pedido::ESTADO_PENDIENTE_PAGO,
                    'total' => Dinero::deCentavos($totalCentavos),
                    'lineas' => count($detalles),
                    'reservado_hasta' => $reservadoHasta->toDateTimeString(),
                ],
                (int) $cuentaBloqueada->getKey(),
                null,
                null,
            );

            return $pedido;
        }, attempts: 3);

        $this->iniciarPago($cuenta, (int) $pedido->getKey());

        return $this->pedidoDelCliente($cuenta, (int) $pedido->getKey());
    }

    /**
     * Crea o recupera la orden de Checkout Pro de un pedido propio.
     */
    public function iniciarPago(User $cuenta, int $pedidoId): PagoEnLinea
    {
        $pedido = $this->pedidoDelCliente($cuenta, $pedidoId);

        if (
            $pedido->estado !== Pedido::ESTADO_PENDIENTE_PAGO
            || $pedido->reservado_hasta === null
            || $pedido->reservado_hasta->lte(now())
        ) {
            $this->liberarReservasVencidas();

            throw ValidationException::withMessages([
                'pedido' => 'La reserva del pedido venció. Actualiza tu carrito para iniciar una nueva compra.',
            ]);
        }

        $pago = $pedido->pagoEnLinea;

        if ($pago === null) {
            throw new LogicException('El pedido no tiene un pago en línea asociado.');
        }

        $urlRetorno = route('cliente.pagos.retorno', [
            'external_reference' => $pago->external_reference,
        ]);
        $items = $pedido->detalles->map(fn (PedidoDetalle $detalle): array => [
            'external_code' => 'producto-'.$detalle->producto_id,
            'title' => Str::limit($detalle->producto?->nombre ?? 'Producto', 250, '').' × '.FormatoNumero::cantidad($detalle->cantidad),
            'quantity' => 1,
            'unit_price' => Dinero::deCentavos(Dinero::aCentavos((string) $detalle->total)),
        ])->all();

        return $this->pagoEnLineaService->crearOrden($pago, [
            'payer' => ['email' => $cuenta->email],
            'items' => $items,
            'expiration_time' => PagoEnLineaService::vigenciaHasta($pedido->reservado_hasta, $pago->created_at),
            'config' => PagoEnLineaService::configuracionCheckout($urlRetorno),
        ]);
    }

    /**
     * Devuelve los pedidos de una cuenta sin exponer los de otros clientes.
     *
     * @return LengthAwarePaginator<int, Pedido>
     */
    public function pedidosDelCliente(User $cuenta, ?string $estado = null): LengthAwarePaginator
    {
        $this->liberarReservasVencidas();

        return Pedido::query()
            ->where('user_id', $cuenta->getKey())
            ->when($estado !== null, fn (Builder $query) => $query->where('estado', $estado))
            ->withCount('detalles')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PEDIDOS_POR_PAGINA)
            ->withQueryString();
    }

    /**
     * Número de pedidos de la cuenta por estado.
     *
     * @return array<string, int>
     */
    public function conteoEstadosDelCliente(User $cuenta): array
    {
        return Pedido::query()
            ->where('user_id', $cuenta->getKey())
            ->toBase()
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * Busca un pedido de la cuenta autenticada o responde 404.
     */
    public function pedidoDelCliente(User $cuenta, int $pedidoId): Pedido
    {
        $this->liberarReservasVencidas();

        return Pedido::query()
            ->where('user_id', $cuenta->getKey())
            ->whereKey($pedidoId)
            ->with([
                'detalles' => fn (HasMany $query) => $query->orderBy('id'),
                'detalles.producto' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'nombre', 'unidad_base', 'foto_path']),
                'pagoEnLinea',
            ])
            ->firstOrFail();
    }

    /**
     * Busca un pago de pedido a partir de la referencia del retorno, solo dentro de la cuenta autenticada.
     */
    public function pagoPorReferencia(User $cuenta, string $referencia): PagoEnLinea
    {
        return PagoEnLinea::query()
            ->where('external_reference', $referencia)
            ->where('pagable_type', (new Pedido)->getMorphClass())
            ->whereHasMorph('pagable', [Pedido::class], fn (Builder $query) => $query
                ->where('user_id', $cuenta->getKey()))
            ->with('pagable')
            ->firstOrFail();
    }

    /**
     * Lista pedidos para la recepción y el Administrador, con filtros
     * opcionales ya validados: `buscar` (folio o cliente, sin acentos),
     * `estado`, rango de creación `[desde, hasta + 1 día)`, `orden`
     * (prioridad, recientes, antiguos, total_desc) y `por_pagina`.
     *
     * @param  array{buscar?: string, estado?: ?string, desde?: ?CarbonImmutable, hasta?: ?CarbonImmutable, orden?: ?string, por_pagina?: int}  $filtros
     * @return LengthAwarePaginator<int, Pedido>
     */
    public function listarParaPersonal(array $filtros = []): LengthAwarePaginator
    {
        $this->liberarReservasVencidas();
        $desde = $filtros['desde'] ?? null;
        $hasta = $filtros['hasta'] ?? null;

        return Pedido::query()
            ->withCount('detalles')
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, [
                'pedidos.folio',
                'propietario' => [
                    '__restriccion' => fn (Builder $propietario) => $propietario->withTrashed(),
                    'propietarios.codigo',
                    'propietarios.nombre',
                    'propietarios.apellido',
                ],
            ], $filtros['buscar'] ?? ''))
            ->when($filtros['estado'] ?? null, fn (Builder $query, string $estado) => $query->where('pedidos.estado', $estado))
            ->when($desde !== null, fn (Builder $query) => $query->where('pedidos.created_at', '>=', $desde->startOfDay()))
            ->when($hasta !== null, fn (Builder $query) => $query->where('pedidos.created_at', '<', $hasta->startOfDay()->addDay()))
            ->tap(fn (Builder $query) => match ($filtros['orden'] ?? null) {
                'recientes' => $query->orderByDesc('pedidos.created_at'),
                'antiguos' => $query->orderBy('pedidos.created_at')->orderBy('pedidos.id'),
                'total_desc' => $query->orderByDesc('pedidos.total'),
                default => $query
                    ->orderByRaw("CASE estado WHEN 'pendiente_pago' THEN 0 WHEN 'pagado' THEN 1 WHEN 'listo_para_recoger' THEN 2 ELSE 3 END")
                    ->orderByDesc('pedidos.created_at'),
            })
            ->orderByDesc('pedidos.id')
            ->paginate($filtros['por_pagina'] ?? self::PEDIDOS_POR_PAGINA)
            ->withQueryString();
    }

    /**
     * Busca un pedido para el detalle de personal.
     */
    public function pedidoParaPersonal(int $pedidoId): Pedido
    {
        $this->liberarReservasVencidas();

        return Pedido::query()
            ->whereKey($pedidoId)
            ->with([
                'usuario:id,name,email',
                'entregadoPor:id,name',
                'detalles' => fn (HasMany $query) => $query->orderBy('id'),
                'detalles.producto' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'nombre', 'unidad_base']),
                'venta.detalles.lotes.lote',
                'pagoEnLinea',
                'solicitudesDevolucion' => fn (HasMany $query) => $query->orderBy('id'),
                'solicitudesDevolucion.devolucion:id,folio',
                'solicitudesDevolucion.usuario:id,name',
                'solicitudesDevolucion.autorizador:id,name',
            ])
            ->firstOrFail();
    }

    /**
     * Marca como listo un pedido que ya fue pagado.
     */
    public function marcarListo(int $pedidoId, User $actor, ?string $ip = null, ?string $userAgent = null): Pedido
    {
        return DB::transaction(function () use ($pedidoId, $actor, $ip, $userAgent): Pedido {
            $pedido = Pedido::query()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if ($pedido->estado !== Pedido::ESTADO_PAGADO) {
                throw ValidationException::withMessages([
                    'pedido' => 'Solo se pueden preparar pedidos que ya fueron pagados.',
                ]);
            }

            $this->exigirPagoAprobado($pedido);

            $pedido->update(['estado' => Pedido::ESTADO_LISTO_PARA_RECOGER]);
            $this->auditoriaService->registrar(
                'pedido_listo_para_recoger',
                'pedido',
                $pedido->id,
                ['estado' => Pedido::ESTADO_PAGADO],
                ['estado' => Pedido::ESTADO_LISTO_PARA_RECOGER],
                (int) $actor->getKey(),
                $ip,
                $userAgent,
            );

            return $pedido->fresh();
        }, attempts: 3);
    }

    /**
     * Registra la entrega de un pedido listo para recoger.
     */
    public function entregar(int $pedidoId, User $actor, ?string $ip = null, ?string $userAgent = null): Pedido
    {
        return DB::transaction(function () use ($pedidoId, $actor, $ip, $userAgent): Pedido {
            $pedido = Pedido::query()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if ($pedido->estado !== Pedido::ESTADO_LISTO_PARA_RECOGER) {
                throw ValidationException::withMessages([
                    'pedido' => 'Solo se pueden entregar pedidos marcados como listos para recoger.',
                ]);
            }

            $this->exigirPagoAprobado($pedido);

            $pedido->update([
                'estado' => Pedido::ESTADO_ENTREGADO,
                'entregado_por' => $actor->getKey(),
                'entregado_at' => now(),
            ]);
            $this->auditoriaService->registrar(
                'pedido_entregado',
                'pedido',
                $pedido->id,
                ['estado' => Pedido::ESTADO_LISTO_PARA_RECOGER],
                ['estado' => Pedido::ESTADO_ENTREGADO],
                (int) $actor->getKey(),
                $ip,
                $userAgent,
            );

            return $pedido->fresh();
        }, attempts: 3);
    }

    /**
     * Cancela desde recepción solo pedidos que aún no fueron pagados.
     */
    public function cancelar(int $pedidoId, User $actor, ?string $ip = null, ?string $userAgent = null): Pedido
    {
        return DB::transaction(function () use ($pedidoId, $actor, $ip, $userAgent): Pedido {
            $pedido = Pedido::query()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if ($pedido->estado !== Pedido::ESTADO_PENDIENTE_PAGO) {
                throw ValidationException::withMessages([
                    'pedido' => 'Recepción solo puede cancelar pedidos que aún no fueron pagados. Solicita el reembolso al Administrador para un pedido pagado.',
                ]);
            }

            $pedido->update([
                'estado' => Pedido::ESTADO_CANCELADO,
                'reservado_hasta' => null,
                'cancelado_motivo' => 'cancelado_por_clinica',
            ]);
            $this->auditoriaService->registrar(
                'pedido_cancelado',
                'pedido',
                $pedido->id,
                ['estado' => Pedido::ESTADO_PENDIENTE_PAGO],
                ['estado' => Pedido::ESTADO_CANCELADO, 'motivo' => 'cancelado_por_clinica'],
                (int) $actor->getKey(),
                $ip,
                $userAgent,
            );

            return $pedido->fresh();
        }, attempts: 3);
    }

    /**
     * Solicita al Administrador el reembolso completo de un pedido pagado o listo.
     */
    public function reembolsar(int $pedidoId, User $actor, ?string $ip = null, ?string $userAgent = null): Pedido
    {
        abort_unless($actor->esAdministrador(), 403);

        $pago = DB::transaction(function () use ($pedidoId): ?PagoEnLinea {
            $pedido = Pedido::query()->whereKey($pedidoId)->lockForUpdate()->firstOrFail();

            if ($pedido->estado === Pedido::ESTADO_REEMBOLSADO) {
                return null;
            }

            if (! in_array($pedido->estado, [Pedido::ESTADO_PAGADO, Pedido::ESTADO_LISTO_PARA_RECOGER], true)) {
                throw ValidationException::withMessages([
                    'pedido' => 'Solo se pueden reembolsar pedidos pagados o listos para recoger.',
                ]);
            }

            $pago = $pedido->pagoEnLinea()->lockForUpdate()->firstOrFail();

            if ($pago->estado_mp !== 'approved' || $pago->mp_payment_id === null) {
                throw ValidationException::withMessages([
                    'pedido' => 'El pago de este pedido no está aprobado en Mercado Pago (puede estar reembolsado o en contracargo), por lo que no se puede reembolsar desde aquí. Revisa el pago en el panel de Mercado Pago.',
                ]);
            }

            return $pago;
        }, attempts: 3);

        if ($pago === null) {
            return $this->pedidoParaPersonal($pedidoId);
        }

        $respuesta = $this->pagoEnLineaService->reembolsar(
            $pago,
            null,
            $pago->idempotency_key.'-pedido-reembolso',
        );
        $estado = $respuesta['status'] ?? null;

        if ($estado === 'pending') {
            Log::info('Mercado Pago dejó pendiente el reembolso de un pedido.', [
                'pedido_id' => $pedidoId,
            ]);

            return $this->pedidoParaPersonal($pedidoId);
        }

        if (! in_array($estado, ['approved', 'refunded'], true)) {
            throw new UnexpectedValueException('Mercado Pago devolvió un estado de reembolso no reconocido.');
        }

        $this->pedidoPagoProcessor->reembolsadoPorAdministrador(
            $pago,
            $actor,
            $ip,
            $userAgent,
        );

        return $this->pedidoParaPersonal($pedidoId);
    }

    /**
     * Cancela reservas vencidas y registra una auditoría por pedido.
     */
    public function liberarReservasVencidas(): int
    {
        $liberados = 0;

        Pedido::query()
            ->where('estado', Pedido::ESTADO_PENDIENTE_PAGO)
            ->whereNotNull('reservado_hasta')
            ->where('reservado_hasta', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function (EloquentCollection $pedidos) use (&$liberados): void {
                foreach ($pedidos as $pedido) {
                    $liberados += (int) DB::transaction(function () use ($pedido): bool {
                        $pedidoBloqueado = Pedido::query()
                            ->whereKey($pedido->getKey())
                            ->lockForUpdate()
                            ->firstOrFail();

                        if (
                            $pedidoBloqueado->estado !== Pedido::ESTADO_PENDIENTE_PAGO
                            || $pedidoBloqueado->reservado_hasta === null
                            || $pedidoBloqueado->reservado_hasta->gt(now())
                        ) {
                            return false;
                        }

                        $pedidoBloqueado->update([
                            'estado' => Pedido::ESTADO_CANCELADO,
                            'reservado_hasta' => null,
                            'cancelado_motivo' => 'expirado',
                        ]);
                        $this->auditoriaService->registrar(
                            'pedido_reserva_vencida',
                            'pedido',
                            $pedidoBloqueado->id,
                            ['estado' => Pedido::ESTADO_PENDIENTE_PAGO],
                            ['estado' => Pedido::ESTADO_CANCELADO, 'motivo' => 'expirado'],
                            null,
                            null,
                            null,
                        );

                        return true;
                    }, attempts: 3);
                }
            });

        return $liberados;
    }

    /**
     * Rechaza un pedido nuevo si la cuenta ya tiene otro pendiente de pago
     * con la reserva vigente. Debe llamarse con la fila de la cuenta
     * bloqueada para serializar dos solicitudes simultáneas.
     *
     * @throws ValidationException
     */
    private function exigirSinPedidoPendiente(User $cuenta): void
    {
        $pendiente = Pedido::query()
            ->where('user_id', $cuenta->getKey())
            ->where('estado', Pedido::ESTADO_PENDIENTE_PAGO)
            ->where('reservado_hasta', '>', now())
            ->exists();

        if ($pendiente) {
            throw ValidationException::withMessages([
                'carrito' => 'Ya tienes un pedido pendiente de pago. Termina de pagarlo desde «Mis pedidos» o espera a que venza su reserva para iniciar otra compra.',
            ]);
        }
    }

    /**
     * Impide preparar o entregar un pedido cuyo pago dejó de estar aprobado
     * (reembolso o contracargo notificados por Mercado Pago). Debe llamarse
     * con el pedido bloqueado.
     *
     * @throws ValidationException
     */
    private function exigirPagoAprobado(Pedido $pedido): void
    {
        $pago = $pedido->pagoEnLinea()->lockForUpdate()->first();

        if ($pago !== null && $pago->estado_mp !== 'approved') {
            throw ValidationException::withMessages([
                'pedido' => 'El pago de este pedido ya no está aprobado en Mercado Pago (fue reembolsado o tiene un contracargo). No entregues la mercancía y consulta al Administrador.',
            ]);
        }
    }

    /**
     * Convierte y valida las cantidades del carrito en milésimas.
     *
     * @param  array<int|string, int|string>  $carrito
     * @return array<int, int>
     */
    private function normalizarCarrito(array $carrito): array
    {
        $cantidades = [];

        foreach ($carrito as $productoId => $cantidad) {
            $productoId = filter_var($productoId, FILTER_VALIDATE_INT);

            if ($productoId === false || $productoId < 1 || (! is_string($cantidad) && ! is_int($cantidad))) {
                throw ValidationException::withMessages([
                    'carrito' => 'El carrito contiene un producto o una cantidad no válidos.',
                ]);
            }

            $cantidades[$productoId] = $this->milesimas((string) $cantidad);
        }

        ksort($cantidades, SORT_NUMERIC);

        return $cantidades;
    }

    /**
     * @throws ValidationException
     */
    private function milesimas(string $cantidad): int
    {
        if (preg_match('/^\d{1,4}(?:\.\d{1,3})?$/', trim($cantidad)) !== 1) {
            throw ValidationException::withMessages([
                'cantidad' => 'La cantidad debe ser mayor que cero, con hasta tres decimales y no mayor que '.self::CANTIDAD_MAXIMA.'.',
            ]);
        }

        [$enteros, $decimales] = array_pad(explode('.', trim($cantidad)), 2, '');
        $milesimas = (int) $enteros * 1000 + (int) str_pad($decimales, 3, '0');

        if ($milesimas <= 0) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor que cero.']);
        }

        return $milesimas;
    }
}
