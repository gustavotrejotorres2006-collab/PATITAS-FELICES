{{--
    Pestaña «Hospitalización»: ingreso de pacientes y pacientes internados con su monitoreo.

    Espera: `$admissionAttentions`, `$espaciosDisponibles`, `$hospitalizaciones` y `$esAdministrador`.
    Bolsas de errores: `ingreso` y `monitoreo`. Los campos ocultos `formulario`
    y `hospitalizacion_monitoreada` indican qué formulario repoblar tras un error.
--}}
@php
    $erroresMonitoreo = $errors->getBag('monitoreo');
    $repoblarIngreso = old('formulario') === 'ingreso';
    $hospitalizacionMonitoreadaConError = $erroresMonitoreo->any() ? (string) old('hospitalizacion_monitoreada') : '';
@endphp

<section aria-labelledby="admission-heading" class="tarjeta-bento p-5 sm:p-6">
    <h2 id="admission-heading" class="text-lg font-bold text-primary">Ingresar a hospitalización</h2>
    <p class="mt-1 text-sm leading-6 text-on-surface-variant">Solo se muestran atenciones con recomendación médica, nota previa y espacio disponible.</p>
    <x-alerta-errores bag="ingreso" :excepto="['atencion_id', 'espacio_id']" class="mt-4" />
    <form method="POST" action="{{ route('portal.hospitalizaciones.store') }}" class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-start">
        @csrf
        <input type="hidden" name="formulario" value="ingreso">
        <x-campo name="atencion_id" id="admission-atencion" label="Paciente y atención" bag="ingreso">
            <select id="admission-atencion" data-buscable name="atencion_id" required @error('atencion_id', 'ingreso') aria-invalid="true" aria-describedby="admission-atencion-error" @enderror class="campo w-full min-w-0 min-h-11 px-3">
                <option value="">Selecciona una atención recomendada</option>
                @foreach ($admissionAttentions as $attention)
                    <option value="{{ $attention->id }}" @selected($repoblarIngreso && old('atencion_id') == $attention->id)>
                        {{ $attention->mascota->nombre }} · {{ $attention->propietario->nombre }} · {{ $attention->folio }}
                    </option>
                @endforeach
            </select>
        </x-campo>
        <x-campo name="espacio_id" id="admission-space" label="Cama disponible" bag="ingreso">
            <select id="admission-space" name="espacio_id" required @error('espacio_id', 'ingreso') aria-invalid="true" aria-describedby="admission-space-error" @enderror class="campo w-full min-w-0 min-h-11 px-3">
                <option value="">Selecciona una cama</option>
                @foreach ($espaciosDisponibles->where('tipo', 'hospitalizacion') as $space)
                    <option value="{{ $space->id }}" @selected($repoblarIngreso && old('espacio_id') == $space->id)>{{ $space->nombre }}</option>
                @endforeach
            </select>
        </x-campo>
        <button type="submit" class="min-h-11 rounded-lg bg-primary px-4 py-2 text-sm font-bold text-on-primary hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary md:mt-7">
            Registrar ingreso
        </button>
    </form>
</section>

