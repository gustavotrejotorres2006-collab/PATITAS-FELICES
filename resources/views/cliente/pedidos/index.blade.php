@extends('layouts.cliente')

@use('App\Services\FormatoNumero')

@section('title', 'Mis pedidos')
@section('page-heading', 'Mis pedidos')

@section('content')
    <div class="flex flex-col gap-6">
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-2">
                <p class="leading-7 text-on-surface-variant">Consulta el estado de tus compras y cuándo puedes recogerlas.</p>
            </div>
            <a href="{{ route('cliente.tienda.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary/90">Ir a la tienda</a>
        </header>

        @if (count($conteoEstados) > 1)
            <x-pildoras-filtro campo="estado" etiqueta="Estado del pedido" todas="Todos" :conteos="$conteoEstados" :opciones="[
                'pendiente_pago' => 'Pendiente de pago',
                'pagado' => 'Pagado',
                'listo_para_recoger' => 'Listo para recoger',
                'entregado' => 'Entregado',
                'cancelado' => 'Cancelado',
                'reembolsado' => 'Reembolsado',
            ]" />
        @endif

        @if ($pedidos->isEmpty())
            <section class="tarjeta-bento p-6 text-center">
                <x-marca.cara class="mx-auto mb-3 size-24" />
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
                            <x-codigo :valor="$pedido->folio" class="font-bold text-primary" />
                            <span class="text-sm text-on-surface-variant">{{ $pedido->created_at->format('d/m/Y H:i') }} · {{ $pedido->detalles_count }} {{ $pedido->detalles_count === 1 ? 'producto' : 'productos' }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-4 sm:justify-end">
                            <span class="rounded-full bg-secondary-container px-3 py-1 text-sm font-semibold text-on-secondary-container">{{ $estadoPedido }}</span>
                            <span class="font-bold text-on-surface">{{ FormatoNumero::moneda((float) $pedido->total) }} MXN</span>
                        </div>
                    </a>
                @endforeach
            </div>
            <div>{{ $pedidos->links() }}</div>
        @endif
    </div>
@endsection
