@extends('layouts.portal')

@section('title', 'Servicios')
@section('portal-section', 'Catálogo')
@section('page-heading', 'Servicios')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Servicios</span>
    </nav>
@endsection

@section('portal-header-actions')
    <a href="{{ route('portal.vacunas.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">vaccines</span>
        Vacunas
    </a>
    <a href="{{ route('portal.servicios.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
        Nuevo servicio
    </a>
@endsection

@section('content')
    @php
        $hayFiltros = $search !== '' || $categoriaId !== null || $estado !== 'todos';
        $claseFiltro = 'campo min-h-12 bg-surface-container-lowest px-4 py-3';
    @endphp
    <section class="flex flex-col gap-5">
        <x-alerta-exito />
        <div>
            <h2 class="text-2xl font-bold text-primary">Catálogo de servicios</h2>
            <p class="mt-1 text-on-surface-variant">Administra los servicios que se ofrecen en la agenda. Los servicios no se eliminan: desactívalos para conservar el historial de las citas. <a href="{{ route('portal.categorias-servicio.index') }}" class="font-semibold text-primary">Gestionar categorías</a>.</p>
        </div>
        <form method="GET" action="{{ route('portal.servicios.index') }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <label for="buscar-servicio" class="sr-only">Buscar servicios</label>
            <input id="buscar-servicio" name="buscar" type="search" value="{{ $search }}" maxlength="100" placeholder="Código o nombre del servicio" class="{{ $claseFiltro }} flex-1">
            <label for="filtro-categoria" class="sr-only">Categoría</label>
            <select id="filtro-categoria" name="categoria_id" class="{{ $claseFiltro }}">
                <option value="">Todas las categorías</option>
                @foreach ($categorias as $categoria)
                    <option value="{{ $categoria->id }}" @selected($categoriaId === $categoria->id)>{{ $categoria->nombre }}</option>
                @endforeach
            </select>
            <label for="filtro-estado" class="sr-only">Estado</label>
            <select id="filtro-estado" name="estado" class="{{ $claseFiltro }}">
                <option value="todos" @selected($estado === 'todos')>Activos e inactivos</option>
                <option value="activos" @selected($estado === 'activos')>Solo activos</option>
                <option value="inactivos" @selected($estado === 'inactivos')>Solo inactivos</option>
            </select>
            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary hover:bg-primary">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                Buscar
            </button>
            @if ($hayFiltros)
                <a href="{{ route('portal.servicios.index') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant px-4 py-3 font-semibold text-primary">Limpiar</a>
            @endif
        </form>

        <div class="overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            @forelse ($servicios as $servicio)
                <article class="flex flex-col gap-3 border-b border-outline-variant/40 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-col gap-1">
                        <h3 class="font-bold text-primary">{{ $servicio->nombre }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $servicio->codigo }} · {{ $servicio->categoria?->nombre ?? 'Sin categoría' }}{{ $servicio->esQuirurgico() ? ' (quirúrgico)' : '' }}</p>
                        <span class="text-xs text-on-surface-variant">{{ $servicio->duracion_minutos }} min · ${{ number_format((float) $servicio->precio, 2) }} · Usado en {{ $servicio->detalles_cita_count }} citas · {{ $servicio->activo ? 'Activo' : 'Inactivo' }}</span>
                    </div>
                    <a href="{{ route('portal.servicios.edit', $servicio) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
                        Editar
                    </a>
                </article>
            @empty
                <div class="grid min-h-44 place-items-center px-6 py-10 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <h3 class="font-bold text-primary">{{ $hayFiltros ? 'No encontramos servicios' : 'Aún no hay servicios' }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $hayFiltros ? 'Prueba con otros filtros.' : 'Registra servicios para ofrecerlos en la agenda.' }}</p>
                    </div>
                </div>
            @endforelse
        </div>
        {{ $servicios->links() }}
    </section>
@endsection
