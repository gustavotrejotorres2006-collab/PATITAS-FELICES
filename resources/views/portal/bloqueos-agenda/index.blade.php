@extends('layouts.portal')

@section('title', 'Bloqueos de agenda')
@section('portal-section', 'Equipo')
@section('page-heading', 'Bloqueos de agenda')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.profesionales.index') }}" class="font-semibold text-primary">Profesionales</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Bloqueos de agenda</span>
    </nav>
@endsection

@section('portal-header-actions')
    <a href="{{ route('portal.bloqueos-agenda.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
        Nuevo bloqueo
    </a>
@endsection

@section('content')
    @php
        $hayFiltros = $profesionalFiltro !== null || $vigencia !== 'vigentes';
        $claseFiltro = 'min-h-12 rounded-lg border border-outline-variant bg-surface-container-lowest px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
        $ahora = now();
    @endphp
    <section class="flex flex-col gap-5">
        @if (session('success'))
            <p role="status" class="rounded-lg border border-secondary/30 bg-secondary-container/30 px-4 py-3 text-sm font-semibold text-primary">{{ session('success') }}</p>
        @endif
        <div>
            <h2 class="text-2xl font-bold text-primary">Bloqueos y cierres</h2>
            <p class="mt-1 text-on-surface-variant">Bloquea la agenda de un profesional (vacaciones, capacitación) o cierra toda la clínica. Mientras un bloqueo esté vigente no se pueden agendar citas ni cirugías en ese horario.</p>
        </div>
        <form method="GET" action="{{ route('portal.bloqueos-agenda.index') }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <label for="filtro-profesional" class="sr-only">Profesional</label>
            <select id="filtro-profesional" name="profesional" class="{{ $claseFiltro }} flex-1">
                <option value="">Todos los profesionales y la clínica</option>
                <option value="clinica" @selected($profesionalFiltro === 'clinica')>Clínica (cierres generales)</option>
                @foreach ($profesionales as $profesional)
                    <option value="{{ $profesional->id }}" @selected($profesionalFiltro === (string) $profesional->id)>{{ $profesional->nombre }} {{ $profesional->apellido }}</option>
                @endforeach
            </select>
            <label for="filtro-vigencia" class="sr-only">Vigencia</label>
            <select id="filtro-vigencia" name="vigencia" class="{{ $claseFiltro }}">
                <option value="vigentes" @selected($vigencia === 'vigentes')>Vigentes y próximos</option>
                <option value="todos" @selected($vigencia === 'todos')>Todos, incluidos los vencidos</option>
            </select>
            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary hover:bg-primary">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                Filtrar
            </button>
            @if ($hayFiltros)
                <a href="{{ route('portal.bloqueos-agenda.index') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant px-4 py-3 font-semibold text-primary">Limpiar</a>
            @endif
        </form>

        <div class="overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            @forelse ($bloqueos as $bloqueo)
                @php
                    $alcanceBloqueo = $bloqueo->profesional === null
                        ? 'Toda la clínica'
                        : $bloqueo->profesional->nombre.' '.$bloqueo->profesional->apellido;
                    $vigenciaBloqueo = match (true) {
                        $bloqueo->fin->lte($ahora) => 'Vencido',
                        $bloqueo->inicio->lte($ahora) => 'En curso',
                        default => 'Próximo',
                    };
                @endphp
                <article class="flex flex-col gap-3 border-b border-outline-variant/40 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-col gap-1">
                        <h3 class="font-bold text-primary">{{ $alcanceBloqueo }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $bloqueo->inicio->format('d/m/Y H:i') }} – {{ $bloqueo->fin->format('d/m/Y H:i') }} · {{ $vigenciaBloqueo }}</p>
                        <span class="text-xs text-on-surface-variant">{{ $bloqueo->motivo ?? 'Sin motivo' }}@if ($bloqueo->creador) · Registrado por {{ $bloqueo->creador->name }}@endif</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('portal.bloqueos-agenda.edit', $bloqueo) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
                            Editar
                        </a>
                        <form method="POST" action="{{ route('portal.bloqueos-agenda.destroy', $bloqueo) }}" data-confirmacion="¿Eliminar el bloqueo de {{ $alcanceBloqueo }} del {{ $bloqueo->inicio->format('d/m/Y H:i') }}? Ese horario volverá a estar disponible en la agenda.">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-error/40 px-3 text-sm font-semibold text-error hover:bg-error/10">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">event_available</span>
                                Eliminar
                            </button>
                        </form>
                    </div>
                </article>
            @empty
                <div class="grid min-h-44 place-items-center px-6 py-10 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <span class="material-symbols-outlined text-4xl text-secondary" aria-hidden="true">event_busy</span>
                        <h3 class="font-bold text-primary">{{ $hayFiltros ? 'No encontramos bloqueos' : 'No hay bloqueos vigentes' }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $hayFiltros ? 'Prueba con otros filtros.' : 'Registra un bloqueo para reservar tiempo de un profesional o cerrar la clínica.' }}</p>
                    </div>
                </div>
            @endforelse
        </div>
        {{ $bloqueos->links() }}
    </section>
@endsection
