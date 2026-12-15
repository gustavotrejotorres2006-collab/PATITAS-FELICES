@extends('layouts.public')

@section('title', 'Verifica tu correo')
@section('meta-description', 'Confirma el correo de tu cuenta de cliente.')

@section('header-actions')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            Cerrar sesión
        </button>
    </form>
@endsection

@section('content')
    <section class="grid min-h-[65vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="tarjeta-bento w-full max-w-md p-6 sm:p-8">
            <div class="mb-6 flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-widest text-secondary">Clientes</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">Verifica tu correo</h1>
                <p class="leading-7 text-on-surface-variant">
                    Te enviamos un enlace a <span class="font-semibold text-on-surface">{{ $correo }}</span>. Ábrelo para activar tu cuenta y empezar a agendar citas.
                </p>
            </div>

            <x-alerta-exito :mensaje="session('status')" class="mb-5" />
            <x-alerta-errores class="mb-5" />

            @if ($correoDisponible)
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-full border border-outline-variant px-5 py-3 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Reenviar enlace
                        <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
                    </button>
                </form>
            @else
                <p role="alert" class="rounded-xl border border-outline-variant bg-surface-container px-4 py-3 text-sm leading-6 text-on-surface">
                    {{ \App\Services\CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE }}
                </p>
            @endif
        </div>
    </section>
@endsection
