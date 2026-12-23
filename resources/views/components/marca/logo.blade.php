{{--
    Logotipo: las caras de Canela y Frijol juntas, sin fondo. El mismo dibujo está
    en public/favicon.svg con los colores fijos.
--}}
<svg {{ $attributes->merge(['class' => 'size-11 shrink-0', 'aria-hidden' => 'true']) }} viewBox="0 0 48 48" focusable="false">
    <svg x="18" y="13" width="30" height="30" viewBox="282 226 128 132">@include('components.marca.partials.frijol')</svg>
    <svg x="-1" y="4" width="37" height="37" viewBox="74 126 244 244">@include('components.marca.partials.canela')</svg>
</svg>
