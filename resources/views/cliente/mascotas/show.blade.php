{{--
    Cartilla de una mascota del cliente (solo lectura).

    Variables (PortalClienteService::cartilla()):
    - $mascota (Mascota): datos generales, sin observaciones.
    - $vacunaciones (Collection<Vacunacion>): de la más reciente a la más antigua,
      con fecha_aplicacion, proxima_fecha, `vacuna?->nombre` y `estadoRefuerzo()`.
    - $desparasitaciones (Collection<Desparasitacion>): producto, fecha, proxima_fecha.

    «Próximas fechas» reúne el último refuerzo de cada vacuna y la última
    desparasitación de cada producto cuando están vencidos o llegan en los
    próximos `Vacunacion::DIAS_AVISO_REFUERZO` días. Los estados se muestran
    siempre con texto, no solo con color. Nunca se muestran notas,
    diagnósticos ni signos vitales.
--}}
@extends('layouts.cliente')

@use('App\Models\Vacunacion')

@section('title', $mascota->nombre)

@php
    $hoy = today();
    $limiteAviso = $hoy->copy()->addDays(Vacunacion::DIAS_AVISO_REFUERZO);
    $estilosEstado = [
        'vencido' => ['Vencida', 'bg-error-container text-on-error-container'],
        'proximo' => ['Próxima', 'border border-tertiary/40 bg-surface-container-high text-on-surface'],
        'vigente' => ['Al día', 'bg-secondary-container text-on-secondary-container'],
    ];
    $estadoDesparasitacion = fn ($desparasitacion): ?string => match (true) {
        $desparasitacion->proxima_fecha === null => null,
        $desparasitacion->proxima_fecha->lt($hoy) => 'vencido',
        $desparasitacion->proxima_fecha->lte($limiteAviso) => 'proximo',
        default => 'vigente',
    };
    $fechaLarga = fn ($fecha): string => str($fecha->copy()->locale('es')->isoFormat('D [de] MMMM [de] YYYY'))->toString();

    $recordatorios = collect()
        ->concat($vacunaciones
            ->unique(fn ($vacunacion) => $vacunacion->vacuna_id ?? 'sin-catalogo-'.$vacunacion->id)
            ->filter(fn ($vacunacion) => in_array($vacunacion->estadoRefuerzo(), ['vencido', 'proximo'], true))
            ->map(fn ($vacunacion) => [
                'tipo' => 'Vacuna',
                'icono' => 'vaccines',
                'nombre' => $vacunacion->vacuna?->nombre ?? 'Vacuna',
                'fecha' => $vacunacion->proxima_fecha,
                'estado' => $vacunacion->estadoRefuerzo(),
            ]))
        ->concat($desparasitaciones
            ->unique(fn ($desparasitacion) => mb_strtolower(trim((string) $desparasitacion->producto)))
            ->filter(fn ($desparasitacion) => in_array($estadoDesparasitacion($desparasitacion), ['vencido', 'proximo'], true))
            ->map(fn ($desparasitacion) => [
                'tipo' => 'Desparasitación',
                'icono' => 'health_metrics',
                'nombre' => $desparasitacion->producto ?: 'Desparasitación',
                'fecha' => $desparasitacion->proxima_fecha,
                'estado' => $estadoDesparasitacion($desparasitacion),
            ]))
        ->sortBy(fn (array $recordatorio) => $recordatorio['fecha']->getTimestamp())
        ->values();

    $etiquetasSexo = ['macho' => 'Macho', 'hembra' => 'Hembra', 'no_especificado' => 'No especificado'];
@endphp

@section('content')
    <nav aria-label="Ruta de navegación" class="text-sm text-on-surface-variant">
        <a href="{{ route('cliente.mascotas.index') }}" class="inline-flex min-h-11 items-center gap-1 rounded-md font-semibold text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Mis mascotas</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page" class="break-words">{{ $mascota->nombre }}</span>
    </nav>

    <div class="flex items-start gap-4">
        <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-secondary-container/60 text-on-secondary-container">
            <span class="material-symbols-outlined text-3xl" aria-hidden="true">pets</span>
        </span>
        <div class="min-w-0">
            <h1 class="break-words text-3xl font-bold tracking-tight text-primary sm:text-4xl">{{ $mascota->nombre }}</h1>
            <p class="mt-1 text-sm text-on-surface-variant">Código de paciente {{ $mascota->codigo }}</p>
            @if ($mascota->estaPendienteDeValidar())
                <p class="mt-2 inline-flex rounded-full border border-tertiary/40 bg-surface-container-high px-3 py-1 text-xs font-semibold text-on-surface">Pendiente de validar en tu próxima visita</p>
            @endif
        </div>
    </div>

    <section aria-labelledby="proximas-titulo" class="flex flex-col gap-4 rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
        <div>
            <h2 id="proximas-titulo" class="text-xl font-bold text-primary">Próximas fechas</h2>
            <p class="mt-1 text-sm text-on-surface-variant">Refuerzos y desparasitaciones vencidos o de los próximos {{ Vacunacion::DIAS_AVISO_REFUERZO }} días.</p>
        </div>
        @if ($recordatorios->isNotEmpty())
            <ul class="flex flex-col gap-3">
                @foreach ($recordatorios as $recordatorio)
                    @php [$etiquetaEstado, $clasesEstado] = $estilosEstado[$recordatorio['estado']]; @endphp
                    <li class="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-container-low p-4">
                        <div class="flex min-w-0 flex-1 items-start gap-3">
                            <span class="material-symbols-outlined shrink-0 text-xl text-primary" aria-hidden="true">{{ $recordatorio['icono'] }}</span>
                            <div class="min-w-0">
                                <p class="break-words font-semibold text-on-surface">{{ $recordatorio['nombre'] }}</p>
                                <p class="mt-0.5 text-sm text-on-surface-variant">
                                    {{ $recordatorio['tipo'] }} ·
                                    {{ $recordatorio['estado'] === 'vencido' ? 'tocaba el' : 'toca el' }}
                                    <time datetime="{{ $recordatorio['fecha']->toDateString() }}">{{ $fechaLarga($recordatorio['fecha']) }}</time>
                                </p>
                            </div>
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $clasesEstado }}">{{ $etiquetaEstado }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="text-sm text-on-surface-variant">Comunícate con la clínica para agendar su aplicación.</p>
        @else
            <p class="rounded-2xl bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">No hay refuerzos ni desparasitaciones pendientes por ahora.</p>
        @endif
    </section>

    <section aria-labelledby="datos-titulo" class="flex flex-col gap-4">
        <h2 id="datos-titulo" class="text-xl font-bold text-primary">Datos generales</h2>
        <dl class="grid gap-4 rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:grid-cols-2 sm:p-6 lg:grid-cols-3">
            <div>
                <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Especie y raza</dt>
                <dd class="mt-1 break-words text-on-surface">{{ ucfirst((string) $mascota->especie) }}{{ $mascota->raza ? ' · '.$mascota->raza : '' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Sexo</dt>
                <dd class="mt-1 text-on-surface">{{ $etiquetasSexo[$mascota->sexo] ?? 'No especificado' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Fecha de nacimiento</dt>
                <dd class="mt-1 text-on-surface">{{ $mascota->fecha_nacimiento ? $fechaLarga($mascota->fecha_nacimiento) : 'No registrada' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Color</dt>
                <dd class="mt-1 break-words text-on-surface">{{ $mascota->color ?: 'No registrado' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Esterilización</dt>
                <dd class="mt-1 text-on-surface">{{ $mascota->esterilizado ? 'Sí' : 'No' }}</dd>
            </div>
        </dl>
    </section>

    <section aria-labelledby="vacunas-titulo" class="flex flex-col gap-4">
        <h2 id="vacunas-titulo" class="text-xl font-bold text-primary">Vacunas</h2>
        @if ($vacunaciones->isNotEmpty())
            <ul class="flex flex-col gap-3">
                @foreach ($vacunaciones as $vacunacion)
                    @php $estadoRefuerzo = $vacunacion->estadoRefuerzo(); @endphp
                    <li class="flex min-w-0 flex-wrap items-start justify-between gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4">
                        <div class="flex min-w-0 flex-1 items-start gap-3">
                            <span class="material-symbols-outlined shrink-0 text-xl text-primary" aria-hidden="true">vaccines</span>
                            <div class="min-w-0">
                                <p class="break-words font-semibold text-on-surface">{{ $vacunacion->vacuna?->nombre ?? 'Vacuna' }}</p>
                                <p class="mt-0.5 text-sm text-on-surface-variant">Aplicada el {{ $vacunacion->fecha_aplicacion?->format('d/m/Y') ?? 'fecha no registrada' }}</p>
                                <p class="text-sm text-on-surface-variant">{{ $vacunacion->proxima_fecha ? 'Refuerzo: '.$vacunacion->proxima_fecha->format('d/m/Y') : 'Sin refuerzo programado' }}</p>
                            </div>
                        </div>
                        @if ($estadoRefuerzo !== null)
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $estilosEstado[$estadoRefuerzo][1] }}">{{ $estilosEstado[$estadoRefuerzo][0] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="rounded-2xl border border-dashed border-outline-variant px-4 py-5 text-sm text-on-surface-variant">Aún no hay vacunas registradas.</p>
        @endif
    </section>

    <section aria-labelledby="desparasitaciones-titulo" class="flex flex-col gap-4">
        <h2 id="desparasitaciones-titulo" class="text-xl font-bold text-primary">Desparasitaciones</h2>
        @if ($desparasitaciones->isNotEmpty())
            <ul class="flex flex-col gap-3">
                @foreach ($desparasitaciones as $desparasitacion)
                    @php $estado = $estadoDesparasitacion($desparasitacion); @endphp
                    <li class="flex min-w-0 flex-wrap items-start justify-between gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4">
                        <div class="flex min-w-0 flex-1 items-start gap-3">
                            <span class="material-symbols-outlined shrink-0 text-xl text-primary" aria-hidden="true">health_metrics</span>
                            <div class="min-w-0">
                                <p class="break-words font-semibold text-on-surface">{{ $desparasitacion->producto ?: 'Desparasitación' }}</p>
                                <p class="mt-0.5 text-sm text-on-surface-variant">Aplicada el {{ $desparasitacion->fecha?->format('d/m/Y') ?? 'fecha no registrada' }}</p>
                                <p class="text-sm text-on-surface-variant">{{ $desparasitacion->proxima_fecha ? 'Siguiente: '.$desparasitacion->proxima_fecha->format('d/m/Y') : 'Sin siguiente fecha programada' }}</p>
                            </div>
                        </div>
                        @if ($estado !== null)
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $estilosEstado[$estado][1] }}">{{ $estilosEstado[$estado][0] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="rounded-2xl border border-dashed border-outline-variant px-4 py-5 text-sm text-on-surface-variant">Aún no hay desparasitaciones registradas.</p>
        @endif
    </section>

    <aside class="flex items-start gap-3 rounded-2xl bg-surface-container-low p-4 text-sm leading-6 text-on-surface-variant">
        <span class="material-symbols-outlined shrink-0 text-xl text-primary" aria-hidden="true">medical_information</span>
        <p>Los diagnósticos, tratamientos y notas de consulta se revisan directamente con el personal de la clínica.</p>
    </aside>
@endsection
