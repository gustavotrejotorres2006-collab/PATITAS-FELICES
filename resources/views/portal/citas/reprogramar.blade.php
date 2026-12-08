@extends('layouts.portal')

@section('title', 'Reprogramar cita')
@section('portal-section', 'Atención médica')
@section('page-heading', 'Reprogramar una cita')
@section('meta-description', 'Cambia la fecha, la hora o el profesional de una cita de la agenda veterinaria.')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 flex items-center gap-2 text-sm text-on-surface-variant">
        <a href="{{ route('portal.citas.index') }}" class="font-semibold text-primary underline">Agenda de citas</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Reprogramar cita</span>
    </nav>
@endsection

@section('content')
    @php
        $claseCampo = 'min-h-12 w-full rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30 disabled:cursor-not-allowed disabled:bg-surface-container-low disabled:text-on-surface-variant aria-invalid:border-error';
        $claseLeyenda = 'flex items-center gap-3 text-base font-bold text-primary';
        $clasePaso = 'flex min-w-0 flex-col gap-4 rounded-xl border border-outline-variant/50 p-4 sm:p-5';
        $claseBotonSecundario = 'inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary';

        $referenciaCita = $cita->folio ?: "de {$cita->mascota->nombre} del {$cita->inicio->format('d/m/Y H:i')}";
        $profesionalSeleccionado = (string) old('profesional_id', $cita->profesional_id);
        $inicioAnterior = is_scalar(old('inicio')) ? (string) old('inicio') : '';
        $fechaConsulta = preg_match('/^(\d{4}-\d{2}-\d{2})T\d{2}:\d{2}/', $inicioAnterior, $partesInicio) ? $partesInicio[1] : '';
        $totalActual = $cita->servicios->sum(fn ($servicio) => (float) $servicio->pivot->precio);
        $duracionActual = (int) $cita->servicios->sum(fn ($servicio) => (int) $servicio->pivot->duracion_minutos);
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

        <section aria-labelledby="titulo-cita-actual" class="{{ $clasePaso }} bg-surface-container-low">
            <h2 id="titulo-cita-actual" class="{{ $claseLeyenda }}">Cita actual</h2>
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Folio</dt>
                    <dd class="font-semibold text-on-surface">{{ $cita->folio }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Estado</dt>
                    <dd class="font-semibold text-on-surface">{{ $cita->etiquetaEstado() }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Mascota</dt>
                    <dd class="font-semibold text-on-surface">{{ $cita->mascota->nombre }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Propietario</dt>
                    <dd class="font-semibold text-on-surface">{{ $cita->propietario ? trim($cita->propietario->nombre.' '.$cita->propietario->apellido) : 'Sin propietario' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Fecha y hora</dt>
                    <dd class="font-semibold text-on-surface">{{ $cita->inicio->format('d/m/Y H:i') }} a {{ $cita->fin->format('H:i') }}</dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Profesional</dt>
                    <dd class="font-semibold text-on-surface">{{ $cita->profesional ? trim($cita->profesional->nombre.' '.$cita->profesional->apellido) : 'Sin asignar' }}</dd>
                </div>
                <div class="min-w-0 sm:col-span-2">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Servicios</dt>
                    <dd class="font-semibold text-on-surface">
                        {{ $cita->servicios->pluck('nombre')->join(', ') ?: 'Sin servicios' }}
                        <span class="block text-xs font-normal text-on-surface-variant">Duración: {{ $duracionActual }} min · Total actual: ${{ number_format($totalActual, 2) }}</span>
                    </dd>
                </div>
            </dl>
            <p class="text-xs leading-5 text-on-surface-variant">Al reprogramar se recalculan la duración y los precios con el catálogo vigente; las citas fuera del horario regular de 8:00 a 20:00 incluyen un recargo del 30%.</p>
            @if ($cita->estado === 'confirmada')
                <p class="rounded-lg bg-secondary-container/40 px-4 py-3 text-sm font-semibold text-on-secondary-container">La cita está confirmada: al reprogramarla volverá a quedar pendiente y deberás confirmarla de nuevo con el cliente.</p>
            @endif
        </section>

        @if ($serviciosNoDisponibles || $cita->servicios->isEmpty())
            <div role="alert" class="rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
                Uno o más servicios de la cita ya no están disponibles. Cancela esta cita y agenda una nueva.
            </div>
            <div>
                <a href="{{ route('portal.citas.index') }}" class="{{ $claseBotonSecundario }}">Volver a la agenda</a>
            </div>
        @else
            <form id="form-reprogramar" method="POST" action="{{ route('portal.citas.reprogramar.update', $cita) }}" data-confirmacion="¿Reprogramar la cita {{ $referenciaCita }} al nuevo horario?" class="flex flex-col gap-6">
                @csrf
                @method('PATCH')

                <fieldset class="{{ $clasePaso }}">
                    <legend class="{{ $claseLeyenda }} px-1">Profesional</legend>
                    <div class="flex flex-col gap-2">
                        <label for="profesional_id" class="text-sm font-semibold text-primary">Profesional <span aria-hidden="true">*</span></label>
                        <select id="profesional_id" name="profesional_id" required @error('profesional_id') aria-invalid="true" aria-describedby="profesional_id-error" @enderror class="{{ $claseCampo }}">
                            <option value="">Selecciona un profesional</option>
                            @foreach ($profesionales as $profesional)
                                <option value="{{ $profesional->id }}" @selected($profesionalSeleccionado === (string) $profesional->id)>{{ trim($profesional->nombre.' '.$profesional->apellido) }}</option>
                            @endforeach
                        </select>
                        @error('profesional_id') <p id="profesional_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                </fieldset>

                {{--
                    Nueva fecha y hora. La consulta de horarios es una mejora progresiva: el bloque
                    permanece oculto sin JS y «inicio» se captura a mano (el backend valida la agenda).
                --}}
                <fieldset id="paso-horario" class="{{ $clasePaso }}"
                    data-url-horarios="{{ route('portal.citas.horarios-disponibles') }}"
                    data-servicios="{{ $cita->servicios->pluck('id')->join(',') }}"
                    data-mascota-id="{{ $cita->mascota_id }}"
                    data-cita-id="{{ $cita->id }}">
                    <legend class="{{ $claseLeyenda }} px-1">Nueva fecha y hora</legend>

                    <div id="consulta-horarios" class="flex flex-col gap-3" hidden>
                        <div class="flex flex-col gap-2">
                            <label for="fecha_horarios" class="text-sm font-semibold text-primary">Día de la cita</label>
                            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                                <input id="fecha_horarios" type="date" value="{{ $fechaConsulta }}" min="{{ now()->format('Y-m-d') }}" aria-describedby="ayuda-horarios estado-horarios" class="{{ $claseCampo }} sm:min-w-0 sm:flex-1 sm:basis-48">
                                <button id="consultar-horarios" type="button" aria-controls="horarios-disponibles" class="{{ $claseBotonSecundario }}">
                                    <span class="material-symbols-outlined text-xl" aria-hidden="true">schedule</span>
                                    Consultar horarios
                                </button>
                            </div>
                            <p id="ayuda-horarios" class="text-xs leading-5 text-on-surface-variant">Elige profesional y día; luego selecciona un horario para rellenar la fecha y hora de inicio. El horario actual de esta cita no cuenta como ocupado.</p>
                        </div>
                        <p id="estado-horarios" aria-live="polite" class="text-sm text-on-surface-variant empty:hidden"></p>
                        <div id="horarios-disponibles" role="group" aria-label="Horarios disponibles" class="flex flex-wrap gap-2 empty:hidden"></div>
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="inicio" class="text-sm font-semibold text-primary">Fecha y hora de inicio <span aria-hidden="true">*</span></label>
                        <input id="inicio" name="inicio" type="datetime-local" value="{{ $inicioAnterior }}" min="{{ now()->format('Y-m-d\TH:i') }}" required @error('inicio') aria-invalid="true" aria-describedby="inicio-error" @enderror class="{{ $claseCampo }}">
                        @error('inicio') <p id="inicio-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                </fieldset>

                <fieldset class="{{ $clasePaso }}">
                    <legend class="{{ $claseLeyenda }} px-1">Motivo</legend>
                    <div class="flex flex-col gap-2">
                        <label for="motivo_reprogramacion" class="text-sm font-semibold text-primary">Motivo de la reprogramación</label>
                        <textarea id="motivo_reprogramacion" name="motivo_reprogramacion" rows="3" maxlength="500" aria-describedby="ayuda-motivo @error('motivo_reprogramacion') motivo_reprogramacion-error @enderror" @error('motivo_reprogramacion') aria-invalid="true" @enderror class="{{ $claseCampo }}">{{ old('motivo_reprogramacion') }}</textarea>
                        <p id="ayuda-motivo" class="text-xs leading-5 text-on-surface-variant">Opcional. Queda registrado en la auditoría (máximo 500 caracteres).</p>
                        @error('motivo_reprogramacion') <p id="motivo_reprogramacion-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                </fieldset>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary-container px-5 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-wait disabled:opacity-70">
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">event_available</span>
                        Reprogramar cita
                    </button>
                    <a href="{{ route('portal.citas.index') }}" class="min-h-11 content-center rounded-lg px-5 py-2 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Volver a la agenda
                    </a>
                </div>
            </form>

            @include('portal.citas.partials.consulta-horarios-script')

            <script nonce="{{ Vite::cspNonce() }}">
                (() => {
                    const pasoHorario = document.getElementById('paso-horario');
                    const selectProfesional = document.getElementById('profesional_id');
                    const serviciosCita = (pasoHorario.dataset.servicios || '').split(',').filter(Boolean);

                    const consultaHorarios = window.crearConsultaHorarios({
                        bloque: document.getElementById('consulta-horarios'),
                        inputFecha: document.getElementById('fecha_horarios'),
                        boton: document.getElementById('consultar-horarios'),
                        estado: document.getElementById('estado-horarios'),
                        lista: document.getElementById('horarios-disponibles'),
                        inputInicio: document.getElementById('inicio'),
                        url: pasoHorario.dataset.urlHorarios,
                        mensajeSinHorarios: 'No hay horarios disponibles ese día para el profesional elegido.',
                        construirConsulta: () => {
                            const faltantes = selectProfesional.value ? [] : ['elegir un profesional'];
                            const parametros = [
                                ['profesional_id', selectProfesional.value],
                                ['mascota_id', pasoHorario.dataset.mascotaId],
                                ['excluir_cita_id', pasoHorario.dataset.citaId],
                                ...serviciosCita.map((servicioId) => ['servicios[]', servicioId]),
                            ];

                            return { faltantes, parametros };
                        },
                    });

                    selectProfesional.addEventListener('change', consultaHorarios.invalidar);
                    consultaHorarios.activar();
                })();
            </script>
        @endif
    </div>
@endsection
