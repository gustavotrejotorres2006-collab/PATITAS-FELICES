{{--
    Categorías como píldoras: un enlace por opción que conserva el resto de la
    consulta y vuelve a la primera página. Sin JavaScript.

    Props:
    - campo: parámetro de la consulta.
    - opciones: [valor => etiqueta].
    - etiqueta: nombre accesible del grupo.
    - todas: texto de la opción sin filtro.
--}}
@props([
    'campo',
    'opciones',
    'etiqueta',
    'todas' => 'Todas',
])
@php
    $actual = (string) request()->query($campo, '');
    $lista = ['' => $todas] + collect($opciones)->all();
@endphp

{{-- La fila se desliza en horizontal en pantallas angostas; en escritorio pasa a varias líneas. --}}
<nav aria-label="{{ $etiqueta }}" {{ $attributes->class('min-w-0') }}>
    <ul class="-mx-1 flex gap-2 overflow-x-auto px-1 py-1 [scrollbar-width:none] lg:[scrollbar-width:thin] lg:flex-wrap lg:overflow-visible">
        @foreach ($lista as $valor => $texto)
            @php($elegida = $actual === (string) $valor)
            <li class="shrink-0">
                <a
                    href="{{ request()->fullUrlWithQuery([$campo => $valor === '' ? null : $valor, 'page' => null]) }}"
                    @if ($elegida) aria-current="true" @endif
                    class="inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-semibold whitespace-nowrap transition-colors {{ $elegida ? 'border-primary-container bg-primary-container text-on-primary' : 'border-outline-variant text-primary hover:bg-surface-container-low' }}"
                >{{ $texto }}</a>
            </li>
        @endforeach
    </ul>
</nav>
