@extends('layouts.portal')

@section('title', 'Resumen')
@section('portal-section', 'Inicio')
@section('page-heading', 'Resumen del portal')
@section('meta-description', 'Panel privado para la gestión diaria de Patitas Felices.')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <span aria-current="page" class="font-semibold text-primary">Inicio</span>
    </nav>
@endsection

@section('content')
    <section id="resumen" class="flex flex-col gap-2">
        <p class="text-sm font-semibold text-on-surface-variant">{{ now()->format('d/m/Y') }} · Vista general</p>
        <p class="max-w-2xl leading-7 text-on-surface-variant">Indicadores del día, agenda de hoy y alertas de inventario de la clínica.</p>
    </section>

    <section aria-label="Indicadores del portal" class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['icon' => 'pets', 'label' => 'Pacientes activos', 'value' => (string) $pacientesActivos, 'description' => 'Mascotas con expediente activo'],
            ['icon' => 'event_available', 'label' => 'Citas de hoy', 'value' => (string) $citasDeHoy, 'description' => 'Citas programadas hoy, sin contar las canceladas'],
            ['icon' => 'local_hospital', 'label' => 'Pacientes hospitalizados', 'value' => (string) $hospitalizados, 'description' => 'Internados en este momento'],
            ['icon' => 'inventory_2', 'label' => 'Alertas de inventario', 'value' => (string) $productosCriticos->count(), 'description' => 'Vacunas con 15% o menos de su capacidad óptima'],
        ] as $metric)
            <article class="flex min-h-40 flex-col justify-between gap-space-md rounded-card border border-outline-variant/50 bg-surface-container-lowest p-space-md shadow-sm">
                <div class="flex items-start justify-between gap-3">
                    <span class="grid size-11 place-items-center rounded-xl bg-surface-container text-primary">
                        <span class="material-symbols-outlined text-2xl" aria-hidden="true">{{ $metric['icon'] }}</span>
                    </span>
                    <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">Resumen</span>
                </div>
                <div class="flex flex-col gap-1">
                    <p class="text-sm font-semibold text-on-surface-variant">{{ $metric['label'] }}</p>
                    <p class="text-3xl font-bold tracking-tight text-primary">{{ $metric['value'] }}</p>
                    <p class="text-xs text-on-surface-variant">{{ $metric['description'] }}</p>
                </div>
            </article>
        @endforeach
    </section>

    @if ($productosCriticos->isNotEmpty())
        <section role="alert" class="mt-6 rounded-2xl border border-error/30 bg-error-container px-5 py-4 text-on-error-container shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="font-bold">Alerta crítica de inventario</h2>
                    <p class="mt-1 text-sm">
                        {{ $productosCriticos->count() }} {{ $productosCriticos->count() === 1 ? 'vacuna está' : 'vacunas están' }}
                        al 15% o menos de su capacidad óptima:
                        {{ $productosCriticos->pluck('nombre')->join(', ') }}.
                    </p>
                </div>
                <a href="{{ route('portal.inventario.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-error px-4 py-2 text-sm font-semibold text-on-error hover:bg-error/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-error">
                    Revisar inventario
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                </a>
            </div>
        </section>
    @endif

    <section class="mt-8 grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(18rem,0.6fr)]">
        <article id="citas" class="overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-outline-variant/40 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="font-bold text-primary">Agenda de hoy</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Próximas citas del día en orden de llegada</p>
                </div>
                <span class="material-symbols-outlined text-2xl text-secondary" aria-hidden="true">calendar_month</span>
            </div>
            @if ($agendaDeHoy->isEmpty())
                <div class="grid min-h-40 place-items-center px-5 py-8 text-center sm:px-6">
                    <div class="flex flex-col items-center gap-3">
                        <p class="max-w-sm leading-7 text-on-surface-variant">No hay citas para hoy.</p>
                        <a href="{{ route('portal.citas.index', ['fecha' => today()->toDateString()]) }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-primary hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                            Ver la agenda del día
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                        </a>
                    </div>
                </div>
            @else
                <ul class="divide-y divide-outline-variant/40">
                    @foreach ($agendaDeHoy as $cita)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6">
                            <div class="flex min-w-0 items-center gap-4">
                                <span class="inline-flex items-center gap-1 whitespace-nowrap font-semibold text-on-surface">
                                    <span class="material-symbols-outlined text-lg text-secondary" aria-hidden="true">schedule</span>
                                    {{ $cita->inicio->format('H:i') }}
                                </span>
                                <div class="min-w-0">
                                    <p class="font-semibold text-on-surface">{{ $cita->mascota?->nombre ?? 'Mascota no disponible' }}</p>
                                    <p class="mt-1 text-xs text-on-surface-variant">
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
                <div class="border-t border-outline-variant/40 px-5 py-3 sm:px-6">
                    <a href="{{ route('portal.citas.index', ['fecha' => today()->toDateString()]) }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-primary hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Ver la agenda completa del día
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    </a>
                </div>
            @endif
        </article>

        <article id="pacientes" class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-primary">Accesos rápidos</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Atajos para tareas frecuentes</p>
                </div>
                <span class="material-symbols-outlined text-2xl text-secondary" aria-hidden="true">bolt</span>
            </div>
            <a href="{{ route('portal.propietarios.index') }}" class="flex min-h-12 items-center justify-between gap-3 rounded-lg bg-surface-container-low px-4 py-3 text-sm font-semibold text-primary transition-colors hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                Consultar propietarios
                <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
            </a>
            <a href="{{ route('portal.mascotas.index') }}" class="flex min-h-12 items-center justify-between gap-3 rounded-lg bg-surface-container-low px-4 py-3 text-sm font-semibold text-primary transition-colors hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                Consultar mascotas
                <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
            </a>
            <a href="{{ route('portal.inventario.index') }}" class="flex min-h-12 items-center justify-between gap-3 rounded-lg bg-surface-container-low px-4 py-3 text-sm font-semibold text-primary transition-colors hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                Ver inventario
                <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
            </a>
        </article>
    </section>
@endsection