<section aria-labelledby="active-hospitalizations-heading" class="tarjeta-bento mt-8">
    <div class="border-b border-outline-variant/40 px-5 py-4 sm:px-6">
        <h2 id="active-hospitalizations-heading" class="text-lg font-bold text-primary">Pacientes hospitalizados</h2>
        <p class="mt-1 text-sm text-on-surface-variant">Cada monitoreo debe registrarse en intervalos de cuatro horas y agregar una nota al expediente.</p>
    </div>
    {{-- Errores de monitoreo que no se pueden asociar a un paciente de la lista. --}}
    @if ($erroresMonitoreo->any() && ! $hospitalizaciones->contains('id', (int) $hospitalizacionMonitoreadaConError))
        <x-alerta-errores bag="monitoreo" class="mx-5 mt-5 sm:mx-6" />
    @endif
    <div x-data="pildorasMas">
    @if ($hospitalizaciones->count() > 1)
        <div class="px-5 pt-5 sm:px-6">
            <label for="buscar-hospitalizados" class="sr-only">Buscar pacientes hospitalizados</label>
            <input id="buscar-hospitalizados" type="search" autocomplete="off" x-on:input="filtrar" placeholder="Mascota, folio o propietario" class="campo min-h-12 w-full px-4 py-3">
            <p x-ref="vacio" hidden role="status" class="pt-3 text-sm text-on-surface-variant">Ningún registro coincide con la búsqueda.</p>
        </div>
    @endif
    @forelse ($hospitalizaciones as $hospitalization)
        @php($repoblarMonitoreo = $hospitalizacionMonitoreadaConError === (string) $hospitalization->id)
        <article
            data-monitoring-card
            data-opcion="{{ $hospitalization->atencion->mascota->nombre }} {{ $hospitalization->folio }} {{ $hospitalization->atencion->propietario?->nombre }}"
            data-monitoring-next-at="{{ $hospitalization->proximoMonitoreoAt()->toIso8601String() }}"
            class="grid gap-5 border-b border-outline-variant/40 px-5 py-5 last:border-b-0 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(20rem,1fr)]"
        >
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-bold text-on-surface">{{ $hospitalization->atencion->mascota->nombre }}</h3>
                    <x-codigo :valor="$hospitalization->folio" class="rounded-full bg-secondary-container px-3 py-1 text-xs font-semibold text-on-secondary-container" />
                    <span data-monitoring-due-badge @if (! $hospitalization->monitoreoVencido()) hidden @endif class="rounded-full bg-error-container px-3 py-1 text-xs font-bold text-on-error-container">Monitoreo vencido</span>
                </div>
                <p class="mt-2 text-sm text-on-surface-variant">
                    {{ $hospitalization->espacio->nombre }} · Ingreso {{ $hospitalization->ingresada_at->format('d/m/Y H:i') }}
                </p>
                <p class="mt-1 text-sm text-on-surface-variant">Propietario: {{ $hospitalization->atencion->propietario->nombre }}</p>
                @if ($hospitalization->ultimoMonitoreo)
                    <p class="mt-3 text-sm text-on-surface-variant">
                        Último monitoreo: {{ $hospitalization->ultimoMonitoreo->registrada_at->format('d/m/Y H:i') }}
                    </p>
                @else
                    <p class="mt-3 text-sm text-on-surface-variant">Próximo monitoreo: {{ $hospitalization->proximoMonitoreoAt()->format('d/m/Y H:i') }}</p>
                @endif
                @if ($hospitalization->monitoreos->isNotEmpty())
                    <ul class="mt-3 grid gap-2 text-sm text-on-surface-variant">
                        @foreach ($hospitalization->monitoreos->sortByDesc('registrada_at')->take(3) as $monitoring)
                            <li class="rounded-lg bg-surface-container-low p-3">
                                <span class="font-semibold">{{ $monitoring->registrada_at->format('d/m/Y H:i') }}:</span>
                                {{ $monitoring->nota_progreso }}
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="grid content-start gap-4">
                {{-- Solo un profesional registra monitoreos; el Administrador recibe 403 al intentarlo. --}}
                @if ($hospitalization->monitoreoVencido() && $esAdministrador)
                    <p class="rounded-xl bg-error-container p-4 text-sm font-semibold text-on-error-container">
                        Monitoreo pendiente: debe registrarlo el veterinario responsable.
                    </p>
                @elseif ($hospitalization->monitoreoVencido())
                    <form method="POST" action="{{ route('portal.hospitalizaciones.monitoreos.store', $hospitalization) }}" class="grid gap-3 rounded-xl bg-surface-container-low p-4 sm:grid-cols-2">
                        @csrf
                        <input type="hidden" name="hospitalizacion_monitoreada" value="{{ $hospitalization->id }}">
                        <h4 class="font-bold text-primary sm:col-span-2">Registrar monitoreo</h4>
                        @if ($repoblarMonitoreo)
                            <x-alerta-errores bag="monitoreo" class="sm:col-span-2" />
                        @endif
                        <div class="flex flex-col gap-2">
                            <label for="temperature-{{ $hospitalization->id }}" class="text-xs font-semibold text-primary">Temperatura (°C)</label>
                            <input id="temperature-{{ $hospitalization->id }}" type="number" name="temperatura_c" value="{{ $repoblarMonitoreo ? old('temperatura_c') : '' }}" min="20" max="50" step="0.01" required @if ($repoblarMonitoreo && $erroresMonitoreo->has('temperatura_c')) aria-invalid="true" @endif class="campo min-h-10 px-3">
                        </div>
                        <div class="flex flex-col gap-2">
                            <label for="heart-rate-{{ $hospitalization->id }}" class="text-xs font-semibold text-primary">Frecuencia cardiaca</label>
                            <input id="heart-rate-{{ $hospitalization->id }}" type="number" name="frecuencia_cardiaca" value="{{ $repoblarMonitoreo ? old('frecuencia_cardiaca') : '' }}" min="1" max="500" @if ($repoblarMonitoreo && $erroresMonitoreo->has('frecuencia_cardiaca')) aria-invalid="true" @endif class="campo min-h-10 px-3">
                        </div>
                        <div class="flex flex-col gap-2 sm:col-span-2">
                            <label for="treatment-{{ $hospitalization->id }}" class="text-xs font-semibold text-primary">Tratamiento administrado</label>
                            <textarea id="treatment-{{ $hospitalization->id }}" name="tratamiento" rows="2" maxlength="5000" required @if ($repoblarMonitoreo && $erroresMonitoreo->has('tratamiento')) aria-invalid="true" @endif class="campo px-3 py-2">{{ $repoblarMonitoreo ? old('tratamiento') : '' }}</textarea>
                        </div>
                        <div class="flex flex-col gap-2 sm:col-span-2">
                            <label for="progress-{{ $hospitalization->id }}" class="text-xs font-semibold text-primary">Nota de progreso</label>
                            <textarea id="progress-{{ $hospitalization->id }}" name="nota_progreso" rows="3" maxlength="10000" required @if ($repoblarMonitoreo && $erroresMonitoreo->has('nota_progreso')) aria-invalid="true" @endif class="campo px-3 py-2">{{ $repoblarMonitoreo ? old('nota_progreso') : '' }}</textarea>
                        </div>
                        <button type="submit" class="min-h-10 rounded-lg bg-primary px-4 py-2 text-sm font-bold text-on-primary sm:col-span-2">Guardar monitoreo y nota clínica</button>
                    </form>
                @else
                    <p class="rounded-xl bg-surface-container-low p-4 text-sm text-on-surface-variant">
                        Próximo monitoreo a partir de {{ $hospitalization->proximoMonitoreoAt()->format('d/m/Y H:i') }}.
                    </p>
                @endif

                @if ($hospitalization->monitoreos->contains(fn ($monitoring): bool => filled($monitoring->nota_progreso)))
                    <form method="POST" action="{{ route('portal.hospitalizaciones.alta', $hospitalization) }}" data-confirmacion="¿Registrar el alta de {{ $hospitalization->atencion->mascota?->nombre ?? 'la mascota' }}? Esta acción no se puede deshacer.">
                        @csrf
                        <button type="submit" class="min-h-10 w-full rounded-lg border border-error/40 px-4 py-2 text-sm font-bold text-error hover:bg-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                            Registrar alta y enviar espacio a desinfección
                        </button>
                    </form>
                @else
                    <p class="text-sm text-on-surface-variant">El alta estará disponible después de registrar una nota de progreso.</p>
                @endif
            </div>
        </article>
    @empty
        <p class="px-5 py-8 text-center text-sm text-on-surface-variant">No hay pacientes hospitalizados en este momento.</p>
    @endforelse
    </div>
</section>
