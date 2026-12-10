@extends('layouts.cliente')

@section('title', 'Mis pedidos')

@section('content')
    <div class="flex flex-col gap-6">
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-wider text-secondary">Tienda en línea</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Mis pedidos</h1>
                <p class="leading-7 text-on-surface-variant">Consulta el estado de tus compras y cuándo puedes recogerlas.</p>
            </div>
            <a href="{{ route('cliente.tienda.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary/90">Ir a la tienda</a>
        </header>

        @if ($pedidos->isEmpty())
            <section class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-6 text-center shadow-sm">
                <p class="font-semibold text-on-surface">Todavía no tienes pedidos.</p>
                <p class="mt-2 text-sm text-on-surface-variant">Cuando realices una compra, podrás consultar aquí su estado.</p>
            </section>
        @else
            <div class="flex flex-col gap-3">
                @foreach ($pedidos as $pedido)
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
                    @endphp
                    <a href="{{ route('cliente.pedidos.show', $pedido) }}" class="flex flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm transition-colors hover:border-secondary/60 hover:bg-surface-container-low sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex flex-col gap-1">
                            <span class="font-bold text-primary">{{ $pedido->folio }}</span>
                            <span class="text-sm text-on-surface-variant">{{ $pedido->created_at->format('d/m/Y H:i') }} · {{ $pedido->detalles_count }} {{ $pedido->detalles_count === 1 ? 'producto' : 'productos' }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-4 sm:justify-end">
                            <span class="rounded-full bg-secondary-container px-3 py-1 text-sm font-semibold text-on-secondary-container">{{ $estadoPedido }}</span>
                            <span class="font-bold text-on-surface">${{ number_format((float) $pedido->total, 2) }} MXN</span>
                        </div>
                    </a>
                @endforeach
            </div>
            <div>{{ $pedidos->links() }}</div>
        @endif
    </div>
@endsection
