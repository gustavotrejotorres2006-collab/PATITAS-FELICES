{{--
    Elegir la mascota duplicada que se fusionará en $mascota.

    Variables esperadas:
    - $mascota (Mascota): mascota que se conserva.
    - $candidatas (Collection<Mascota>): otras mascotas activas y no fusionadas de sus propietarios
      con vínculo activo, primero las de la misma especie (id, codigo, nombre, especie, raza, sexo,
      fecha_nacimiento).
--}}
@extends('layouts.portal')

@section('title', 'Fusionar mascota duplicada')
@section('portal-section', 'Pacientes')
@section('page-heading', 'Fusionar mascota duplicada')
@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.mascotas.index') }}" class="font-semibold text-primary">Mascotas</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.mascotas.show', $mascota) }}" class="font-semibold break-all text-primary">{{ $mascota->nombre }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Fusionar</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-4xl min-w-0 flex-col gap-6">
        <x-alerta-errores />

        <article class="flex flex-col gap-2 rounded-2xl border border-secondary/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
            <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Se conservará</p>
            <p class="flex flex-wrap items-center gap-2 text-lg font-bold text-primary">
                <span class="break-words">{{ $mascota->nombre }}</span>
                <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $mascota->codigo }}</span>
            </p>
            <p class="text-sm capitalize text-on-surface-variant">{{ $mascota->especie }}{{ $mascota->raza ? ' · '.$mascota->raza : '' }}</p>
            <p class="text-sm text-on-surface-variant">Elige la ficha duplicada. Solo aparecen las demás mascotas activas de sus propietarios; antes de fusionar verás una vista previa.</p>
        </article>

        <section aria-labelledby="candidatas-titulo" class="flex min-w-0 flex-col gap-3">
            <h2 id="candidatas-titulo" class="text-xl font-bold text-primary">Otras mascotas de sus propietarios</h2>
            @if ($candidatas->isEmpty())
                <p class="rounded-xl border border-dashed border-outline-variant px-4 py-5 text-sm text-on-surface-variant">Sus propietarios no tienen otras mascotas activas con las que fusionarla.</p>
            @else
                <ul class="flex flex-col gap-3">
                    @foreach ($candidatas as $candidata)
                        @php
                            $mismaEspecie = $candidata->especie === $mascota->especie;
                            $datos = collect([
                                $candidata->raza,
                                $candidata->sexo ? str_replace('_', ' ', $candidata->sexo) : null,
                                $candidata->fecha_nacimiento ? 'Nacimiento: '.$candidata->fecha_nacimiento->format('d/m/Y') : null,
                            ])->filter()->join(' · ');
                        @endphp
                        <li class="flex min-w-0 flex-col gap-3 rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="flex min-w-0 flex-col gap-1">
                                <p class="flex flex-wrap items-center gap-2 font-bold text-primary">
                                    <span class="break-words">{{ $candidata->nombre }}</span>
                                    <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $candidata->codigo }}</span>
                                    <span class="rounded-full bg-surface-container-high px-3 py-1 text-xs font-semibold capitalize text-on-surface-variant">{{ $candidata->especie }}</span>
                                </p>
                                @if ($datos !== '')
                                    <p class="text-sm capitalize text-on-surface-variant">{{ $datos }}</p>
                                @endif
                                @unless ($mismaEspecie)
                                    <p class="text-xs font-semibold text-on-surface-variant">Otra especie: no se podrá fusionar.</p>
                                @endunless
                            </div>
                            <a href="{{ route('portal.mascotas.fusion.preview', [$mascota, $candidata]) }}" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary-container px-4 text-sm font-semibold text-on-primary hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                Revisar fusión<span class="sr-only"> con {{ $candidata->nombre }}</span>
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <a href="{{ route('portal.mascotas.show', $mascota) }}" class="self-start rounded-sm font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Volver a la ficha</a>
    </section>
@endsection
