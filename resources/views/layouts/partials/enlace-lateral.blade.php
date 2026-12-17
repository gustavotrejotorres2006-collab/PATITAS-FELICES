{{--
    Un enlace del sidebar flotante de escritorio (`sidebarPortal`).
    `$sub` indica que va dentro de un grupo: fila más baja e icono más pequeño.
--}}
<a
    href="{{ route($enlace['route']) }}"
    @if ($enlace['active']) aria-current="page" @endif
    data-portal-item
    data-etiqueta="{{ $enlace['label'] }}"
    x-on:click="navegar"
    x-on:mouseenter="mostrarEtiqueta"
    x-on:mouseleave="ocultarEtiqueta"
    x-on:focus="mostrarEtiqueta"
    x-on:blur="ocultarEtiqueta"
    @class(['portal-item', 'portal-item--sub' => $sub])
>
    <span @class(['material-symbols-outlined shrink-0', 'text-[22px]' => ! $sub, 'text-[18px]' => $sub]) aria-hidden="true">{{ $enlace['icon'] }}</span>
    <span class="portal-item__texto">{{ $enlace['label'] }}</span>
</a>
