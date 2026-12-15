{{--
    Navegación móvil del personal (oculta desde `md`, donde manda el sidebar).

    - Barra inferior flotante con los accesos principales del rol
      (NavegacionService::principales, máximo cuatro).
    - Botón «Menú», en el lugar del carrito del cliente, que abre un panel con el
      mismo contenido del sidebar de escritorio: todas las secciones, la cuenta y
      el cierre de sesión. Es un <dialog> modal: atrapa el foco, se cierra con
      Escape, con el botón «Cerrar» o tocando fuera (`menuMovil` en
      resources/js/navegacion.js).

    Parámetros: `navegacion` (NavegacionService::navegacionPersonal: enlaces sueltos
    y grupos plegables; el grupo de la sección actual llega abierto).
--}}
@php
    $servicioNavegacion = app(\App\Services\NavegacionService::class);
    $enlaces = $servicioNavegacion->aplanar($navegacion);
    $principales = $servicioNavegacion->principales($enlaces);
    $seccionEnMenu = $servicioNavegacion->seccionActivaEnMenu($enlaces);
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
@endphp

<div x-data="menuMovil" data-oculto-por-preloader>
    <x-barra-flotante :enlaces="$principales" etiqueta="Accesos principales del portal">
        <button
            type="button"
            x-on:click="abrir"
            x-bind:aria-expanded="abierto"
            aria-expanded="false"
            aria-controls="menu-movil"
            @class([
                'nav-liquido-vidrio grid size-12 shrink-0 place-items-center rounded-full transition-transform duration-150 active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary',
                'menu-movil__boton--activo' => $seccionEnMenu,
                'text-primary' => ! $seccionEnMenu,
            ])
        >
            <span class="material-symbols-outlined text-2xl" aria-hidden="true">menu</span>
            <span class="sr-only">Menú{{ $seccionEnMenu ? ' (sección actual)' : '' }}</span>
        </button>
    </x-barra-flotante>

    <dialog
        id="menu-movil"
        x-ref="dialogo"
        x-on:close="alCerrar"
        x-on:click="clicFuera"
        aria-labelledby="menu-movil-titulo"
        class="menu-movil md:hidden"
    >
        <div class="flex items-center gap-3 border-b border-outline-variant/40 px-5 py-4">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary-container text-on-primary">
                <span class="material-symbols-outlined" aria-hidden="true">pets</span>
            </span>
            <div class="min-w-0 flex-1 leading-tight">
                <h2 id="menu-movil-titulo" class="truncate text-base font-bold tracking-tight text-primary">Menú</h2>
                <p class="truncate text-xs font-medium text-on-surface-variant">{{ $nombreClinica }} · Portal de gestión</p>
            </div>
            <button
                type="button"
                x-on:click="cerrar"
                class="grid size-11 shrink-0 place-items-center rounded-full text-on-surface-variant transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
            >
                <span class="material-symbols-outlined" aria-hidden="true">close</span>
                <span class="sr-only">Cerrar el menú</span>
            </button>
        </div>

        <nav aria-label="Secciones del portal" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 py-3">
            <div class="flex flex-col gap-1">
                @include('portal.partials.navigation', ['enlaces' => $navegacion, 'variante' => 'menu'])
            </div>
        </nav>

        <div class="flex flex-col gap-2 border-t border-outline-variant/40 px-4 py-3">
            <a href="{{ route('home') }}" class="flex min-h-11 items-center gap-3 rounded-2xl px-3.5 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary">
                <span class="material-symbols-outlined text-[22px]" aria-hidden="true">open_in_new</span>
                Ver sitio público
            </a>
            <div class="rounded-2xl bg-surface-container-low px-3 py-2">
                @include('portal.partials.cuenta', ['compacta' => true])
            </div>
        </div>
    </dialog>
</div>
