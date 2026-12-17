{{--
    Campos del formulario de mascota.

    Variables opcionales:
    - $prefijo (string|null): agrupa los campos bajo un arreglo, p. ej. "mascota_nueva"
      genera name="mascota_nueva[nombre]", id="mascota_nueva_nombre" y
      old('mascota_nueva.nombre'). Sin prefijo se conservan los nombres simples.
    - $mostrarObservaciones (bool, por defecto true): false oculta el campo interno
      `observaciones` (p. ej., en el portal de clientes).
    - $especiesCatalogo (opcional): especies con `razas`; activa los selectores dependientes.
--}}
@php
    $prefijo = $prefijo ?? null;
    $mostrarObservaciones = $mostrarObservaciones ?? true;
    $modeloMascota = $mascota ?? null;
    $campoNombre = fn (string $campo): string => $prefijo ? "{$prefijo}[{$campo}]" : $campo;
    $campoId = fn (string $campo): string => $prefijo ? "{$prefijo}_{$campo}" : $campo;
    $campoClave = fn (string $campo): string => $prefijo ? "{$prefijo}.{$campo}" : $campo;
    $campoError = fn (string $campo): string => str_replace('_', '-', $campoId($campo)).'-error';
    $claseCampo = 'campo min-h-12 px-4 py-3';
    $especiesDisponibles = defined(\App\Models\Mascota::class.'::ESPECIES')
        ? \App\Models\Mascota::ESPECIES
        : ($especies ?? ['perro', 'gato', 'ave', 'conejo', 'reptil', 'otro']);
    $etiquetasEspecie = array_is_list($especiesDisponibles)
        ? array_combine($especiesDisponibles, array_map(fn (string $especie): string => ucfirst($especie), $especiesDisponibles))
        : $especiesDisponibles;
    $sexoSeleccionado = old($campoClave('sexo'), $modeloMascota->sexo ?? '');
