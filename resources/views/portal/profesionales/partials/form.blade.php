<div class="grid gap-5 sm:grid-cols-2">
    <x-campo name="nombre" data-paso="1" label="Nombre" requerido>
        <input id="nombre" name="nombre" value="{{ old('nombre', $profesional->nombre ?? '') }}" maxlength="255" required autocomplete="given-name" class="campo min-h-12 px-4 py-3" @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror>
    </x-campo>
    <x-campo name="apellido" data-paso="1" label="Apellidos">
        <input id="apellido" name="apellido" value="{{ old('apellido', $profesional->apellido ?? '') }}" maxlength="255" autocomplete="family-name" class="campo min-h-12 px-4 py-3">
    </x-campo>
    <x-campo name="cedula_profesional" data-paso="1" label="Cédula profesional" id-error="cedula-error">
        <input id="cedula_profesional" name="cedula_profesional" value="{{ old('cedula_profesional', $profesional->cedula_profesional ?? '') }}" maxlength="100" class="campo min-h-12 px-4 py-3" @error('cedula_profesional') aria-invalid="true" aria-describedby="cedula-error" @enderror>
    </x-campo>
    <x-campo name="telefono" data-paso="1" label="Teléfono">
        <input id="telefono" name="telefono" type="tel" value="{{ old('telefono', $profesional->telefono ?? '') }}" maxlength="50" autocomplete="tel" class="campo min-h-12 px-4 py-3">
    </x-campo>
    <x-campo name="estado" data-paso="1" label="Estado">
        <select id="estado" name="estado" required class="campo min-h-12 px-4 py-3">
            <option value="activo" @selected(old('estado', $profesional->estado ?? 'activo') === 'activo')>Activo</option>
            <option value="inactivo" @selected(old('estado', $profesional->estado ?? 'activo') === 'inactivo')>Inactivo</option>
        </select>
    </x-campo>
    <fieldset data-paso="2" class="flex flex-col gap-4 rounded-xl border border-outline-variant/50 p-4 sm:col-span-2">
        <legend class="px-1 text-sm font-semibold text-primary">Cuenta de acceso clínico</legend>
        <p class="text-sm leading-6 text-on-surface-variant">
            Vincula una cuenta para que el profesional pueda iniciar sesión y consultar sus expedientes. El acceso tendrá el rol Veterinario.
            @if (isset($profesional) && $profesional->user)
                Deja la contraseña vacía para conservar la actual.
            @else
                La contraseña debe tener al menos 12 caracteres y confirmarse.
            @endif
        </p>
        <div class="grid gap-5 sm:grid-cols-2">
            <x-campo name="usuario_email" label="Correo de acceso" id-error="usuario-email-error">
                <input id="usuario_email" name="usuario_email" type="email" value="{{ old('usuario_email', $profesional->user?->email ?? '') }}" maxlength="255" autocomplete="email" class="campo min-h-12 px-4 py-3" @error('usuario_email') aria-invalid="true" aria-describedby="usuario-email-error" @enderror>
            </x-campo>
            <x-campo name="usuario_password" :label="isset($profesional) && $profesional->user ? 'Nueva contraseña (opcional)' : 'Contraseña inicial'" id-error="usuario-password-error">
                <input id="usuario_password" name="usuario_password" type="password" minlength="12" autocomplete="new-password" class="campo min-h-12 px-4 py-3" @error('usuario_password') aria-invalid="true" aria-describedby="usuario-password-error" @enderror>
            </x-campo>
            <x-campo name="usuario_password_confirmation" :label="isset($profesional) && $profesional->user ? 'Confirmar nueva contraseña' : 'Confirmar contraseña'">
                <input id="usuario_password_confirmation" name="usuario_password_confirmation" type="password" minlength="12" autocomplete="new-password" class="campo min-h-12 px-4 py-3" @error('usuario_password') aria-invalid="true" aria-describedby="usuario-password-error" @enderror>
            </x-campo>
            @if (isset($profesional) && $profesional->user)
                <x-campo name="password_actual" label="Tu contraseña (para confirmar el cambio)" ayuda="Solo si cambias la contraseña de la cuenta." class="sm:col-span-2">
                    <input id="password_actual" name="password_actual" type="password" autocomplete="current-password" class="campo min-h-12 px-4 py-3" @error('password_actual') aria-invalid="true" aria-describedby="password_actual-ayuda password_actual-error" @else aria-describedby="password_actual-ayuda" @enderror>
                </x-campo>
            @endif
        </div>
    </fieldset>
    <fieldset data-paso="3" x-data="pildorasMas" class="flex flex-col gap-3 sm:col-span-2">
        <legend class="mb-2 text-sm font-semibold text-primary">Especialidades</legend>
        @php
            $seleccionadas = old('especialidades', isset($profesional) ? $profesional->especialidades->pluck('id')->all() : []);
            $seleccionadas = array_map('strval', $seleccionadas);
        @endphp
        @if (count($especialidades) > 8)
            <input type="search" x-on:input="filtrar" x-on:keydown.enter.prevent="filtrar" aria-label="Buscar especialidad" placeholder="Buscar especialidad" class="campo min-h-12 w-full px-4">
        @endif
        <div class="grid gap-1 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($especialidades as $especialidad)
                <label data-opcion="{{ $especialidad->nombre }}" class="flex min-h-11 items-center gap-3 rounded-full px-3 text-sm text-on-surface hover:bg-surface-container-low">
                    <input type="checkbox" name="especialidades[]" value="{{ $especialidad->id }}" @checked(in_array((string) $especialidad->id, $seleccionadas, true)) class="size-4 accent-primary">
                    <span>{{ $especialidad->nombre }}{{ $especialidad->activo ? '' : ' (inactiva)' }}</span>
                </label>
            @empty
                <p class="rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">
                    Aún no hay especialidades.
                    <a href="{{ route('portal.especialidades.create') }}" class="font-semibold text-primary underline">Registra la primera</a>.
                </p>
            @endforelse
        </div>
        <p x-ref="vacio" hidden class="text-sm text-on-surface-variant">Sin resultados</p>
        @error('especialidades.*') <p class="text-sm text-error">{{ $message }}</p> @enderror
    </fieldset>
</div>
