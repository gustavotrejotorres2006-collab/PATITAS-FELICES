{{--
    Inicio de sesión de clientes y personal.

    Primero correo y contraseña y, tras el separador «o», «Continuar con Google»
    (cuentas de cliente, si `AccesoGoogleService::habilitado()`). «Recordarme»
    solo tiene efecto en las cuentas de cliente (ver `AuthService::login()`).
    Los enlaces a la recuperación de contraseña y al registro solo aparecen si sus
    rutas existen (`password.request` y `registro`).
--}}
@extends('layouts.public')

@section('title', 'Iniciar sesión')
@section('meta-description', 'Inicia sesión en Patitas Felices: cuenta de clientes y portal del personal.')
@section('sin-acceso', '1')

@section('header-actions')
    <a href="{{ route('home') }}" class="hidden min-h-11 items-center sm:inline-flex justify-center rounded-full border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Volver al sitio
    </a>
@endsection

@section('content')
    @php
        $conGoogle = \App\Services\AccesoGoogleService::habilitado();
    @endphp

    <x-pantalla-acceso titulo="Iniciar sesión" descripcion="Entra a tu cuenta de cliente o al portal del personal de la clínica.">
        <x-alerta-exito :mensaje="session('status')" variante="suave" />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-5">
            @csrf

            <div class="flex flex-col gap-2">
                <label for="email" class="text-sm font-semibold text-primary">Correo electrónico</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    autocomplete="username"
                    inputmode="email"
                    required
                    autofocus
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                    class="campo min-h-12 px-4 py-3"
                >
                @error('email')
                    <p id="email-error" class="text-sm font-medium text-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-col gap-2">
                <div class="flex items-center justify-between gap-3">
                    <label for="password" class="text-sm font-semibold text-primary">Contraseña</label>
                    @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}" class="rounded-md text-sm font-semibold text-secondary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">¿Olvidaste tu contraseña?</a>
                    @endif
                </div>
                <x-campo-contrasena
                    id="password"
                    name="password"
                    autocomplete="current-password"
                    required
                    :aria-invalid="$errors->has('password') ? 'true' : null"
                    :aria-describedby="$errors->has('password') ? 'password-error' : null"
                />
                @error('password')
                    <p id="password-error" class="text-sm font-medium text-error">{{ $message }}</p>
                @enderror
            </div>

            <label class="flex min-h-11 w-fit items-center gap-3 text-sm text-on-surface-variant">
                <input name="recordarme" type="checkbox" value="1" @checked(old('recordarme')) class="size-4 shrink-0 accent-primary">
                <span>Recordarme en este equipo <span class="text-xs">(solo clientes)</span></span>
            </label>

            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                Entrar
                <x-marca.icono nombre="login" />
            </button>
        </form>

        @if ($conGoogle)
            <x-separador-acceso />
            <x-boton-google />
        @endif

        @if (Route::has('registro'))
            <x-slot:pie>
                ¿No tienes cuenta?
                <a href="{{ route('registro') }}" class="rounded-md font-semibold text-secondary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Crea una</a>
            </x-slot:pie>
        @endif
    </x-pantalla-acceso>
@endsection
