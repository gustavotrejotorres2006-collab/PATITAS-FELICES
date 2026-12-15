{{--
    Vista previa y confirmación de la fusión de mascotas.
    Solo muestra datos de identificación y conteos: nunca contenido clínico.

    Variables esperadas:
    - $conservada (Mascota): mascota que se conserva, con propietarios (vínculo activo; id, codigo, nombre, apellido).
    - $duplicada (Mascota): mascota que se fusiona, con propietarios (vínculo activo; id, codigo, nombre, apellido).
    - $resumen (array{conteos: array<string, int>, cuenta: string, bloqueos: list<string>, huella: string}):
      resultado de FusionMascotaService::vistaPrevia(). Claves de conteos: vacunaciones, desparasitaciones,
      alergias, antecedentes, seguimientos, citas, citas_abiertas, atenciones, hospitalizaciones, cirugias,
      vinculos_mover, vinculos_combinar, permisos_mover, permisos_conservados. cuenta siempre es 'ninguna'.
    - $puedeFusionar (bool): true si no hay bloqueos.
--}}
@extends('layouts.portal')

@php
    $conteos = $resumen['conteos'];
    $tarjetas = [
        ['titulo' => 'Se conserva', 'registro' => $conservada, 'conserva' => true],
        ['titulo' => 'Se marcará como fusionada', 'registro' => $duplicada, 'conserva' => false],
    ];
    $grupos = [
        'Propietarios y permisos' => [
            ['etiqueta' => 'Propietarios que pasan a la mascota conservada', 'cantidad' => $conteos['vinculos_mover'] ?? 0],
            ['etiqueta' => 'Propietarios que ya compartían', 'cantidad' => $conteos['vinculos_combinar'] ?? 0, 'detalle' => 'Se combinan en un solo vínculo.'],
            ['etiqueta' => 'Permisos que se transfieren', 'cantidad' => $conteos['permisos_mover'] ?? 0],
            ['etiqueta' => 'Permisos repetidos', 'cantidad' => $conteos['permisos_conservados'] ?? 0, 'detalle' => 'La conservada ya los tiene; quedan en el registro fusionado.'],
        ],
        'Agenda y atención' => [
            ['etiqueta' => 'Citas', 'cantidad' => $conteos['citas'] ?? 0, 'detalle' => ($conteos['citas_abiertas'] ?? 0) > 0 ? trans_choice('{1} De ellas, :n sigue pendiente o en curso.|[2,*] De ellas, :n siguen pendientes o en curso.', $conteos['citas_abiertas'], ['n' => $conteos['citas_abiertas']]) : null],
            ['etiqueta' => 'Atenciones', 'cantidad' => $conteos['atenciones'] ?? 0],
            ['etiqueta' => 'Hospitalizaciones', 'cantidad' => $conteos['hospitalizaciones'] ?? 0],
            ['etiqueta' => 'Cirugías', 'cantidad' => $conteos['cirugias'] ?? 0],
        ],
        'Cartilla y expediente' => [
            ['etiqueta' => 'Vacunas aplicadas', 'cantidad' => $conteos['vacunaciones'] ?? 0],
            ['etiqueta' => 'Desparasitaciones', 'cantidad' => $conteos['desparasitaciones'] ?? 0],
            ['etiqueta' => 'Alergias registradas', 'cantidad' => $conteos['alergias'] ?? 0],
            ['etiqueta' => 'Antecedentes', 'cantidad' => $conteos['antecedentes'] ?? 0],
            ['etiqueta' => 'Seguimientos', 'cantidad' => $conteos['seguimientos'] ?? 0],
        ],
    ];
    $estados = ['activo' => 'Activa', 'inactivo' => 'Inactiva'];
    $nombrePropietario = fn ($propietario): string => trim($propietario->nombre.' '.$propietario->apellido);
@endphp

