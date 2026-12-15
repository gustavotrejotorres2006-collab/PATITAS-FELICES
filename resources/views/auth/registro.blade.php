@extends('layouts.public')

@section('title', 'Crear cuenta')
@section('meta-description', 'Crea tu cuenta de cliente en Patitas Felices para agendar citas y comprar en la tienda.')

@section('header-actions')
    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Iniciar sesión
    </a>
@endsection

@section('content')
    @php
        $claseCampo = 'campo min-h-12 px-4 py-3';
    @endphp
    <section class="grid min-h-[65vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="tarjeta-bento w-full max-w-md p-6 sm:p-8">
            <div class="mb-6 flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-widest text-secondary">Clientes</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">Crear cuenta</h1>
                <p class="leading-7 text-on-surface-variant">Agenda citas, consulta a tus mascotas y compra en la tienda de la clínica.</p>
            </div>

            @if (\App\Services\AccesoGoogleService::habilitado())
                <div class="mb-6 flex flex-col gap-4 border-b border-outline-variant/50 pb-6">
                    @include('auth.partials.boton-google')
                </div>
            @endif

            @if (! $correoDisponible)
                <p role="alert" class="rounded-xl border border-outline-variant bg-surface-container px-4 py-3 text-sm leading-6 text-on-surface">
                    {{ \App\Services\CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE }}
                </p>
            @else
                <form method="POST" action="{{ route('registro.store') }}" class="flex flex-col gap-5">
                    @csrf

                    <x-campo name="name" label="Nombre completo" requerido>
                        <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required maxlength="255" class="{{ $claseCampo }}" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    </x-campo>

                    <x-campo name="email" label="Correo electrónico" requerido>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required maxlength="255" class="{{ $claseCampo }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    </x-campo>

                    <x-campo name="password" label="Contraseña" requerido ayuda="Mínimo 12 caracteres, con mayúsculas, minúsculas y números.">
                        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72" aria-describedby="password-ayuda @error('password') password-error @enderror" class="{{ $claseCampo }}" @error('password') aria-invalid="true" @enderror>
                    </x-campo>

                    <x-campo name="password_confirmation" label="Confirma la contraseña" requerido>
                        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12" maxlength="72" class="{{ $claseCampo }}">
                    </x-campo>

                    <div class="flex flex-col gap-2">
                        <label class="flex items-start gap-3 text-sm leading-6 text-on-surface-variant">
                            <input name="acepta_privacidad" type="checkbox" value="1" @checked(old('acepta_privacidad')) required class="mt-1 size-4 shrink-0" @error('acepta_privacidad') aria-invalid="true" aria-describedby="acepta_privacidad-error" @enderror>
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

            <p class="mt-6 text-center text-sm text-on-surface-variant">
                ¿Ya tienes cuenta?
                <a href="{{ route('login') }}" class="font-semibold text-secondary underline-offset-4 hover:underline">Inicia sesión</a>
            </p>
        </div>
    </section>
@endsection
