{{--
    Formas de entrar a la cuenta de cliente (AccesoController@show).

    Variables: $usuario (User) y $conGoogle (bool: Google está configurado).
    Vincular usa solo el botón de Google; desvincular pide la contraseña actual.
    Las cuentas creadas con Google pueden crear aquí su contraseña.
--}}
@extends('layouts.cliente')

@section('title', 'Formas de entrar')
@section('page-heading', 'Formas de entrar')

@section('alertas')
    <x-alerta-errores :excepto="['password']" />
@endsection

@php
    $vinculada = $usuario->google_id !== null;
@endphp

@section('content')
    <div class="mx-auto flex w-full max-w-2xl flex-col gap-4">
        <section aria-labelledby="correo-titulo" data-bento-card class="tarjeta-bento flex flex-col gap-2 p-5 sm:p-8">
            <h2 id="correo-titulo" class="text-xl font-bold text-primary">Correo y contraseña</h2>
            <p class="break-all font-semibold text-on-surface">{{ $usuario->email }}</p>
            @if ($usuario->email_verified_at === null)
                <p class="text-sm leading-6 text-on-surface-variant">
                    Aún no confirmamos que este correo sea tuyo.
                    @if ($conGoogle && ! $vinculada)
                        Si es una cuenta de Google, vincúlala aquí abajo y quedará confirmado.
                    @endif
                </p>
            @endif

            @if ($usuario->sin_contrasena)
                <p class="leading-7 text-on-surface-variant">Crea una contraseña para entrar también escribiendo tu correo, sin usar Google.</p>
                <form method="POST" action="{{ route('cliente.acceso.contrasena.crear') }}" class="mt-3 flex flex-col gap-5">
                    @csrf
                    @method('PUT')
                    <x-campo name="password" label="Contraseña nueva" requerido ayuda="Mínimo 12 caracteres, con mayúsculas, minúsculas y números.">
                        <x-campo-contrasena id="password" name="password" autocomplete="new-password" required maxlength="72" />
                    </x-campo>
                    <x-campo name="password_confirmation" label="Confirma la contraseña" requerido>
                        <x-campo-contrasena id="password_confirmation" name="password_confirmation" autocomplete="new-password" required maxlength="72" />
                    </x-campo>
                    <div class="flex sm:justify-end">
                        <x-boton class="w-full justify-center sm:w-auto">Crear contraseña</x-boton>
                    </div>
                </form>
            @else
                <p class="text-sm leading-6 text-on-surface-variant">Puedes entrar escribiendo tu correo y tu contraseña.</p>
            @endif
        </section>

        @if ($conGoogle || $vinculada)
            <section aria-labelledby="google-titulo" data-bento-card class="tarjeta-bento flex flex-col gap-5 p-5 sm:p-8">
                <div class="flex flex-col gap-2">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="google-titulo" class="text-xl font-bold text-primary">Google</h2>
                        <span @class([
                            'rounded-full px-3 py-1 text-xs font-bold',
                            'bg-secondary-container text-on-secondary-container' => $vinculada,
                            'bg-surface-container text-on-surface-variant' => ! $vinculada,
                        ])>{{ $vinculada ? 'Vinculada' : 'Sin vincular' }}</span>
                    </div>
                    <p class="leading-7 text-on-surface-variant">
                        @if ($vinculada)
                            Puedes entrar con «Continuar con Google». Para quitarla, escribe la contraseña de tu cuenta de {{ config('clinica.nombre') ?: 'Patitas Felices' }}: será tu única forma de entrar.
                        @else
                            Vincula tu cuenta de Google para entrar sin escribir tu contraseña. Podrás seguir usando las dos formas.
                        @endif
                    </p>
                </div>

                @if ($vinculada && $usuario->sin_contrasena)
                    <p class="text-sm leading-6 text-on-surface-variant">Para desvincular Google, primero crea una contraseña.</p>
                @elseif ($vinculada)
                    <form method="POST" action="{{ route('cliente.acceso.google.desvincular') }}" class="flex flex-col gap-5">
                        @csrf
                        @method('DELETE')
                        <x-campo name="password" label="Tu contraseña" requerido ayuda="Es la contraseña de esta página, no la de Google.">
                            <x-campo-contrasena
                                id="password"
                                name="password"
                                autocomplete="current-password"
                                required
                                maxlength="255"
                                :aria-invalid="$errors->has('password') ? 'true' : null"
                                :aria-describedby="trim('password-ayuda '.($errors->has('password') ? 'password-error' : ''))"
                            />
                        </x-campo>
                        <div class="flex sm:justify-end">
                            <x-boton variante="peligro" class="w-full justify-center sm:w-auto">Desvincular Google</x-boton>
                        </div>
                    </form>
                @else
                    <form method="POST" action="{{ route('cliente.acceso.google.vincular') }}">
                        @csrf
                        <x-boton-google envia etiqueta="Vincular con Google" />
                    </form>
                @endif
            </section>
        @endif
    </div>
@endsection
