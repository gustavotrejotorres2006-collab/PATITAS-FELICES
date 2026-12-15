@extends('layouts.public')

@section('title', 'Recuperar contraseña')
@section('meta-description', 'Solicita un enlace para restablecer la contraseña de tu cuenta de cliente.')

@section('header-actions')
    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Iniciar sesión
    </a>
@endsection

@section('content')
    <section class="grid min-h-[65vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="tarjeta-bento w-full max-w-md p-6 sm:p-8">
            <div class="mb-6 flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-widest text-secondary">Clientes</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">Recuperar contraseña</h1>
                <p class="leading-7 text-on-surface-variant">Escribe el correo de tu cuenta de cliente y te enviaremos un enlace para elegir una contraseña nueva. Si eres parte del personal, pide a un Administrador que la restablezca.</p>
            </div>

            <x-alerta-exito :mensaje="session('status')" class="mb-5" />

            @if (! $correoDisponible)
                <p role="alert" class="rounded-xl border border-outline-variant bg-surface-container px-4 py-3 text-sm leading-6 text-on-surface">
                    {{ \App\Services\CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE }}
                </p>
            @else
                <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-5">
                    @csrf

                    <x-campo name="email" label="Correo electrónico" requerido>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required maxlength="255" autofocus class="campo min-h-12 px-4 py-3" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    </x-campo>

                    <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Enviar enlace
                        <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
                    </button>
                </form>
            @endif
        </div>
    </section>
@endsection
