{{--
    Elegir el propietario duplicado que se fusionará en $propietario.

    Variables esperadas:
    - $propietario (Propietario): propietario que se conserva.
    - $sugerencias (Collection<Propietario>): posibles duplicados por teléfono o correo
      (id, codigo, nombre, apellido, telefono, email, estado).
    - $busqueda (string): término recibido en ?buscar=.
    - $resultados (Collection<Propietario>): resultados de la búsqueda manual (mismas columnas).
--}}
@extends('layouts.portal')

@php
    $nombreCompleto = trim($propietario->nombre.' '.$propietario->apellido);
    $grupos = [
        'sugerencias' => [
            'titulo' => 'Posibles duplicados',
            'descripcion' => 'Propietarios con el mismo teléfono o correo electrónico.',
            'lista' => $sugerencias,
            'vacio' => 'No hay otros propietarios con el mismo teléfono o correo.',
        ],
    ];

    if ($busqueda !== '') {
        $grupos['resultados'] = [
            'titulo' => 'Resultados de la búsqueda',
            'descripcion' => 'Coincidencias con «'.$busqueda.'».',
            'lista' => $resultados,
            'vacio' => 'Ningún propietario coincide con la búsqueda.',
        ];
    }
@endphp

@section('title', 'Fusionar propietario duplicado')
@section('portal-section', 'Directorio')
@section('page-heading', 'Fusionar propietario duplicado')
@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.propietarios.index') }}" class="font-semibold text-primary">Propietarios</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.propietarios.show', $propietario) }}" class="font-semibold break-all text-primary">{{ $nombreCompleto }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Fusionar duplicado</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-4xl min-w-0 flex-col gap-6">
        <x-alerta-errores />

        <article class="flex flex-col gap-2 rounded-2xl border border-secondary/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
            <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Se conservará</p>
            <p class="flex flex-wrap items-center gap-2 text-lg font-bold text-primary">
                <span class="break-words">{{ $nombreCompleto }}</span>
                <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $propietario->codigo }}</span>
            </p>
            <p class="text-sm text-on-surface-variant">{{ $propietario->telefono ?: 'Sin teléfono' }} · <span class="break-all">{{ $propietario->email ?: 'Sin correo' }}</span></p>
            <p class="text-sm text-on-surface-variant">Elige el registro duplicado. Antes de fusionar verás una vista previa con todo lo que se moverá; ahí también puedes cambiar cuál se conserva.</p>
        </article>

        <form method="GET" action="{{ route('portal.propietarios.fusion.create', $propietario) }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <x-campo name="buscar" label="Buscar otro propietario" ayuda="Por código, nombre, teléfono o correo." class="min-w-0 grow">
                <input id="buscar" name="buscar" type="search" value="{{ $busqueda }}" maxlength="100" aria-describedby="buscar-ayuda @error('buscar') buscar-error @enderror" @error('buscar') aria-invalid="true" @enderror class="campo min-h-12 w-full min-w-0 px-4 py-3">
            </x-campo>
            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-outline-variant px-5 font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:mb-7">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">search</span>
                Buscar
            </button>
        </form>

        @foreach ($grupos as $clave => $grupo)
            <section aria-labelledby="grupo-{{ $clave }}-titulo" class="flex min-w-0 flex-col gap-3">
                <div>
                    <h2 id="grupo-{{ $clave }}-titulo" class="text-xl font-bold text-primary">{{ $grupo['titulo'] }}</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">{{ $grupo['descripcion'] }}</p>
                </div>
                @if ($grupo['lista']->isEmpty())
                    <p class="rounded-xl border border-dashed border-outline-variant px-4 py-5 text-sm text-on-surface-variant">{{ $grupo['vacio'] }}</p>
                @else
                    <ul class="flex flex-col gap-3">
                        @foreach ($grupo['lista'] as $candidato)
                            @php
                                $nombreCandidato = trim($candidato->nombre.' '.$candidato->apellido);
                            @endphp
                            <li class="flex min-w-0 flex-col gap-3 rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div class="flex min-w-0 flex-col gap-1">
                                    <p class="flex flex-wrap items-center gap-2 font-bold text-primary">
                                        <span class="break-words">{{ $nombreCandidato }}</span>
                                        <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $candidato->codigo }}</span>
                                        @if ($candidato->estado !== 'activo')
                                            <span class="rounded-full bg-surface-container-high px-3 py-1 text-xs font-semibold text-on-surface-variant">Inactivo</span>
                                        @endif
                                    </p>
                                    <p class="text-sm text-on-surface-variant">{{ $candidato->telefono ?: 'Sin teléfono' }} · <span class="break-all">{{ $candidato->email ?: 'Sin correo' }}</span></p>
                                </div>
                                <a href="{{ route('portal.propietarios.fusion.preview', [$propietario, $candidato]) }}" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary-container px-4 text-sm font-semibold text-on-primary hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                    Revisar fusión<span class="sr-only"> con {{ $nombreCandidato }}</span>
                                    <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach

        <a href="{{ route('portal.propietarios.show', $propietario) }}" class="self-start rounded-sm font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Volver a la ficha</a>
    </section>
@endsection
