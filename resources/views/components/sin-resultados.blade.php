{{--
    Estado vacío de una búsqueda o de una lista.

    Props: titulo, mensaje, urlLimpiar (si hay filtros que quitar), icono.
    Slot: acciones adicionales.
--}}
@props([
    'titulo' => 'No encontramos resultados',
    'mensaje' => 'Prueba con otra palabra o quita algún filtro.',
    'urlLimpiar' => null,
    'icono' => 'search',
])

<div {{ $attributes->class('flex flex-col items-center gap-3 px-5 py-10 text-center') }}>
    <span class="relative">
        <x-marca.cara :quien="$icono === 'search' ? 'frijol' : 'canela'" class="size-24" />
        <span class="absolute -right-2 bottom-0 grid size-9 place-items-center rounded-full border border-tarjeta-borde bg-surface-container-lowest text-primary">
            <x-marca.icono :nombre="$icono" class="text-xl" />
        </span>
    </span>
    <p class="font-semibold text-on-surface">{{ $titulo }}</p>
    <p class="max-w-md text-sm text-on-surface-variant">{{ $mensaje }}</p>
    @if ($urlLimpiar || $slot->isNotEmpty())
        <div class="flex flex-wrap justify-center gap-2">
            @if ($urlLimpiar)
                <a href="{{ $urlLimpiar }}" class="inline-flex min-h-11 items-center rounded-full bg-primary-container px-5 text-sm font-semibold text-on-primary hover:bg-primary">Limpiar filtros</a>
            @endif
            {{ $slot }}
        </div>
    @endif
</div>
