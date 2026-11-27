@extends('layouts.portal')

@section('title', 'Editar bloqueo')
@section('portal-section', 'Equipo')
@section('page-heading', 'Editar bloqueo de agenda')

@php
    $alcanceBloqueo = $bloqueo->profesional === null
        ? 'Toda la clínica'
        : $bloqueo->profesional->nombre.' '.$bloqueo->profesional->apellido;
    $claseEnlace = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low';
@endphp

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.bloqueos-agenda.index') }}" class="font-semibold text-primary">Bloqueos de agenda</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $alcanceBloqueo }}</span>
    </nav>
@endsection

@section('content')
    <div class="mx-auto flex max-w-4xl flex-col gap-6">
        @if (session('success'))
            <p role="status" class="rounded-lg border border-secondary/30 bg-secondary-container/30 px-4 py-3 text-sm font-semibold text-primary">{{ session('success') }}</p>
        @endif

        <section aria-labelledby="titulo-afectaciones" class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
            <div>
                <h2 id="titulo-afectaciones" class="text-xl font-bold text-primary">Citas y cirugías afectadas</h2>
                <p class="mt-1 text-sm text-on-surface-variant">Estaban agendadas antes del bloqueo y se cruzan con su horario. El bloqueo no las cancela: reprográmalas o cancélalas según corresponda.</p>
            </div>

            @if ($afectaciones['total_citas'] === 0 && $afectaciones['total_cirugias'] === 0)
                <p class="rounded-lg bg-surface-container-low px-4 py-3 text-sm font-semibold text-primary">No hay citas ni cirugías agendadas en este horario.</p>
            @else
                <div class="flex flex-col gap-2">
                    <h3 class="font-semibold text-primary">Citas ({{ $afectaciones['total_citas'] }})</h3>
                    @if ($afectaciones['total_citas'] > $afectaciones['citas']->count())
                        <p class="text-sm text-on-surface-variant">Se muestran las primeras {{ $afectaciones['citas']->count() }}.</p>
                    @endif
                    @forelse ($afectaciones['citas'] as $cita)
                        <article class="flex flex-col gap-3 rounded-xl border border-outline-variant/40 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex flex-col gap-1">
                                <p class="font-semibold text-primary">{{ $cita->inicio->format('d/m/Y H:i') }} – {{ $cita->fin->format('H:i') }} · {{ $cita->mascota?->nombre ?? 'Mascota no disponible' }}</p>
                                <p class="text-sm text-on-surface-variant">
                                    Propietario: {{ $cita->propietario ? $cita->propietario->nombre.' '.$cita->propietario->apellido : 'No registrado' }}
                                    · Profesional: {{ $cita->profesional ? $cita->profesional->nombre.' '.$cita->profesional->apellido : 'No asignado' }}
                                    · {{ $cita->etiquetaEstado() }}
                                </p>
                            </div>
                            @if ($cita->estaAbierta())
                                <a href="{{ route('portal.citas.reprogramar', $cita) }}" class="{{ $claseEnlace }}">
                                    <span class="material-symbols-outlined text-lg" aria-hidden="true">schedule</span>
                                    Reprogramar cita
                                </a>
                            @endif
                        </article>
                    @empty
                        <p class="text-sm text-on-surface-variant">Ninguna cita afectada.</p>
                    @endforelse
                </div>

                <div class="flex flex-col gap-2">
                    <h3 class="font-semibold text-primary">Cirugías programadas ({{ $afectaciones['total_cirugias'] }})</h3>
                    @if ($afectaciones['total_cirugias'] > $afectaciones['cirugias']->count())
                        <p class="text-sm text-on-surface-variant">Se muestran las primeras {{ $afectaciones['cirugias']->count() }}.</p>
                    @endif
                    @forelse ($afectaciones['cirugias'] as $cirugia)
                        <article class="flex flex-col gap-3 rounded-xl border border-outline-variant/40 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex flex-col gap-1">
                                <p class="font-semibold text-primary">{{ $cirugia->programada_at->format('d/m/Y H:i') }} – {{ $cirugia->programada_at->copy()->addMinutes($cirugia->duracion_minutos)->format('H:i') }} · {{ $cirugia->atencion?->mascota?->nombre ?? 'Mascota no disponible' }}</p>
                                <p class="text-sm text-on-surface-variant">
                                    Propietario: {{ $cirugia->propietario ? $cirugia->propietario->nombre.' '.$cirugia->propietario->apellido : 'No registrado' }}
                                    · Cirujano: {{ $cirugia->cirujano ? $cirugia->cirujano->nombre.' '.$cirugia->cirujano->apellido : 'No asignado' }}
                                    · Anestesiólogo: {{ $cirugia->anestesiologo ? $cirugia->anestesiologo->nombre.' '.$cirugia->anestesiologo->apellido : 'No asignado' }}
                                    · {{ $cirugia->espacio?->nombre ?? 'Quirófano no disponible' }}
                                </p>
                            </div>
                            <a href="{{ route('portal.hospitalizaciones.index') }}" class="{{ $claseEnlace }}">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">local_hospital</span>
                                Ver tablero de quirófano
                            </a>
                        </article>
                    @empty
                        <p class="text-sm text-on-surface-variant">Ninguna cirugía afectada.</p>
                    @endforelse
                </div>
            @endif
        </section>

        <section class="flex flex-col gap-6">
            <div>
                <h2 class="text-2xl font-bold text-primary">Editar bloqueo</h2>
                <p class="mt-1 text-on-surface-variant">Al guardar se recalculan las citas y cirugías afectadas.</p>
            </div>
            <form method="POST" action="{{ route('portal.bloqueos-agenda.update', $bloqueo) }}" class="flex flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
                @csrf
                @method('PUT')
                @include('portal.bloqueos-agenda.partials.form')
                <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                    <a href="{{ route('portal.bloqueos-agenda.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 font-semibold text-primary hover:bg-surface-container-low">Volver al listado</a>
                    <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary">Guardar cambios</button>
                </div>
            </form>
            <form method="POST" action="{{ route('portal.bloqueos-agenda.destroy', $bloqueo) }}" data-confirmacion="¿Eliminar este bloqueo de {{ $alcanceBloqueo }}? Ese horario volverá a estar disponible en la agenda." class="flex justify-end">
                @csrf
                @method('DELETE')
                <button type="submit" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-error/40 px-4 font-semibold text-error hover:bg-error/10">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">event_available</span>
                    Eliminar bloqueo
                </button>
            </form>
        </section>
    </div>
@endsection
