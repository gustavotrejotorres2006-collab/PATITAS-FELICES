{{--
    Catálogo de la tienda del cliente: buscador, categorías, filtros, orden y resultados.

    Variables: $productos (paginador) y $existencias (milésimas por id). Las demás son
    opcionales y cada bloque aparece solo cuando llegan:
    - $categorias: categorías raíz (nombre, slug) con `subcategorias`.
    - $especies, $marcas, $etapas, $tamanos: [valor => etiqueta].
    - $vistaPrevia: catálogo de solo lectura para el personal (layout del portal, sin carrito).
    - $carrito: carrito de la sesión (producto => cantidad), para avisar del máximo por pedido.
    - $chips, $urlLimpiar, $ordenes, $orden: contexto de FiltrarListadoRequest.

    Parámetros de la consulta: buscar, categoria (slug), especie, marca, etapa,
    tamano, precio_min, precio_max, disponible y orden.
--}}
@extends(($vistaPrevia ?? false) ? 'layouts.portal' : 'layouts.cliente')

@section('title', 'Tienda en línea')
@section('page-heading', ($vistaPrevia ?? false) ? 'Vista previa de la tienda' : 'Tienda en línea')

@php
    $vistaPrevia = $vistaPrevia ?? false;
    $carrito = $carrito ?? [];
    $rutaTienda = $vistaPrevia ? 'portal.tienda.index' : 'cliente.tienda.index';
    $categorias = collect($categorias ?? []);
    // Sin árbol de categorías, las píldoras salen del conteo plano y filtran por `categoria_id`.
    $paramCategoria = $categorias->isEmpty() && ! empty($conteoCategorias) ? 'categoria_id' : 'categoria';
    if ($paramCategoria === 'categoria_id') {
        $categorias = collect($conteoCategorias)->map(fn (array $fila): object => (object) [
            'nombre' => $fila['nombre'].' ('.$fila['total'].')',
            'slug' => (string) $fila['id'],
            'subcategorias' => collect(),
        ]);
    }
    // Las categorías sin productos para los filtros actuales no se ofrecen (salvo la elegida).
    $elegida = (string) request()->query('categoria', '');
    $conProductos = fn ($categoria): bool => ! method_exists($categoria, 'getAttributes')
        || ($categoria->getAttributes()['total'] ?? 1) > 0
        || $categoria->slug === $elegida;
    $categorias = $categorias
        ->filter(fn ($raiz): bool => $conProductos($raiz) || collect($raiz->subcategorias)->contains($conProductos))
        ->values();
    $especies = $especies ?? [];
    $marcas = $marcas ?? [];
    $etapas = $etapas ?? [];
    $tamanos = $tamanos ?? [];
    $ordenes = $ordenes ?? [];
    $orden = $orden ?? null;
    $chips = $chips ?? [];
    $urlLimpiar = $urlLimpiar ?? route($rutaTienda);
    $termino = (string) request()->query('buscar', '');
    $categoriaActual = (string) request()->query($paramCategoria, '');
    $categoriaRaiz = $categorias->first(fn ($raiz): bool => $raiz->slug === $categoriaActual
        || $raiz->subcategorias->contains('slug', $categoriaActual));
    $hayPanel = $especies || $marcas || $etapas || $tamanos || $ordenes;
    $hayFiltros = count($chips) > 0 || $termino !== '' || $categoriaActual !== '';
    $numeroFiltros = collect($chips)->reject(fn (array $chip): bool => in_array($chip['campo'] ?? '', ['buscar', 'categoria', 'categoria_id'], true))->count();
    $enlaceCategoria = fn (?string $slug): string => request()->fullUrlWithQuery([$paramCategoria => $slug, 'page' => null]);
    // Las categorías con más productos van primero; el resto queda en «Más».
    $totalDe = fn ($categoria): int => method_exists($categoria, 'getAttributes') ? (int) ($categoria->getAttributes()['total'] ?? 0) : 0;
    $enlacesCategorias = [
        ['texto' => 'Todo', 'url' => $enlaceCategoria(null), 'elegida' => $categoriaActual === '', 'conteo' => null],
        ...$categorias->sortByDesc($totalDe)->values()->map(fn ($raiz): array => [
            'texto' => $raiz->nombre,
            'url' => $enlaceCategoria($raiz->slug),
            'elegida' => $categoriaRaiz?->slug === $raiz->slug,
            'conteo' => null,
        ])->all(),
    ];
@endphp

