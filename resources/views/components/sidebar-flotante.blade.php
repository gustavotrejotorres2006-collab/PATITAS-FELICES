{{--
    Sidebar flotante de escritorio (desde `md`), compartido por el portal del
    personal y /mi-cuenta: tarjeta de 24 px separada de los bordes, colapsable
    (estado en `html[data-sidebar]`, que fija el <head> del layout), con
    indicador deslizante y etiquetas al colapsar (`sidebarPortal` en
    resources/js/navegacion.js).

    Props:
    - enlaces: lista de NavegacionService (route, label, icon, active).
    - inicio: URL del logotipo.
    - subtitulo: texto bajo el nombre de la clínica.
    - etiqueta: nombre accesible del <nav>.
    Slot `pie`: cuenta y cierre de sesión (ítems `.portal-item`).
--}}
@props([
    'enlaces' => [],
    'inicio',
    'subtitulo',
    'etiqueta',
])

@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
@endphp

<aside x-data="sidebarPortal" class="portal-sidebar fixed bottom-4 left-4 top-4 z-40 hidden flex-col rounded-[24px] border border-tarjeta-borde bg-tarjeta text-on-surface shadow-lg md:flex">
    <button
        type="button"
        x-ref="alternar"
        x-on:click="alternar"
        aria-expanded="true"
        aria-label="Contraer menú lateral"
        class="portal-toggle absolute -right-3.5 top-6 z-10 grid size-7 place-items-center rounded-full border border-tarjeta-borde bg-tarjeta text-on-surface-variant shadow transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
    >
        <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 6-6 6 6 6" /></svg>
    </button>

    <a href="{{ $inicio }}" class="mx-3.5 mt-5 mb-3 flex h-12 shrink-0 items-center gap-3 rounded-2xl focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary">
        <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-primary-container text-on-primary">
            <span class="material-symbols-outlined text-[26px]" aria-hidden="true">pets</span>
        </span>
        <span class="portal-sidebar__marca min-w-0 leading-tight">
            <span class="block truncate text-base font-bold tracking-tight">{{ $nombreClinica }}</span>
            <span class="block truncate text-xs font-medium text-on-surface-variant">{{ $subtitulo }}</span>
        </span>
    </a>

    <nav aria-label="{{ $etiqueta }}" class="portal-nav min-h-0 flex-1 overflow-x-hidden overflow-y-auto px-3.5 py-2">
        <div class="relative flex flex-col gap-1">
            <span x-ref="indicador" class="portal-indicador" aria-hidden="true"></span>
            @include('layouts.partials.enlaces-navegacion', ['enlaces' => $enlaces, 'variante' => 'lateral'])
        </div>
    </nav>

    @isset($pie)
        <div class="flex shrink-0 flex-col gap-1 border-t border-outline-variant/40 px-3.5 py-3">
            {{ $pie }}
        </div>
    @endisset

    <div x-ref="etiqueta" role="tooltip" class="portal-etiqueta"></div>
</aside>
