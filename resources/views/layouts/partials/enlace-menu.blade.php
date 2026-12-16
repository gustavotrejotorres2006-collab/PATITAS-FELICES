{{--
    Un enlace del panel «Menú» del móvil.
    `$sub` indica que va dentro de un grupo: fila más compacta e icono más pequeño.
--}}
<a
    href="{{ route($enlace['route']) }}"
    @if ($enlace['active']) aria-current="page" @endif
    @class([
        'flex items-center gap-3 rounded-2xl px-3.5 font-semibold transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary',
        'min-h-12 text-[0.9375rem]' => ! $sub,
        'min-h-11 text-sm' => $sub,
        'bg-primary-container text-on-primary' => $enlace['active'],
        'text-on-surface hover:bg-surface-container-low active:bg-surface-container' => ! $enlace['active'],
    ])
>
    <span @class([
        'material-symbols-outlined shrink-0',
        'text-[22px]' => ! $sub,
        'text-[18px]' => $sub,
        'text-on-surface-variant' => ! $enlace['active'],
    ]) aria-hidden="true">{{ $enlace['icon'] }}</span>
    <span class="min-w-0 truncate">{{ $enlace['label'] }}</span>
</a>
