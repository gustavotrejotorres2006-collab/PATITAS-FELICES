@extends('layouts.portal')

@section('title', 'Expedientes clínicos')
@section('portal-section', 'Módulo médico')
@section('page-heading', 'Expedientes clínicos')
@section('meta-description', 'Busca y consulta los expedientes clínicos de las atenciones que registraste.')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.atenciones.index') }}" class="font-semibold text-primary">Atención clínica</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Expedientes</span>
    </nav>
@endsection

@section('content')
    @php
        $hayFiltros = $filtros['mascota'] !== ''
            || $filtros['propietario'] !== ''
            || $filtros['desde'] !== null
            || $filtros['hasta'] !== null
            || $filtros['estado'] !== 'todas';
        $claseFiltro = 'min-h-12 w-full rounded-lg border border-outline-variant bg-surface-container-lowest px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    @endphp
    <section class="flex flex-col gap-5">
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div>
            <h2 class="text-2xl font-bold text-primary">Mis expedientes</h2>
            <p class="mt-1 max-w-3xl text-on-surface-variant">Solo se muestran las atenciones registradas con tu perfil. Los expedientes son confidenciales y no se pueden eliminar.</p>
        </div>

        <form method="GET" action="{{ route('portal.atenciones.expedientes') }}" role="search" aria-label="Buscar expedientes" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <div class="flex flex-col gap-1">
                <label for="filtro-mascota" class="text-sm font-semibold text-on-surface-variant">Mascota</label>
                <input id="filtro-mascota" name="mascota" type="search" value="{{ $filtros['mascota'] }}" maxlength="100" placeholder="Nombre o código" class="{{ $claseFiltro }}">
            </div>
            <div class="flex flex-col gap-1">
                <label for="filtro-propietario" class="text-sm font-semibold text-on-surface-variant">Propietario</label>
                <input id="filtro-propietario" name="propietario" type="search" value="{{ $filtros['propietario'] }}" maxlength="100" placeholder="Nombre o apellido" class="{{ $claseFiltro }}">
            </div>
            <div class="flex flex-col gap-1">
                <label for="filtro-estado" class="text-sm font-semibold text-on-surface-variant">Estado</label>
                <select id="filtro-estado" name="estado" class="{{ $claseFiltro }}">
                    <option value="todas" @selected($filtros['estado'] === 'todas')>Abiertas y cerradas</option>
                    <option value="abierta" @selected($filtros['estado'] === 'abierta')>Solo abiertas</option>
                    <option value="cerrada" @selected($filtros['estado'] === 'cerrada')>Solo cerradas</option>
                </select>
            </div>
            <div class="flex flex-col gap-1">
                <label for="filtro-desde" class="text-sm font-semibold text-on-surface-variant">Desde</label>
                <input id="filtro-desde" name="desde" type="date" value="{{ $filtros['desde']?->format('Y-m-d') }}" class="{{ $claseFiltro }}">
            </div>
            <div class="flex flex-col gap-1">
                <label for="filtro-hasta" class="text-sm font-semibold text-on-surface-variant">Hasta</label>
                <input id="filtro-hasta" name="hasta" type="date" value="{{ $filtros['hasta']?->format('Y-m-d') }}" class="{{ $claseFiltro }}">
            </div>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <button type="submit" class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary hover:bg-primary">
                    <span class="material-symbols-outlined" aria-hidden="true">search</span>
                    Buscar
                </button>
                @if ($hayFiltros)
                    <a href="{{ route('portal.atenciones.expedientes') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant px-4 py-3 font-semibold text-primary">Limpiar</a>
                @endif
            </div>
        </form>

        <div class="overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            @forelse ($atenciones as $atencion)
                <article class="flex flex-col gap-3 border-b border-outline-variant/40 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-col gap-1">
                        <p class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">{{ $atencion->folio }} · Cita {{ $atencion->cita?->folio ?? 'sin cita' }}</p>
                        <h3 class="font-bold text-primary">{{ $atencion->mascota->nombre }} <span class="font-normal text-on-surface-variant">({{ $atencion->mascota->codigo }})</span></h3>
                        <p class="text-sm text-on-surface-variant">
                            {{ ucfirst($atencion->mascota->especie) }} ·
                            {{ $atencion->propietario ? trim($atencion->propietario->nombre.' '.$atencion->propietario->apellido) : 'Sin propietario' }}
                        </p>
                        <p class="text-sm text-on-surface">{{ $atencion->fecha_atencion->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($atencion->estado === 'cerrada')
                            <span class="inline-flex rounded-full bg-surface-container-high px-2.5 py-1 text-xs font-semibold text-on-surface-variant">Cerrada</span>
                        @else
                            <span class="inline-flex rounded-full bg-secondary-container px-2.5 py-1 text-xs font-semibold text-on-secondary-container">Abierta</span>
                        @endif
                        <a href="{{ route('portal.atenciones.show', $atencion) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                            Ver expediente
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                        </a>
                    </div>
                </article>
            @empty
                <div class="grid min-h-44 place-items-center px-6 py-10 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <span class="material-symbols-outlined text-4xl text-secondary" aria-hidden="true">clinical_notes</span>
                        <h3 class="font-bold text-primary">{{ $hayFiltros ? 'No encontramos expedientes' : 'Aún no tienes expedientes' }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $hayFiltros ? 'Prueba con otros filtros.' : 'Los expedientes aparecerán aquí cuando registres atenciones.' }}</p>
                    </div>
                </div>
            @endforelse
        </div>
        {{ $atenciones->links() }}
    </section>
@endsection
