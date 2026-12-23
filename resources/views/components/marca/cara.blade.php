@props(['quien' => 'canela'])

{{--
    Cara de Canela o de Frijol, recortada del mismo dibujo que las mascotas completas.
    Sin fondo; decorativa salvo que se le pase `role` y `aria-label`.
--}}
<svg {{ $attributes->merge(['class' => 'size-16', 'aria-hidden' => 'true']) }} viewBox="{{ $quien === 'frijol' ? '278 220 136 136' : '68 118 256 256' }}" focusable="false">
    @include($quien === 'frijol' ? 'components.marca.partials.frijol' : 'components.marca.partials.canela')
</svg>
