{{--
    Navegación del portal o de /mi-cuenta (salida de NavegacionService).

    Recibe `$enlaces`: una lista de entradas. Cada entrada es un enlace suelto
    (`tipo` = enlace) o un grupo plegable (`tipo` = grupo) con sus enlaces. Los
    grupos son <details>: se abren y cierran sin JavaScript, y el de la sección
    actual llega abierto desde el servidor.

    Variantes:
    - lateral: ítems del sidebar flotante de escritorio, con indicador deslizante,
      etiqueta al colapsar y memoria de grupos abiertos y scroll (requiere el
      `x-data="sidebarPortal"` del sidebar).
    - menu: filas del panel «Menú» del móvil, con el mismo contenido del sidebar.
--}}
@php
    $variante = $variante ?? 'lateral';
@endphp

@foreach ($enlaces as $entrada)
    @if (($entrada['tipo'] ?? 'enlace') === 'grupo')
        @if ($variante === 'menu')
            <details class="menu-grupo" @if ($entrada['active']) open @endif>
                <summary @class([
                    'menu-grupo__titulo flex min-h-12 cursor-pointer list-none items-center gap-3 rounded-2xl px-3.5 text-[0.9375rem] font-semibold transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary',
                    'text-primary' => $entrada['active'],
                    'text-on-surface' => ! $entrada['active'],
                ])>
                    <span class="material-symbols-outlined shrink-0 text-[22px] text-on-surface-variant" aria-hidden="true">{{ $entrada['icon'] }}</span>
                    <span class="min-w-0 flex-1 truncate">{{ $entrada['label'] }}</span>
                    <span class="menu-grupo__flecha material-symbols-outlined shrink-0 text-[22px] text-on-surface-variant" aria-hidden="true">expand_more</span>
                </summary>
                <div class="ml-[1.375rem] flex flex-col gap-1 border-l border-outline-variant/60 py-1 pl-3">
                    @foreach ($entrada['enlaces'] as $enlace)
                        @include('layouts.partials.enlace-menu', ['enlace' => $enlace, 'sub' => true])
                    @endforeach
                </div>
            </details>
        @else
            <details
                class="portal-grupo"
                data-grupo="{{ $entrada['clave'] }}"
                @if ($entrada['active']) open data-activo @endif
                x-on:toggle="alAlternarGrupo"
            >
                <summary
                    class="portal-item portal-grupo__titulo"
                    data-etiqueta="{{ $entrada['label'] }}"
                    x-on:click="abrirGrupo"
                    x-on:mouseenter="mostrarEtiqueta"
                    x-on:mouseleave="ocultarEtiqueta"
                    x-on:focus="mostrarEtiqueta"
                    x-on:blur="ocultarEtiqueta"
                >
                    <span class="material-symbols-outlined shrink-0 text-[22px]" aria-hidden="true">{{ $entrada['icon'] }}</span>
                    <span class="portal-item__texto flex-1">{{ $entrada['label'] }}</span>
                    <span class="portal-grupo__flecha material-symbols-outlined shrink-0 text-[20px]" aria-hidden="true">expand_more</span>
                </summary>
                <div class="portal-grupo__lista">
                    @foreach ($entrada['enlaces'] as $enlace)
                        @include('layouts.partials.enlace-lateral', ['enlace' => $enlace, 'sub' => true])
                    @endforeach
                </div>
            </details>
        @endif
    @elseif ($variante === 'menu')
        @include('layouts.partials.enlace-menu', ['enlace' => $entrada, 'sub' => false])
    @else
        @include('layouts.partials.enlace-lateral', ['enlace' => $entrada, 'sub' => false])
    @endif
@endforeach
