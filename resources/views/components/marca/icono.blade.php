@props(['nombre'])

{{--
    Iconos propios de Patitas Felices: trazo redondeado en `currentColor` sobre una
    rejilla de 48 px, con un relleno de acento. Son decorativos: el texto vecino
    debe nombrar lo que representan.
--}}
<svg {{ $attributes->merge(['class' => 'size-8']) }} viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($nombre)
        @case('consulta')
            <path d="M12 7H9v11a10 10 0 0 0 20 0V7h-3"/>
            <path d="M19 28v4a9 9 0 0 0 18 0v-3"/>
            <circle cx="37" cy="23" r="6" fill="var(--ilus-acento)"/>
            @break

        @case('vacuna')
            <path d="m17 22 12-12 9 9-12 12Z" fill="var(--ilus-sol)"/>
            <path d="m17 22-2 11 11-2M15 33l-8 8M34 14l6-6m-4-4 8 8M23 16l4 4"/>
            @break

        @case('bienestar')
            <path d="M24 41C12 33 6 26 6 18a9 9 0 0 1 18-3 9 9 0 0 1 18 3c0 8-6 15-18 23Z" fill="var(--ilus-rosa)"/>
            <g fill="var(--ilus-trazo)" stroke="none">
                <ellipse cx="24" cy="27" rx="6" ry="5"/>
                <circle cx="16" cy="21" r="2.6"/><circle cx="21" cy="17" r="2.6"/><circle cx="27" cy="17" r="2.6"/><circle cx="32" cy="21" r="2.6"/>
            </g>
            @break

        @case('cita')
            <rect x="7" y="10" width="34" height="31" rx="7"/>
            <path d="M7 19h34M16 6v8m16-8v8"/>
            <g fill="currentColor" stroke="none">
                <ellipse cx="24" cy="33" rx="5" ry="4"/>
                <circle cx="17" cy="28" r="2.2"/><circle cx="21.5" cy="24.5" r="2.2"/><circle cx="26.5" cy="24.5" r="2.2"/><circle cx="31" cy="28" r="2.2"/>
            </g>
            @break
    @endswitch
</svg>
