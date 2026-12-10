@extends('layouts.portal')

@section('title', 'Pedido '.$pedido->folio)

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
        <a href="{{ route('portal.pedidos.index') }}" class="inline-flex min-h-10 w-fit items-center gap-1 rounded-lg px-3 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_back</span>
            Pedidos en línea
        </a>

        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-wider text-secondary">Pedido</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">{{ $pedido->folio }}</h1>
                <p class="text-sm text-on-surface-variant">
                    Creado {{ $pedido->created_at->format('d/m/Y H:i') }}
                    · Cliente: {{ $pedido->usuario?->name ?? 'Cuenta no disponible' }}
                </p>
            </div>
            <span class="w-fit rounded-full bg-secondary-container px-4 py-2 text-sm font-bold text-on-secondary-container">{{ $estadoPedido }}</span>
        </header>

        <section aria-labelledby="pedido-productos" class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm sm:p-6">
            <h2 id="pedido-productos" class="text-lg font-bold text-primary">Productos del pedido</h2>
            <div class="flex flex-col divide-y divide-outline-variant/40">
                @foreach ($pedido->detalles as $detalle)
                    <div class="flex flex-col gap-2 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex flex-col gap-1">
                            <p class="font-semibold text-on-surface">{{ $detalle->producto?->nombre ?? 'Producto retirado del catálogo' }}</p>
                            <p class="text-sm text-on-surface-variant">{{ number_format((float) $detalle->cantidad, 3) }} {{ $detalle->producto?->unidad_base }}</p>
                        </div>
                        <div class="flex items-center justify-between gap-4 sm:justify-end">
                            <span class="text-sm text-on-surface-variant">${{ number_format((float) $detalle->precio_unitario, 2) }} c/u</span>
                            <span class="font-bold text-on-surface">${{ number_format((float) $detalle->total, 2) }} MXN</span>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="flex items-center justify-between border-t border-outline-variant/40 pt-4">
                <span class="font-semibold text-on-surface-variant">Total pagado</span>
                <span class="text-xl font-bold text-on-surface">${{ number_format((float) $pedido->total, 2) }} MXN</span>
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

        @if (in_array($pedido->estado, ['pendiente_pago', 'pagado', 'listo_para_recoger'], true))
            <section aria-label="Acciones del pedido" class="flex flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm sm:flex-row sm:flex-wrap sm:items-center sm:p-5">
                @if ($pedido->estado === 'pagado')
                    <form method="POST" action="{{ route('portal.pedidos.listo', $pedido) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 py-2 font-semibold text-on-primary hover:bg-primary/90">Marcar listo para recoger</button>
                    </form>
                @endif

                @if ($pedido->estado === 'listo_para_recoger')
                    <form method="POST" action="{{ route('portal.pedidos.entregar', $pedido) }}" data-confirmacion="¿Confirmas que el cliente recibió el pedido?">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 py-2 font-semibold text-on-primary hover:bg-primary/90">Registrar entrega</button>
                    </form>
                @endif

                @if ($pedido->estado === 'pendiente_pago')
                    <form method="POST" action="{{ route('portal.pedidos.cancelar', $pedido) }}" data-confirmacion="¿Cancelar el pedido y liberar las existencias reservadas?">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-error/40 px-4 py-2 font-semibold text-error hover:bg-error-container">Cancelar pedido</button>
                    </form>
                @endif

                @if ($usuarioActual->esAdministrador() && in_array($pedido->estado, ['pagado', 'listo_para_recoger'], true))
                    <form method="POST" action="{{ route('portal.pedidos.reembolsar', $pedido) }}" data-confirmacion="¿Solicitar a Mercado Pago el reembolso completo y reingresar los productos al inventario?">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-error/40 px-4 py-2 font-semibold text-error hover:bg-error-container">Reembolsar pedido</button>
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
