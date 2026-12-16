{{--
    Etiqueta y control de un filtro de x-buscador. El control va en el slot.
--}}
@props([
    'para',
    'etiqueta',
])

<div {{ $attributes->class('flex min-w-0 flex-col gap-1.5') }}>
    <label for="{{ $para }}" class="text-sm font-semibold text-primary">{{ $etiqueta }}</label>
    {{ $slot }}
</div>
