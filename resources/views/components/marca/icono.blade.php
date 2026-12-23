@props(['nombre'])

{{--
    Iconos propios de Patitas Felices: trazo redondeado en `currentColor` sobre una
    rejilla de 48 px. El tamaño sale del `font-size` (utilidades `text-*`; 24 px por
    defecto). Son decorativos: el texto vecino o el `aria-label` del control debe
    nombrar la acción. Al añadir un nombre nuevo, dibújalo en el arreglo.
--}}
@php
    $suave = 'fill="currentColor" fill-opacity=".18"';
    $lleno = 'fill="currentColor" stroke="none"';
    $huella = fn (float $x, float $y, float $e = 1): string => '<g transform="translate('.$x.' '.$y.') scale('.$e.')" '.$lleno.'><ellipse cx="0" cy="4" rx="5" ry="4"/><circle cx="-7" cy="-1" r="2.2"/><circle cx="-2.5" cy="-4.5" r="2.2"/><circle cx="2.5" cy="-4.5" r="2.2"/><circle cx="7" cy="-1" r="2.2"/></g>';
    $persona = '<circle cx="19" cy="15" r="8" '.$suave.'/><path d="M5 41c1-10 7-15 14-15s13 5 14 15"/>';
    $calendario = '<rect x="7" y="10" width="34" height="31" rx="7"/><path d="M7 19h34M16 6v8m16-8v8"/>';
    $portapapeles = '<rect x="9" y="9" width="30" height="34" rx="6"/><rect x="17" y="5" width="14" height="8" rx="3" '.$suave.'/>';
    $carrito = '<path d="M5 7h6l5 23h21l5-16H13"/><circle cx="19" cy="39" r="3"/><circle cx="34" cy="39" r="3"/>';

    $dibujos = [
        'add' => '<path d="M24 10v28M10 24h28"/>',
        'add_shopping_cart' => $carrito.'<path d="M26 18v8m-4-4h8"/>',
        'arrow_back' => '<path d="M40 24H9m12-13L8 24l13 13"/>',
        'arrow_forward' => '<path d="M8 24h31M27 11l13 13-13 13"/>',
        'bar_chart' => '<path d="M6 41h36"/><rect x="10" y="24" width="7" height="17" rx="3" '.$suave.'/><rect x="21" y="8" width="7" height="33" rx="3" '.$suave.'/><rect x="32" y="17" width="7" height="24" rx="3" '.$suave.'/>',
        'bienestar' => '<path d="M24 41C12 33 6 26 6 18a9 9 0 0 1 18-3 9 9 0 0 1 18 3c0 8-6 15-18 23Z" fill="var(--ilus-rosa)"/><g style="color: var(--ilus-trazo)">'.$huella(24, 23).'</g>',
        'bolt' => '<path d="M27 5 11 27h11l-2 16 17-23H26Z" '.$suave.'/>',
        'calendar_month' => $calendario.$huella(24, 29, .95),
        'call' => '<path d="M11 7h7l4 10-5 4c3 6 7 10 13 13l4-5 10 4v7a4 4 0 0 1-4 4C22 43 5 26 7 11a4 4 0 0 1 4-4Z" '.$suave.'/>',
        'cita' => $calendario.$huella(24, 29, .95),
        'clinical_notes' => $portapapeles.'<path d="M24 20v10m-5-5h10M16 36h16"/>',
        'minimizar' => '<path d="M12 30h24"/>',
        'close' => '<path d="m13 13 22 22m0-22L13 35"/>',
        'consulta' => '<path d="M12 7H9v11a10 10 0 0 0 20 0V7h-3"/><path d="M19 28v4a9 9 0 0 0 18 0v-3"/><circle cx="37" cy="23" r="6" fill="var(--ilus-acento)"/>',
        'edit' => '<path d="M9 39l3-10L32 9a4 4 0 0 1 6 0l1 1a4 4 0 0 1 0 6L19 36Z" '.$suave.'/><path d="m28 13 7 7"/>',
        'event_available' => $calendario.'<path d="m17 29 5 5 10-10"/>',
        'event_busy' => $calendario.'<path d="m19 25 10 10m0-10L19 35"/>',
        'expand_more' => '<path d="m13 19 11 11 11-11"/>',
        'favorite' => '<path d="M24 41C12 33 6 26 6 18a9 9 0 0 1 18-3 9 9 0 0 1 18 3c0 8-6 15-18 23Z" '.$suave.'/>',
        'group' => $persona.'<circle cx="35" cy="17" r="5"/><path d="M36 28c5 1 7 5 8 11"/>',
        'health_metrics' => '<path d="M24 41C12 33 6 26 6 18a9 9 0 0 1 18-3 9 9 0 0 1 18 3c0 8-6 15-18 23Z" '.$suave.'/><path d="M9 24h8l4-7 6 13 4-6h8"/>',
        'how_to_reg' => $persona.'<path d="m30 22 5 5 9-10"/>',
        'info' => '<circle cx="24" cy="24" r="18" '.$suave.'/><path d="M24 22v12"/><circle cx="24" cy="15" r="2" '.$lleno.'/>',
        'inventory_2' => '<rect x="6" y="9" width="36" height="9" rx="3" '.$suave.'/><path d="M9 18v19a4 4 0 0 0 4 4h22a4 4 0 0 0 4-4V18M19 26h10"/>',
        'local_hospital' => '<path d="M7 19 24 6l17 13v18a4 4 0 0 1-4 4H11a4 4 0 0 1-4-4Z" '.$suave.'/><path d="M24 20v13m-6.500-6.500h13"/>',
        'local_shipping' => '<path d="M4 11h25v23H4Z" '.$suave.'/><path d="M29 19h8l7 8v7H29"/><circle cx="13" cy="36" r="4"/><circle cx="35" cy="36" r="4"/>',
        'lock' => '<rect x="9" y="20" width="30" height="22" rx="7" '.$suave.'/><path d="M15 20v-5a9 9 0 0 1 18 0v5M24 28v6"/>',
        'login' => '<path d="M28 7h9a4 4 0 0 1 4 4v26a4 4 0 0 1-4 4h-9M6 24h23m-9-10 10 10-10 10"/>',
        'logout' => '<path d="M20 7h-9a4 4 0 0 0-4 4v26a4 4 0 0 0 4 4h9M18 24h23m-9-10 10 10-10 10"/>',
        'medical_information' => '<rect x="5" y="11" width="38" height="30" rx="6"/><path d="M18 11V7h12v4M17 26h14m-7-7v14"/>',
        'medical_services' => '<rect x="5" y="14" width="38" height="27" rx="7" '.$suave.'/><path d="M17 14v-4a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v4M24 21v13m-6.500-6.500h13"/>',
        'menu' => '<path d="M8 13h32M8 24h32M8 35h22"/>',
        'move_to_inbox' => '<path d="M7 26h10l3 6h8l3-6h10v11a4 4 0 0 1-4 4H11a4 4 0 0 1-4-4Z" '.$suave.'/><path d="M7 26 11 10h6m24 16-4-16h-6M24 6v17m-7-7 7 7 7-7"/>',
        'open_in_new' => '<path d="M21 9h-8a5 5 0 0 0-5 5v21a5 5 0 0 0 5 5h21a5 5 0 0 0 5-5v-8M29 7h12v12M40 8 23 25"/>',
        'package_2' => '<path d="m24 5 17 9v20l-17 9-17-9V14Z" '.$suave.'/><path d="m7 14 17 9 17-9M24 23v20M15.500 9.500 33 19"/>',
        'person_add' => $persona.'<path d="M38 14v14m-7-7h14"/>',
        'pets' => '<ellipse cx="24" cy="32" rx="11" ry="9" '.$suave.'/><ellipse cx="9" cy="23" rx="4" ry="5"/><ellipse cx="18" cy="12" rx="4" ry="5.500"/><ellipse cx="30" cy="12" rx="4" ry="5.500"/><ellipse cx="39" cy="23" rx="4" ry="5"/>',
        'point_of_sale' => '<rect x="11" y="5" width="26" height="12" rx="3"/><path d="M13 23h22l5 13v3a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4v-3Z" '.$suave.'/><path d="M24 17v6M17 30h2m5 0h2m5 0h0"/>',
        'receipt_long' => '<path d="M11 6h26v37l-6.500-4-6.500 4-6.500-4-6.500 4Z" '.$suave.'/><path d="M17 16h14M17 24h14M17 31h8"/>',
        'schedule' => '<circle cx="24" cy="24" r="18" '.$suave.'/><path d="M24 13v12l8 5"/>',
        'search' => '<circle cx="21" cy="21" r="14" '.$suave.'/><path d="m31 31 11 11"/>',
        'settings' => '<path d="M8 13h14m12 0h6M8 24h4m12 0h16M8 35h18m12 0h2"/><circle cx="28" cy="13" r="5" '.$suave.'/><circle cx="18" cy="24" r="5" '.$suave.'/><circle cx="32" cy="35" r="5" '.$suave.'/>',
        'shopping_cart' => $carrito,
        'space_dashboard' => '<rect x="7" y="7" width="15" height="34" rx="5" '.$suave.'/><rect x="28" y="7" width="13" height="13" rx="4"/><rect x="28" y="26" width="13" height="15" rx="4"/>',
        'storefront' => '<path d="M9 8h30l4 11c0 7-9 8-9.500 1-.500 7-9 7-9.500 0-.500 7-9 7-9.500 0C14 27 5 26 5 19Z" '.$suave.'/><path d="M9 26v15h30V26M19 41V31h10v10"/>',
        'summarize' => '<rect x="8" y="6" width="32" height="36" rx="6" '.$suave.'/><path d="M16 17h0m7 0h10M16 25h0m7 0h10M16 33h0m7 0h10"/>',
        'vaccines' => '<path d="m17 22 12-12 9 9-12 12Z" fill="var(--ilus-sol)"/><path d="m17 22-2 11 11-2M15 33l-8 8M34 14l6-6m-4-4 8 8M23 16l4 4"/>',
        'vacuna' => '<path d="m17 22 12-12 9 9-12 12Z" fill="var(--ilus-sol)"/><path d="m17 22-2 11 11-2M15 33l-8 8M34 14l6-6m-4-4 8 8M23 16l4 4"/>',
        'visibility' => '<path d="M4 24c5-9 12-13 20-13s15 4 20 13c-5 9-12 13-20 13S9 33 4 24Z"/><circle cx="24" cy="24" r="6" '.$suave.'/>',
        'visibility_off' => '<path d="M4 24c5-9 12-13 20-13s15 4 20 13c-5 9-12 13-20 13S9 33 4 24Z"/><circle cx="24" cy="24" r="6"/><path d="M8 40 40 8"/>',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'icono', 'aria-hidden' => 'true']) }} viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" focusable="false">{!! $dibujos[$nombre] ?? $dibujos['pets'] !!}</svg>
