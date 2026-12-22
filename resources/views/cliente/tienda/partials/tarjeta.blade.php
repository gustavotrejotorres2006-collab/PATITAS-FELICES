{{--
    Tarjeta de producto: fila en móvil (foto a la izquierda) y columna desde `sm`.

    Variables: $producto, $existencia (milésimas disponibles), $vistaPrevia (sin
    compra) y $carrito (producto => cantidad).
--}}
@use('App\Services\Dinero')
@use('Illuminate\Support\Facades\Storage')

@php
    $contenido = $producto->getAttributes()['contenido'] ?? null;
    $marca = $producto->relationLoaded('marca') ? $producto->getRelation('marca')?->nombre : null;
    $detalle = implode(' · ', array_filter([$marca, $contenido]));
    $pocas = $existencia > 0 && $existencia <= 3000;
@endphp

<article class="tarjeta-bento flex h-full min-w-0 flex-col overflow-hidden">
    <a href="{{ route($vistaPrevia ? 'portal.tienda.show' : 'cliente.tienda.show', $producto) }}" class="group flex min-w-0 flex-1 gap-3 p-3 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary sm:flex-col sm:gap-0 sm:p-0">
        @if ($producto->foto_path)
            <img src="{{ Storage::disk('public')->url($producto->foto_path) }}" alt="" loading="lazy" class="size-28 shrink-0 rounded-xl bg-surface-container-low object-contain sm:aspect-square sm:size-auto sm:w-full sm:rounded-none">
        @else
            <span class="grid size-28 shrink-0 place-items-center rounded-xl bg-surface-container-low text-primary sm:aspect-square sm:size-auto sm:w-full sm:rounded-none" aria-hidden="true">
                <span class="material-symbols-outlined text-5xl">inventory_2</span>
            </span>
        @endif
        <span class="flex min-w-0 flex-1 flex-col gap-1 sm:p-4">
            <span class="text-xl font-bold text-on-surface">{{ Dinero::formatear(Dinero::aCentavos((string) $producto->precio_venta)) }} MXN</span>
            <h2 class="line-clamp-2 break-words text-sm leading-5 font-semibold text-primary group-hover:underline">{{ $producto->nombre }}</h2>
            @if (filled($producto->descripcion_tienda))
                <span class="line-clamp-2 text-xs leading-5 break-words text-on-surface-variant">{{ $producto->descripcion_tienda }}</span>
            @endif
            @if ($detalle !== '')
                <span class="truncate text-xs text-on-surface-variant">{{ $detalle }}</span>
            @elseif ($producto->categoria)
                <span class="truncate text-xs text-on-surface-variant">{{ $producto->categoria->nombre }}</span>
            @endif
            <span class="mt-auto pt-1 text-xs font-semibold {{ $existencia > 0 ? ($pocas ? 'text-secondary' : 'text-on-surface-variant') : 'text-error' }}">
                {{ $existencia > 0 ? ($pocas ? 'Quedan pocas piezas' : 'Disponible para recoger') : 'Agotado' }}
            </span>
        </span>
    </a>
    @if (! $vistaPrevia && $existencia > 0)
        <form method="POST" action="{{ route('cliente.carrito.store') }}" class="px-3 pb-3 sm:px-4 sm:pb-4">
            @csrf
            <input type="hidden" name="producto_id" value="{{ $producto->id }}">
            <input type="hidden" name="cantidad" value="1">
            <button type="submit" @disabled(count($carrito) >= \App\Services\PedidoService::MAX_LINEAS && ! isset($carrito[$producto->id])) class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low disabled:cursor-not-allowed disabled:opacity-50">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">add_shopping_cart</span>
                Agregar
            </button>
        </form>
    @endif
</article>
