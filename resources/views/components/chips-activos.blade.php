{{--
    Filtros activos como chips, cada uno con el enlace que lo quita.

    Props:
    - chips: lista de ['etiqueta', 'valor', 'url_quitar'] (FiltrarListadoRequest::chips()).
    - urlLimpiar: enlace que quita todos.
--}}
@props([
    'chips' => [],
    'urlLimpiar' => null,
])

@if (count($chips) > 0)
    <ul {{ $attributes->class('flex min-w-0 flex-wrap items-center gap-2') }} aria-label="Filtros activos">
        @foreach ($chips as $chip)
            <li class="min-w-0 max-w-full">
                <a href="{{ $chip['url_quitar'] }}" class="inline-flex min-h-9 max-w-full items-center gap-1.5 rounded-full bg-secondary-container py-1 pr-2 pl-3 text-sm font-semibold text-on-secondary-container hover:opacity-80">
                    <span class="truncate">{{ $chip['etiqueta'] }}: {{ $chip['valor'] }}</span>
                    <span class="material-symbols-outlined shrink-0 text-base" aria-hidden="true">close</span>
                    <span class="sr-only">Quitar filtro</span>
                </a>
            </li>
        @endforeach
        @if ($urlLimpiar && count($chips) > 1)
            <li>
                <a href="{{ $urlLimpiar }}" class="inline-flex min-h-9 items-center rounded-full px-2 text-sm font-semibold text-primary underline">Quitar todos</a>
            </li>
        @endif
    </ul>
@endif
