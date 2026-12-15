{{--
    Vista previa y confirmación de la fusión de propietarios.

    Variables esperadas:
    - $conservado (Propietario): propietario que se conserva, con mascotas_count (vínculos activos).
    - $duplicado (Propietario): propietario que se fusiona, con mascotas_count (vínculos activos).
    - $resumen (array{conteos: array<string, int>, cuenta: string, bloqueos: list<string>, huella: string}):
      resultado de FusionPropietarioService::vistaPrevia(). Claves de conteos: mascotas_mover,
      mascotas_combinar, citas, citas_abiertas, atenciones, cirugias, ventas, pagos, devoluciones,
      permisos_mover, permisos_conservados. cuenta: ninguna|ampliar|misma|transferir|conflicto|pendiente|verificar.
    - $puedeFusionar (bool): true si no hay bloqueos.
--}}
@extends('layouts.portal')

@php
    $conteos = $resumen['conteos'];
    $nombreDe = fn ($propietario): string => trim($propietario->nombre.' '.$propietario->apellido);
    $tarjetas = [
        ['titulo' => 'Se conserva', 'registro' => $conservado, 'conserva' => true],
        ['titulo' => 'Se marcará como fusionado', 'registro' => $duplicado, 'conserva' => false],
    ];
    $grupos = [
        'Mascotas y permisos' => [
            ['etiqueta' => 'Mascotas que pasan al propietario conservado', 'cantidad' => $conteos['mascotas_mover'] ?? 0],
            ['etiqueta' => 'Mascotas que ya compartían', 'cantidad' => $conteos['mascotas_combinar'] ?? 0, 'detalle' => 'Se combinan en un solo vínculo.'],
            ['etiqueta' => 'Permisos sobre mascotas que se transfieren', 'cantidad' => $conteos['permisos_mover'] ?? 0],
            ['etiqueta' => 'Permisos repetidos', 'cantidad' => $conteos['permisos_conservados'] ?? 0, 'detalle' => 'El conservado ya los tiene; quedan en el registro fusionado.'],
        ],
        'Agenda y expediente' => [
            ['etiqueta' => 'Citas', 'cantidad' => $conteos['citas'] ?? 0, 'detalle' => ($conteos['citas_abiertas'] ?? 0) > 0 ? trans_choice('{1} De ellas, :n sigue pendiente o en curso.|[2,*] De ellas, :n siguen pendientes o en curso.', $conteos['citas_abiertas'], ['n' => $conteos['citas_abiertas']]) : null],
            ['etiqueta' => 'Atenciones', 'cantidad' => $conteos['atenciones'] ?? 0],
            ['etiqueta' => 'Cirugías', 'cantidad' => $conteos['cirugias'] ?? 0],
        ],
        'Ventas' => [
            ['etiqueta' => 'Ventas', 'cantidad' => $conteos['ventas'] ?? 0],
            ['etiqueta' => 'Pagos de esas ventas', 'cantidad' => $conteos['pagos'] ?? 0],
            ['etiqueta' => 'Devoluciones', 'cantidad' => $conteos['devoluciones'] ?? 0],
        ],
    ];
    $avisosCuenta = [
        'ninguna' => 'El registro que se fusiona no tiene cuenta de usuario: no cambia ningún acceso.',
        'ampliar' => 'El propietario que se conserva tiene una cuenta de usuario: el cliente verá también las mascotas y el historial del registro que se fusiona.',
        'misma' => 'Los dos registros usan la misma cuenta de usuario; seguirá vinculada al propietario que se conserva.',
        'transferir' => 'La cuenta de usuario del registro que se fusiona pasará al propietario que se conserva. El cliente seguirá entrando con su misma cuenta.',
        'conflicto' => 'Cada propietario está vinculado a una cuenta de usuario distinta. Deshaz una de las vinculaciones antes de fusionar.',
        'pendiente' => 'Hay una vinculación de cuenta pendiente en uno de los propietarios. Resuélvela antes de fusionar.',
        'verificar' => 'Una de las fichas la registró el cliente en el portal y su cuenta no tiene la identidad verificada: fusionar le daría acceso a los datos de la otra ficha.',
    ];
    $origenes = [
        \App\Models\Propietario::ORIGEN_PORTAL => 'Registrada por el cliente en el portal',
        \App\Models\Propietario::ORIGEN_CLINICA => 'Registrada en la clínica',
    ];
    $estados = ['activo' => 'Activo', 'inactivo' => 'Inactivo'];
@endphp

@section('title', 'Vista previa de la fusión')
@section('portal-section', 'Directorio')
@section('page-heading', 'Vista previa de la fusión')
@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.propietarios.index') }}" class="font-semibold text-primary">Propietarios</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.propietarios.show', $conservado) }}" class="font-semibold break-all text-primary">{{ $nombreDe($conservado) }}</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.propietarios.fusion.create', $conservado) }}" class="font-semibold text-primary">Fusionar duplicado</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Vista previa</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-5xl min-w-0 flex-col gap-6">
        <x-alerta-errores />

        <p class="text-on-surface-variant">
            Revisa los dos registros antes de confirmar. Todo lo del registro que se fusiona pasará al que se conserva.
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
                    <p class="text-lg font-bold break-words text-primary">{{ $nombreDe($registro) }}</p>
                    <dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Teléfono</dt>
                            <dd class="mt-1 text-on-surface">{{ $registro->telefono ?: 'No registrado' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Correo electrónico</dt>
                            <dd class="mt-1 break-all text-on-surface">{{ $registro->email ?: 'No registrado' }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Estado</dt>
                            <dd class="mt-1 text-on-surface">{{ $estados[$registro->estado] ?? $registro->estado }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Origen</dt>
                            <dd class="mt-1 text-on-surface">{{ $origenes[$registro->origen] ?? $origenes[\App\Models\Propietario::ORIGEN_CLINICA] }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Mascotas activas</dt>
                            <dd class="mt-1 text-on-surface tabular-nums">{{ $registro->mascotas_count ?? 0 }}</dd>
                        </div>
                    </dl>
                    <a href="{{ route('portal.propietarios.show', $registro) }}" class="self-start rounded-sm text-sm font-semibold text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Ver ficha<span class="sr-only"> de {{ $nombreDe($registro) }}</span>
                    </a>
                </article>
            @endforeach
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
            <p class="text-sm text-on-surface-variant">¿Debería conservarse el otro registro?</p>
            <div class="flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('portal.propietarios.fusion.preview', [$duplicado, $conservado]) }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-4 py-2 text-center text-sm font-semibold wrap-anywhere text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Intercambiar: conservar {{ $duplicado->codigo }}
                </a>
                <a href="{{ route('portal.propietarios.fusion.create', $conservado) }}" class="inline-flex min-h-11 items-center justify-center rounded-full px-4 text-sm font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Elegir otro duplicado
                </a>
            </div>
        </div>

        @include('portal.partials.fusion-resumen', [
            'grupos' => $grupos,
            'bloqueos' => $resumen['bloqueos'],
            'huella' => $resumen['huella'],
            'accion' => route('portal.propietarios.fusion.store', [$conservado, $duplicado]),
            'textoBoton' => 'Fusionar propietarios',
            'urlCancelar' => route('portal.propietarios.show', $conservado),
            'descripcionRegistro' => 'el propietario '.$duplicado->codigo,
            'avisoCuenta' => $avisosCuenta[$resumen['cuenta']] ?? null,
            'avisoCuentaBloquea' => in_array($resumen['cuenta'], ['conflicto', 'pendiente', 'verificar'], true),
        ])
    </section>
@endsection
