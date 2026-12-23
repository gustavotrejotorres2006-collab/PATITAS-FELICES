{{--
    Conflicto al entrar con Google (GoogleController@conflicto): el correo ya
    tiene una cuenta cuyo dueño no está confirmado.

    Variables: $correo (string) y $puedeEmpezarDeNuevo (bool: Google administra ese buzón).
--}}
@extends('layouts.public')

@section('title', 'Tu correo ya tiene una cuenta')
@section('meta-description', 'Confirma tu cuenta de cliente para entrar con Google.')
@section('sin-acceso', '1')

@section('content')
    <x-pantalla-acceso titulo="Tu correo ya tiene una cuenta" lema="Cuidamos que solo tú entres a tu cuenta.">
        <p class="leading-7 text-on-surface-variant">
            Alguien creó una cuenta con <span class="break-words font-semibold text-on-surface">{{ $correo }}</span> y una contraseña, pero nunca confirmamos de quién es. Dinos si es tuya.
        </p>

        <x-alerta-errores :excepto="['password', 'confirmo']" />

        <section aria-labelledby="es-mia" class="flex flex-col gap-4">
            <h2 id="es-mia" class="text-lg font-bold text-primary">Sí, es mía</h2>
            <form method="POST" action="{{ route('auth.google.conflicto.contrasena') }}" class="flex flex-col gap-5">
                @csrf
                <x-campo name="password" label="Contraseña de esa cuenta" requerido>
                    <x-campo-contrasena
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        required
                        maxlength="255"
                        :aria-invalid="$errors->has('password') ? 'true' : null"
                        :aria-describedby="$errors->has('password') ? 'password-error' : null"
                    />
                </x-campo>
                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Entrar y vincular Google
                </button>
            </form>
        </section>

        <section aria-labelledby="no-es-mia" class="flex flex-col gap-4 border-t border-outline-variant/40 pt-6">
            <h2 id="no-es-mia" class="text-lg font-bold text-primary">No es mía</h2>
            @if ($puedeEmpezarDeNuevo)
                <p class="text-sm leading-6 text-on-surface-variant">
                    Cerraremos la otra cuenta y empezarás con una nueva y vacía. Sus mascotas, citas y pedidos no pasan a la tuya. Si la creaste tú y olvidaste la contraseña, comunícate antes con la clínica.
                </p>
                <form method="POST" action="{{ route('auth.google.conflicto.nueva') }}" class="flex flex-col gap-4">
                    @csrf
                    <div class="flex flex-col gap-2">
                        <label class="flex items-start gap-3 rounded-2xl bg-surface-container-low px-4 py-3 text-sm leading-6 text-on-surface-variant">
                            <input name="confirmo" type="checkbox" value="1" required class="mt-1 size-4 shrink-0 accent-primary" @error('confirmo') aria-invalid="true" aria-describedby="confirmo-error" @enderror>
                            <span>Entiendo que la otra cuenta se cerrará.</span>
                        </label>
                        @error('confirmo')
                            <p id="confirmo-error" class="text-sm font-medium text-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="inline-flex min-h-12 items-center justify-center rounded-full border border-outline-variant px-5 py-3 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Empezar una cuenta nueva
                    </button>
                </form>
            @else
                <p class="text-sm leading-6 text-on-surface-variant">Comunícate con la clínica para que revisemos esa cuenta contigo.</p>
            @endif
        </section>

        <x-slot:pie>
            <a href="{{ route('login') }}" class="rounded-md font-semibold text-secondary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Volver a iniciar sesión</a>
        </x-slot:pie>
    </x-pantalla-acceso>
@endsection
