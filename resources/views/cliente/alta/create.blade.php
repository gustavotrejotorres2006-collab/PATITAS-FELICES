{{--
    Alta de la ficha de propietario propia desde el portal de clientes.

    Variables (AltaController@create):
    - $correo (string): correo de la cuenta. Se muestra como texto y no se
      envía: el servidor lo fija desde la cuenta autenticada.
    - $correoVerificado (bool): si no lo está, el correo no se guarda en la ficha.
    - $nombre, $apellidos y $telefono (?string): datos del registro, como valor inicial.

    Campos: nombre (obligatorio), apellido, telefono (obligatorio) y direccion.
    Los errores de cada campo se muestran junto a su control.
--}}
@extends('layouts.cliente')

@section('title', 'Registrar mi ficha')
@section('page-heading', 'Registrar mi ficha')

@php
    $claseCampo = 'campo min-h-12 px-4 py-3';
@endphp

@section('alertas')
    <x-alerta-errores :excepto="['nombre', 'apellido', 'telefono', 'direccion']" />
@endsection

@section('content')
    <section class="mx-auto flex w-full max-w-2xl flex-col gap-6">
        <div class="flex flex-col gap-2">
            <p class="leading-7 text-on-surface-variant">Con estos datos la clínica podrá contactarte y podrás agregar a tus mascotas.</p>
        </div>

        <form method="POST" action="{{ route('cliente.alta.store') }}" class="tarjeta-bento flex flex-col gap-5 p-5 sm:p-8">
            @csrf

            <div class="flex flex-col gap-1 rounded-xl bg-surface-container-low px-4 py-3">
                <p class="text-sm font-semibold text-primary">Correo de tu cuenta</p>
                <p class="break-all text-on-surface">{{ $correo }}</p>
                <p class="text-xs text-on-surface-variant">{{ $correoVerificado ? 'Se usa el correo con el que iniciaste sesión.' : 'Aún no está confirmado, así que no se agrega a tu ficha. La clínica te contactará por teléfono.' }}</p>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="flex flex-col gap-2">
                    <label for="nombre" class="text-sm font-semibold text-primary">Nombre <span aria-hidden="true">*</span></label>
                    <input
                        id="nombre"
                        name="nombre"
                        value="{{ old('nombre', $nombre) }}"
                        maxlength="255"
                        autocomplete="given-name"
                        required
                        class="{{ $claseCampo }}"
                        @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror
                    >
                    @error('nombre') <p id="nombre-error" class="text-sm font-medium text-error">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="apellido" class="text-sm font-semibold text-primary">Apellidos</label>
                    <input
                        id="apellido"
                        name="apellido"
                        value="{{ old('apellido', $apellidos) }}"
                        maxlength="255"
                        autocomplete="family-name"
                        class="{{ $claseCampo }}"
                        @error('apellido') aria-invalid="true" aria-describedby="apellido-error" @enderror
                    >
                    @error('apellido') <p id="apellido-error" class="text-sm font-medium text-error">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-2 sm:col-span-2">
                    <label for="telefono" class="text-sm font-semibold text-primary">Teléfono <span aria-hidden="true">*</span></label>
                    <input
                        id="telefono"
                        name="telefono"
                        type="tel"
                        value="{{ old('telefono', $telefono) }}"
                        maxlength="50"
                        autocomplete="tel"
                        inputmode="tel"
                        required
                        aria-describedby="telefono-ayuda @error('telefono') telefono-error @enderror"
                        class="{{ $claseCampo }}"
                        @error('telefono') aria-invalid="true" @enderror
                    >
                    <p id="telefono-ayuda" class="text-sm text-on-surface-variant">Con lada, por ejemplo 55 1234 5678.</p>
                    @error('telefono') <p id="telefono-error" class="text-sm font-medium text-error">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-2 sm:col-span-2">
                    <label for="direccion" class="text-sm font-semibold text-primary">Dirección</label>
                    <textarea
                        id="direccion"
                        name="direccion"
                        rows="3"
                        maxlength="500"
                        autocomplete="street-address"
                        class="campo px-4 py-3"
                        @error('direccion') aria-invalid="true" aria-describedby="direccion-error" @enderror
                    >{{ old('direccion') }}</textarea>
                    @error('direccion') <p id="direccion-error" class="text-sm font-medium text-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex flex-col-reverse gap-3 border-t border-outline-variant/40 pt-5 sm:flex-row sm:justify-end">
                <a href="{{ route('cliente.inicio') }}" class="inline-flex min-h-12 items-center justify-center rounded-full border border-outline-variant px-4 py-2 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Cancelar</a>
                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Registrar mi ficha
                </button>
            </div>
        </form>
    </section>
@endsection
