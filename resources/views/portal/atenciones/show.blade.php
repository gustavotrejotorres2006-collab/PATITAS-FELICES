@extends('layouts.portal')

@section('title', 'Expediente clínico')
@section('portal-section', 'Módulo médico')
@section('page-heading', 'Expediente clínico')
@section('meta-description', 'Consulta el expediente médico, las notas y el historial de la mascota.')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 flex items-center gap-2 text-sm text-on-surface-variant">
        <a href="{{ route('portal.atenciones.expedientes') }}" class="font-semibold text-primary underline">Expedientes</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $atencion->folio }}</span>
    </nav>
@endsection

@section('content')
    <x-alerta-exito variante="destacada" class="mb-5" />
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="flex flex-col gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">{{ $atencion->folio }} · Cita {{ $atencion->cita?->folio ?? 'sin cita' }}</p>
                <h2 class="mt-2 text-2xl font-bold text-primary">{{ $atencion->mascota->nombre }}</h2>
                <p class="mt-1 text-sm text-on-surface-variant">
                    {{ ucfirst($atencion->mascota->especie) }} · {{ $atencion->propietario?->nombre ?? 'Sin propietario' }} · {{ $atencion->fecha_atencion->format('d/m/Y H:i') }}
                </p>
                @include('portal.atenciones.partials.aviso-alergias', ['alergias' => $atencion->mascota->alergiasActivas])
            </div>
            @if ($atencion->hospitalizacion_recomendada)
                <span class="inline-flex items-center gap-2 rounded-full bg-error-container px-3 py-2 text-sm font-semibold text-on-error-container">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">local_hospital</span>
                    Hospitalización recomendada
                </span>
            @endif
        </div>
        <div class="grid gap-4 border-t border-outline-variant/40 pt-5 sm:grid-cols-2">
            <div>
                <h3 class="text-sm font-bold text-primary">Motivo de consulta</h3>
                <p class="mt-1 text-sm leading-6 text-on-surface">{{ $atencion->motivo ?: 'Sin motivo registrado' }}</p>
            </div>
            <div>
                <h3 class="text-sm font-bold text-primary">Diagnóstico</h3>
                @foreach ($atencion->diagnosticos as $diagnostico)
                    <p class="mt-1 text-sm leading-6 text-on-surface">{{ $diagnostico->diagnostico?->nombre ?? $diagnostico->diagnostico_personalizado }}</p>
                    @if ($diagnostico->observaciones)
                        <p class="text-sm text-on-surface-variant">{{ $diagnostico->observaciones }}</p>
                    @endif
                @endforeach
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-4 border-t border-outline-variant/40 pt-5">
            @if ($atencion->estado === 'abierta')
                @php
                    $motivoBloqueoCierre = match (true) {
                        $atencion->tiene_hospitalizacion_internada => 'Da de alta la hospitalización antes de cerrar la atención.',
                        $atencion->tiene_cirugia_programada => 'Completa o cancela la cirugía programada antes de cerrar la atención.',
                        default => null,
                    };
                @endphp
                <div>
                    <h3 class="text-sm font-bold text-primary">Cierre de la atención</h3>
                    <p class="mt-1 text-sm text-on-surface-variant">Al cerrarla, el expediente queda en solo lectura: no admite notas, monitoreos, cirugías ni ingresos.</p>
                </div>
                @if ($motivoBloqueoCierre)
                    <div class="flex flex-col items-start gap-2">
                        <button type="button" disabled aria-describedby="motivo-bloqueo-cierre" class="min-h-11 cursor-not-allowed rounded-lg bg-surface-container px-5 py-2 text-sm font-semibold text-on-surface-variant">
                            Cerrar atención
                        </button>
                        <p id="motivo-bloqueo-cierre" class="text-sm text-on-surface-variant">{{ $motivoBloqueoCierre }}</p>
                    </div>
                @else
                    <form method="POST" action="{{ route('portal.atenciones.cerrar', $atencion) }}" data-confirmacion="¿Cerrar la atención {{ $atencion->folio }}? El expediente ya no admitirá nuevos registros y no se podrá reabrir.">
                        @csrf
                        <button type="submit" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary-container px-5 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">lock</span>
                            Cerrar atención
                        </button>
                    </form>
                @endif
            @else
                <p role="note" class="flex items-start gap-3 text-sm text-on-surface-variant">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">lock</span>
                    @if ($atencion->cerrada_at)
                        Cerrada el {{ $atencion->cerrada_at->format('d/m/Y H:i') }} por {{ $atencion->cerradaPor?->name ?? 'un usuario sin cuenta' }}.
                    @else
                        Atención cerrada.
                    @endif
                </p>
            @endif
        </div>
    </section>

    <section class="mt-6 grid gap-6 xl:grid-cols-2">
        <article class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
            <h2 class="text-lg font-bold text-primary">Signos vitales</h2>
            @forelse ($atencion->signosVitales as $signos)
                <dl class="mt-4 grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
                    @foreach ([
                        'Peso' => $signos->peso_kg ? $signos->peso_kg.' kg' : null,
                        'Temperatura' => $signos->temperatura_c ? $signos->temperatura_c.' °C' : null,
                        'Frecuencia cardiaca' => $signos->frecuencia_cardiaca ? $signos->frecuencia_cardiaca.' lpm' : null,
                        'Frecuencia respiratoria' => $signos->frecuencia_respiratoria ? $signos->frecuencia_respiratoria.' rpm' : null,
                        'Presión arterial' => $signos->presion_arterial,
                        'Condición corporal' => $signos->condicion_corporal,
                    ] as $label => $value)
                        @if ($value !== null)
                            <div>
                                <dt class="text-xs font-semibold text-on-surface-variant">{{ $label }}</dt>
                                <dd class="mt-1 font-semibold text-on-surface">{{ $value }}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
                @if ($signos->observaciones)
                    <p class="mt-4 text-sm leading-6 text-on-surface-variant">{{ $signos->observaciones }}</p>
                @endif
            @empty
                <p class="mt-2 text-sm text-on-surface-variant">No se registraron signos vitales.</p>
            @endforelse
        </article>

        <article class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
            <h2 class="text-lg font-bold text-primary">Vacunas aplicadas</h2>
            @forelse ($atencion->vacunaciones as $vacunacion)
                <div class="mt-3 flex items-start justify-between gap-3 rounded-xl bg-surface-container-low p-3">
                    <div>
                        <p class="font-semibold text-on-surface">{{ $vacunacion->vacuna->nombre }}</p>
                        <p class="mt-1 text-xs text-on-surface-variant">Aplicada el {{ $vacunacion->fecha_aplicacion->format('d/m/Y') }}</p>
                    </div>
                    <span class="rounded-full bg-secondary-container px-3 py-1 text-xs font-semibold text-on-secondary-container">Aplicada</span>
                </div>
            @empty
                <p class="mt-2 text-sm text-on-surface-variant">No se registraron vacunas aplicadas en esta consulta.</p>
            @endforelse
        </article>
    </section>

    <section class="mt-6 grid min-w-0 gap-6 xl:grid-cols-2">
        @include('portal.mascotas.partials.cartilla', [
            'mascota' => $atencion->mascota,
            'atencionEditable' => $atencion->estado === 'abierta' ? $atencion : null,
            'verDetalleClinico' => true,
        ])

        <article id="registrar-alergia" class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
            <h2 class="text-lg font-bold text-primary">Registrar alergia</h2>
            @if ($atencion->estado === 'abierta')
                <p class="mt-1 text-sm text-on-surface-variant">La alergia queda en la cartilla de {{ $atencion->mascota->nombre }} y se avisa en sus próximas atenciones.</p>
                <x-alerta-errores bag="alergia" :excepto="['sustancia', 'reaccion', 'severidad', 'observaciones']" class="mt-4" />
                <form method="POST" action="{{ route('portal.atenciones.alergias.store', $atencion) }}" class="mt-4 flex flex-col gap-4">
                    @csrf
                    <x-campo name="sustancia" label="Sustancia o alérgeno" bag="alergia" requerido>
                        <input id="sustancia" name="sustancia" value="{{ old('sustancia') }}" maxlength="255" required aria-describedby="sustancia-error" @error('sustancia', 'alergia') aria-invalid="true" @enderror class="min-h-11 w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30">
                    </x-campo>
                    <x-campo name="severidad" label="Severidad" bag="alergia">
                        <select id="severidad" name="severidad" aria-describedby="severidad-error" class="min-h-11 w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30">
                            <option value="">Sin especificar</option>
                            @foreach ($severidades as $severidad)
                                <option value="{{ $severidad }}" @selected(old('severidad') === $severidad)>{{ ucfirst($severidad) }}</option>
                            @endforeach
                        </select>
                    </x-campo>
                    <x-campo name="reaccion" label="Reacción observada" bag="alergia">
                        <textarea id="reaccion" name="reaccion" rows="2" maxlength="2000" aria-describedby="reaccion-error" class="w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-3 py-2 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30">{{ old('reaccion') }}</textarea>
                    </x-campo>
                    <x-campo name="observaciones" label="Observaciones" bag="alergia">
                        <textarea id="observaciones" name="observaciones" rows="2" maxlength="2000" aria-describedby="observaciones-error" class="w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-3 py-2 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30">{{ old('observaciones') }}</textarea>
                    </x-campo>
                    <x-boton class="w-fit text-sm">Registrar alergia</x-boton>
                </form>
            @else
                <p role="note" class="mt-3 flex items-start gap-3 rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">lock</span>
                    Esta atención está cerrada y no admite cambios en las alergias.
                </p>
            @endif
        </article>
    </section>

    <section class="mt-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold text-primary">Notas clínicas</h2>
                <p class="mt-1 text-sm text-on-surface-variant">Las notas se conservan en versiones consecutivas; no se pueden editar ni eliminar.</p>
            </div>
            <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $atencion->notas->count() }} {{ $atencion->notas->count() === 1 ? 'versión' : 'versiones' }}</span>
        </div>
        <div class="mt-5 flex flex-col gap-4">
            @foreach ($atencion->notas as $nota)
                <article class="rounded-xl border border-outline-variant/50 p-4">
                    <div class="flex flex-wrap justify-between gap-2">
                        <h3 class="font-semibold text-primary">Versión {{ $nota->version }}</h3>
                        <p class="text-xs text-on-surface-variant">{{ $nota->created_at->format('d/m/Y H:i') }} · {{ $nota->autor?->name ?? 'Usuario sin cuenta' }}</p>
                    </div>
                    <p class="mt-3 whitespace-pre-line text-sm leading-6 text-on-surface">{{ $nota->contenido }}</p>
                </article>
            @endforeach
        </div>
        @if ($atencion->estado === 'abierta')
        <form method="POST" action="{{ route('portal.atenciones.notas.store', $atencion) }}" class="mt-6 flex flex-col gap-4 border-t border-outline-variant/40 pt-5">
            @csrf
            <div class="flex flex-col gap-2">
                <label for="contenido" class="text-sm font-semibold text-primary">Agregar nota de seguimiento</label>
                <textarea id="contenido" name="contenido" rows="4" maxlength="10000" required class="rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30">{{ old('contenido') }}</textarea>
                @error('contenido') <p class="text-sm text-error">{{ $message }}</p> @enderror
            </div>
            <label class="flex min-h-12 items-start gap-3 rounded-lg bg-error-container/50 px-4 py-3 text-sm font-semibold text-on-error-container">
                <input type="hidden" name="hospitalizacion_recomendada" value="0">
                <input type="checkbox" name="hospitalizacion_recomendada" value="1" @checked(old('hospitalizacion_recomendada', $atencion->hospitalizacion_recomendada)) class="mt-0.5 size-4 accent-error">
                Mantener o activar recomendación de hospitalización
            </label>
            <button type="submit" class="min-h-11 w-fit rounded-lg bg-primary-container px-5 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                Agregar nueva versión
            </button>
        </form>
        @else
        <p role="note" class="mt-6 flex items-start gap-3 rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">lock</span>
            Esta atención está cerrada y no admite nuevas notas.
        </p>
        @endif
    </section>

    <section class="mt-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
        <h2 class="text-lg font-bold text-primary">Historial clínico de {{ $atencion->mascota->nombre }}</h2>
        @if ($hayMasHistorial)
            <p class="mt-2 text-sm text-on-surface-variant">Se muestran las {{ $historial->count() }} atenciones anteriores más recientes; hay registros más antiguos que no se muestran.</p>
        @endif
        @forelse ($historial as $registro)
            <article class="mt-3 rounded-xl bg-surface-container-low p-4">
                <div class="flex flex-wrap justify-between gap-2">
                    <p class="font-semibold text-on-surface">{{ $registro->fecha_atencion->format('d/m/Y H:i') }} · {{ $registro->folio }}</p>
                    @if ($registro->hospitalizacion_recomendada)
                        <span class="text-xs font-semibold text-error">Hospitalización recomendada</span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-on-surface-variant">Atendió: {{ trim(($registro->profesional?->nombre ?? '').' '.($registro->profesional?->apellido ?? '')) ?: 'Sin profesional asignado' }}</p>
                @if ($registro->notas->first())
                    <p class="mt-2 whitespace-pre-line text-sm leading-6 text-on-surface-variant">{{ $registro->notas->first()->contenido }}</p>
                @endif
            </article>
        @empty
            <p class="mt-2 text-sm text-on-surface-variant">Este es el primer registro del historial clínico.</p>
        @endforelse
    </section>
@endsection
