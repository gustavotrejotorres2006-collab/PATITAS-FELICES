{{--
    Registro de cuentas de cliente (RegistroClienteController@create).

    Primero la cuenta con correo y contraseña y, tras el separador «o», Google (si
    `AccesoGoogleService::habilitado()`). Si la clínica no puede enviar correos
    (`$correoDisponible = false`) se avisa que la contraseña no se puede recuperar.

    Variables: $correoDisponible (bool). Campos: name, apellidos, email, telefono, password,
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
        <form method="POST" action="{{ route('registro.store') }}" class="flex flex-col gap-5">
            @csrf

            <x-campo name="name" label="Nombre(s)" requerido>
                <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="given-name" required maxlength="100" class="{{ $claseCampo }}" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
            </x-campo>

            <x-campo name="apellidos" label="Apellidos" requerido>
                <input id="apellidos" name="apellidos" type="text" value="{{ old('apellidos') }}" autocomplete="family-name" required maxlength="150" class="{{ $claseCampo }}" @error('apellidos') aria-invalid="true" aria-describedby="apellidos-error" @enderror>
            </x-campo>

            <x-campo name="email" label="Correo electrónico" requerido>
                <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" inputmode="email" required maxlength="255" class="{{ $claseCampo }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            </x-campo>

            <x-campo name="telefono" label="Teléfono" requerido ayuda="Con lada, por ejemplo 55 1234 5678.">
                <input id="telefono" name="telefono" type="tel" value="{{ old('telefono') }}" autocomplete="tel" inputmode="tel" required maxlength="50" class="{{ $claseCampo }}" aria-describedby="telefono-ayuda @error('telefono') telefono-error @enderror" @error('telefono') aria-invalid="true" @enderror>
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

            @unless ($correoDisponible)
                <p class="flex items-start gap-3 rounded-2xl border border-outline-variant bg-surface-container-low px-4 py-3 text-sm leading-6 text-on-surface">
                    <x-marca.icono nombre="info" class="shrink-0 text-xl text-on-surface-variant" />
                    <span>Guarda bien tu contraseña: por ahora no podemos ayudarte a recuperarla por correo.@if ($conGoogle) Después puedes vincular tu cuenta de Google para tener otra forma de entrar.@endif</span>
                </p>
            @endunless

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
                <x-marca.icono nombre="person_add" />
            </button>
        </form>

        @if ($conGoogle)
            <x-separador-acceso />
            <x-boton-google etiqueta="Registrarme con Google" />
        @endif

        <x-slot:pie>
            ¿Ya tienes cuenta?
            <a href="{{ route('login') }}" class="rounded-md font-semibold text-secondary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Inicia sesión</a>
        </x-slot:pie>
    </x-pantalla-acceso>
@endsection
