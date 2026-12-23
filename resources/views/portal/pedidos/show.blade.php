@extends('layouts.portal')

@use('App\Services\FormatoNumero')

@section('title', 'Pedido '.$pedido->folio)
@section('page-heading', 'Detalle del pedido')

@section('content')
    @php
        $estadoPedido = match ($pedido->estado) {
            'pendiente_pago' => 'Pendiente de pago',
            'pagado' => 'Pagado',
            'listo_para_recoger' => 'Listo para recoger',
            'entregado' => 'Entregado',
            'cancelado' => 'Cancelado',
            'reembolsado' => 'Reembolsado',
            default => str($pedido->estado)->replace('_', ' ')->ucfirst(),
        };
        $usuarioActual = auth()->user();
    @endphp

    <div class="flex flex-col gap-6">
        <x-alerta-exito />
        <x-alerta-errores />
        <a href="{{ route('portal.pedidos.index') }}" class="inline-flex min-h-10 w-fit items-center gap-1 rounded-full px-3 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">
            <x-marca.icono nombre="arrow_back" class="text-lg" />
            Pedidos en línea
        </a>

        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-2">
                <h2 class="text-3xl font-bold tracking-tight text-primary">Pedido <span class="break-all">{{ $pedido->folio }}</span></h2>
                <p class="text-sm text-on-surface-variant">
                    Creado {{ $pedido->created_at->format('d/m/Y H:i') }}
                    · Cliente: {{ $pedido->usuario?->name ?? 'Cuenta no disponible' }}
                </p>
            </div>
            <span class="w-fit rounded-full bg-secondary-container px-4 py-2 text-sm font-bold text-on-secondary-container">{{ $estadoPedido }}</span>
        </header>

        <section aria-labelledby="pedido-productos" class="tarjeta-bento flex flex-col gap-4 p-4 sm:p-6">
            <h2 id="pedido-productos" class="text-lg font-bold text-primary">Productos del pedido</h2>
            <div class="flex flex-col divide-y divide-outline-variant/40">
                @foreach ($pedido->detalles as $detalle)
                    <div class="flex flex-col gap-2 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex flex-col gap-1">
                            <p class="font-semibold text-on-surface">{{ $detalle->producto?->nombre ?? 'Producto retirado del catálogo' }}</p>
                            <p class="text-sm text-on-surface-variant">{{ FormatoNumero::cantidad((float) $detalle->cantidad) }} {{ $detalle->producto?->unidad_base }}</p>
                        </div>
                        <div class="flex items-center justify-between gap-4 sm:justify-end">
                            <span class="text-sm text-on-surface-variant">{{ FormatoNumero::moneda((float) $detalle->precio_unitario) }} c/u</span>
                            <span class="font-bold text-on-surface">{{ FormatoNumero::moneda((float) $detalle->total) }} MXN</span>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="flex items-center justify-between border-t border-outline-variant/40 pt-4">
                <span class="font-semibold text-on-surface-variant">{{ match ($pedido->estado) {
                    'pagado', 'listo_para_recoger', 'entregado', 'reembolsado' => 'Total pagado',
                    'pendiente_pago' => 'Total por pagar',
                    default => 'Total',
                } }}</span>
                <span class="text-xl font-bold text-on-surface">{{ FormatoNumero::moneda((float) $pedido->total) }} MXN</span>
            </div>
        </section>

        @if ($pedido->estado === 'entregado')
            <p class="rounded-xl bg-surface-container-low p-4 leading-6 text-on-surface-variant">
                Entregado {{ $pedido->entregado_at?->format('d/m/Y H:i') }}
                @if ($pedido->entregadoPor)
                    por {{ $pedido->entregadoPor->name }}
                @endif
            </p>
        @endif

        @if ($admiteDevolucion || $pedido->solicitudesDevolucion->isNotEmpty())
            <section aria-labelledby="pedido-devoluciones" class="tarjeta-bento flex flex-col gap-4 p-4 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="pedido-devoluciones" class="text-lg font-bold text-primary">Devoluciones</h2>
                    @if ($admiteDevolucion)
                        <a href="{{ route('portal.pedidos.devoluciones.create', $pedido) }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-4 py-2 font-semibold text-primary hover:bg-surface-container-low">Registrar devolución</a>
                    @endif
                </div>
                @if ($pedido->solicitudesDevolucion->isNotEmpty())
                    <ul class="flex flex-col divide-y divide-outline-variant/40">
                        @foreach ($pedido->solicitudesDevolucion as $solicitud)
                            <li class="flex min-w-0 flex-col gap-2 py-4 text-sm leading-6 text-on-surface-variant first:pt-0 last:pb-0">
                                <div class="flex flex-wrap items-baseline justify-between gap-2">
                                    <p class="font-semibold text-on-surface">
                                        {{ match ($solicitud->estado) {
                                            'acreditada' => 'Reembolsada',
                                            'rechazada' => 'Cerrada sin reembolso',
                                            default => 'Reembolso por confirmar',
                                        } }}
                                        @if ($solicitud->devolucion)
                                            · <x-codigo :valor="$solicitud->devolucion->folio" />
                                        @endif
                                    </p>
                                    <p class="font-bold whitespace-nowrap text-on-surface">{{ FormatoNumero::moneda($solicitud->monto / 100) }} MXN</p>
                                </div>
                                <p>
                                    {{ $solicitud->created_at->format('d/m/Y H:i') }}{{ $solicitud->usuario ? ' · registró '.$solicitud->usuario->name : '' }}{{ $solicitud->autorizador && $solicitud->autorizado_por !== $solicitud->usuario_id ? ' · autorizó '.$solicitud->autorizador->name : '' }}
                                </p>
                                <p class="break-words">Motivo: {{ $solicitud->motivo }}</p>
                                @if ($solicitud->estaPendiente())
                                    <div class="flex flex-col gap-3 rounded-xl bg-surface-container-low p-4 text-on-surface">
                                        <p>Mercado Pago aún no confirma este reembolso. No entregues dinero en efectivo ni registres otra devolución: compruébalo aquí.</p>
                                        <form method="POST" action="{{ route('portal.pedidos.devoluciones.comprobar', [$pedido, $solicitud]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 py-2 font-semibold text-on-primary hover:bg-primary/90">Comprobar reembolso</button>
                                        </form>
                                        @if ($usuarioActual->esAdministrador())
                                            <details>
                                                <summary class="cursor-pointer font-semibold text-primary">Resolver a mano</summary>
                                                <p class="mt-2">Úsalo solo si sigue sin confirmarse. Busca antes el pago {{ $pedido->pagoEnLinea?->mp_payment_id }} en el panel de Mercado Pago y revisa si aparece este reembolso.</p>
                                                <div class="mt-3 flex flex-wrap gap-2">
                                                    @foreach ([1 => ['Sí se reembolsó', '¿Confirmas que el reembolso aparece en el panel de Mercado Pago? Se registrará la devolución.'], 0 => ['No se reembolsó', '¿Confirmas que el reembolso no aparece en el panel de Mercado Pago? La devolución se cerrará sin reembolso.']] as $valor => [$texto, $pregunta])
                                                        <form method="POST" action="{{ route('portal.pedidos.devoluciones.resolver', [$pedido, $solicitud]) }}" data-confirmacion="{{ $pregunta }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <input type="hidden" name="reembolsada" value="{{ $valor }}">
                                                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-4 py-2 font-semibold text-primary hover:bg-surface-container-low">{{ $texto }}</button>
                                                        </form>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        @if (in_array($pedido->estado, ['pendiente_pago', 'pagado', 'listo_para_recoger'], true))
            <section aria-label="Acciones del pedido" class="tarjeta-bento flex flex-col gap-3 p-4 sm:flex-row sm:flex-wrap sm:items-center sm:p-5">
                @if ($pedido->estado === 'pagado')
                    <form method="POST" action="{{ route('portal.pedidos.listo', $pedido) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 py-2 font-semibold text-on-primary hover:bg-primary/90">Marcar listo para recoger</button>
                    </form>
                @endif

                @if ($pedido->estado === 'listo_para_recoger')
                    <form method="POST" action="{{ route('portal.pedidos.entregar', $pedido) }}" data-confirmacion="¿Confirmas que el cliente recibió el pedido?">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 py-2 font-semibold text-on-primary hover:bg-primary/90">Registrar entrega</button>
                    </form>
                @endif

                @if ($pedido->estado === 'pendiente_pago')
                    <form method="POST" action="{{ route('portal.pedidos.cancelar', $pedido) }}" data-confirmacion="¿Cancelar el pedido y liberar las existencias reservadas?">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full border border-error/40 px-4 py-2 font-semibold text-error hover:bg-error-container">Cancelar pedido</button>
                    </form>
                @endif

                @if ($usuarioActual->esAdministrador() && in_array($pedido->estado, ['pagado', 'listo_para_recoger'], true))
                    <form method="POST" action="{{ route('portal.pedidos.reembolsar', $pedido) }}" data-confirmacion="¿Solicitar a Mercado Pago el reembolso completo y reingresar los productos al inventario?">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full border border-error/40 px-4 py-2 font-semibold text-error hover:bg-error-container">Reembolsar pedido</button>
                    </form>
                @endif
            </section>
        @endif

        @if ($pedido->estado === 'cancelado')
            <p class="rounded-xl bg-surface-container-low p-4 text-sm leading-6 text-on-surface-variant">
                Motivo: {{ match ($pedido->cancelado_motivo) {
                    'expirado' => 'La reserva venció antes de completar el pago.',
                    'pago_rechazado' => 'El pago fue rechazado.',
                    'sin_existencias' => 'No había existencias suficientes al confirmarse el pago.',
                    'cancelado_por_clinica' => 'Cancelado desde recepción.',
                    default => 'Cancelado.',
                } }}
            </p>
        @endif
    </div>
@endsection
