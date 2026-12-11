@extends('layouts.public')

@section('title', 'Iniciar sesión')
@section('meta-description', 'Accede al portal privado de gestión de Patitas Felices.')

@section('header-actions')
    <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Volver al sitio
    </a>
@endsection

@section('content')
    <section class="grid min-h-[65vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="w-full max-w-md rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-6 shadow-sm sm:p-8">
            <div class="mb-6 flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-widest text-secondary">Portal privado</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">Iniciar sesión</h1>
                <p class="leading-7 text-on-surface-variant">El personal de la clínica ingresa con su correo y contraseña.</p>
            </div>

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

                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Entrar al portal
                    <span class="material-symbols-outlined" aria-hidden="true">login</span>
                </button>
            </form>

            @if (\App\Services\AccesoGoogleService::habilitado())
                <div class="mt-8 flex flex-col gap-4 border-t border-outline-variant/50 pt-6">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-base font-semibold text-primary">¿Eres cliente de la clínica?</h2>
                        <p class="text-sm leading-6 text-on-surface-variant">Consulta tus mascotas y citas con tu cuenta de Google.</p>
                    </div>

                    <a href="{{ route('auth.google.redirect') }}" class="inline-flex min-h-12 items-center justify-center gap-3 rounded-lg border border-outline-variant bg-surface-container-lowest px-5 py-3 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <svg class="size-5 shrink-0" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                            <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                            <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                            <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                            <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                        </svg>
                        Continuar con Google
                    </a>
                </div>
            @endif
        </div>
    </section>
@endsection
