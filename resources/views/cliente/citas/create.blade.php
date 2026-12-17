@extends('layouts.cliente')

@use('App\Services\FormatoNumero')

@section('title', 'Agendar cita')
@section('page-heading', 'Agendar cita')

@section('content')
    <div class="flex flex-col gap-2">
        <p class="max-w-2xl leading-7 text-on-surface-variant">
            Elige tu mascota, los servicios, el profesional y una fecha para consultar los horarios disponibles.
            Para reservar se cobra un anticipo del {{ config('clinica.anticipo.porcentaje', 30) }} %, con un mínimo de
            {{ FormatoNumero::moneda((float) config('clinica.anticipo.minimo', '100.00')) }} MXN.
        </p>
    </div>

    @unless ($pagosDisponibles)
        <div role="status" class="flex items-start gap-3 rounded-2xl border border-outline-variant bg-surface-container-low px-4 py-4 text-sm leading-6 text-on-surface-variant">
            <span class="material-symbols-outlined shrink-0 text-xl" aria-hidden="true">info</span>
            <p>Pagos en línea no disponibles. Puedes consultar horarios, pero no se podrá reservar una cita hasta que se habiliten.</p>
        </div>
    @endunless

    <div x-data="asistentePasos" data-inicial="{{ $disponibilidad === null ? 1 : 3 }}" class="flex min-w-0 flex-col gap-6">
    <x-barra-pasos :pasos="[
        ['Mascota y servicios', '#mascota_id'],
        ['Profesional y día', '#profesional_id'],
        ['Horario y pago', null],
    ]" />

    <form method="GET" action="{{ route('cliente.citas.create') }}" data-caduca="3" data-pasos-visible="1 2" class="tarjeta-bento flex flex-col gap-5 p-4 sm:p-6">
        <div class="grid gap-5 sm:grid-cols-2">
            <div data-paso="1" class="flex flex-col gap-2">
                <label for="mascota_id" class="text-sm font-semibold text-on-surface">Mascota</label>
                <select id="mascota_id" name="mascota_id" required class="campo min-h-12 px-3">
                    <option value="">Selecciona tu mascota</option>
                    @foreach ($mascotas as $mascota)
                        <option value="{{ $mascota->id }}" @selected((string) $mascotaSeleccionada === (string) $mascota->id)>
                            {{ $mascota->nombre }} · {{ $mascota->especie }}
                        </option>
                    @endforeach
                </select>
                @error('mascota_id')
                    <p class="text-sm text-error">{{ $message }}</p>
                @enderror
            </div>

            <div data-paso="2" class="flex flex-col gap-2">
                <label for="profesional_id" class="text-sm font-semibold text-on-surface">Profesional</label>
                <select id="profesional_id" name="profesional_id" required class="campo min-h-12 px-3">
                    <option value="">Selecciona un profesional</option>
                    @foreach ($profesionales as $profesional)
                        <option value="{{ $profesional->id }}" @selected((string) $profesionalSeleccionado === (string) $profesional->id)>
                            {{ trim($profesional->nombre.' '.$profesional->apellido) }}
                        </option>
                    @endforeach
                </select>
                @error('profesional_id')
                    <p class="text-sm text-error">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <fieldset data-paso="1" data-exige-marcado="servicios[]" data-mensaje="Selecciona al menos un servicio." class="flex min-w-0 flex-col gap-3">
            <legend class="text-sm font-semibold text-on-surface">Servicios</legend>
            <x-selector-servicios :servicios="$servicios" :seleccionados="array_map('strval', $serviciosSeleccionados)" :frecuentes="$serviciosFrecuentes ?? []" />
            @error('servicios')
                <p class="text-sm text-error">{{ $message }}</p>
            @enderror
            @error('servicios.*')
                <p class="text-sm text-error">{{ $message }}</p>
            @enderror
        </fieldset>

        <div data-paso="2" class="flex flex-col gap-2 sm:max-w-xs">
            <label for="fecha" class="text-sm font-semibold text-on-surface">Fecha</label>
            <input id="fecha" type="date" name="fecha" min="{{ today()->toDateString() }}" value="{{ $fechaSeleccionada }}" required class="campo min-h-12 px-3">
            @error('fecha')
                <p class="text-sm text-error">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" data-paso="2" class="inline-flex min-h-12 w-fit items-center justify-center gap-2 rounded-full bg-primary px-5 py-3 text-sm font-bold text-on-primary transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span class="material-symbols-outlined text-xl" aria-hidden="true">search</span>
            Consultar horarios
        </button>
    </form>

    @if ($disponibilidad !== null)
        <section data-paso="3" aria-labelledby="horarios-titulo" class="tarjeta-bento flex flex-col gap-4 p-4 sm:p-6">
            <div class="flex flex-col gap-1">
                <h2 id="horarios-titulo" class="text-xl font-bold text-primary">Horarios disponibles</h2>
                <p class="text-sm text-on-surface-variant">
                    {{ \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $disponibilidad['fecha'])->locale('es')->isoFormat('dddd D [de] MMMM') }}
                    · {{ $disponibilidad['duracion_minutos'] }} minutos
                </p>
            </div>

            @if ($disponibilidad['horarios'] === [])
                <p class="rounded-xl border border-dashed border-outline-variant px-4 py-5 text-sm text-on-surface-variant">No hay horarios disponibles para esta selección y fecha.</p>
            @else
                <form method="POST" action="{{ route('cliente.citas.store') }}" class="flex flex-col gap-4">
                    @csrf
                    <input type="hidden" name="mascota_id" value="{{ $mascotaSeleccionada }}">
                    <input type="hidden" name="profesional_id" value="{{ $profesionalSeleccionado }}">
                    @foreach ($serviciosSeleccionados as $servicioId)
                        <input type="hidden" name="servicios[]" value="{{ $servicioId }}">
                    @endforeach

                    <div class="flex flex-col gap-2 sm:max-w-xs">
                        <label for="inicio" class="text-sm font-semibold text-on-surface">Hora de inicio</label>
                        <select id="inicio" name="inicio" required class="campo min-h-12 px-3">
                            <option value="">Selecciona un horario</option>
                            @foreach ($disponibilidad['horarios'] as $hora)
                                <option value="{{ $disponibilidad['fecha'] }}T{{ $hora }}" @selected(old('inicio') === $disponibilidad['fecha'].'T'.$hora)>
                                    {{ $hora }} h
                                </option>
                            @endforeach
                        </select>
                        @error('inicio')
                            <p class="text-sm text-error">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" @disabled(! $pagosDisponibles) class="inline-flex min-h-12 w-fit items-center justify-center gap-2 rounded-full bg-primary px-5 py-3 text-sm font-bold text-on-primary transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-not-allowed disabled:opacity-50">
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">payments</span>
                        Continuar al pago
                    </button>
                </form>
            @endif
        </section>
    @endif

    <x-controles-pasos />
    </div>
@endsection
