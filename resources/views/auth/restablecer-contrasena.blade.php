@extends('layouts.public')

@section('title', 'Restablecer contraseña')
@section('meta-description', 'Elige una contraseña nueva para tu cuenta de cliente.')

@section('content')
    @php
        $claseCampo = 'campo min-h-12 px-4 py-3';
    @endphp
    <section class="grid min-h-[65vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="tarjeta-bento w-full max-w-md p-6 sm:p-8">
            <div class="mb-6 flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-widest text-secondary">Clientes</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary">Contraseña nueva</h1>
                <p class="leading-7 text-on-surface-variant">Confirma el correo de tu cuenta y elige una contraseña nueva.</p>
            </div>

            <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-5">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                <x-campo name="email" label="Correo electrónico" requerido>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required maxlength="255" autofocus class="{{ $claseCampo }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                </x-campo>

                <x-campo name="password" label="Contraseña nueva" requerido ayuda="Mínimo 12 caracteres, con mayúsculas, minúsculas y números.">
                    <input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72" aria-describedby="password-ayuda @error('password') password-error @enderror" class="{{ $claseCampo }}" @error('password') aria-invalid="true" @enderror>
                </x-campo>

                <x-campo name="password_confirmation" label="Confirma la contraseña" requerido>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12" maxlength="72" class="{{ $claseCampo }}">
                </x-campo>

                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Guardar contraseña
                    <span class="material-symbols-outlined" aria-hidden="true">lock</span>
                </button>
            </form>
        </div>
    </section>
@endsection
