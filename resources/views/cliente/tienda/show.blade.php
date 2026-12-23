@extends(($vistaPrevia ?? false) ? 'layouts.portal' : 'layouts.cliente')

@use('App\Services\Dinero')
@use('Illuminate\Support\Facades\Storage')

@section('title', $producto->nombre)
@if ($vistaPrevia ?? false)
    @section('page-heading', 'Vista previa de la tienda')
@endif

@php
    $vistaPrevia = $vistaPrevia ?? false;
    $carrito = $carrito ?? [];
    $rutaTienda = $vistaPrevia ? 'portal.tienda.index' : 'cliente.tienda.index';
    $etiquetaNombre = $vistaPrevia ? 'h2' : 'h1';
    $categoria = $producto->categoria;
    $padre = $categoria?->relationLoaded('padre') ? $categoria->getRelation('padre') : null;
    $marca = $producto->relationLoaded('marca') ? $producto->getRelation('marca')?->nombre : null;
    $atributos = $producto->getAttributes();
    $etiquetar = fn (string $constante, ?string $valor): ?string => $valor === null || ! defined(\App\Models\Producto::class.'::'.$constante)
        ? $valor
        : (constant(\App\Models\Producto::class.'::'.$constante)[$valor] ?? $valor);
    $caracteristicas = array_filter([
        'Marca' => $marca,
        'Contenido' => $atributos['contenido'] ?? null,
        'Para' => $producto->relationLoaded('especies') ? $producto->getRelation('especies')->pluck('nombre')->join(', ') : null,
        'Etapa de vida' => $etiquetar('ETIQUETAS_ETAPAS_VIDA', $atributos['etapa_vida'] ?? null),
        'Tamaño de mascota' => $etiquetar('ETIQUETAS_TAMANOS_MASCOTA', $atributos['tamano_mascota'] ?? null),
        'Categoría' => $categoria?->nombre,
    ]);
@endphp

@section('content')
    <div class="flex min-w-0 flex-col gap-4">
        @if ($vistaPrevia)
            <div role="status" class="flex items-start gap-3 rounded-2xl border border-outline-variant bg-surface-container-low px-4 py-4 text-sm leading-6 text-on-surface">
                <x-marca.icono nombre="info" class="shrink-0 text-xl" />
                <p>Vista previa: así ven los clientes la tienda. Desde aquí no se puede comprar.</p>
            </div>
        @else
            @include('cliente.partials.aviso-limite-carrito', ['lineasCarrito' => count($carrito)])
        @endif

        <nav aria-label="Ruta de navegación" class="text-sm text-on-surface-variant">
            <ol class="flex min-w-0 flex-wrap items-center gap-x-2">
                <li><a href="{{ route($rutaTienda) }}" class="inline-flex min-h-9 items-center font-semibold text-primary hover:underline">Tienda</a></li>
                @foreach (array_filter([$padre, $categoria]) as $nivel)
                    @if (isset($nivel->getAttributes()['slug']))
                        <li aria-hidden="true">/</li>
                        <li><a href="{{ route($rutaTienda, ['categoria' => $nivel->slug]) }}" class="inline-flex min-h-9 items-center font-semibold text-primary hover:underline">{{ $nivel->nombre }}</a></li>
                    @endif
                @endforeach
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="min-w-0 break-words">{{ $producto->nombre }}</li>
            </ol>
        </nav>

        <article class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:items-start">
            <div class="tarjeta-bento overflow-hidden">
                @if ($producto->foto_path)
                    <img src="{{ Storage::disk('public')->url($producto->foto_path) }}" alt="Fotografía de {{ $producto->nombre }}" class="max-h-[32rem] min-h-64 w-full bg-surface-container-low object-contain">
                @else
                    <div class="grid min-h-64 place-items-center bg-surface-container-low text-primary lg:min-h-96" aria-hidden="true">
                        <x-marca.cara :quien="$producto->id % 2 ? 'frijol' : 'canela'" class="size-48" />
                    </div>
                @endif
            </div>

            <div class="tarjeta-bento flex min-w-0 flex-col gap-4 p-5 sm:p-6">
                @if ($marca)
                    <p class="text-sm font-semibold text-on-surface-variant">{{ $marca }}</p>
                @endif
                <{{ $etiquetaNombre }} class="text-balance break-words text-2xl font-bold tracking-tight text-primary">{{ $producto->nombre }}</{{ $etiquetaNombre }}>
                <p class="text-3xl font-bold text-on-surface">{{ Dinero::formatear(Dinero::aCentavos((string) $producto->precio_venta)) }} <span class="text-base font-semibold text-on-surface-variant">MXN</span></p>
                <p class="text-sm {{ $existencia > 0 ? 'text-on-surface-variant' : 'font-semibold text-error' }}">
                    {{ $existencia > 0 ? 'Disponible para recoger en recepción.' : 'Por el momento no hay existencias disponibles.' }}
                </p>

                @include('cliente.partials.politica-devoluciones')

                @if (! $vistaPrevia && $existencia > 0)
                    <form method="POST" action="{{ route('cliente.carrito.store') }}" class="flex flex-col gap-3">
                        @csrf
                        <input type="hidden" name="producto_id" value="{{ $producto->id }}">
                        <div class="flex items-center gap-3">
                            <label for="cantidad" class="text-sm font-semibold text-on-surface">Cantidad</label>
                            <input id="cantidad" name="cantidad" type="number" min="0.001" max="{{ min(9999.999, $existencia / 1000) }}" step="0.001" value="{{ min(1, $existencia / 1000) }}" required class="campo min-h-11 w-28 px-3 py-2">
                        </div>
                        <button type="submit" @disabled(count($carrito) >= \App\Services\PedidoService::MAX_LINEAS && ! isset($carrito[$producto->id])) class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary disabled:cursor-not-allowed disabled:opacity-50">
                            <x-marca.icono nombre="add_shopping_cart" class="text-xl" />
                            Agregar al carrito
                        </button>
                    </form>
                @endif

                @unless ($vistaPrevia)
                <div class="flex flex-wrap gap-2 border-t border-outline-variant/40 pt-4">
                    <a href="{{ route('cliente.carrito.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-outline-variant px-4 text-sm font-semibold text-primary hover:bg-surface-container-low">Ver carrito</a>
                    <a href="{{ route('cliente.pedidos.index') }}" class="inline-flex min-h-11 items-center px-4 text-sm font-semibold text-primary hover:underline">Mis pedidos</a>
                </div>
                @endunless
            </div>
        </article>

        @if (filled($producto->descripcion_tienda) || $caracteristicas)
            <section class="tarjeta-bento grid min-w-0 gap-6 p-5 sm:p-6 lg:grid-cols-2">
                @if (filled($producto->descripcion_tienda))
                    <div class="min-w-0">
                        <h2 class="text-lg font-bold text-primary">Descripción</h2>
                        <p class="mt-2 whitespace-pre-line break-words leading-7 text-on-surface-variant">{{ $producto->descripcion_tienda }}</p>
                    </div>
                @endif
                @if ($caracteristicas)
                    <div class="min-w-0">
                        <h2 class="text-lg font-bold text-primary">Características</h2>
                        <dl class="mt-2 divide-y divide-outline-variant/40 text-sm">
                            @foreach ($caracteristicas as $nombre => $dato)
                                <div class="flex justify-between gap-4 py-2">
                                    <dt class="text-on-surface-variant">{{ $nombre }}</dt>
                                    <dd class="min-w-0 text-right font-semibold break-words text-on-surface">{{ $dato }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endif
            </section>
        @endif
    </div>
@endsection
