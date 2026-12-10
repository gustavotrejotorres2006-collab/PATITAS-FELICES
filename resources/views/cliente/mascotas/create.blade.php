{{--
    Alta de una mascota desde el portal de clientes.

    Variables (MascotaController@create):
    - $fichas (Collection<Propietario>): fichas propias (al menos una). Con una
      sola ficha `propietario_id` viaja oculto; con varias se elige en un select.
    - $especies (Mascota::ESPECIES) y $sexos (Mascota::SEXOS): los campos de la
      mascota se reutilizan de `portal.mascotas.partials.form`, que ya los usa, sin
      el campo interno `observaciones` (`mostrarObservaciones` = false).

    Los errores de cada campo se muestran junto a su control; el layout solo
    lista los demás (por ejemplo, `propietario_id` cuando la ficha va oculta).
--}}
@extends('layouts.cliente')

@section('title', 'Agregar mascota')

@php
    $variasFichas = $fichas->count() > 1;
    $camposEnLinea = ['nombre', 'especie', 'raza', 'sexo', 'fecha_nacimiento', 'color'];
    if ($variasFichas) {
        $camposEnLinea[] = 'propietario_id';
    }
@endphp

@section('alertas')
    <x-alerta-exito variante="suave" />
    <x-alerta-errores :excepto="$camposEnLinea" />
@endsection

@section('content')
    <nav aria-label="Ruta de navegación" class="text-sm text-on-surface-variant">
        <a href="{{ route('cliente.mascotas.index') }}" class="inline-flex min-h-11 items-center rounded-md font-semibold text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Mis mascotas</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Agregar mascota</span>
    </nav>

    <section class="mx-auto flex w-full max-w-3xl flex-col gap-6">
        <div class="flex flex-col gap-2">
            <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Agregar mascota</h1>
            <p class="leading-7 text-on-surface-variant">Cuéntanos sobre tu mascota. El personal de la clínica confirmará sus datos en tu próxima visita.</p>
        </div>

        <form method="POST" action="{{ route('cliente.mascotas.store') }}" class="flex flex-col gap-6 rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-8">
            @csrf

            @if ($variasFichas)
                <div class="flex flex-col gap-2">
                    <label for="propietario_id" class="text-sm font-semibold text-primary">Ficha de propietario <span aria-hidden="true">*</span></label>
                    <select
                        id="propietario_id"
                        name="propietario_id"
                        required
                        class="campo min-h-12 px-4 py-3"
                        @error('propietario_id') aria-invalid="true" aria-describedby="propietario-id-error" @enderror
                    >
                        <option value="">Selecciona una ficha</option>
                        @foreach ($fichas as $ficha)
                            <option value="{{ $ficha->id }}" @selected((string) old('propietario_id') === (string) $ficha->id)>{{ trim($ficha->nombre.' '.$ficha->apellido) }} ({{ $ficha->codigo }})</option>
                        @endforeach
                    </select>
                    @error('propietario_id') <p id="propietario-id-error" class="text-sm text-error">{{ $message }}</p> @enderror
                </div>
            @else
                <input type="hidden" name="propietario_id" value="{{ $fichas->first()->id }}">
            @endif

            @include('portal.mascotas.partials.form', ['especies' => $especies, 'mostrarObservaciones' => false])

            <div class="flex flex-col-reverse gap-3 border-t border-outline-variant/40 pt-5 sm:flex-row sm:justify-end">
                <a href="{{ route('cliente.mascotas.index') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant px-4 py-2 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Cancelar</a>
                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Guardar mascota
                </button>
            </div>
        </form>
    </section>
@endsection
