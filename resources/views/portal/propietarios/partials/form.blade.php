{{--
    Campos del formulario de propietario.

    Variables opcionales:
    - $prefijo (string|null): agrupa los campos bajo un arreglo, p. ej. "propietario_nuevo"
      genera name="propietario_nuevo[nombre]", id="propietario_nuevo_nombre" y
      old('propietario_nuevo.nombre'). Sin prefijo se conservan los nombres simples.
    - $esAlta (bool): el teléfono es obligatorio en el alta y opcional en la edición.
    - $formulario (string|null): id del formulario al que pertenecen los controles (atributo
      form). Permite colocar los campos fuera del <form>, p. ej. en el paso 1 de la nueva cita.
--}}
@php
    $prefijo = $prefijo ?? null;
    $modeloPropietario = $propietario ?? null;
    $esAlta = $esAlta ?? ! ($modeloPropietario?->exists ?? false);
    $formulario = $formulario ?? null;
    $campoNombre = fn (string $campo): string => $prefijo ? "{$prefijo}[{$campo}]" : $campo;
    $campoId = fn (string $campo): string => $prefijo ? "{$prefijo}_{$campo}" : $campo;
    $campoClave = fn (string $campo): string => $prefijo ? "{$prefijo}.{$campo}" : $campo;
    $campoError = fn (string $campo): string => str_replace('_', '-', $campoId($campo)).'-error';
    $claseCampo = 'min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
@endphp
<div class="grid gap-5 sm:grid-cols-2">
    <div class="flex flex-col gap-2">
        <label for="{{ $campoId('nombre') }}" class="text-sm font-semibold text-primary">Nombre <span aria-hidden="true">*</span></label>
        <input id="{{ $campoId('nombre') }}" name="{{ $campoNombre('nombre') }}" @if ($formulario) form="{{ $formulario }}" @endif value="{{ old($campoClave('nombre'), $modeloPropietario->nombre ?? '') }}" maxlength="255" required autocomplete="given-name" class="{{ $claseCampo }}" @error($campoClave('nombre')) aria-invalid="true" aria-describedby="{{ $campoError('nombre') }}" @enderror>
        @error($campoClave('nombre')) <p id="{{ $campoError('nombre') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    <div class="flex flex-col gap-2">
        <label for="{{ $campoId('apellido') }}" class="text-sm font-semibold text-primary">Apellidos</label>
        <input id="{{ $campoId('apellido') }}" name="{{ $campoNombre('apellido') }}" @if ($formulario) form="{{ $formulario }}" @endif value="{{ old($campoClave('apellido'), $modeloPropietario->apellido ?? '') }}" maxlength="255" autocomplete="family-name" class="{{ $claseCampo }}" @error($campoClave('apellido')) aria-invalid="true" aria-describedby="{{ $campoError('apellido') }}" @enderror>
        @error($campoClave('apellido')) <p id="{{ $campoError('apellido') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    <div class="flex flex-col gap-2">
        <label for="{{ $campoId('telefono') }}" class="text-sm font-semibold text-primary">
            Teléfono
            @if ($esAlta)
                <span aria-hidden="true">*</span>
            @endif
        </label>
        <input id="{{ $campoId('telefono') }}" name="{{ $campoNombre('telefono') }}" @if ($formulario) form="{{ $formulario }}" @endif type="tel" value="{{ old($campoClave('telefono'), $modeloPropietario->telefono ?? '') }}" maxlength="50" autocomplete="tel" @required($esAlta) class="{{ $claseCampo }}" @error($campoClave('telefono')) aria-invalid="true" aria-describedby="{{ $campoError('telefono') }}" @enderror>
        @error($campoClave('telefono')) <p id="{{ $campoError('telefono') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    <div class="flex flex-col gap-2">
        <label for="{{ $campoId('email') }}" class="text-sm font-semibold text-primary">Correo electrónico <span class="font-normal text-on-surface-variant">(opcional)</span></label>
        <input id="{{ $campoId('email') }}" name="{{ $campoNombre('email') }}" @if ($formulario) form="{{ $formulario }}" @endif type="email" value="{{ old($campoClave('email'), $modeloPropietario->email ?? '') }}" maxlength="255" autocomplete="email" class="{{ $claseCampo }}" @error($campoClave('email')) aria-invalid="true" aria-describedby="{{ $campoError('email') }}" @enderror>
        @error($campoClave('email')) <p id="{{ $campoError('email') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    <div class="flex flex-col gap-2 sm:col-span-2">
        <label for="{{ $campoId('direccion') }}" class="text-sm font-semibold text-primary">Dirección</label>
        <textarea id="{{ $campoId('direccion') }}" name="{{ $campoNombre('direccion') }}" @if ($formulario) form="{{ $formulario }}" @endif rows="3" maxlength="2000" autocomplete="street-address" class="rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30" @error($campoClave('direccion')) aria-invalid="true" aria-describedby="{{ $campoError('direccion') }}" @enderror>{{ old($campoClave('direccion'), $modeloPropietario->direccion ?? '') }}</textarea>
        @error($campoClave('direccion')) <p id="{{ $campoError('direccion') }}" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    @if ($esAlta)
        <p class="text-xs text-on-surface-variant sm:col-span-2"><span aria-hidden="true">*</span> Campos obligatorios. El teléfono permite contactar al propietario y detectar registros duplicados.</p>
    @endif
</div>
