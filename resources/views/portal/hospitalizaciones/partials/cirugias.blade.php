{{--
    Pestaña «Cirugías»: programación de cirugías y listado de cirugías programadas.

    Espera: `$surgeryAttentions`, `$espacios`, `$profesionales`, `$cirugias` y `$productos`.
    Bolsas de errores: `programarCirugia`, `cancelarCirugia` y `completarCirugia`.
    Los campos ocultos `formulario`, `cirugia_cancelada` y `cirugia_completada`
    permiten saber qué formulario repoblar o desplegar tras un error.
--}}
@php
    $erroresProgramar = $errors->getBag('programarCirugia');
    $erroresCancelar = $errors->getBag('cancelarCirugia');
    $erroresCompletar = $errors->getBag('completarCirugia');
    $repoblarProgramar = old('formulario') === 'programar';
    $cirugiaCompletadaConError = (string) old('cirugia_completada');
    $etiquetasEstadoQuirofano = ['disponible' => 'Disponible', 'ocupado' => 'Ocupado', 'limpieza' => 'En limpieza'];
@endphp

<section aria-labelledby="schedule-surgery-heading" class="tarjeta-bento p-5 sm:p-6">
    <h2 id="schedule-surgery-heading" class="text-lg font-bold text-primary">Programar cirugía</h2>
    <p class="mt-1 text-sm leading-6 text-on-surface-variant">
        Requiere atención y nota clínica previas, consentimiento físico firmado y disponibilidad del quirófano y ambos profesionales.
    </p>
    {{-- Los errores de cada campo se muestran junto a él; aquí solo los que no tienen campo propio (consentimiento, disponibilidad…). --}}
    <x-alerta-errores bag="programarCirugia" :excepto="['atencion_id', 'espacio_id', 'programada_at', 'duracion_minutos', 'cirujano_id', 'anestesiologo_id', 'observaciones']" class="mt-4" />
    <form method="POST" action="{{ route('portal.cirugias.store') }}" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @csrf
        <input type="hidden" name="formulario" value="programar">
        <x-campo name="atencion_id" id="surgery-atencion" label="Paciente y atención" bag="programarCirugia" class="sm:col-span-2 xl:col-span-3">
            <select id="surgery-atencion" data-buscable name="atencion_id" required @error('atencion_id', 'programarCirugia') aria-invalid="true" aria-describedby="surgery-atencion-error" @enderror class="campo w-full min-w-0 min-h-11 px-3">
                <option value="">Selecciona una atención clínica</option>
                @foreach ($surgeryAttentions as $attention)
                    <option value="{{ $attention->id }}" @selected($repoblarProgramar && old('atencion_id') == $attention->id)>
                        {{ $attention->mascota->nombre }} · {{ $attention->propietario->nombre }} · {{ $attention->folio }}
                    </option>
                @endforeach
            </select>
        </x-campo>
        <x-campo name="espacio_id" id="surgery-space" label="Quirófano" bag="programarCirugia">
            {{-- Se listan todos los quirófanos activos: su estado actual no impide reservarlos a futuro (la ocupación se controla por horario). --}}
            <select id="surgery-space" name="espacio_id" required @error('espacio_id', 'programarCirugia') aria-invalid="true" aria-describedby="surgery-space-help surgery-space-error" @else aria-describedby="surgery-space-help" @enderror class="campo w-full min-w-0 min-h-11 px-3">
                <option value="">Selecciona un quirófano</option>
                @foreach ($espacios->where('tipo', 'quirofano') as $space)
                    <option value="{{ $space->id }}" @selected($repoblarProgramar && old('espacio_id') == $space->id)>{{ $space->nombre }} · {{ $etiquetasEstadoQuirofano[$space->estado] ?? ucfirst($space->estado) }}</option>
                @endforeach
            </select>
            <p id="surgery-space-help" class="text-sm leading-5 text-on-surface-variant">El estado mostrado es el actual; para cerrar la cirugía el quirófano deberá estar disponible y desinfectado.</p>
        </x-campo>
        <x-campo name="programada_at" id="surgery-start" label="Fecha y hora" bag="programarCirugia">
            <input id="surgery-start" type="datetime-local" name="programada_at" value="{{ old('programada_at') }}" required @error('programada_at', 'programarCirugia') aria-invalid="true" aria-describedby="surgery-start-error" @enderror class="campo min-h-11 px-3">
        </x-campo>
        <x-campo name="duracion_minutos" id="surgery-duration" label="Duración (minutos)" bag="programarCirugia">
            <input id="surgery-duration" type="number" name="duracion_minutos" value="{{ old('duracion_minutos', 60) }}" min="15" max="720" step="15" required @error('duracion_minutos', 'programarCirugia') aria-invalid="true" aria-describedby="surgery-duration-error" @enderror class="campo min-h-11 px-3">
        </x-campo>
        <x-campo name="cirujano_id" id="surgeon" label="Cirujano" bag="programarCirugia">
            <select id="surgeon" data-buscable name="cirujano_id" required @error('cirujano_id', 'programarCirugia') aria-invalid="true" aria-describedby="surgeon-error" @enderror class="campo w-full min-w-0 min-h-11 px-3">
                <option value="">Selecciona un profesional</option>
                @foreach ($profesionales as $professional)
                    <option value="{{ $professional->id }}" @selected(old('cirujano_id') == $professional->id)>{{ $professional->nombre }} {{ $professional->apellido }}</option>
                @endforeach
            </select>
        </x-campo>
        <x-campo name="anestesiologo_id" id="anesthesiologist" label="Anestesiólogo" bag="programarCirugia">
            <select id="anesthesiologist" data-buscable name="anestesiologo_id" required @error('anestesiologo_id', 'programarCirugia') aria-invalid="true" aria-describedby="anesthesiologist-error" @enderror class="campo w-full min-w-0 min-h-11 px-3">
                <option value="">Selecciona un profesional distinto</option>
                @foreach ($profesionales as $professional)
                    <option value="{{ $professional->id }}" @selected(old('anestesiologo_id') == $professional->id)>{{ $professional->nombre }} {{ $professional->apellido }}</option>
                @endforeach
            </select>
        </x-campo>
        <label class="flex items-start gap-3 rounded-xl bg-surface-container-low p-3 text-sm text-on-surface sm:col-span-2 xl:col-span-3">
            <input type="checkbox" name="consentimiento_firmado" value="1" @checked(old('consentimiento_firmado')) required @error('consentimiento_firmado', 'programarCirugia') aria-invalid="true" @enderror class="mt-0.5 size-4 accent-primary">
            <span>Confirmo que el propietario asociado firmó el consentimiento y que el documento fue verificado.</span>
        </label>
        <x-campo name="observaciones" id="surgery-notes" label="Observaciones" bag="programarCirugia" class="sm:col-span-2 xl:col-span-3">
            <textarea id="surgery-notes" name="observaciones" rows="2" maxlength="2000" class="campo px-3 py-2">{{ old('observaciones') }}</textarea>
        </x-campo>
        <button type="submit" class="min-h-11 rounded-lg bg-primary px-4 py-2 text-sm font-bold text-on-primary hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:col-span-2 xl:col-span-3">
            Programar y reservar horarios
        </button>
    </form>
