{{--
    Buscador único de las listas del portal: texto, filtros, chips activos y «Limpiar».

    En escritorio los filtros van en línea; en móvil, detrás del botón «Filtros», en un
    panel inferior (`panelFiltros`, resources/js/buscadores.js).

    Props:
    - accion: URL de la lista (GET).
    - id: prefijo de ids; debe ser único en la página.
    - etiqueta / placeholder del campo de texto.
    - valor: término actual (por omisión, `?buscar=`); con `sinTexto` no hay campo.
    - chips / urlLimpiar: contexto de FiltrarListadoRequest. Sin chips, «Limpiar»
      aparece cuando `hayFiltros`.
    - total: número de resultados (opcional).
    - ordenes / orden: órdenes disponibles y el aplicado.

    Slots:
    - filtros: campos (<x-campo-filtro>) del panel.
    - categorias: píldoras (<x-pildoras-filtro>) sobre el panel.
--}}
@props([
    'accion',
    'id' => 'buscador',
    'etiqueta' => 'Buscar',
    'placeholder' => 'Buscar',
    'valor' => null,
    'sinTexto' => false,
    'chips' => [],
    'urlLimpiar' => null,
    'hayFiltros' => null,
    'total' => null,
    'ordenes' => [],
    'orden' => null,
])
@php
    $termino = $valor ?? (string) request()->query('buscar', '');
    $limpiar = $urlLimpiar ?? $accion;
    $conFiltros = (isset($filtros) && $filtros->isNotEmpty()) || $ordenes !== [];
    $hayAlgo = $hayFiltros ?? (count($chips) > 0 || $termino !== '');
    $numeroFiltros = collect($chips)->reject(fn (array $chip): bool => ($chip['campo'] ?? '') === 'buscar')->count();
@endphp

<div {{ $attributes->class('flex min-w-0 flex-col gap-3') }}>
    {{ $categorias ?? '' }}

    <form method="GET" action="{{ $accion }}" role="search" x-data="panelFiltros" class="flex min-w-0 flex-col gap-3">
        {{-- Las categorías elegidas con píldoras se conservan al buscar. --}}
        {{ $conservar ?? '' }}

        <div class="flex min-w-0 flex-wrap gap-2 sm:flex-nowrap">
            @unless ($sinTexto)
                <div class="relative min-w-0 basis-full sm:basis-0 sm:flex-1">
                    <label for="{{ $id }}-texto" class="sr-only">{{ $etiqueta }}</label>
                    <span class="material-symbols-outlined pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-xl text-on-surface-variant" aria-hidden="true">search</span>
                    <input id="{{ $id }}-texto" name="buscar" type="search" value="{{ $termino }}" maxlength="100" placeholder="{{ $placeholder }}" class="campo min-h-12 w-full bg-surface-container-lowest py-3 pr-4 pl-12">
                </div>
            @endunless
            @if ($conFiltros)
                <button type="button" x-on:click="abrir" aria-haspopup="dialog" class="inline-flex min-h-12 flex-1 items-center justify-center gap-1 rounded-full border border-outline-variant px-4 font-semibold text-primary sm:flex-none lg:hidden">
                    Filtros
                    @if ($numeroFiltros > 0)
                        <span class="grid min-w-5 place-items-center rounded-full bg-primary-container px-1 text-xs leading-5 text-on-primary">{{ $numeroFiltros }}</span>
                    @endif
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">expand_more</span>
                </button>
            @endif
            @unless ($sinTexto)
                <button type="submit" class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:flex-none">
                    Buscar
                </button>
            @endunless
        </div>

        @if ($conFiltros)
            <dialog x-ref="panel" x-on:close="alCerrar" x-on:click="clicFuera" class="panel-filtros" aria-label="Filtros">
                <div class="sticky top-0 z-10 flex items-center justify-between gap-3 bg-surface-container-lowest py-3 lg:hidden">
                    <p class="font-bold text-primary">Filtros</p>
                    <button type="button" x-on:click="cerrar" class="grid size-11 place-items-center rounded-full text-on-surface-variant hover:bg-surface-container-low">
                        <span class="material-symbols-outlined" aria-hidden="true">close</span>
                        <span class="sr-only">Cerrar filtros</span>
                    </button>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[repeat(auto-fill,minmax(12rem,1fr))] lg:items-end">
                    {{ $filtros ?? '' }}
                    @if ($ordenes !== [])
                        <x-campo-filtro :para="$id.'-orden'" etiqueta="Ordenar por">
                            <select id="{{ $id }}-orden" name="orden" class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
                                @foreach ($ordenes as $valor => $texto)
                                    <option value="{{ $valor }}" @selected($orden === $valor)>{{ $texto }}</option>
                                @endforeach
                            </select>
                        </x-campo-filtro>
                    @endif
                    <button type="submit" class="inline-flex min-h-12 items-center justify-center rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:col-span-2 lg:col-span-1 lg:justify-self-start">
                        Aplicar filtros
                    </button>
                </div>
            </dialog>
        @endif
    </form>

    @if ($hayAlgo || $total)
        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2">
            @if ($total !== null)
                <p class="text-sm text-on-surface-variant" role="status">{{ trans_choice('{0} Sin resultados|{1} 1 resultado|[2,*] :count resultados', $total, ['count' => \App\Services\FormatoNumero::cantidad($total)]) }}</p>
            @endif
            <x-chips-activos :chips="$chips" :url-limpiar="$limpiar" />
            @if ($hayAlgo && count($chips) < 2)
                <a href="{{ $limpiar }}" class="inline-flex min-h-9 items-center rounded-full px-2 text-sm font-semibold text-primary underline">Limpiar</a>
            @endif
        </div>
    @endif
</div>
