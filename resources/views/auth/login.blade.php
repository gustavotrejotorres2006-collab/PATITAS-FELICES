@extends('layouts.public')

@section('title', 'Iniciar sesión')
@section('meta-description', 'Inicia sesión en Patitas Felices: portal del personal y cuenta de clientes.')

@section('header-actions')
    <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Volver al sitio
    </a>
@endsection

@section('content')
    <section class="grid min-h-[65vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="tarjeta-bento w-full max-w-md p-6 sm:p-8">
            <div class="mb-6 flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-widest text-secondary">Patitas Felices</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">Iniciar sesión</h1>
                <p class="leading-7 text-on-surface-variant">Personal de la clínica y clientes ingresan con su correo y contraseña.</p>
            </div>

            <x-alerta-exito :mensaje="session('status')" class="mb-5" />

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
                        required
                        autofocus
                        aria-describedby="@error('email') email-error @enderror"
                        @error('email') aria-invalid="true" @enderror
                        class="campo min-h-12 px-4 py-3"
                    >
                    @error('email')
                        <p id="email-error" class="text-sm font-medium text-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="password" class="text-sm font-semibold text-primary">Contraseña</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        required
                        aria-describedby="@error('password') password-error @enderror"
                        @error('password') aria-invalid="true" @enderror
                        class="campo min-h-12 px-4 py-3"
                    >
                    @error('password')
                        <p id="password-error" class="text-sm font-medium text-error">{{ $message }}</p>
                    @enderror
                </div>

                <a href="{{ route('password.request') }}" class="-mt-2 self-end text-sm font-semibold text-secondary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">¿Olvidaste tu contraseña?</a>

                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Entrar
                    <span class="material-symbols-outlined" aria-hidden="true">login</span>
                </button>
            </form>

            <div class="mt-8 flex flex-col gap-4 border-t border-outline-variant/50 pt-6">
                <div class="flex flex-col gap-1">
                    <h2 class="text-base font-semibold text-primary">¿Eres cliente de la clínica?</h2>
                    <p class="text-sm leading-6 text-on-surface-variant">Crea tu cuenta para agendar citas, consultar a tus mascotas y comprar en la tienda.</p>
                </div>

                @if (\App\Services\AccesoGoogleService::habilitado())
                    @include('auth.partials.boton-google')
                @endif

                <a href="{{ route('registro') }}" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full border border-outline-variant px-5 py-3 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Crear cuenta con correo
                    <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
                </a>
            </div>
        </div>
    </section>
@endsection
