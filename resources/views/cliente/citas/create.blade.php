@extends('layouts.cliente')

@section('title', 'Agendar cita')

@section('content')
    <div class="flex flex-col gap-2">
        <p class="text-sm font-bold uppercase tracking-widest text-secondary">Mi cuenta</p>
        <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Agendar cita</h1>
        <p class="max-w-2xl leading-7 text-on-surface-variant">
            Elige tu mascota, los servicios, el profesional y una fecha para consultar los horarios disponibles.
            Para reservar se cobra un anticipo del {{ config('clinica.anticipo.porcentaje', 30) }} %, con un mínimo de
            ${{ number_format((float) config('clinica.anticipo.minimo', '100.00'), 2) }} MXN.
        </p>
    </div>

    @unless ($pagosDisponibles)
        <div role="status" class="flex items-start gap-3 rounded-2xl border border-outline-variant bg-surface-container-low px-4 py-4 text-sm leading-6 text-on-surface-variant">
            <span class="material-symbols-outlined shrink-0 text-xl" aria-hidden="true">info</span>
            <p>Pagos en línea no disponibles. Puedes consultar horarios, pero no se podrá reservar una cita hasta que se habiliten.</p>
        </div>
    @endunless

    <form method="GET" action="{{ route('cliente.citas.create') }}" class="flex flex-col gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm sm:p-6">
        <div class="grid gap-5 sm:grid-cols-2">
            <div class="flex flex-col gap-2">
                <label for="mascota_id" class="text-sm font-semibold text-on-surface">Mascota</label>
                <select id="mascota_id" name="mascota_id" required class="min-h-12 rounded-lg border border-outline-variant bg-surface-container-lowest px-3 text-on-surface focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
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

            <div class="flex flex-col gap-2">
                <label for="profesional_id" class="text-sm font-semibold text-on-surface">Profesional</label>
                <select id="profesional_id" name="profesional_id" required class="min-h-12 rounded-lg border border-outline-variant bg-surface-container-lowest px-3 text-on-surface focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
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

        <fieldset class="flex flex-col gap-3">
            <legend class="text-sm font-semibold text-on-surface">Servicios</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($servicios as $servicio)
                    <label class="flex min-h-12 items-start gap-3 rounded-xl border border-outline-variant/60 px-3 py-3 text-sm text-on-surface has-[:checked]:border-secondary has-[:checked]:bg-secondary-container/40">
                        <input
                            type="checkbox"
                            name="servicios[]"
                            value="{{ $servicio->id }}"
                            @checked(in_array((string) $servicio->id, array_map('strval', $serviciosSeleccionados), true))
                            class="mt-0.5 size-4 accent-secondary"
                        >
                        <span class="flex min-w-0 flex-col gap-0.5">
                            <span class="font-semibold">{{ $servicio->nombre }}</span>
                            <span class="text-xs text-on-surface-variant">{{ $servicio->categoria?->nombre }} · {{ $servicio->duracion_minutos }} min</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('servicios')
                <p class="text-sm text-error">{{ $message }}</p>
            @enderror
            @error('servicios.*')
                <p class="text-sm text-error">{{ $message }}</p>
            @enderror
        </fieldset>

        <div class="flex flex-col gap-2 sm:max-w-xs">
            <label for="fecha" class="text-sm font-semibold text-on-surface">Fecha</label>
            <input id="fecha" type="date" name="fecha" min="{{ today()->toDateString() }}" value="{{ $fechaSeleccionada }}" required class="min-h-12 rounded-lg border border-outline-variant bg-surface-container-lowest px-3 text-on-surface focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            @error('fecha')
                <p class="text-sm text-error">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="inline-flex min-h-12 w-fit items-center justify-center gap-2 rounded-lg bg-primary px-5 py-3 text-sm font-bold text-on-primary transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span class="material-symbols-outlined text-xl" aria-hidden="true">search</span>
            Consultar horarios
        </button>
    </form>

    @if ($disponibilidad !== null)
        <section aria-labelledby="horarios-titulo" class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm sm:p-6">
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
                        <select id="inicio" name="inicio" required class="min-h-12 rounded-lg border border-outline-variant bg-surface-container-lowest px-3 text-on-surface focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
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

                    <button type="submit" @disabled(! $pagosDisponibles) class="inline-flex min-h-12 w-fit items-center justify-center gap-2 rounded-lg bg-primary px-5 py-3 text-sm font-bold text-on-primary transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-not-allowed disabled:opacity-50">
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">payments</span>
                        Continuar al pago
                    </button>
                </form>
            @endif
        </section>
    @endif
@endsection
