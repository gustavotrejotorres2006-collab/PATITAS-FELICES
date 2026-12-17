{{--
    Fila de píldoras que no crece sin límite. Desde `lg` quedan las primeras y el resto pasa
    al panel «Más», con buscador y la lista completa. En móvil la fila se desliza como siempre
    y «Más» aparece solo cuando hay más de diez.

    Props:
    - enlaces: lista de ['texto', 'url', 'elegida' (bool), 'conteo' (int|null)]; la primera es «Todas».
    - etiqueta: nombre accesible del grupo.
--}}
@props([
    'enlaces',
    'etiqueta',
])
@php
    $visibles = 7;
    $sobra = fn (array $enlace, int $posicion): bool => $posicion >= $visibles && ! $enlace['elegida'];
    $ocultas = collect($enlaces)->filter($sobra)->count();
    $claseBase = 'inline-flex min-h-10 items-center gap-1.5 rounded-full border px-4 text-sm font-semibold whitespace-nowrap transition-colors';
    $claseElegida = 'border-primary-container bg-primary-container text-on-primary';
    $claseNormal = 'border-outline-variant text-primary hover:bg-surface-container-low';
@endphp

<nav aria-label="{{ $etiqueta }}" x-data="pildorasMas" x-on:keydown.escape="cerrar" x-on:click.outside="cerrar" {{ $attributes->class('relative flex min-w-0 items-start gap-2') }}>
    <ul class="-mx-1 flex min-w-0 flex-1 gap-2 overflow-x-auto px-1 py-1 [scrollbar-width:none] lg:flex-wrap lg:overflow-visible">
        @foreach ($enlaces as $posicion => $enlace)
            <li @class(['shrink-0', 'lg:hidden' => $sobra($enlace, $posicion)])>
                <a href="{{ $enlace['url'] }}" @if ($enlace['elegida']) aria-current="true" @endif class="{{ $claseBase }} {{ $enlace['elegida'] ? $claseElegida : $claseNormal }}">
                    {{ $enlace['texto'] }}
                    @isset($enlace['conteo'])<span class="text-xs opacity-80">{{ $enlace['conteo'] }}</span>@endisset
                </a>
            </li>
        @endforeach
    </ul>

    @if ($ocultas > 0)
        <details x-ref="mas" @class(['shrink-0 py-1', 'hidden lg:block' => count($enlaces) <= 11])>
            <summary class="{{ $claseBase }} {{ $claseNormal }} cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                Más <span class="text-xs">({{ $ocultas }})</span>
                <span class="material-symbols-outlined text-lg" aria-hidden="true">expand_more</span>
            </summary>
            <div class="absolute inset-x-0 top-full z-30 flex flex-col gap-3 rounded-2xl border border-outline-variant bg-surface-container-lowest p-3 shadow-lg">
                <input type="search" x-on:input="filtrar" aria-label="Buscar en {{ $etiqueta }}" placeholder="Buscar" class="campo min-h-11 w-full px-4">
                <ul class="grid max-h-72 grid-cols-1 gap-1 overflow-y-auto sm:grid-cols-2 lg:grid-cols-4">
                    @foreach (array_slice($enlaces, 1) as $enlace)
                        <li data-opcion="{{ $enlace['texto'] }}">
                            <a href="{{ $enlace['url'] }}" @if ($enlace['elegida']) aria-current="true" @endif class="flex min-h-10 items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm font-semibold {{ $enlace['elegida'] ? 'bg-primary-container text-on-primary' : 'text-primary hover:bg-surface-container-low' }}">
                                <span class="min-w-0 break-words">{{ $enlace['texto'] }}</span>
                                @isset($enlace['conteo'])<span class="text-xs opacity-80">{{ $enlace['conteo'] }}</span>@endisset
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p x-ref="vacio" hidden class="text-sm text-on-surface-variant">Sin resultados</p>
            </div>
        </details>
    @endif
</nav>
