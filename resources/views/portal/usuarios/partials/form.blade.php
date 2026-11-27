{{--
    Formulario compartido de alta y edición de cuentas del personal.
    Recibe `$roles` (roles seleccionables) y, en la edición, `$usuario` con
    `role` y `profesional` cargados.

    - Cuenta vinculada a un profesional: nombre, correo y rol son de solo
      lectura (se administran desde la ficha del profesional).
    - Cuenta propia: el rol es de solo lectura (no se puede cambiar el propio rol).
--}}
@php
    $claseCampo = 'min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    $edicion = isset($usuario);
    $vinculado = $edicion && $usuario->profesional !== null;
    $esCuentaPropia = $edicion && $usuario->is(auth()->user());
    $rolActual = $edicion ? ($usuario->role?->nombre ?? '') : '';
    $rolSeleccionado = (string) old('rol', $rolActual);
@endphp
<div class="flex flex-col gap-5">
    @if ($vinculado)
        <div class="flex flex-col gap-3 rounded-xl border border-outline-variant/50 bg-surface-container-low p-4">
            <p class="text-sm text-on-surface-variant">Esta cuenta está vinculada al profesional <strong class="text-primary">{{ trim($usuario->profesional->nombre.' '.$usuario->profesional->apellido) }}</strong>. Su nombre, correo y rol se administran desde la ficha del profesional.</p>
            <dl class="grid gap-3 sm:grid-cols-3">
                <div>
                    <dt class="text-xs font-semibold text-on-surface-variant">Nombre</dt>
                    <dd class="text-on-surface">{{ $usuario->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-on-surface-variant">Correo electrónico</dt>
                    <dd class="break-all text-on-surface">{{ $usuario->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-on-surface-variant">Rol</dt>
                    <dd class="text-on-surface">{{ $rolActual !== '' ? $rolActual : 'Sin rol' }}</dd>
                </div>
            </dl>
            <a href="{{ route('portal.profesionales.edit', $usuario->profesional) }}" class="inline-flex min-h-10 w-fit items-center gap-2 rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
                Editar ficha del profesional
            </a>
            @foreach (['name', 'email', 'rol'] as $campo)
                @error($campo) <p class="text-sm text-error">{{ $message }}</p> @enderror
            @endforeach
        </div>
    @else
        <div class="grid gap-5 sm:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label for="name" class="text-sm font-semibold text-primary">Nombre <span aria-hidden="true">*</span></label>
                <input id="name" name="name" value="{{ old('name', $usuario->name ?? '') }}" maxlength="255" required autocomplete="off" class="{{ $claseCampo }}" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                @error('name') <p id="name-error" class="text-sm text-error">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="email" class="text-sm font-semibold text-primary">Correo electrónico <span aria-hidden="true">*</span></label>
                <input id="email" name="email" type="email" value="{{ old('email', $usuario->email ?? '') }}" maxlength="255" required autocomplete="off" class="{{ $claseCampo }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email') <p id="email-error" class="text-sm text-error">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="flex flex-col gap-2">
            @if ($esCuentaPropia)
                <span class="text-sm font-semibold text-primary">Rol</span>
                <input type="hidden" name="rol" value="{{ $rolActual }}">
                <p class="text-on-surface">{{ $rolActual !== '' ? $rolActual : 'Sin rol' }}</p>
                <p class="text-sm text-on-surface-variant">No puedes cambiar el rol de tu propia cuenta.</p>
            @else
                <label for="rol" class="text-sm font-semibold text-primary">Rol <span aria-hidden="true">*</span></label>
                <select id="rol" name="rol" required class="{{ $claseCampo }}" @error('rol') aria-invalid="true" aria-describedby="rol-ayuda rol-error" @else aria-describedby="rol-ayuda" @enderror>
                    <option value="" disabled @selected($rolSeleccionado === '')>Selecciona un rol</option>
                    @foreach ($roles as $rol)
                        <option value="{{ $rol }}" @selected(strtolower($rolSeleccionado) === strtolower($rol))>{{ $rol }}</option>
                    @endforeach
                </select>
                <p id="rol-ayuda" class="text-sm text-on-surface-variant">Las cuentas de veterinario se crean desde la ficha del profesional.</p>
            @endif
            @error('rol') <p id="rol-error" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
    @endif

    <fieldset class="flex flex-col gap-4">
        <legend class="text-sm font-semibold text-primary">{{ $edicion ? 'Cambiar contraseña' : 'Contraseña' }}</legend>
        <p id="password-ayuda" class="text-sm text-on-surface-variant">
            Mínimo 12 caracteres.
            @if ($edicion)
                Déjala en blanco para conservar la actual. Al cambiarla se cierran las sesiones abiertas de la cuenta.
            @endif
        </p>
        <div class="grid gap-5 sm:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label for="password" class="text-sm font-semibold text-primary">{{ $edicion ? 'Nueva contraseña' : 'Contraseña' }} @unless ($edicion) <span aria-hidden="true">*</span> @endunless</label>
                <input id="password" name="password" type="password" minlength="12" autocomplete="new-password" @unless ($edicion) required @endunless class="{{ $claseCampo }}" @error('password') aria-invalid="true" aria-describedby="password-ayuda password-error" @else aria-describedby="password-ayuda" @enderror>
                @error('password') <p id="password-error" class="text-sm text-error">{{ $message }}</p> @enderror
            </div>
            <div class="flex flex-col gap-2">
                <label for="password_confirmation" class="text-sm font-semibold text-primary">Confirmar contraseña @unless ($edicion) <span aria-hidden="true">*</span> @endunless</label>
                <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" autocomplete="new-password" @unless ($edicion) required @endunless class="{{ $claseCampo }}">
            </div>
        </div>
    </fieldset>
</div>
