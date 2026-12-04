@extends('layouts.portal')

@section('title', 'Reprogramar cirugía')
@section('portal-section', 'Atención clínica')
@section('page-heading', 'Reprogramar una cirugía')
@section('meta-description', 'Cambia el horario, el quirófano o los profesionales de una cirugía programada.')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 flex items-center gap-2 text-sm text-on-surface-variant">
        <a href="{{ route('portal.hospitalizaciones.index') }}" class="font-semibold text-primary underline">Quirófano y hospitalización</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Reprogramar cirugía</span>
    </nav>
@endsection

@section('content')
    @php
        $claseCampo = 'min-h-12 w-full rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30 aria-invalid:border-error';
        $claseLeyenda = 'flex items-center gap-3 text-base font-bold text-primary';
        $clasePaso = 'flex min-w-0 flex-col gap-4 rounded-xl border border-outline-variant/50 p-4 sm:p-5';
        $etiquetasEstadoQuirofano = ['disponible' => 'Disponible', 'ocupado' => 'Ocupado', 'limpieza' => 'En limpieza'];

        $espacioSeleccionado = (string) old('espacio_id', $cirugia->espacio_id);
        $cirujanoSeleccionado = (string) old('cirujano_id', $cirugia->cirujano_id);
        $anestesiologoSeleccionado = (string) old('anestesiologo_id', $cirugia->anestesiologo_id);
        $inicioAnterior = is_scalar(old('programada_at')) ? (string) old('programada_at') : '';
        $duracionSeleccionada = old('duracion_minutos', $cirugia->duracion_minutos);
        $nombreCompleto = fn ($persona): string => $persona ? trim($persona->nombre.' '.$persona->apellido) : 'Sin asignar';
    @endphp

    <div class="flex max-w-4xl flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-8">
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section aria-labelledby="titulo-cirugia-actual" class="{{ $clasePaso }} bg-surface-container-low">
            <h2 id="titulo-cirugia-actual" class="{{ $claseLeyenda }}">Cirugía actual</h2>
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Folio</dt>
                    <dd class="font-semibold text-on-surface">{{ $cirugia->folio }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Mascota</dt>
                    <dd class="font-semibold text-on-surface">{{ $cirugia->atencion->mascota->nombre }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Propietario</dt>
                    <dd class="font-semibold text-on-surface">{{ $cirugia->propietario ? $nombreCompleto($cirugia->propietario) : 'Sin propietario' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Fecha y hora</dt>
                    <dd class="font-semibold text-on-surface">{{ $cirugia->programada_at->format('d/m/Y H:i') }} · {{ $cirugia->duracion_minutos }} minutos</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Quirófano</dt>
                    <dd class="font-semibold text-on-surface">{{ $cirugia->espacio->nombre }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Profesionales</dt>
                    <dd class="font-semibold text-on-surface">
                        Cirujano: {{ $nombreCompleto($cirugia->cirujano) }}
                        <span class="block">Anestesiólogo: {{ $nombreCompleto($cirugia->anestesiologo) }}</span>
                    </dd>
                </div>
            </dl>
            <p class="text-xs leading-5 text-on-surface-variant">El nuevo horario debe respetar la jornada de ambos profesionales y 90 minutos de separación con otras cirugías y citas. El horario actual de esta cirugía no cuenta como ocupado.</p>
        </section>

        <form method="POST" action="{{ route('portal.cirugias.reprogramar.update', $cirugia) }}" data-confirmacion="¿Reprogramar la cirugía {{ $cirugia->folio }} al nuevo horario?" class="flex flex-col gap-6">
            @csrf

            <fieldset class="{{ $clasePaso }}">
                <legend class="{{ $claseLeyenda }} px-1">Quirófano y horario</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-2 sm:col-span-2">
                        <label for="espacio_id" class="text-sm font-semibold text-primary">Quirófano <span aria-hidden="true">*</span></label>
                        <select id="espacio_id" name="espacio_id" required aria-describedby="ayuda-espacio @error('espacio_id') espacio_id-error @enderror" @error('espacio_id') aria-invalid="true" @enderror class="{{ $claseCampo }}">
                            <option value="">Selecciona un quirófano</option>
                            @foreach ($quirofanos as $quirofano)
                                <option value="{{ $quirofano->id }}" @selected($espacioSeleccionado === (string) $quirofano->id)>{{ $quirofano->nombre }} · {{ $etiquetasEstadoQuirofano[$quirofano->estado] ?? ucfirst($quirofano->estado) }}</option>
                            @endforeach
                        </select>
                        <p id="ayuda-espacio" class="text-xs leading-5 text-on-surface-variant">El estado mostrado es el actual; para cerrar la cirugía el quirófano deberá estar disponible y desinfectado.</p>
                        @error('espacio_id') <p id="espacio_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="programada_at" class="text-sm font-semibold text-primary">Nueva fecha y hora <span aria-hidden="true">*</span></label>
                        <input id="programada_at" name="programada_at" type="datetime-local" value="{{ $inicioAnterior }}" min="{{ now()->format('Y-m-d\TH:i') }}" required @error('programada_at') aria-invalid="true" aria-describedby="programada_at-error" @enderror class="{{ $claseCampo }}">
                        @error('programada_at') <p id="programada_at-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="duracion_minutos" class="text-sm font-semibold text-primary">Duración (minutos) <span aria-hidden="true">*</span></label>
                        <input id="duracion_minutos" name="duracion_minutos" type="number" value="{{ $duracionSeleccionada }}" min="15" max="720" step="15" required @error('duracion_minutos') aria-invalid="true" aria-describedby="duracion_minutos-error" @enderror class="{{ $claseCampo }}">
                        @error('duracion_minutos') <p id="duracion_minutos-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            <fieldset class="{{ $clasePaso }}">
                <legend class="{{ $claseLeyenda }} px-1">Profesionales</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <label for="cirujano_id" class="text-sm font-semibold text-primary">Cirujano <span aria-hidden="true">*</span></label>
                        <select id="cirujano_id" name="cirujano_id" required @error('cirujano_id') aria-invalid="true" aria-describedby="cirujano_id-error" @enderror class="{{ $claseCampo }}">
                            <option value="">Selecciona un profesional</option>
                            @foreach ($profesionales as $profesional)
                                <option value="{{ $profesional->id }}" @selected($cirujanoSeleccionado === (string) $profesional->id)>{{ $nombreCompleto($profesional) }}</option>
                            @endforeach
                        </select>
                        @error('cirujano_id') <p id="cirujano_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="anestesiologo_id" class="text-sm font-semibold text-primary">Anestesiólogo <span aria-hidden="true">*</span></label>
                        <select id="anestesiologo_id" name="anestesiologo_id" required @error('anestesiologo_id') aria-invalid="true" aria-describedby="anestesiologo_id-error" @enderror class="{{ $claseCampo }}">
                            <option value="">Selecciona un profesional distinto</option>
                            @foreach ($profesionales as $profesional)
                                <option value="{{ $profesional->id }}" @selected($anestesiologoSeleccionado === (string) $profesional->id)>{{ $nombreCompleto($profesional) }}</option>
                            @endforeach
                        </select>
                        @error('anestesiologo_id') <p id="anestesiologo_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            <fieldset class="{{ $clasePaso }}">
                <legend class="{{ $claseLeyenda }} px-1">Consentimiento</legend>
                <label class="flex items-start gap-3 rounded-xl bg-surface-container-low p-3 text-sm text-on-surface">
                    <input type="checkbox" name="consentimiento_firmado" value="1" @checked(old('consentimiento_firmado')) required @error('consentimiento_firmado') aria-invalid="true" @enderror class="mt-0.5 size-4 accent-primary">
                    <span>Confirmo que el propietario conoce el nuevo horario, firmó el consentimiento y que el documento fue verificado.</span>
                </label>
                @error('consentimiento_firmado') <p class="text-sm text-error">{{ $message }}</p> @enderror
            </fieldset>

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary-container px-5 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-wait disabled:opacity-70">
                    <span class="material-symbols-outlined text-xl" aria-hidden="true">event_available</span>
                    Reprogramar cirugía
                </button>
                <a href="{{ route('portal.hospitalizaciones.index') }}" class="min-h-11 content-center rounded-lg px-5 py-2 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Volver al tablero
                </a>
            </div>
        </form>
    </div>
@endsection
