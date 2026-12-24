{{--
    Formas de entrar a la cuenta de cliente (AccesoController@show).

    Variables: $usuario (User) y $conGoogle (bool: Google está configurado).
    Vincular usa solo el botón de Google; desvincular pide la contraseña actual.
    Aquí también se crea o cambia la contraseña.
--}}
@extends('layouts.cliente')

@section('title', 'Contraseña y acceso')
@section('page-heading', 'Contraseña y acceso')

@section('alertas')
    <x-alerta-errores :excepto="['password', 'contrasena_actual', 'password_nueva']" />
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

        </section>

        <section aria-labelledby="contrasena-titulo" data-bento-card class="tarjeta-bento flex flex-col gap-4 p-5 sm:p-8">
            <div class="flex items-center gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-secondary-container text-on-secondary-container" aria-hidden="true">
                    <x-marca.icono nombre="lock" class="text-2xl" />
                </span>
                <h2 id="contrasena-titulo" class="text-xl font-bold text-primary">{{ $usuario->sin_contrasena ? 'Crear contraseña' : 'Cambiar contraseña' }}</h2>
            </div>
            <p class="leading-7 text-on-surface-variant">
                @if ($usuario->sin_contrasena)
                    Crea una contraseña para entrar también escribiendo tu correo, sin usar Google.
                @else
                    Al cambiarla se cierra tu sesión en los demás dispositivos.
                @endif
            </p>
            <form method="POST" action="{{ route('cliente.acceso.contrasena') }}" class="flex flex-col gap-5">
                @csrf
                @method('PUT')
                @unless ($usuario->sin_contrasena)
                    <x-campo name="contrasena_actual" label="Contraseña actual" requerido>
                        <x-campo-contrasena id="contrasena_actual" name="contrasena_actual" autocomplete="current-password" required maxlength="255" />
                    </x-campo>
                @endunless
                <x-campo name="password_nueva" label="Contraseña nueva" requerido ayuda="Mínimo 12 caracteres, con mayúsculas, minúsculas y números.">
                    <x-campo-contrasena id="password_nueva" name="password_nueva" autocomplete="new-password" required maxlength="72" />
                </x-campo>
                <x-campo name="password_nueva_confirmation" label="Confirma la contraseña nueva" requerido>
                    <x-campo-contrasena id="password_nueva_confirmation" name="password_nueva_confirmation" autocomplete="new-password" required maxlength="72" />
                </x-campo>
                <div class="flex sm:justify-end">
                    <x-boton class="w-full justify-center sm:w-auto">{{ $usuario->sin_contrasena ? 'Crear contraseña' : 'Cambiar contraseña' }}</x-boton>
                </div>
            </form>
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
