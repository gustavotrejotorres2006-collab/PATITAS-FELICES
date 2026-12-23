{{--
    Canela y Frijol con audífonos de soporte: logotipo del asistente de preguntas frecuentes.
    Sin fondo; los colores salen de las variables --ilus-* y cambian con el tema.
--}}
<svg {{ $attributes->class(['shrink-0', 'size-12' => ! $attributes->has('class')])->merge(['aria-hidden' => 'true']) }} viewBox="0 0 64 56" focusable="false">
    <svg x="31" y="20" width="31" height="32" viewBox="282 226 128 132">@include('components.marca.partials.frijol')</svg>
    <svg x="0" y="8" width="40" height="40" viewBox="74 126 244 244">@include('components.marca.partials.canela')</svg>
    <g fill="none" stroke-linecap="round" stroke-linejoin="round">
        {{-- Diademas: trazo oscuro debajo y color encima para que se lean sobre cualquier fondo. --}}
        <path d="M5 27C5 -1 35 -1 35 27M36 35C36 14 58 14 58 35" stroke="var(--ilus-trazo)" stroke-width="5" />
        <path d="M5 27C5 -1 35 -1 35 27M36 35C36 14 58 14 58 35" stroke="var(--ilus-acento)" stroke-width="2.6" />
        {{-- Micrófono de Canela. --}}
        <path d="M6 33C6 44 11 49 18 49" stroke="var(--ilus-trazo)" stroke-width="3.2" />
    </g>
    <g fill="var(--ilus-acento)" stroke="var(--ilus-trazo)" stroke-width="1.4">
        <rect x="1" y="23" width="8" height="13" rx="4" />
        <rect x="31" y="23" width="8" height="13" rx="4" />
        <rect x="33" y="32" width="6" height="10" rx="3" />
        <rect x="55" y="32" width="6" height="10" rx="3" />
        <circle cx="19" cy="49" r="3" />
    </g>
</svg>
