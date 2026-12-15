{{--
    Registro de cuentas de cliente (RegistroClienteController@create).

    Opciones al estilo de las apps: «Continuar con Google» arriba (si
    `AccesoGoogleService::habilitado()`) y, debajo, la cuenta con correo y
    contraseña. Si el envío de correos no está configurado
    (`$correoDisponible = false`) se explica que por ahora solo se puede usar Google.

    Variables: $correoDisponible (bool). Campos: name, email, password,
    password_confirmation y acepta_privacidad.
--}}
@extends('layouts.public')

@section('title', 'Crear cuenta')
@section('meta-description', 'Crea tu cuenta de cliente en Patitas Felices para agendar citas, consultar a tus mascotas y comprar en la tienda.')
@section('sin-acceso', '1')

@section('header-actions')
    <a href="{{ route('login') }}" class="hidden min-h-11 items-center justify-center rounded-full border sm:inline-flex border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Iniciar sesión
    </a>
@endsection

@section('content')
    @php
        $conGoogle = \App\Services\AccesoGoogleService::habilitado();
        $claseCampo = 'campo min-h-12 px-4 py-3';
    @endphp

    <x-pantalla-acceso
        titulo="Crea tu cuenta"
        descripcion="Para agendar citas, consultar a tus mascotas y comprar en la tienda de la clínica."
        lema="Una cuenta para todo lo que tu mascota necesita de la clínica."
    >
        @if ($conGoogle)
            <x-boton-google etiqueta="Registrarme con Google" />
        @endif

        @if (! $correoDisponible)
            <p role="alert" class="flex items-start gap-3 rounded-2xl border border-outline-variant bg-surface-container-low px-4 py-3 text-sm leading-6 text-on-surface">
                <span class="material-symbols-outlined shrink-0 text-xl text-on-surface-variant" aria-hidden="true">info</span>
                <span>{{ \App\Services\CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE }}</span>
            </p>
        @else
            @if ($conGoogle)
                <div class="flex items-center gap-3 text-xs font-semibold text-on-surface-variant" role="presentation">
                    <span class="h-px flex-1 bg-outline-variant/60"></span>
                    o crea tu cuenta con tu correo
                    <span class="h-px flex-1 bg-outline-variant/60"></span>
                </div>
            @endif

            <form method="POST" action="{{ route('registro.store') }}" class="flex flex-col gap-5">
                @csrf

                <x-campo name="name" label="Nombre completo" requerido>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required maxlength="255" class="{{ $claseCampo }}" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                </x-campo>

                <x-campo name="email" label="Correo electrónico" requerido>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" inputmode="email" required maxlength="255" class="{{ $claseCampo }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                </x-campo>

                <x-campo name="password" label="Contraseña" requerido ayuda="Mínimo 12 caracteres, con mayúsculas, minúsculas y números.">
                    <x-campo-contrasena
                        id="password"
                        name="password"
                        autocomplete="new-password"
                        required
                        minlength="12"
                        maxlength="72"
                        :aria-describedby="trim('password-ayuda '.($errors->has('password') ? 'password-error' : ''))"
                        :aria-invalid="$errors->has('password') ? 'true' : null"
                    />
                </x-campo>

                <x-campo name="password_confirmation" label="Confirma la contraseña" requerido>
                    <x-campo-contrasena
                        id="password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        required
                        minlength="12"
                        maxlength="72"
                    />
                </x-campo>

                <div class="flex flex-col gap-2">
                    <label class="flex items-start gap-3 rounded-2xl bg-surface-container-low px-4 py-3 text-sm leading-6 text-on-surface-variant">
                        <input name="acepta_privacidad" type="checkbox" value="1" @checked(old('acepta_privacidad')) required class="mt-1 size-4 shrink-0 accent-primary" @error('acepta_privacidad') aria-invalid="true" aria-describedby="acepta_privacidad-error" @enderror>
                        <span>
                            Acepto el <a href="{{ route('legal.privacidad') }}" class="font-semibold text-secondary underline underline-offset-4">aviso de privacidad</a>
                            y los <a href="{{ route('legal.terminos') }}" class="font-semibold text-secondary underline underline-offset-4">términos y condiciones</a>.
                        </span>
                    </label>
                    @error('acepta_privacidad')
                        <p id="acepta_privacidad-error" class="text-sm font-medium text-error">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Crear cuenta
                    <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
                </button>
            </form>
        @endif

        <x-slot:pie>
            ¿Ya tienes cuenta?
            <a href="{{ route('login') }}" class="rounded-md font-semibold text-secondary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Inicia sesión</a>
        </x-slot:pie>
    </x-pantalla-acceso>
@endsection