@endphp
<div class="grid gap-5 sm:grid-cols-2">
    <div class="flex flex-col gap-2">
        <label for="{{ $campoId('nombre') }}" class="text-sm font-semibold text-primary">Nombre <span aria-hidden="true">*</span></label>
        <input id="{{ $campoId('nombre') }}" name="{{ $campoNombre('nombre') }}" value="{{ old($campoClave('nombre'), $modeloMascota->nombre ?? '') }}" maxlength="255" required class="{{ $claseCampo }}" @error($campoClave('nombre')) aria-invalid="true" aria-describedby="{{ $campoError('nombre') }}" @enderror>
        @error($campoClave('nombre')) <p id="{{ $campoError('nombre') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    {{-- Con el catálogo de especies y razas, la raza depende de la especie elegida. --}}
    @if (isset($especiesCatalogo) && $especiesCatalogo->isNotEmpty())
        <x-selector-especie-raza
            :especies="$especiesCatalogo"
            :especie="(string) old($campoClave('especie'), $modeloMascota->especie ?? '')"
            :raza="(string) old($campoClave('raza'), $modeloMascota->raza ?? '')"
            :nombre-especie="$campoNombre('especie')"
            :nombre-raza="$campoNombre('raza')"
            :id-especie="$campoId('especie')"
            :id-raza="$campoId('raza')"
            :error-especie="$campoClave('especie')"
            :error-raza="$campoClave('raza')"
            :clase="$claseCampo.' w-full min-w-0'"
        />
    @else
        <div class="flex flex-col gap-2">
            <label for="{{ $campoId('especie') }}" class="text-sm font-semibold text-primary">Especie <span aria-hidden="true">*</span></label>
            <select id="{{ $campoId('especie') }}" name="{{ $campoNombre('especie') }}" required class="{{ $claseCampo }}" @error($campoClave('especie')) aria-invalid="true" aria-describedby="{{ $campoError('especie') }}" @enderror>
                <option value="">Selecciona una especie</option>
                @foreach ($etiquetasEspecie as $value => $label)
                    <option value="{{ $value }}" @selected(old($campoClave('especie'), $modeloMascota->especie ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error($campoClave('especie')) <p id="{{ $campoError('especie') }}" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="{{ $campoId('raza') }}" class="text-sm font-semibold text-primary">Raza</label>
            <input id="{{ $campoId('raza') }}" name="{{ $campoNombre('raza') }}" value="{{ old($campoClave('raza'), $modeloMascota->raza ?? '') }}" maxlength="255" class="{{ $claseCampo }}" @error($campoClave('raza')) aria-invalid="true" aria-describedby="{{ $campoError('raza') }}" @enderror>
            @error($campoClave('raza')) <p id="{{ $campoError('raza') }}" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
    @endif
    <div class="flex flex-col gap-2">
        <label for="{{ $campoId('sexo') }}" class="text-sm font-semibold text-primary">Sexo</label>
        <select id="{{ $campoId('sexo') }}" name="{{ $campoNombre('sexo') }}" class="{{ $claseCampo }}" @error($campoClave('sexo')) aria-invalid="true" aria-describedby="{{ $campoError('sexo') }}" @enderror>
            <option value="">Sin especificar</option>
            <option value="macho" @selected($sexoSeleccionado === 'macho')>Macho</option>
            <option value="hembra" @selected($sexoSeleccionado === 'hembra')>Hembra</option>
            <option value="no_especificado" @selected($sexoSeleccionado === 'no_especificado')>Prefiero no especificar</option>
        </select>
        @error($campoClave('sexo')) <p id="{{ $campoError('sexo') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    <div class="flex flex-col gap-2">
        <label for="{{ $campoId('fecha_nacimiento') }}" class="text-sm font-semibold text-primary">Fecha de nacimiento</label>
        <input id="{{ $campoId('fecha_nacimiento') }}" name="{{ $campoNombre('fecha_nacimiento') }}" type="date" value="{{ old($campoClave('fecha_nacimiento'), $modeloMascota?->fecha_nacimiento?->format('Y-m-d') ?? '') }}" max="{{ now()->toDateString() }}" class="{{ $claseCampo }}" @error($campoClave('fecha_nacimiento')) aria-invalid="true" aria-describedby="{{ $campoError('fecha_nacimiento') }}" @enderror>
        @error($campoClave('fecha_nacimiento')) <p id="{{ $campoError('fecha_nacimiento') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    <div class="flex flex-col gap-2">
        <label for="{{ $campoId('color') }}" class="text-sm font-semibold text-primary">Color</label>
        <input id="{{ $campoId('color') }}" name="{{ $campoNombre('color') }}" value="{{ old($campoClave('color'), $modeloMascota->color ?? '') }}" maxlength="255" class="{{ $claseCampo }}" @error($campoClave('color')) aria-invalid="true" aria-describedby="{{ $campoError('color') }}" @enderror>
        @error($campoClave('color')) <p id="{{ $campoError('color') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    @if ($mostrarObservaciones)
        <div class="flex flex-col gap-2 sm:col-span-2">
            <label for="{{ $campoId('observaciones') }}" class="text-sm font-semibold text-primary">Observaciones</label>
            <textarea id="{{ $campoId('observaciones') }}" name="{{ $campoNombre('observaciones') }}" rows="4" maxlength="5000" aria-describedby="{{ $campoId('observaciones') }}-ayuda @error($campoClave('observaciones')) {{ $campoError('observaciones') }} @enderror" class="campo px-4 py-3" @error($campoClave('observaciones')) aria-invalid="true" @enderror>{{ old($campoClave('observaciones'), $modeloMascota->observaciones ?? '') }}</textarea>
            <p id="{{ $campoId('observaciones') }}-ayuda" class="text-sm leading-5 text-on-surface-variant">Solo datos administrativos o de manejo (p. ej., carácter, cuidados al recibirla). La información clínica se registra en la atención.</p>
            @error($campoClave('observaciones')) <p id="{{ $campoError('observaciones') }}" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
    @endif
    <label for="{{ $campoId('esterilizado') }}" class="flex min-h-12 items-center gap-3 rounded-full bg-surface-container-low px-4 py-3 text-sm font-semibold text-primary sm:col-span-2">
        <input id="{{ $campoId('esterilizado') }}" name="{{ $campoNombre('esterilizado') }}" type="checkbox" value="1" @checked(old($campoClave('esterilizado'), $modeloMascota->esterilizado ?? false)) class="size-5 rounded border-outline text-primary focus:ring-secondary">
        Esterilizado/a
    </label>
</div>
