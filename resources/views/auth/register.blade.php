@extends('layouts.public')

@section('title', 'Registrarse')
@section('meta-description', 'Crea tu cuenta de propietario en Patitas Felices para consultar el historial de salud y citas de tus mascotas.')

@section('header-actions')
    <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Volver al sitio
    </a>
    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary-container px-4 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Iniciar sesión
    </a>
@endsection

@section('content')
    <section class="grid min-h-[65vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="w-full max-w-md rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-6 shadow-sm sm:p-8">
            <div class="mb-6 flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-widest text-secondary">Propietarios y familias</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">Crear cuenta</h1>
                <p class="leading-7 text-on-surface-variant">Regístrate con un correo único para consultar el estado de salud, vacunas aplicadas y citas de tus mascotas.</p>
            </div>

            <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-5">
                @csrf

                <div class="flex flex-col gap-2">
                    <label for="name" class="text-sm font-semibold text-primary">Nombre completo</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        value="{{ old('name') }}"
                        autocomplete="name"
                        required
                        autofocus
                        aria-describedby="@error('name') name-error @enderror"
                        @error('name') aria-invalid="true" @enderror
                        class="min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none transition focus:border-secondary focus:ring-2 focus:ring-secondary/30"
                    >
                    @error('name')
                        <p id="name-error" class="text-sm font-medium text-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="email" class="text-sm font-semibold text-primary">Correo electrónico</label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value="{{ old('email') }}"
                        autocomplete="email"
                        required
                        aria-describedby="@error('email') email-error @enderror"
                        @error('email') aria-invalid="true" @enderror
                        class="min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none transition focus:border-secondary focus:ring-2 focus:ring-secondary/30"
                    >
                    @error('email')
                        <p id="email-error" class="text-sm font-medium text-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="telefono" class="text-sm font-semibold text-primary">Teléfono <span class="font-normal text-on-surface-variant">(opcional)</span></label>
                    <input
                        id="telefono"
                        name="telefono"
                        type="tel"
                        value="{{ old('telefono') }}"
                        autocomplete="tel"
                        placeholder="Ej. 5523448965"
                        aria-describedby="@error('telefono') telefono-error @enderror"
                        @error('telefono') aria-invalid="true" @enderror
                        class="min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none transition focus:border-secondary focus:ring-2 focus:ring-secondary/30"
                    >
                    @error('telefono')
                        <p id="telefono-error" class="text-sm font-medium text-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="password" class="text-sm font-semibold text-primary">Contraseña</label>
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="new-password"
                        required
                        minlength="8"
                        aria-describedby="@error('password') password-error @enderror"
                        @error('password') aria-invalid="true" @enderror
                        class="min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none transition focus:border-secondary focus:ring-2 focus:ring-secondary/30"
                    >
                    @error('password')
                        <p id="password-error" class="text-sm font-medium text-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="password_confirmation" class="text-sm font-semibold text-primary">Confirmar contraseña</label>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        autocomplete="new-password"
                        required
                        minlength="8"
                        class="min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none transition focus:border-secondary focus:ring-2 focus:ring-secondary/30"
                    >
                </div>

                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Registrarse
                    <span class="material-symbols-outlined" aria-hidden="true">person_add</span>
                </button>
            </form>

            <p class="mt-6 border-t border-outline-variant/40 pt-5 text-center text-sm text-on-surface-variant">
                ¿Ya tienes una cuenta?
                <a href="{{ route('login') }}" class="font-semibold text-primary underline underline-offset-4 hover:text-primary-container">Iniciar sesión</a>
            </p>
        </div>
    </section>
@endsection
