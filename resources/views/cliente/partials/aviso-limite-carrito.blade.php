{{--
    Avisa antes de llegar al máximo de productos distintos por pedido.

    Recibe `$lineasCarrito`: productos distintos que ya tiene el carrito.
--}}
@php
    $maximoLineas = \App\Services\PedidoService::MAX_LINEAS;
    $lineasLibres = $maximoLineas - $lineasCarrito;
@endphp

@if ($lineasLibres <= 5)
    <div role="status" class="flex items-start gap-3 rounded-2xl border border-outline-variant bg-surface-container-low px-4 py-4 text-sm leading-6 text-on-surface">
        <span class="material-symbols-outlined shrink-0 text-xl" aria-hidden="true">info</span>
        <p>
            @if ($lineasLibres < 1)
                Tu carrito llegó al máximo de {{ $maximoLineas }} productos distintos por pedido. Puedes cambiar cantidades; para agregar otro producto, quita uno o termina esta compra y haz otro pedido.
            @else
                Tu carrito tiene {{ $lineasCarrito }} de {{ $maximoLineas }} productos distintos por pedido: {{ $lineasLibres === 1 ? 'puedes agregar 1 más' : "puedes agregar {$lineasLibres} más" }}.
            @endif
        </p>
    </div>
@endif
