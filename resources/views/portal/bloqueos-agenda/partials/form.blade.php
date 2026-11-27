{{--
    Formulario compartido de alta y edición de bloqueos de agenda.
    Recibe `$profesionales` y, en la edición, `$bloqueo`.

    Mejora progresiva: sin JavaScript se muestran el alcance y el selector de
    profesional a la vez (el backend rechaza un cierre de clínica con
    profesional). Con JavaScript, el selector se oculta y se deshabilita al
    elegir «Toda la clínica».
--}}
@php
    $claseCampo = 'min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    $claseOpcion = 'flex min-h-12 items-start gap-3 rounded-lg border border-outline-variant/50 px-3 py-3 text-sm text-on-surface hover:bg-surface-container-low has-checked:border-primary has-checked:bg-surface-container-low has-focus-visible:ring-2 has-focus-visible:ring-secondary/40';
    $alcanceActual = isset($bloqueo) ? ($bloqueo->profesional_id === null ? 'clinica' : 'profesional') : 'profesional';
    $alcance = (string) old('alcance', $alcanceActual);
    $profesionalSeleccionado = (string) old('profesional_id', $bloqueo->profesional_id ?? '');
    $inicio = (string) old('inicio', isset($bloqueo) ? $bloqueo->inicio->format('Y-m-d\TH:i') : '');
    $fin = (string) old('fin', isset($bloqueo) ? $bloqueo->fin->format('Y-m-d\TH:i') : '');
@endphp
<div class="flex flex-col gap-5">
    <fieldset class="flex min-w-0 flex-col gap-2" @error('alcance') aria-describedby="alcance-error" @enderror>
        <legend class="mb-2 text-sm font-semibold text-primary">Alcance del bloqueo <span aria-hidden="true">*</span></legend>
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="{{ $claseOpcion }}">
                <input type="radio" name="alcance" value="profesional" data-alcance-bloqueo @checked($alcance === 'profesional') required class="mt-0.5 size-4 accent-primary">
                <span class="min-w-0">
                    <span class="block font-semibold">Un profesional</span>
                    <span class="block text-xs text-on-surface-variant">Bloquea solo la agenda del profesional elegido.</span>
                </span>
            </label>
            <label class="{{ $claseOpcion }}">
                <input type="radio" name="alcance" value="clinica" data-alcance-bloqueo @checked($alcance === 'clinica') class="mt-0.5 size-4 accent-primary">
                <span class="min-w-0">
                    <span class="block font-semibold">Toda la clínica</span>
                    <span class="block text-xs text-on-surface-variant">Cierre general: nadie puede agendar en ese horario.</span>
                </span>
            </label>
        </div>
        @error('alcance') <p id="alcance-error" class="text-sm text-error">{{ $message }}</p> @enderror
    </fieldset>

    <div id="campo-profesional-bloqueo" class="flex flex-col gap-2">
        <label for="profesional_id" class="text-sm font-semibold text-primary">Profesional</label>
        <select id="profesional_id" name="profesional_id" class="{{ $claseCampo }}" @error('profesional_id') aria-invalid="true" aria-describedby="profesional_id-ayuda profesional_id-error" @else aria-describedby="profesional_id-ayuda" @enderror>
            <option value="">Selecciona un profesional</option>
            @foreach ($profesionales as $profesional)
                <option value="{{ $profesional->id }}" @selected($profesionalSeleccionado === (string) $profesional->id)>{{ $profesional->nombre }} {{ $profesional->apellido }}{{ $profesional->estado === 'activo' ? '' : ' (inactivo)' }}</option>
            @endforeach
        </select>
        <p id="profesional_id-ayuda" class="text-sm text-on-surface-variant">Obligatorio para un bloqueo de profesional. En un cierre de toda la clínica déjalo sin seleccionar.</p>
        @error('profesional_id') <p id="profesional_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <div class="flex flex-col gap-2">
            <label for="inicio" class="text-sm font-semibold text-primary">Inicio <span aria-hidden="true">*</span></label>
            <input id="inicio" name="inicio" type="datetime-local" value="{{ $inicio }}" required class="{{ $claseCampo }}" @error('inicio') aria-invalid="true" aria-describedby="inicio-error" @enderror>
            @error('inicio') <p id="inicio-error" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="fin" class="text-sm font-semibold text-primary">Fin <span aria-hidden="true">*</span></label>
            <input id="fin" name="fin" type="datetime-local" value="{{ $fin }}" required class="{{ $claseCampo }}" @error('fin') aria-invalid="true" aria-describedby="fin-error" @enderror>
            @error('fin') <p id="fin-error" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
    </div>
    <p class="-mt-2 text-sm text-on-surface-variant">El bloqueo abarca desde el inicio hasta el fin (sin incluirlo) y puede durar como máximo {{ \App\Http\Requests\Portal\BloqueoAgendaRequest::DURACION_MAXIMA_DIAS }} días. Registrarlo no cancela las citas ni las cirugías existentes: se listan para que las reprogrames.</p>

    <div class="flex flex-col gap-2">
        <label for="motivo" class="text-sm font-semibold text-primary">Motivo</label>
        <input id="motivo" name="motivo" value="{{ old('motivo', $bloqueo->motivo ?? '') }}" maxlength="255" placeholder="Por ejemplo: vacaciones, capacitación, mantenimiento" class="{{ $claseCampo }}" @error('motivo') aria-invalid="true" aria-describedby="motivo-error" @enderror>
        @error('motivo') <p id="motivo-error" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
</div>

<script>
    (() => {
        const opciones = document.querySelectorAll('input[data-alcance-bloqueo]');
        const campo = document.getElementById('campo-profesional-bloqueo');
        const selector = document.getElementById('profesional_id');

        const sincronizar = () => {
            const esClinica = Array.from(opciones).some((opcion) => opcion.checked && opcion.value === 'clinica');

            campo.hidden = esClinica;
            selector.disabled = esClinica;
            selector.required = ! esClinica;
        };

        opciones.forEach((opcion) => opcion.addEventListener('change', sincronizar));
        sincronizar();
    })();
</script>
