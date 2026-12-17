@extends('layouts.portal')

@section('title', 'Profesionales')
@section('page-heading', 'Profesionales')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Profesionales</span>
    </nav>
@endsection

@section('portal-header-actions')
    <a href="{{ route('portal.profesionales.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">person_add</span>
        Nuevo profesional
    </a>
@endsection

@section('content')
    <section class="flex flex-col gap-5">
        <x-alerta-exito />
        <div>
            <h2 class="text-2xl font-bold text-primary">Equipo veterinario</h2>
            <p class="mt-1 text-on-surface-variant">Consulta perfiles, especialidades y horarios de atención.</p>
        </div>

        <div class="flex flex-wrap gap-3">
            <x-buscador :ordenes="$ordenes ?? []" :orden="$orden ?? null" :accion="route('portal.profesionales.index')" id="profesionales" etiqueta="Buscar profesionales" placeholder="Nombre, cédula o teléfono" :valor="$search" :chips="$chips ?? []" :url-limpiar="$urlLimpiar ?? null" :total="$profesionales->total()" class="flex-1 basis-full">
                @isset($especialidades)
                    <x-slot:categorias>
                        <x-pildoras-filtro campo="especialidad_id" :opciones="$especialidades" :conteos="$conteoEspecialidades ?? null" etiqueta="Especialidades" />
                    </x-slot:categorias>
                    <x-slot:conservar>
                        <input type="hidden" name="especialidad_id" value="{{ request()->query('especialidad_id') }}">
                    </x-slot:conservar>
                @endisset
                <x-slot:filtros>
                    @isset($ordenes)
                        <x-filtro-select campo="estado" etiqueta="Estado" :opciones="['activo' => 'Activos', 'inactivo' => 'Inactivos']" todas="Activos e inactivos" />
                    @endisset
                </x-slot:filtros>
            </x-buscador>
            <a href="{{ route('portal.especialidades.index') }}" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full border border-outline-variant px-4 py-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">clinical_notes</span>
                Especialidades
            </a>
            <a href="{{ route('portal.bloqueos-agenda.index') }}" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full border border-outline-variant px-4 py-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">event_busy</span>
                Bloqueos de agenda
            </a>
        </div>

        <div class="tarjeta-bento overflow-hidden">
            @forelse ($profesionales as $profesional)
                <article class="grid gap-4 border-b border-outline-variant/40 px-5 py-4 last:border-b-0 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1.3fr)_auto] md:items-center">
                    <div class="flex flex-col gap-1">
                        <a href="{{ route('portal.profesionales.show', $profesional) }}" class="area-tactil font-bold text-primary hover:underline">{{ $profesional->nombre }} {{ $profesional->apellido }}</a>
                        <span class="text-sm text-on-surface-variant">{{ $profesional->cedula_profesional ?: 'Sin cédula registrada' }}</span>
                    </div>
                    <div class="flex flex-col gap-2">
                        <div class="flex flex-wrap gap-2">
                            @forelse ($profesional->especialidades as $especialidad)
                                <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-primary">{{ $especialidad->nombre }}</span>
                            @empty
                                <span class="text-sm text-on-surface-variant">Sin especialidades</span>
                            @endforelse
                        </div>
                        <span class="text-xs text-on-surface-variant">{{ $profesional->citas_count }} citas registradas</span>
                    </div>
                    <div class="flex items-center gap-2">
                        @include('portal.profesionales.partials.estado-agenda', ['profesional' => $profesional])
                        <a href="{{ route('portal.profesionales.edit', $profesional) }}" class="inline-flex min-h-10 items-center gap-2 rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
                            Editar
                        </a>
                    </div>
                </article>
            @empty
                <div class="grid min-h-48 place-items-center px-6 py-10 text-center">
                    <div class="flex max-w-md flex-col items-center gap-3">
                        <span class="material-symbols-outlined text-4xl text-secondary" aria-hidden="true">medical_services</span>
                        <h3 class="font-bold text-primary">{{ $search !== '' ? 'No encontramos profesionales' : 'Aún no hay profesionales' }}</h3>
                        <p class="text-sm leading-6 text-on-surface-variant">{{ $search !== '' ? 'Prueba con otro nombre, cédula o teléfono.' : 'Registra al equipo para asignar especialidades y horarios.' }}</p>
                    </div>
                </div>
            @endforelse
        </div>

        {{ $profesionales->links() }}
    </section>
@endsection
