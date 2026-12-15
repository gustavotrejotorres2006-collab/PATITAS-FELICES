{{--
    Lista de enlaces de navegación (salida de NavegacionService).

    Variantes:
    - lateral: ítems del sidebar flotante de escritorio, con indicador deslizante y
      etiqueta al colapsar (requiere el `x-data="sidebarPortal"` del sidebar).
    - menu: filas del panel «Menú» del móvil, con el mismo contenido del sidebar.
--}}
@php
    $variante = $variante ?? 'lateral';
@endphp

@foreach ($enlaces as $enlace)
    @if ($variante === 'menu')
        <a
            href="{{ route($enlace['route']) }}"
            @if ($enlace['active']) aria-current="page" @endif
            @class([
                'flex min-h-12 items-center gap-3 rounded-2xl px-3.5 text-[0.9375rem] font-semibold transition-colors focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary',
                'bg-primary-container text-on-primary' => $enlace['active'],
                'text-on-surface hover:bg-surface-container-low active:bg-surface-container' => ! $enlace['active'],
            ])
        >
            <span @class([
                'material-symbols-outlined shrink-0 text-[22px]',
                'text-on-surface-variant' => ! $enlace['active'],
            ]) aria-hidden="true">{{ $enlace['icon'] }}</span>
            <span class="min-w-0 truncate">{{ $enlace['label'] }}</span>
        </a>
    @else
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
            class="portal-item"
        >
            <span class="material-symbols-outlined shrink-0 text-[22px]" aria-hidden="true">{{ $enlace['icon'] }}</span>
            <span class="portal-item__texto">{{ $enlace['label'] }}</span>
        </a>
    @endif
@endforeach