@section('title', 'Vista previa de la fusión')
@section('portal-section', 'Pacientes')
@section('page-heading', 'Vista previa de la fusión')
@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.mascotas.index') }}" class="font-semibold text-primary">Mascotas</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.mascotas.show', $conservada) }}" class="font-semibold break-all text-primary">{{ $conservada->nombre }}</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.mascotas.fusion.create', $conservada) }}" class="font-semibold text-primary">Fusionar</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Vista previa</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-5xl min-w-0 flex-col gap-6">
        <x-alerta-errores />

        <p class="text-on-surface-variant">
            Revisa las dos fichas antes de confirmar. Todo el historial de la mascota que se fusiona pasará a la que se conserva.
        </p>

        <div class="grid min-w-0 gap-4 md:grid-cols-2">
            @foreach ($tarjetas as $tarjeta)
                @php
                    $registro = $tarjeta['registro'];
                @endphp
                <article aria-labelledby="registro-{{ $registro->id }}-titulo" @class([
                    'flex min-w-0 flex-col gap-4 rounded-2xl border bg-surface-container-lowest p-5 shadow-sm sm:p-6',
                    'border-secondary/50' => $tarjeta['conserva'],
                    'border-error/40' => ! $tarjeta['conserva'],
                ])>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="registro-{{ $registro->id }}-titulo" @class([
                            'rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wide',
                            'bg-secondary-container text-on-secondary-container' => $tarjeta['conserva'],
                            'bg-error-container text-on-error-container' => ! $tarjeta['conserva'],
                        ])>{{ $tarjeta['titulo'] }}</h2>
                        <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $registro->codigo }}</span>
                    </div>
                    <p class="text-lg font-bold break-words text-primary">{{ $registro->nombre }}</p>
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Especie y raza</dt>
                            <dd class="mt-1 capitalize text-on-surface">{{ $registro->especie }}{{ $registro->raza ? ' · '.$registro->raza : '' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Sexo</dt>
                            <dd class="mt-1 capitalize text-on-surface">{{ $registro->sexo ? str_replace('_', ' ', $registro->sexo) : 'No especificado' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Fecha de nacimiento</dt>
                            <dd class="mt-1 text-on-surface">{{ $registro->fecha_nacimiento?->format('d/m/Y') ?? 'No registrada' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Estado</dt>
                            <dd class="mt-1 text-on-surface">{{ $estados[$registro->estado] ?? $registro->estado }}</dd>
                        </div>
                        <div class="min-w-0 sm:col-span-2">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Propietarios activos</dt>
                            <dd class="mt-1 text-on-surface">
                                @forelse ($registro->propietarios as $propietario)
                                    <span class="block break-words">{{ $propietario->codigo }} · {{ $nombrePropietario($propietario) }}</span>
                                @empty
                                    Sin propietarios activos
                                @endforelse
                            </dd>
                        </div>
                    </dl>
                    <a href="{{ route('portal.mascotas.show', $registro) }}" class="self-start rounded-sm text-sm font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Ver ficha<span class="sr-only"> de {{ $registro->nombre }}</span>
                    </a>
                </article>
            @endforeach
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
            <p class="text-sm text-on-surface-variant">¿Debería conservarse la otra ficha?</p>
            <div class="flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('portal.mascotas.fusion.preview', [$duplicada, $conservada]) }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-4 py-2 text-center text-sm font-semibold wrap-anywhere text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Intercambiar: conservar {{ $duplicada->codigo }}
                </a>
                <a href="{{ route('portal.mascotas.fusion.create', $conservada) }}" class="inline-flex min-h-11 items-center justify-center rounded-full px-4 text-sm font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Elegir otra mascota
                </a>
            </div>
        </div>

        @include('portal.partials.fusion-resumen', [
            'grupos' => $grupos,
            'bloqueos' => $resumen['bloqueos'],
            'huella' => $resumen['huella'],
            'accion' => route('portal.mascotas.fusion.store', [$conservada, $duplicada]),
            'textoBoton' => 'Fusionar mascotas',
            'urlCancelar' => route('portal.mascotas.show', $conservada),
            'descripcionRegistro' => 'la mascota '.$duplicada->codigo,
        ])
    </section>
@endsection
