@extends('layouts.cliente')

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
        $puedePagar = $pedido->estado === 'pendiente_pago'
            && $pedido->reservado_hasta !== null
            && $pedido->reservado_hasta->isFuture()
            && $pedido->pagoEnLinea?->payload_resumen !== null;
    @endphp

    <div class="flex flex-col gap-6">
        @if (session('pago_retorno') && $pedido->pagoEnLinea?->estaAprobado())
            <x-recibo-pago :pago="$pedido->pagoEnLinea" :concepto="'Pedido '.$pedido->folio" />
        @endif

        <nav aria-label="Ruta de navegación" class="text-sm text-on-surface-variant">
            <a href="{{ route('cliente.pedidos.index') }}" class="font-semibold text-primary hover:underline">Mis pedidos</a>
            <span aria-hidden="true"> / </span>
            <span>{{ $pedido->folio }}</span>
        </nav>

        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-wider text-secondary">Pedido</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">{{ $pedido->folio }}</h1>
                <p class="text-sm text-on-surface-variant">Creado el {{ $pedido->created_at->format('d/m/Y H:i') }}</p>
            </div>
            <span class="w-fit rounded-full bg-secondary-container px-4 py-2 text-sm font-bold text-on-secondary-container">{{ $estadoPedido }}</span>
        </header>

        <section aria-labelledby="pedido-productos" class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm sm:p-6">
            <h2 id="pedido-productos" class="text-lg font-bold text-primary">Productos</h2>
            <div class="flex flex-col divide-y divide-outline-variant/40">
                @foreach ($pedido->detalles as $detalle)
                    <div class="flex flex-col gap-2 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex flex-col gap-1">
                            <p class="font-semibold text-on-surface">{{ $detalle->producto?->nombre ?? 'Producto retirado del catálogo' }}</p>
                            <p class="text-sm text-on-surface-variant">{{ number_format((float) $detalle->cantidad, 3) }} {{ $detalle->producto?->unidad_base }}</p>
                        </div>
                        <p class="font-bold text-on-surface">${{ number_format((float) $detalle->total, 2) }} MXN</p>
                    </div>
                @endforeach
            </div>
            <div class="flex items-center justify-between border-t border-outline-variant/40 pt-4">
                <span class="font-semibold text-on-surface-variant">Total</span>
                <span class="text-xl font-bold text-on-surface">${{ number_format((float) $pedido->total, 2) }} MXN</span>
            </div>
        </section>

        @if ($pedido->estado === 'listo_para_recoger')
            <p class="rounded-xl bg-secondary-container p-4 font-semibold leading-6 text-on-secondary-container">Tu pedido está listo. Puedes recogerlo en recepción de la clínica.</p>
        @endif

        @if ($pedido->estado === 'cancelado' && $pedido->cancelado_motivo === 'expirado')
            <p class="rounded-xl bg-error-container p-4 leading-6 text-on-error-container">La reserva venció antes de completar el pago. Regresa a la tienda para iniciar un nuevo pedido.</p>
            <a href="{{ route('cliente.tienda.index') }}" class="inline-flex min-h-11 w-fit items-center rounded-lg bg-primary px-4 py-2 font-semibold text-on-primary hover:bg-primary/90">Volver a la tienda</a>
        @endif

        @if ($puedePagar)
            <section class="flex flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm">
                <p class="text-sm leading-6 text-on-surface-variant">Completa tu pago antes del {{ $pedido->reservado_hasta->format('d/m/Y H:i') }} para conservar la reserva.</p>
                <form method="POST" action="{{ route('cliente.pedidos.pagar', $pedido) }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-12 items-center justify-center rounded-lg bg-primary px-5 py-3 font-bold text-on-primary hover:bg-primary/90">Continuar al pago</button>
                </form>
            </section>
        @endif

        <a href="{{ route('cliente.pedidos.index') }}" class="inline-flex min-h-11 w-fit items-center rounded-lg px-3 py-2 font-semibold text-primary hover:bg-surface-container-low">Volver a mis pedidos</a>
    </div>
@endsection
