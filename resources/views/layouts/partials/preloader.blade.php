{{--
    Preloader de la primera visita de la sesión; solo se ve con html[data-preloader]
    (layouts/partials/movimiento-head). Lo retira resources/js/movimiento-portal.js.

    Parámetros: `subtitulo` (texto bajo la marca).
--}}
<div data-preloader-portal class="preloader-portal" aria-hidden="true">
    <div class="flex flex-col items-center gap-4 text-center">
        <span class="flex items-center gap-3 text-white">
            <span class="material-symbols-outlined text-[44px]">pets</span>
            <span class="text-3xl font-bold tracking-tight">{{ config('clinica.nombre') ?: 'Patitas Felices' }}</span>
        </span>
        <span class="text-sm font-medium tracking-wide text-white/55">{{ $subtitulo }}</span>
    </div>
</div>