@section('content')
    {{--
        Los filtros y el orden quedan fuera del <form> (las tarjetas traen el suyo) y se
        le asocian con el atributo `form`.
    --}}
    <div x-data="panelFiltros" class="flex min-w-0 flex-col gap-4">
        @if ($vistaPrevia)
            <div role="status" class="flex items-start gap-3 rounded-2xl border border-outline-variant bg-surface-container-low px-4 py-4 text-sm leading-6 text-on-surface">
                <span class="material-symbols-outlined shrink-0 text-xl" aria-hidden="true">info</span>
                <p>Vista previa: así ven los clientes la tienda. Desde aquí no se puede comprar.</p>
            </div>
        @else
            @include('cliente.partials.aviso-limite-carrito', ['lineasCarrito' => count($carrito)])
        @endif

        {{-- Buscador protagonista, con acceso al carrito y a los pedidos. --}}
        <div class="tarjeta-bento flex min-w-0 flex-col gap-3 p-3 sm:flex-row sm:items-center sm:p-4">
            <form id="tienda-filtros" method="GET" action="{{ route($rutaTienda) }}" role="search" class="flex min-w-0 flex-1 gap-2">
                @if ($categoriaActual !== '')
                    <input type="hidden" name="{{ $paramCategoria }}" value="{{ $categoriaActual }}">
                @endif
                <label for="tienda-buscar" class="sr-only">Buscar productos en la tienda</label>
                <input id="tienda-buscar" name="buscar" type="search" value="{{ $termino }}" maxlength="100" placeholder="Busca alimento, juguetes, medicamentos…" class="campo min-h-12 w-0 min-w-0 flex-1 rounded-full px-5 py-3">
                <button type="submit" class="inline-flex min-h-12 shrink-0 items-center justify-center gap-2 rounded-full bg-primary-container px-4 font-semibold text-on-primary hover:bg-primary sm:px-6">
                    <span class="material-symbols-outlined" aria-hidden="true">search</span>
                    <span class="sr-only sm:not-sr-only">Buscar</span>
                </button>
            </form>
            @unless ($vistaPrevia)
            <div class="flex shrink-0 flex-wrap gap-2">
                <a href="{{ route('cliente.carrito.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-outline-variant px-4 text-sm font-semibold text-primary hover:bg-surface-container-low">
                    <span class="material-symbols-outlined text-xl" aria-hidden="true">shopping_cart</span>
                    Carrito
                </a>
                <a href="{{ route('cliente.pedidos.index') }}" class="inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold text-primary hover:bg-surface-container-low">Mis pedidos</a>
            </div>
            @endunless
        </div>

        @if ($categorias->isNotEmpty())
            <div class="flex min-w-0 flex-col gap-1">
                <x-pildoras-plegables :enlaces="$enlacesCategorias" etiqueta="Categorías" />
                @if ($categoriaRaiz && $categoriaRaiz->subcategorias->isNotEmpty())
                    <ul class="-mx-1 flex gap-1 overflow-x-auto px-1 py-1 [scrollbar-width:none] lg:[scrollbar-width:thin]" aria-label="Subcategorías de {{ $categoriaRaiz->nombre }}">
                        @foreach ($categoriaRaiz->subcategorias->filter($conProductos) as $sub)
                            <li class="shrink-0">
                                <a href="{{ $enlaceCategoria($sub->slug) }}" @if ($categoriaActual === $sub->slug) aria-current="true" @endif class="inline-flex min-h-9 items-center rounded-full px-3 text-sm whitespace-nowrap {{ $categoriaActual === $sub->slug ? 'bg-secondary-container font-bold text-on-secondary-container' : 'text-on-surface-variant hover:bg-surface-container-low' }}">{{ $sub->nombre }}</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        <div class="grid min-w-0 gap-4 {{ $hayPanel ? 'lg:grid-cols-[15rem_minmax(0,1fr)] lg:items-start' : '' }}">
            @if ($hayPanel)
                <dialog x-ref="panel" x-on:close="alCerrar" x-on:click="clicFuera" class="panel-filtros lg:sticky! lg:top-20 lg:max-h-[calc(100dvh-6rem)]! lg:overflow-y-auto!" aria-label="Filtros">
                    <div class="sticky top-0 z-10 flex items-center justify-between gap-3 bg-surface-container-lowest py-3 lg:hidden">
                        <p class="font-bold text-primary">Filtros</p>
                        <button type="button" x-on:click="cerrar" class="grid size-11 place-items-center rounded-full text-on-surface-variant hover:bg-surface-container-low">
                            <span class="material-symbols-outlined" aria-hidden="true">close</span>
                            <span class="sr-only">Cerrar filtros</span>
                        </button>
                    </div>
                    @include('cliente.tienda.partials.filtros')
                </dialog>
            @endif

            <div class="flex min-w-0 flex-col gap-4">
                <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-on-surface-variant" role="status">
                        {{ trans_choice('{0} Sin resultados|{1} 1 producto|[2,*] :count productos', $productos->total(), ['count' => $productos->total()]) }}
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($hayPanel)
                            <button type="button" x-on:click="abrir" aria-haspopup="dialog" class="inline-flex min-h-11 items-center gap-1 rounded-full border border-outline-variant px-4 text-sm font-semibold text-primary lg:hidden">
                                Filtros
                                @if ($numeroFiltros > 0)
                                    <span class="grid min-w-5 place-items-center rounded-full bg-primary-container px-1 text-xs leading-5 text-on-primary">{{ $numeroFiltros }}</span>
                                @endif
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">expand_more</span>
                            </button>
                        @endif
                        @if ($ordenes)
                            <label for="tienda-orden" class="sr-only">Ordenar por</label>
                            <select id="tienda-orden" form="tienda-filtros" name="orden" x-on:change="enviar" class="campo min-h-11 max-w-full rounded-full py-2 pr-9 pl-4 text-sm">
                                @foreach ($ordenes as $valor => $texto)
                                    <option value="{{ $valor }}" @selected($orden === $valor)>{{ $texto }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                </div>

                <x-chips-activos :chips="$chips" :url-limpiar="$urlLimpiar" />

                @if ($productos->isEmpty())
                    <section class="tarjeta-bento">
                        @if ($hayFiltros)
                            <x-sin-resultados titulo="No encontramos productos" mensaje="Revisa la ortografía, usa menos palabras o quita algún filtro." :url-limpiar="$urlLimpiar" />
                        @else
                            <x-sin-resultados titulo="Aún no hay productos publicados." mensaje="Vuelve pronto para consultar el catálogo." icono="inventory_2" />
                        @endif
                    </section>
                @else
                    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 {{ $hayPanel ? 'xl:grid-cols-3' : 'lg:grid-cols-3 xl:grid-cols-4' }}">
                        @foreach ($productos as $producto)
                            <li class="min-w-0">
                                @include('cliente.tienda.partials.tarjeta', ['producto' => $producto, 'existencia' => $existencias[$producto->id] ?? 0])
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-6">{{ $productos->links() }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection
