@extends('layouts.portal')

@section('title', 'Resumen')
@section('portal-section', 'Inicio')
@section('page-heading', 'Resumen del portal')
@section('meta-description', 'Panel privado para la gestión diaria de Patitas Felices.')

@php
    /*
     * Indicadores del grid Bento, en el orden en que se leen. El grid tiene 2
     * columnas (4 desde xl); `destacado` ocupa dos. El valor se repite crudo en
     * `data-contador` para las animaciones del contador.
     */
    $agendaDelDia = route('portal.citas.index', ['fecha' => today()->toDateString()]);

    $indicadores = [
        [
            'icon' => 'pets',
            'label' => 'Pacientes activos',
            'value' => $pacientesActivos,
            'description' => 'Mascotas con expediente activo',
            'href' => route('portal.mascotas.index'),
            'destacado' => true,
        ],
        [
            'icon' => 'event_available',
            'label' => 'Citas de hoy',
            'value' => $citasDeHoy,
            'description' => 'Citas programadas hoy, sin contar las canceladas',
            'href' => $agendaDelDia,
            'destacado' => false,
        ],
        [
            'icon' => 'local_hospital',
            'label' => 'Pacientes hospitalizados',
            'value' => $hospitalizados,
            'description' => 'Internados en este momento',
            'href' => route('portal.hospitalizaciones.index'),
            'destacado' => false,
        ],
    ];

    $alertasDeInventario = $productosCriticos->count();
    $hayAlertas = $alertasDeInventario > 0;
@endphp

@section('content')
    <section
        id="resumen"
        aria-labelledby="resumen-titulo"
        class="relative overflow-hidden rounded-[24px] border border-transparent bg-banner px-6 py-7 text-white shadow-lg dark:border-white/10 sm:px-8 sm:py-8"
    >
        <div class="pointer-events-none absolute -right-16 -top-20 size-64 rounded-full bg-esmeralda/15 blur-3xl" aria-hidden="true"></div>
        <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="flex min-w-0 flex-col gap-2">
                <p class="text-sm font-semibold text-white/70">{{ now()->format('d/m/Y') }} · Vista general</p>
                <h2 id="resumen-titulo" class="text-balance break-words text-2xl font-bold tracking-tight sm:text-3xl">
                    Hola, {{ auth()->user()?->name ?? 'equipo' }}
                </h2>
                <p class="max-w-2xl leading-7 text-white/75">Indicadores del día, agenda de hoy y alertas de inventario de la clínica.</p>
            </div>
            <a
                href="{{ $agendaDelDia }}"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 self-start rounded-full bg-esmeralda px-5 py-2.5 text-sm font-bold text-on-esmeralda transition-colors hover:bg-esmeralda/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-esmeralda lg:self-auto"
            >
                Ver la agenda del día
                <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
            </a>
        </div>
    </section>

    <section x-data x-cascada aria-label="Indicadores del portal" class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @foreach ($indicadores as $metric)
            <a
                href="{{ $metric['href'] }}"
                data-bento-card
                @class([
                    'tarjeta-bento tarjeta-bento-interactiva group flex min-w-0 flex-col justify-between gap-6 p-4 sm:p-6',
                    'col-span-2 min-h-44' => $metric['destacado'],
                    'min-h-40' => ! $metric['destacado'],
                ])
            >
                <div class="flex items-start justify-between gap-3">
                    <span class="grid size-11 place-items-center rounded-2xl bg-surface-container text-primary">
                        <span class="material-symbols-outlined text-2xl" aria-hidden="true">{{ $metric['icon'] }}</span>
                    </span>
                    <span class="material-symbols-outlined -rotate-45 text-xl text-on-surface-variant transition-colors group-hover:text-primary" aria-hidden="true">arrow_forward</span>
                </div>
                <div class="flex flex-col gap-1">
                    <p class="text-sm font-semibold text-on-surface-variant">{{ $metric['label'] }}</p>
                    <p
                        x-contador data-contador="{{ $metric['value'] }}"
                        @class([
                            'font-bold tracking-tight text-primary tabular-nums',
                            'text-5xl' => $metric['destacado'],
                            'text-3xl' => ! $metric['destacado'],
                        ])
                    >{{ $metric['value'] }}</p>
                    <p class="text-xs text-on-surface-variant">{{ $metric['description'] }}</p>
                </div>
            </a>
        @endforeach

        <article
            data-bento-card
            @class([
                'tarjeta-bento col-span-2 flex min-h-40 flex-col gap-5 p-5 sm:p-6 xl:col-span-1 xl:row-span-2',
                'border-error/40' => $hayAlertas,
            ])
        >
            <span @class([
                'grid size-11 place-items-center rounded-2xl',
                'bg-error-container text-on-error-container' => $hayAlertas,
                'bg-surface-container text-primary' => ! $hayAlertas,
            ])>
                <span class="material-symbols-outlined text-2xl" aria-hidden="true">inventory_2</span>
            </span>
            <div class="flex flex-col gap-1">
                <p class="text-sm font-semibold text-on-surface-variant">Alertas de inventario</p>
                <p
                    x-contador data-contador="{{ $alertasDeInventario }}"
                    @class([
                        'text-3xl font-bold tracking-tight tabular-nums',
                        'text-error' => $hayAlertas,
                        'text-primary' => ! $hayAlertas,
                    ])
                >{{ $alertasDeInventario }}</p>
                <p class="text-xs text-on-surface-variant">Vacunas con 15% o menos de su capacidad óptima</p>
            </div>

            @if ($hayAlertas)
                <div role="alert" class="flex flex-col gap-1 rounded-2xl bg-error-container px-4 py-3 text-on-error-container">
                    <h2 class="text-sm font-bold">Alerta crítica de inventario</h2>
                    <p class="text-sm leading-6 break-words">
                        {{ $alertasDeInventario }} {{ $alertasDeInventario === 1 ? 'vacuna está' : 'vacunas están' }}
                        al 15% o menos de su capacidad óptima:
                        {{ $productosCriticos->pluck('nombre')->join(', ') }}.
                    </p>
                </div>
            @endif

            <a
                href="{{ route('portal.inventario.index') }}"
                @class([
                    'mt-auto inline-flex min-h-10 items-center justify-center gap-2 self-start rounded-full px-4 py-2 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2',
                    'bg-error text-on-error hover:bg-error/90 focus-visible:outline-error' => $hayAlertas,
                    'bg-surface-container text-primary hover:bg-surface-container-high focus-visible:outline-secondary' => ! $hayAlertas,
                ])
            >
                {{ $hayAlertas ? 'Revisar inventario' : 'Ver inventario' }}
                <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
            </a>
        </article>

        <article id="citas" data-bento-card class="tarjeta-bento col-span-2 flex flex-col overflow-hidden xl:row-span-2">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tarjeta-borde px-5 py-4 sm:px-6">
                <div>
                    <h2 class="font-bold text-primary">Agenda de hoy</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Próximas citas del día en orden de llegada</p>
                </div>
                <span class="material-symbols-outlined text-2xl text-secondary" aria-hidden="true">calendar_month</span>
            </div>
            @if ($agendaDeHoy->isEmpty())
                <div class="grid flex-1 place-items-center px-5 py-8 text-center sm:px-6">
                    <div class="flex flex-col items-center gap-3">
                        <p class="max-w-sm leading-7 text-on-surface-variant">No hay citas para hoy.</p>
                        <a href="{{ $agendaDelDia }}" class="inline-flex min-h-10 items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                            Ver la agenda del día
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                        </a>
                    </div>
                </div>
            @else
                <ul class="flex-1 divide-y divide-tarjeta-borde">
                    @foreach ($agendaDeHoy as $cita)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6">
                            <div class="flex min-w-0 items-center gap-4">
                                <span class="inline-flex items-center gap-1 whitespace-nowrap font-semibold tabular-nums text-on-surface">
                                    <span class="material-symbols-outlined text-lg text-secondary" aria-hidden="true">schedule</span>
                                    {{ $cita->inicio->format('H:i') }}
                                </span>
                                <div class="min-w-0">
                                    <p class="break-words font-semibold text-on-surface">{{ $cita->mascota?->nombre ?? 'Mascota no disponible' }}</p>
                                    <p class="mt-1 break-words text-xs text-on-surface-variant">
                                        {{ $cita->propietario ? trim($cita->propietario->nombre.' '.$cita->propietario->apellido) : 'Sin propietario' }}
                                        · {{ $cita->profesional ? trim($cita->profesional->nombre.' '.$cita->profesional->apellido) : 'Sin profesional asignado' }}
                                    </p>
                                </div>
                            </div>
                            <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">
                                {{ $cita->etiquetaEstado() }}
                            </span>
                        </li>
                    @endforeach
                </ul>
                <div class="border-t border-tarjeta-borde px-5 py-3 sm:px-6">
                    <a href="{{ $agendaDelDia }}" class="inline-flex min-h-10 items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Ver la agenda completa del día
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    </a>
                </div>
            @endif
        </article>

        <article id="pacientes" data-bento-card class="tarjeta-bento col-span-2 flex flex-col gap-3 p-5 sm:p-6 xl:col-span-1 xl:row-span-2">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-primary">Accesos rápidos</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Atajos para tareas frecuentes</p>
                </div>
                <span class="material-symbols-outlined text-2xl text-secondary" aria-hidden="true">bolt</span>
            </div>
            @foreach ([
                ['label' => 'Consultar propietarios', 'href' => route('portal.propietarios.index')],
                ['label' => 'Consultar mascotas', 'href' => route('portal.mascotas.index')],
                ['label' => 'Ver inventario', 'href' => route('portal.inventario.index')],
            ] as $acceso)
                <a href="{{ $acceso['href'] }}" class="tarjeta-bento-interactiva flex min-h-12 items-center justify-between gap-3 rounded-2xl border border-tarjeta-borde bg-lienzo px-4 py-3 text-sm font-semibold text-primary">
                    {{ $acceso['label'] }}
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                </a>
            @endforeach
        </article>
    </section>
@endsection
