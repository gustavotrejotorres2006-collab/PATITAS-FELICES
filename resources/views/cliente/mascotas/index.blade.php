{{--
    Mascotas del cliente.

    Variables (MascotaController@index):
    - $mascotas (Collection<Mascota>): mascotas activas de las fichas propias.
    - $fichas (Collection<Propietario>): fichas vinculadas; sin ellas no se puede agregar una mascota.
--}}
@extends('layouts.cliente')

@section('title', 'Mis mascotas')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="flex flex-col gap-2">
            <p class="text-sm font-bold uppercase tracking-widest text-secondary">Mi cuenta</p>
            <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Mis mascotas</h1>
            <p class="max-w-2xl leading-7 text-on-surface-variant">Consulta sus datos, vacunas y desparasitaciones.</p>
        </div>
        @if ($fichas->isNotEmpty())
            <a href="{{ route('cliente.mascotas.create') }}" class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:w-auto">
                <span class="material-symbols-outlined" aria-hidden="true">add</span>
                Agregar mascota
            </a>
        @endif
    </div>

    @if ($mascotas->isNotEmpty())
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($mascotas as $mascota)
                @include('cliente.partials.tarjeta-mascota', ['mascota' => $mascota])
            @endforeach
        </div>
    @else
        <section class="flex flex-col items-center gap-4 rounded-3xl border border-dashed border-outline-variant bg-surface-container-lowest px-5 py-10 text-center">
            <span class="grid size-14 place-items-center rounded-full bg-secondary-container/60 text-on-secondary-container">
                <span class="material-symbols-outlined text-3xl" aria-hidden="true">pets</span>
            </span>
            <div class="flex max-w-md flex-col gap-2">
                <h2 class="text-lg font-bold text-primary">Aún no hay mascotas por aquí</h2>
                @if ($fichas->isNotEmpty())
                    <p class="leading-7 text-on-surface-variant">Agrega a tus mascotas para que la clínica tenga sus datos listos en tu próxima visita.</p>
                @else
                    <p class="leading-7 text-on-surface-variant">Primero necesitamos vincular tu cuenta con tu ficha de la clínica. Desde el inicio puedes ver cómo hacerlo.</p>
                    <a href="{{ route('cliente.inicio') }}" class="mx-auto inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Ir al inicio
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    </a>
                @endif
            </div>
        </section>
    @endif
@endsection