</section>

<section aria-labelledby="scheduled-surgeries-heading" class="tarjeta-bento mt-8">
    <div class="border-b border-outline-variant/40 px-5 py-4 sm:px-6">
        <h2 id="scheduled-surgeries-heading" class="text-lg font-bold text-primary">Cirugías programadas</h2>
        <p class="mt-1 text-sm text-on-surface-variant">Al cerrar cada cirugía se descuentan los insumos por lote FIFO y el quirófano queda pendiente de desinfección.</p>
    </div>
    {{-- Errores de cancelar o completar que no se pueden asociar a una cirugía concreta de la lista. --}}
    @if ($erroresCancelar->any() && ! $cirugias->contains('id', (int) old('cirugia_cancelada')))
        <x-alerta-errores bag="cancelarCirugia" class="mx-5 mt-5 sm:mx-6" />
    @endif
    @if ($erroresCompletar->any() && ! $cirugias->contains('id', (int) $cirugiaCompletadaConError))
        <x-alerta-errores bag="completarCirugia" class="mx-5 mt-5 sm:mx-6" />
    @endif
    {{-- Las opciones de insumos se renderizan (escapadas) una sola vez y se reutilizan en los tres selects de cada cirugía. --}}
    @php
        $opcionesInsumos = new \Illuminate\Support\HtmlString(
            view('portal.hospitalizaciones.partials.opciones-insumos', ['productos' => $productos])->render()
        );
    @endphp
    <div x-data="pildorasMas">
    @if ($cirugias->count() > 1)
        <div class="px-5 pt-5 sm:px-6">
            <label for="buscar-cirugias" class="sr-only">Buscar cirugías</label>
            <input id="buscar-cirugias" type="search" autocomplete="off" x-on:input="filtrar" placeholder="Mascota o folio" class="campo min-h-12 w-full px-4 py-3">
            <p x-ref="vacio" hidden role="status" class="pt-3 text-sm text-on-surface-variant">Ningún registro coincide con la búsqueda.</p>
        </div>
    @endif
    @forelse ($cirugias as $surgery)
        @php
            $esCanceladaConError = $erroresCancelar->any() && (string) old('cirugia_cancelada') === (string) $surgery->id;
            $esCompletadaConError = $erroresCompletar->any() && $cirugiaCompletadaConError === (string) $surgery->id;
        @endphp
        <article data-opcion="{{ $surgery->atencion->mascota->nombre }} {{ $surgery->folio }}" class="grid gap-5 border-b border-outline-variant/40 px-5 py-5 last:border-b-0 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(20rem,1fr)]">
            <div>
                <h3 class="min-w-0 font-bold text-on-surface">{{ $surgery->atencion->mascota->nombre }} · <x-codigo :valor="$surgery->folio" /></h3>
                <p class="mt-2 text-sm text-on-surface-variant">
                    {{ $surgery->programada_at->format('d/m/Y H:i') }} · {{ $surgery->duracion_minutos }} minutos · {{ $surgery->espacio->nombre }}
                </p>
                <p class="mt-1 text-sm text-on-surface-variant">
                    Cirujano: {{ $surgery->cirujano->nombre }} {{ $surgery->cirujano->apellido }} · Anestesiólogo: {{ $surgery->anestesiologo->nombre }} {{ $surgery->anestesiologo->apellido }}
                </p>
                <div class="mt-4 flex flex-wrap items-start gap-3">
                    <a href="{{ route('portal.cirugias.reprogramar', $surgery) }}" class="inline-flex min-h-10 items-center gap-2 rounded-full border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <x-marca.icono nombre="event_available" class="text-xl" />
                        Reprogramar<span class="sr-only"> la cirugía {{ $surgery->folio }}</span>
                    </a>
                    <details class="group w-full sm:w-auto sm:min-w-72" @if ($esCanceladaConError) open @endif>
                        <summary class="inline-flex min-h-10 cursor-pointer list-none items-center gap-2 rounded-full border border-error/40 px-4 py-2 text-sm font-semibold text-error hover:bg-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary [&::-webkit-details-marker]:hidden">
                            <x-marca.icono nombre="event_busy" class="text-xl" />
                            Cancelar<span class="sr-only"> la cirugía {{ $surgery->folio }}</span>
                        </summary>
                        <form method="POST" action="{{ route('portal.cirugias.cancelar', $surgery) }}" data-confirmacion="¿Cancelar la cirugía {{ $surgery->folio }}? Esta acción no se puede deshacer." class="mt-3 grid gap-3 rounded-xl bg-surface-container-low p-4">
                            @csrf
                            <input type="hidden" name="cirugia_cancelada" value="{{ $surgery->id }}">
                            @if ($esCanceladaConError)
                                <x-alerta-errores bag="cancelarCirugia" />
                            @endif
                            <label for="cancel-reason-{{ $surgery->id }}" class="text-xs font-semibold text-primary">Motivo de la cancelación</label>
                            <textarea id="cancel-reason-{{ $surgery->id }}" name="motivo_cancelacion" rows="2" maxlength="1000" required @if ($esCanceladaConError && $erroresCancelar->has('motivo_cancelacion')) aria-invalid="true" @endif class="campo px-3 py-2 text-sm">{{ (string) old('cirugia_cancelada') === (string) $surgery->id ? old('motivo_cancelacion') : '' }}</textarea>
                            <button type="submit" class="min-h-10 rounded-lg bg-error px-4 py-2 text-sm font-bold text-on-error focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">Confirmar cancelación</button>
                        </form>
                    </details>
                </div>
            </div>
            @if (now()->greaterThanOrEqualTo($surgery->programada_at))
                <form method="POST" action="{{ route('portal.cirugias.completar', $surgery) }}" data-confirmacion="¿Cerrar la cirugía {{ $surgery->folio }} y descontar los insumos? Esta acción no se puede deshacer." class="grid gap-3 rounded-xl bg-surface-container-low p-4">
                    @csrf
                    <input type="hidden" name="cirugia_completada" value="{{ $surgery->id }}">
                    <h4 class="font-bold text-primary">Cerrar cirugía y registrar insumos</h4>
                    @if ($esCompletadaConError)
                        <x-alerta-errores bag="completarCirugia" />
                    @endif
                    @foreach (range(0, 2) as $index)
                        <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_8rem]">
                            <label class="sr-only" for="supply-{{ $surgery->id }}-{{ $index }}">Insumo {{ $index + 1 }}</label>
                            <select id="supply-{{ $surgery->id }}-{{ $index }}" data-buscable name="insumos[{{ $index }}][producto_id]" class="campo w-full min-w-0 min-h-10 px-3 text-sm">
                                <option value="">Sin insumo adicional</option>
                                {{ $opcionesInsumos }}
                            </select>
                            <label class="sr-only" for="quantity-{{ $surgery->id }}-{{ $index }}">Cantidad del insumo {{ $index + 1 }}</label>
                            <input id="quantity-{{ $surgery->id }}-{{ $index }}" type="number" name="insumos[{{ $index }}][cantidad]" min="0.001" max="1000000" step="0.001" placeholder="Cantidad" class="campo min-h-10 px-3 text-sm">
                        </div>
                    @endforeach
                    <button type="submit" class="min-h-10 rounded-lg bg-primary px-4 py-2 text-sm font-bold text-on-primary">Completar cirugía</button>
                </form>
            @else
                <p class="rounded-xl bg-surface-container-low p-4 text-sm text-on-surface-variant">El cierre estará disponible después de la hora programada.</p>
            @endif
        </article>
    @empty
        <p class="px-5 py-8 text-center text-sm text-on-surface-variant">No hay cirugías programadas.</p>
    @endforelse
    </div>
</section>
