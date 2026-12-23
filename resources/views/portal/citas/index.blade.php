@extends('layouts.portal')

@section('title', 'Agenda de citas')
@section('page-heading', 'Agenda de citas')
@section('meta-description', 'Consulta, programa y administra las citas de la clínica veterinaria.')

@section('portal-header-actions')
    <a href="{{ route('portal.citas.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        <x-marca.icono nombre="add" class="text-lg" />
        <span>Nueva cita</span>
    </a>
@endsection

@section('content')
    <x-alerta-exito variante="destacada" class="mb-5" />
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Con una fecha filtrada no hay periodo activo; sin fecha, «Próximas» es el predeterminado. --}}
    @php($periodoActivo = $fecha !== '' ? null : (in_array($periodo ?? null, ['anteriores', 'sin_resolver'], true) ? $periodo : 'proximas'))

    <section class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-sm leading-6 text-on-surface-variant">Prioridad al programar: urgencia, cirugía, revisión, limpieza dental y corte o baño.</p>
            <p class="mt-1 text-sm leading-6 text-on-surface-variant">Las citas fuera del horario regular de 8:00 a 20:00 incluyen un recargo del 30%.</p>
        </div>
        <div class="flex flex-wrap items-end gap-4">
            <nav aria-label="Periodo de la agenda" class="flex flex-col gap-2">
                <span class="text-sm font-semibold text-primary">Mostrar citas</span>
                <ul class="flex min-h-11 items-center gap-1 rounded-lg border border-outline-variant bg-surface p-1">
                    @foreach ([
                        'proximas' => ['Próximas', route('portal.citas.index')],
                        'anteriores' => ['Anteriores', route('portal.citas.index', ['periodo' => 'anteriores'])],
                        'sin_resolver' => ['Sin resolver', route('portal.citas.index', ['periodo' => 'sin_resolver'])],
                    ] as $opcionPeriodo => [$etiquetaPeriodo, $urlPeriodo])
                        <li>
                            <a href="{{ $urlPeriodo }}"
                                @if ($periodoActivo === $opcionPeriodo) aria-current="page" @endif
                                @class([
                                    'inline-flex min-h-9 items-center rounded-full px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary',
                                    'bg-primary-container text-on-primary' => $periodoActivo === $opcionPeriodo,
                                    'text-primary hover:bg-surface-container-low' => $periodoActivo !== $opcionPeriodo,
                                ])>
                                {{ $etiquetaPeriodo }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        </div>
    </section>

    <x-buscador :accion="route('portal.citas.index')" id="citas" etiqueta="Buscar citas" placeholder="Folio, mascota o propietario" :sin-texto="! isset($chips)" :chips="$chips ?? []" :url-limpiar="$urlLimpiar ?? null" :hay-filtros="$fecha !== '' || count($chips ?? []) > 0" class="mt-4">
        @if (in_array($periodoActivo, ['anteriores', 'sin_resolver'], true))
            <x-slot:conservar>
                <input type="hidden" name="periodo" value="{{ $periodoActivo }}">
            </x-slot:conservar>
        @endif
        <x-slot:filtros>
            @if (isset($estados, $profesionales))
                <x-filtro-select campo="estado" etiqueta="Estado" :opciones="collect($estados)->mapWithKeys(fn (string $estado): array => [$estado => str($estado)->replace('_', ' ')->ucfirst()->toString()])" />
                <x-filtro-select campo="profesional_id" etiqueta="Profesional" :opciones="$profesionales->mapWithKeys(fn ($profesional): array => [$profesional->id => trim($profesional->nombre.' '.$profesional->apellido)])" />
            @endif
            <x-campo-filtro para="fecha" etiqueta="Fecha">
                <input id="fecha" name="fecha" type="date" value="{{ $fecha }}" class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
            </x-campo-filtro>
        </x-slot:filtros>
    </x-buscador>

    <section aria-label="Citas programadas" class="tarjeta-bento mt-6 overflow-hidden">
        @if ($citas->isEmpty())
            <div class="grid min-h-48 place-items-center px-6 py-10 text-center">
                <div>
                    <x-marca.icono nombre="event_busy" class="text-4xl text-secondary" />
                    @if (collect($chips)->whereNotIn('campo', ['fecha', 'periodo'])->isNotEmpty())
                        <p class="mt-2 font-semibold text-primary">Ninguna cita coincide con la búsqueda o los filtros</p>
                        <p class="mt-1 text-sm text-on-surface-variant">Prueba con otra búsqueda, quita algún filtro o cambia de periodo.</p>
                    @elseif ($periodoActivo === null)
                        <p class="mt-2 font-semibold text-primary">No hay citas para mostrar</p>
                        <p class="mt-1 text-sm text-on-surface-variant">Prueba otra fecha o agrega una cita a la agenda.</p>
                    @elseif ($periodoActivo === 'sin_resolver')
                        <p class="mt-2 font-semibold text-primary">No hay citas sin resolver</p>
                        <p class="mt-1 text-sm text-on-surface-variant">Aquí aparecen las citas pendientes o confirmadas cuyo horario ya terminó.</p>
                    @elseif ($periodoActivo === 'anteriores')
                        <p class="mt-2 font-semibold text-primary">No hay citas anteriores</p>
                        <p class="mt-1 text-sm text-on-surface-variant">Las citas cuya fecha ya pasó aparecerán aquí.</p>
                    @else
                        <p class="mt-2 font-semibold text-primary">No hay citas próximas</p>
                        <p class="mt-1 text-sm text-on-surface-variant">Agrega una cita a la agenda o consulta las citas anteriores.</p>
                    @endif
                </div>
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[52rem] border-collapse text-left text-sm">
                    <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-semibold">Fecha y hora</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Paciente y propietario</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Servicio</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Profesional</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Total</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                            <th scope="col" class="px-5 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant/40">
                        @foreach ($citas as $cita)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <p class="font-semibold text-on-surface">{{ $cita->inicio->format('d/m/Y H:i') }}</p>
                                    <p class="mt-1 text-xs text-on-surface-variant">Hasta {{ $cita->fin->format('H:i') }}</p>
                                    @if ($cita->urgente)
                                        <span class="mt-2 inline-flex rounded-full bg-error-container px-2.5 py-1 text-xs font-semibold text-on-error-container">Urgencia</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-on-surface">{{ $cita->mascota->nombre }}</p>
                                    <p class="mt-1 text-xs text-on-surface-variant">{{ $cita->propietario?->nombre ?? 'Sin propietario' }}</p>
                                </td>
                                <td class="px-5 py-4">
                                    @foreach ($cita->servicios as $servicio)
                                        <p>{{ $servicio->nombre }}</p>
                                    @endforeach
                                </td>
                                <td class="px-5 py-4">{{ $cita->profesional ? trim($cita->profesional->nombre.' '.$cita->profesional->apellido) : 'Sin asignar' }}</td>
                                <td class="whitespace-nowrap px-5 py-4 font-semibold text-on-surface">
                                    ${{ number_format($cita->servicios->sum(fn ($servicio) => (float) $servicio->pivot->precio), 2) }}
                                </td>
                                <td class="px-5 py-4">
                                    <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">
                                        {{ $cita->etiquetaEstado() }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 text-right">
                                    @if ($cita->estaAbierta())
                                        @php($referenciaCita = $cita->folio ?: "de {$cita->mascota->nombre} del {$cita->inicio->format('d/m/Y H:i')}")
                                        @php($sinAtencion = ! $cita->atenciones_exists)
                                        @php($claseAccion = 'rounded-lg px-3 py-2 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-wait disabled:opacity-70')
                                        {{-- La confirmación y el bloqueo del doble envío los aplica portal.partials.confirmacion. --}}
                                        <div class="flex flex-wrap items-center justify-end gap-1">
                                            @if ($sinAtencion && $cita->estado === 'pendiente' && $cita->inicio->gt($ahora))
                                                <form method="POST" action="{{ route('portal.citas.confirmar', $cita) }}" data-confirmacion="¿Confirmar la cita {{ $referenciaCita }} con el cliente?">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="{{ $claseAccion }} text-secondary hover:bg-secondary-container/40">
                                                        Confirmar<span class="sr-only"> la cita {{ $referenciaCita }}</span>
                                                    </button>
                                                </form>
                                            @endif
                                            @if ($sinAtencion)
                                                <a href="{{ route('portal.citas.reprogramar', $cita) }}" class="{{ $claseAccion }} text-primary hover:bg-surface-container-low">
                                                    Reprogramar<span class="sr-only"> la cita {{ $referenciaCita }}</span>
                                                </a>
                                            @endif
                                            @if ($sinAtencion && $cita->inicio->lte($ahora))
                                                <form method="POST" action="{{ route('portal.citas.no-asistio', $cita) }}" data-confirmacion="¿Marcar la cita {{ $referenciaCita }} como inasistencia? Esta acción no se puede deshacer.">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="{{ $claseAccion }} text-on-surface-variant hover:bg-surface-container-low">
                                                        No asistió<span class="sr-only">: cita {{ $referenciaCita }}</span>
                                                    </button>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('portal.citas.cancelar', $cita) }}" data-confirmacion="¿Cancelar la cita {{ $referenciaCita }}? Esta acción no se puede deshacer.">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="{{ $claseAccion }} text-error hover:bg-error-container">
                                                    Cancelar<span class="sr-only"> la cita {{ $referenciaCita }}</span>
                                                </button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-outline-variant/40 px-5 py-4">
                {{ $citas->links() }}
            </div>
        @endif
    </section>
@endsection
