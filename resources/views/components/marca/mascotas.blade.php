{{--
    Canela (perrita) y Frijol (gato), las mascotas propias de Patitas Felices.
    Dibujo original en SVG; los colores salen de las variables --ilus-* de app.css,
    así que cambian con el tema claro u oscuro.
--}}
<svg {{ $attributes->merge(['class' => 'ilustracion', 'viewBox' => '0 0 480 590', 'preserveAspectRatio' => 'xMidYMax slice']) }} role="img" aria-label="Canela, una perrita color canela, y Frijol, un gato morado, sentados juntos">
    <path d="M24 590V236C24 112 121 24 240 24s216 88 216 212v354Z" fill="var(--ilus-fondo)"/>
    <circle cx="368" cy="138" r="32" fill="var(--ilus-sol)"/>
    <path d="M24 434c112-30 320-30 432 0v156H24Z" fill="var(--ilus-suelo)"/>

    <g stroke="var(--ilus-trazo)" stroke-width="5" stroke-linecap="round" stroke-linejoin="round">
        {{-- Canela --}}
        <path d="M250 424c52 12 82-22 66-70" fill="none" stroke-width="32"/>
        <path d="M250 424c52 12 82-22 66-70" fill="none" stroke="var(--ilus-canela)" stroke-width="22"/>
        <path d="M128 448c-10-88 14-164 68-168 54 4 78 80 68 168Z" fill="var(--ilus-canela)"/>
        <path d="M166 446c-8-66 4-112 30-122 26 10 38 56 30 122Z" fill="var(--ilus-crema)" stroke="none"/>
        <rect x="156" y="384" width="34" height="70" rx="17" fill="var(--ilus-canela)"/>
        <rect x="204" y="384" width="34" height="70" rx="17" fill="var(--ilus-canela)"/>
        <path d="M168 453v-9m11 9v-9m37 9v-9m11 9v-9" fill="none" stroke-width="4"/>
        <ellipse cx="196" cy="214" rx="82" ry="76" fill="var(--ilus-canela)"/>
        <path d="M196 140c-14 24-18 58-28 86h58c-12-28-16-62-30-86Z" fill="var(--ilus-crema)" stroke="none"/>
        <path d="M132 164c-42-10-66 44-50 94 10 30 44 26 52-10l14-62c4-14-2-20-16-22Z" fill="var(--ilus-canela-sombra)"/>
        <path d="M260 164c42-10 66 44 50 94-10 30-44 26-52-10l-14-62c-4-14 2-20 16-22Z" fill="var(--ilus-canela-sombra)"/>
        <ellipse cx="196" cy="244" rx="48" ry="35" fill="var(--ilus-crema)" stroke="none"/>
        <circle cx="166" cy="206" r="9" fill="var(--ilus-trazo)" stroke="none"/>
        <circle cx="226" cy="206" r="9" fill="var(--ilus-trazo)" stroke="none"/>
        <circle cx="169" cy="203" r="3" fill="#fff" stroke="none"/>
        <circle cx="229" cy="203" r="3" fill="#fff" stroke="none"/>
        <ellipse cx="140" cy="236" rx="12" ry="7" fill="var(--ilus-rosa)" stroke="none" opacity=".75"/>
        <ellipse cx="252" cy="236" rx="12" ry="7" fill="var(--ilus-rosa)" stroke="none" opacity=".75"/>
        <path d="M187 261c0 24 19 24 19 0" fill="var(--ilus-rosa)" stroke-width="4"/>
        <path d="M181 230c0-10 30-10 30 0 0 8-9 15-15 15s-15-7-15-15Z" fill="var(--ilus-trazo)"/>
        <path d="M196 245v11c-6 11-20 10-24 1m24-1c6 11 20 10 24 1" fill="none" stroke-width="4"/>
        <path d="M144 279c30 22 74 22 104 0" fill="none" stroke="var(--ilus-acento)" stroke-width="13"/>
        <circle cx="196" cy="304" r="13" fill="var(--ilus-sol)" stroke-width="4"/>

        {{-- Frijol --}}
        <path d="M386 436c52 6 60-52 28-74" fill="none" stroke-width="27"/>
        <path d="M386 436c52 6 60-52 28-74" fill="none" stroke="var(--ilus-gato)" stroke-width="17"/>
        <path d="M298 450c-6-60 12-112 48-114 36 2 54 54 48 114Z" fill="var(--ilus-gato)"/>
        <path d="M327 448c-5-40 4-70 19-76 15 6 24 36 19 76Z" fill="var(--ilus-crema)" stroke="none"/>
        <ellipse cx="330" cy="447" rx="16" ry="11" fill="var(--ilus-gato)"/>
        <ellipse cx="363" cy="447" rx="16" ry="11" fill="var(--ilus-gato)"/>
        <path d="M294 296l2-62 42 28Zm104 0l-2-62-42 28Z" fill="var(--ilus-gato)"/>
        <path d="M304 270v-18l14 11Zm84 0v-18l-14 11Z" fill="var(--ilus-rosa)" stroke="none"/>
        <ellipse cx="346" cy="304" rx="57" ry="48" fill="var(--ilus-gato)"/>
        <ellipse cx="325" cy="300" rx="11" ry="13" fill="var(--ilus-sol)" stroke-width="4"/>
        <ellipse cx="367" cy="300" rx="11" ry="13" fill="var(--ilus-sol)" stroke-width="4"/>
        <path d="M325 292v16m42-16v16" fill="none" stroke-width="6"/>
        <path d="M340 320h12l-6 7Z" fill="var(--ilus-rosa)" stroke="var(--ilus-rosa)" stroke-width="3"/>
        <path d="M346 327c-3 7-12 7-14 1m14-1c3 7 12 7 14 1" fill="none" stroke-width="3.5"/>
        <path d="M309 316l-30-5m31 15l-28 6m101-16l30-5m-31 15l28 6" fill="none" stroke="var(--ilus-trazo)" stroke-width="3"/>
    </g>

    <path d="M316 204c-14-20 14-34 20-14 8-20 36-4 20 16l-22 20Z" fill="var(--ilus-rosa)" stroke="var(--ilus-trazo)" stroke-width="5" stroke-linejoin="round"/>
</svg>
