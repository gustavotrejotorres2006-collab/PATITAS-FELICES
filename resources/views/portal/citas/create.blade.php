@extends('layouts.portal')

@section('title', 'Nueva cita')
@section('portal-section', 'Atención médica')
@section('page-heading', 'Programar una cita')
@section('meta-description', 'Registra una cita en la agenda veterinaria.')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 flex items-center gap-2 text-sm text-on-surface-variant">
        <a href="{{ route('portal.citas.index') }}" class="font-semibold text-primary underline">Agenda de citas</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Nueva cita</span>
    </nav>
@endsection

@section('content')
    @php
        /*
         * Clases compartidas por los controles del formulario. La variante aria-invalid
         * resalta el borde cuando el campo tiene un error de validación.
         */
        $claseCampo = 'min-h-12 w-full rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30 disabled:cursor-not-allowed disabled:bg-surface-container-low disabled:text-on-surface-variant aria-invalid:border-error';
        $claseLeyenda = 'flex items-center gap-3 text-base font-bold text-primary';
        $claseNumeroPaso = 'grid size-8 shrink-0 place-items-center rounded-full bg-primary-container text-sm font-bold text-on-primary';
        $clasePaso = 'flex min-w-0 flex-col gap-4 rounded-xl border border-outline-variant/50 p-4 sm:p-5';

        /* Lee un valor anterior como texto; descarta arreglos u otros tipos inesperados. */
        $textoAnterior = fn (string $clave): string => is_scalar(old($clave)) ? trim((string) old($clave)) : '';

        /*
         * Modo del propietario: «existente» (buscador) o «nuevo» (alta junto con la cita).
         * Sin JS, el enlace «Registrar propietario nuevo» recarga con ?nuevo_cliente=1.
         */
        $propietarioModo = $textoAnterior('propietario_modo') ?: (request()->boolean('nuevo_cliente') ? 'nuevo' : 'existente');
        $propietarioModo = in_array($propietarioModo, ['existente', 'nuevo'], true) ? $propietarioModo : 'existente';
        $esPropietarioNuevo = $propietarioModo === 'nuevo';
        $propietarioSeleccionado = $esPropietarioNuevo ? null : $propietarioSeleccionado;
        $posiblesDuplicados = session('posiblesDuplicados', []);

        /*
         * Modo de la mascota: un propietario nuevo obliga a registrar una mascota nueva.
         * Si el propietario existente no tiene mascotas activas, se propone la alta por defecto.
         */
        $sinMascotasDisponibles = $propietarioSeleccionado && $mascotasDelPropietario->isEmpty();
        $mascotaModo = $esPropietarioNuevo
            ? 'nueva'
            : ($textoAnterior('mascota_modo') ?: ((request()->boolean('mascota_nueva') || $sinMascotasDisponibles) ? 'nueva' : 'existente'));
        $mascotaModo = in_array($mascotaModo, ['existente', 'nueva'], true) ? $mascotaModo : 'existente';
        $esMascotaNueva = $mascotaModo === 'nueva';

        $busquedaPropietario = (string) ($busquedaPropietario ?? '');
        $busquedaSuficiente = mb_strlen(trim($busquedaPropietario)) >= 2;
        $propietarioIdActual = $esPropietarioNuevo ? '' : ($propietarioSeleccionado?->id ?? old('propietario_id'));

        $serviciosSeleccionados = old('servicios', []);
        $serviciosSeleccionados = is_array($serviciosSeleccionados)
            ? array_map('strval', $serviciosSeleccionados)
            : [];

        /* Valores iniciales del resumen; el JS los actualiza en vivo. */
        $nombrePropietarioNuevo = trim($textoAnterior('propietario_nuevo.nombre').' '.$textoAnterior('propietario_nuevo.apellido'));
        $resumenPropietario = match (true) {
            $esPropietarioNuevo => $nombrePropietarioNuevo !== '' ? "{$nombrePropietarioNuevo} (propietario nuevo)" : 'Propietario nuevo (sin nombre)',
            $propietarioSeleccionado !== null => trim($propietarioSeleccionado->nombre.' '.$propietarioSeleccionado->apellido),
            default => 'Sin seleccionar',
        };
        $nombreMascotaNueva = $textoAnterior('mascota_nueva.nombre');
        $resumenMascota = $esMascotaNueva
            ? ($nombreMascotaNueva !== '' ? "{$nombreMascotaNueva} (mascota nueva)" : 'Mascota nueva (sin nombre)')
            : ($mascotasDelPropietario->firstWhere('id', (int) old('mascota_id'))?->nombre ?? 'Sin seleccionar');

        $claseBotonSecundario = 'inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary';
        $claseOpcionModo = 'flex min-h-12 items-start gap-3 rounded-lg border border-outline-variant/50 px-3 py-3 text-sm text-on-surface hover:bg-surface-container-low has-checked:border-primary has-checked:bg-surface-container-low has-disabled:cursor-not-allowed has-disabled:opacity-60 has-focus-visible:ring-2 has-focus-visible:ring-secondary/40';
        $resumenProfesional = $profesionales->firstWhere('id', (int) old('profesional_id'));
        $resumenServicios = $servicios->filter(fn ($servicio): bool => in_array((string) $servicio->id, $serviciosSeleccionados, true));
        $resumenInicio = preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2})/', (string) old('inicio'), $partesInicio)
            ? "{$partesInicio[3]}/{$partesInicio[2]}/{$partesInicio[1]} {$partesInicio[4]}"
            : null;
    @endphp

    <div class="flex max-w-4xl flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-8">
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p class="text-sm leading-6 text-on-surface-variant">Completa los pasos en orden. Los campos marcados con <span aria-hidden="true">*</span><span class="sr-only">asterisco</span> son obligatorios.</p>

        {{-- Paso 1: Propietario. El buscador es un formulario GET independiente (no anidado) para funcionar sin JS. --}}
        <fieldset
            id="paso-propietario"
            class="{{ $clasePaso }}"
            data-url-buscar="{{ route('portal.citas.propietarios.buscar') }}"
            data-url-mascotas="{{ route('portal.citas.propietarios.mascotas', ['propietario' => '__ID__']) }}"
        >
            <legend class="{{ $claseLeyenda }} px-1">
                <span class="{{ $claseNumeroPaso }}" aria-hidden="true">1</span>
                <span><span class="sr-only">Paso 1: </span>Propietario <span aria-hidden="true">*</span></span>
            </legend>

            <div id="tarjeta-propietario" class="flex flex-col gap-3 rounded-lg bg-secondary-container/40 px-4 py-3 sm:flex-row sm:items-center sm:justify-between" @if (! $propietarioSeleccionado) hidden @endif>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Propietario seleccionado</p>
                    <p data-propietario-nombre class="font-bold text-on-surface">{{ $propietarioSeleccionado ? trim($propietarioSeleccionado->nombre.' '.$propietarioSeleccionado->apellido) : '' }}</p>
                    <p class="text-sm text-on-surface-variant">
                        Código <span data-propietario-codigo>{{ $propietarioSeleccionado?->codigo }}</span>
                        · Teléfono <span data-propietario-telefono>{{ $propietarioSeleccionado?->telefono ?: 'Sin teléfono' }}</span>
                    </p>
                </div>
                <a id="cambiar-propietario" href="{{ route('portal.citas.create') }}" class="min-h-11 shrink-0 content-center rounded-lg px-4 py-2 text-center text-sm font-semibold text-primary underline transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Cambiar propietario
                </a>
            </div>

            <div id="buscador-propietario-bloque" class="flex flex-col gap-3" @if ($propietarioSeleccionado || $esPropietarioNuevo) hidden @endif>
                <form id="form-buscar-propietario" method="GET" action="{{ route('portal.citas.create') }}" role="search" class="flex flex-col gap-2">
                    <label for="buscar_propietario" class="text-sm font-semibold text-primary">Buscar propietario por nombre, código o teléfono</label>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <input
                            id="buscar_propietario"
                            name="buscar_propietario"
                            type="search"
                            value="{{ $busquedaPropietario }}"
                            minlength="2"
                            maxlength="100"
                            autocomplete="off"
                            aria-describedby="ayuda-buscar-propietario estado-busqueda-propietario @error('propietario_id') propietario_id-error @enderror"
                            aria-controls="resultados-propietario"
                            class="{{ $claseCampo }} sm:flex-1"
                        >
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-secondary-container px-5 py-2 text-sm font-semibold text-on-secondary-container transition-colors hover:bg-secondary hover:text-on-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                            <span class="material-symbols-outlined text-xl" aria-hidden="true">search</span>
                            Buscar
                        </button>
                    </div>
                    <p id="ayuda-buscar-propietario" class="text-xs leading-5 text-on-surface-variant">Escribe al menos 2 caracteres. Solo se muestran propietarios activos.</p>
                </form>

                <p id="estado-busqueda-propietario" aria-live="polite" class="text-sm text-on-surface-variant empty:hidden">@if ($busquedaSuficiente && $coincidenciasPropietario->isEmpty())No se encontraron propietarios activos que coincidan con «{{ $busquedaPropietario }}».@elseif ($busquedaPropietario !== '' && ! $busquedaSuficiente)Escribe al menos 2 caracteres para buscar.@endif</p>

                <ul id="resultados-propietario" aria-label="Propietarios encontrados" class="flex flex-col gap-2 empty:hidden">@foreach ($coincidenciasPropietario as $coincidencia)
                    <li class="flex flex-col gap-2 rounded-lg border border-outline-variant/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <span class="min-w-0">
                            <span class="block font-semibold text-on-surface">{{ trim($coincidencia->nombre.' '.$coincidencia->apellido) }}</span>
                            <span class="block text-xs text-on-surface-variant">Código {{ $coincidencia->codigo }} · Teléfono {{ $coincidencia->telefono ?: 'Sin teléfono' }}</span>
                        </span>
                        <a
                            href="{{ route('portal.citas.create', ['propietario_id' => $coincidencia->id]) }}"
                            data-seleccionar-propietario
                            data-id="{{ $coincidencia->id }}"
                            data-nombre="{{ trim($coincidencia->nombre.' '.$coincidencia->apellido) }}"
                            data-codigo="{{ $coincidencia->codigo }}"
                            data-telefono="{{ $coincidencia->telefono }}"
                            class="min-h-11 shrink-0 content-center rounded-lg bg-primary-container px-4 py-2 text-center text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
                        >
                            Seleccionar<span class="sr-only"> a {{ trim($coincidencia->nombre.' '.$coincidencia->apellido) }}</span>
                        </a>
                    </li>
                @endforeach</ul>

                <div class="flex flex-col gap-2 border-t border-outline-variant/40 pt-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-on-surface-variant">¿El cliente aún no está registrado?</p>
                    <a id="registrar-propietario-nuevo" href="{{ route('portal.citas.create', ['nuevo_cliente' => 1]) }}" aria-controls="bloque-propietario-nuevo" class="{{ $claseBotonSecundario }}">
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">person_add</span>
                        Registrar propietario nuevo
                    </a>
                </div>
            </div>

            {{--
                Alta del propietario junto con la cita. Queda fuera de #form-cita (el buscador GET no
                puede anidarse), por eso cada control declara form="form-cita". El fieldset deshabilitado
                excluye estos campos del envío y de la validación del navegador cuando no aplica.
            --}}
            <fieldset id="bloque-propietario-nuevo" class="flex min-w-0 flex-col gap-4" @disabled(! $esPropietarioNuevo) @if (! $esPropietarioNuevo) hidden @endif>
                <legend class="mb-3 text-sm font-bold text-primary">Datos del propietario nuevo</legend>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-on-surface-variant">Registra sus datos de contacto o vuelve al buscador.</p>
                    <a id="buscar-propietario-existente" href="{{ route('portal.citas.create') }}" aria-controls="buscador-propietario-bloque" class="{{ $claseBotonSecundario }}">
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">search</span>
                        Buscar un propietario existente
                    </a>
                </div>

                @if (! empty($posiblesDuplicados))
                    @include('portal.propietarios.partials.aviso-duplicados', ['posiblesDuplicados' => $posiblesDuplicados, 'usarEnCita' => true])
                @endif

                @include('portal.propietarios.partials.form', [
                    'prefijo' => 'propietario_nuevo',
                    'propietario' => null,
                    'esAlta' => true,
                    'formulario' => 'form-cita',
                ])

                @if (! empty($posiblesDuplicados))
                    <label for="confirmar_posible_duplicado" class="flex items-start gap-3 rounded-lg bg-surface-container-low px-4 py-3 text-sm font-semibold text-primary has-focus-visible:ring-2 has-focus-visible:ring-secondary/40">
                        <input id="confirmar_posible_duplicado" name="confirmar_posible_duplicado" form="form-cita" type="checkbox" value="1" @checked(old('confirmar_posible_duplicado')) @error('confirmar_posible_duplicado') aria-invalid="true" aria-describedby="confirmar_posible_duplicado-error" @enderror class="mt-0.5 size-5 rounded border-outline-variant accent-primary">
                        Confirmo que es una persona distinta y quiero registrarla
                    </label>
                    @error('confirmar_posible_duplicado') <p id="confirmar_posible_duplicado-error" class="text-sm text-error">{{ $message }}</p> @enderror
                @endif

                <p class="text-xs leading-5 text-on-surface-variant">El código del cliente se asignará automáticamente al guardar la cita. Registra su mascota en el paso 2.</p>
            </fieldset>

            @error('propietario_modo') <p id="propietario_modo-error" class="text-sm text-error">{{ $message }}</p> @enderror
            @error('propietario_id') <p id="propietario_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
        </fieldset>

        <form id="form-cita" method="POST" action="{{ route('portal.citas.store') }}" class="grid gap-6 lg:grid-cols-2">
            @csrf
            <input type="hidden" id="propietario_id" name="propietario_id" value="{{ $propietarioIdActual }}">
            <input type="hidden" id="propietario_modo" name="propietario_modo" value="{{ $propietarioModo }}">

            {{-- Paso 2: Mascota del propietario seleccionado o alta de una mascota nueva. --}}
            <fieldset id="paso-mascota" class="{{ $clasePaso }} lg:col-span-2">
                <legend class="{{ $claseLeyenda }} px-1">
                    <span class="{{ $claseNumeroPaso }}" aria-hidden="true">2</span>
                    <span><span class="sr-only">Paso 2: </span>Mascota</span>
                </legend>

                {{-- Con un propietario nuevo solo cabe registrar una mascota nueva: el selector se oculta y «existente» queda deshabilitado. --}}
                <fieldset id="selector-modo-mascota" class="flex min-w-0 flex-col gap-2" @if ($esPropietarioNuevo) hidden @endif @error('mascota_modo') aria-describedby="mascota_modo-error" @enderror>
                    <legend class="mb-2 text-sm font-semibold text-primary">¿Qué mascota se atenderá?</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="{{ $claseOpcionModo }}">
                            <input type="radio" id="mascota_modo_existente" name="mascota_modo" value="existente" @checked(! $esMascotaNueva) @disabled($esPropietarioNuevo) class="mt-0.5 size-4 accent-primary">
                            <span class="min-w-0">
                                <span class="block font-semibold">Mascota registrada</span>
                                <span class="block text-xs text-on-surface-variant">Elige una de las mascotas activas del propietario.</span>
                            </span>
                        </label>
                        <label class="{{ $claseOpcionModo }}">
                            <input type="radio" id="mascota_modo_nueva" name="mascota_modo" value="nueva" @checked($esMascotaNueva) class="mt-0.5 size-4 accent-primary">
                            <span class="min-w-0">
                                <span class="block font-semibold">Registrar mascota nueva</span>
                                <span class="block text-xs text-on-surface-variant">Da de alta a la mascota junto con la cita.</span>
                            </span>
                        </label>
                    </div>
                    <noscript>
                        <p class="text-xs leading-5 text-on-surface-variant">
                            Sin JavaScript, al cambiar de opción los campos se habilitan después de enviar.
                            @if ($propietarioSeleccionado)
                                También puedes <a href="{{ route('portal.citas.create', $esMascotaNueva ? ['propietario_id' => $propietarioSeleccionado->id] : ['propietario_id' => $propietarioSeleccionado->id, 'mascota_nueva' => 1]) }}" class="font-semibold text-primary underline">{{ $esMascotaNueva ? 'elegir una mascota registrada' : 'registrar una mascota nueva' }}</a>.
                            @endif
                        </p>
                    </noscript>
                </fieldset>

                <p id="nota-mascota-obligatoria" class="rounded-lg bg-secondary-container/40 px-4 py-3 text-sm text-on-surface" @if (! $esPropietarioNuevo) hidden @endif>Como el propietario es nuevo, registra aquí a su mascota.</p>

                @error('mascota_modo') <p id="mascota_modo-error" class="text-sm text-error">{{ $message }}</p> @enderror

                <div id="bloque-mascota-existente" class="flex flex-col gap-2" @if ($esMascotaNueva) hidden @endif>
                    <label for="mascota_id" class="text-sm font-semibold text-primary">Mascota <span aria-hidden="true">*</span></label>
                    <select
                        id="mascota_id"
                        name="mascota_id"
                        required
                        @disabled(! $propietarioSeleccionado || $mascotasDelPropietario->isEmpty() || $esMascotaNueva)
                        aria-describedby="estado-mascotas @error('mascota_id') mascota_id-error @enderror"
                        @error('mascota_id') aria-invalid="true" @enderror
                        class="{{ $claseCampo }}"
                    >
                        @if (! $propietarioSeleccionado)
                            <option value="">Selecciona primero un propietario</option>
                        @elseif ($mascotasDelPropietario->isEmpty())
                            <option value="">Sin mascotas activas</option>
                        @else
                            <option value="">Selecciona una mascota</option>
                            @foreach ($mascotasDelPropietario as $mascota)
                                <option value="{{ $mascota->id }}" @selected((string) old('mascota_id') === (string) $mascota->id)>{{ $mascota->nombre }} · {{ ucfirst((string) $mascota->especie) }}@if ($mascota->raza) · {{ $mascota->raza }}@endif</option>
                            @endforeach
                        @endif
                    </select>
                    <p id="estado-mascotas" aria-live="polite" class="text-sm text-on-surface-variant empty:hidden">@if ($sinMascotasDisponibles)Este propietario no tiene mascotas activas registradas. Registra una mascota nueva.@endif</p>
                    @error('mascota_id') <p id="mascota_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
                </div>

                <fieldset id="bloque-mascota-nueva" class="flex min-w-0 flex-col gap-4" @disabled(! $esMascotaNueva) @if (! $esMascotaNueva) hidden @endif>
                    <legend class="mb-3 text-sm font-bold text-primary">Datos de la mascota nueva</legend>
                    @include('portal.mascotas.partials.form', [
                        'prefijo' => 'mascota_nueva',
                        'mascota' => null,
                    ])
                </fieldset>
            </fieldset>

            {{-- Paso 3: Servicios. --}}
            <fieldset class="{{ $clasePaso }} lg:col-span-2" aria-describedby="ayuda-servicios @error('servicios') servicios-error @enderror @error('servicios.*') servicios-item-error @enderror">
                <legend class="{{ $claseLeyenda }} px-1">
                    <span class="{{ $claseNumeroPaso }}" aria-hidden="true">3</span>
                    <span><span class="sr-only">Paso 3: </span>Servicios <span aria-hidden="true">*</span></span>
                </legend>
                <p id="ayuda-servicios" class="text-xs leading-5 text-on-surface-variant">El horario se calcula con la duración de los servicios. Cirugía requiere 90 minutos de separación; los demás servicios, 30 minutos.</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    @forelse ($servicios as $servicio)
                        <label class="flex min-h-12 items-center gap-3 rounded-lg border border-outline-variant/50 px-3 py-2 text-sm text-on-surface hover:bg-surface-container-low has-checked:border-primary has-checked:bg-surface-container-low has-focus-visible:ring-2 has-focus-visible:ring-secondary/40">
                            <input type="checkbox" name="servicios[]" value="{{ $servicio->id }}" data-nombre="{{ $servicio->nombre }}" @checked(in_array((string) $servicio->id, $serviciosSeleccionados, true)) class="size-4 accent-primary">
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold">{{ $servicio->nombre }}</span>
                                <span class="block text-xs text-on-surface-variant">{{ $servicio->categoria?->nombre ?? 'Sin categoría' }} · {{ $servicio->duracion_minutos }} min · ${{ number_format((float) $servicio->precio, 2) }}</span>
                            </span>
                        </label>
                    @empty
                        <p class="rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">No hay servicios activos disponibles.</p>
                    @endforelse
                </div>
                @error('servicios') <p id="servicios-error" class="text-sm text-error">{{ $message }}</p> @enderror
                @error('servicios.*') <p id="servicios-item-error" class="text-sm text-error">{{ $message }}</p> @enderror
            </fieldset>

            {{-- Paso 4: Profesional. --}}
            <fieldset class="{{ $clasePaso }}">
                <legend class="{{ $claseLeyenda }} px-1">
                    <span class="{{ $claseNumeroPaso }}" aria-hidden="true">4</span>
                    <span><span class="sr-only">Paso 4: </span>Profesional</span>
                </legend>
                <div class="flex flex-col gap-2">
                    <label for="profesional_id" class="text-sm font-semibold text-primary">Profesional <span aria-hidden="true">*</span></label>
                    <select id="profesional_id" name="profesional_id" required @error('profesional_id') aria-invalid="true" aria-describedby="profesional_id-error" @enderror class="{{ $claseCampo }}">
                        <option value="">Selecciona un profesional</option>
                        @foreach ($profesionales as $profesional)
                            <option value="{{ $profesional->id }}" @selected((string) old('profesional_id') === (string) $profesional->id)>{{ trim($profesional->nombre.' '.$profesional->apellido) }}</option>
                        @endforeach
                    </select>
                    @error('profesional_id') <p id="profesional_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
                </div>
            </fieldset>

            {{--
                Paso 5: Fecha y hora. La consulta de horarios es una mejora progresiva: el bloque
                permanece oculto sin JS y el campo «inicio» se sigue capturando a mano (el backend
                valida la disponibilidad al guardar). El día auxiliar no tiene «name», no se envía.
            --}}
            <fieldset id="paso-horario" class="{{ $clasePaso }}" data-url-horarios="{{ route('portal.citas.horarios-disponibles') }}">
                <legend class="{{ $claseLeyenda }} px-1">
                    <span class="{{ $claseNumeroPaso }}" aria-hidden="true">5</span>
                    <span><span class="sr-only">Paso 5: </span>Fecha y hora</span>
                </legend>

                <div id="consulta-horarios" class="flex flex-col gap-3" hidden>
                    <div class="flex flex-col gap-2">
                        <label for="fecha_horarios" class="text-sm font-semibold text-primary">Día de la cita</label>
                        {{-- flex-wrap: en columnas estrechas el botón pasa a la línea siguiente en lugar de desbordar el paso. --}}
                        <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                            <input id="fecha_horarios" type="date" value="{{ $partesInicio ? "{$partesInicio[1]}-{$partesInicio[2]}-{$partesInicio[3]}" : '' }}" min="{{ now()->format('Y-m-d') }}" aria-describedby="ayuda-horarios estado-horarios" class="{{ $claseCampo }} sm:min-w-0 sm:flex-1 sm:basis-48">
                            <button id="consultar-horarios" type="button" aria-controls="horarios-disponibles" class="{{ $claseBotonSecundario }}">
                                <span class="material-symbols-outlined text-xl" aria-hidden="true">schedule</span>
                                Consultar horarios disponibles
                            </button>
                        </div>
                        <p id="ayuda-horarios" class="text-xs leading-5 text-on-surface-variant">Elige profesional, servicios y día; luego selecciona un horario para rellenar la fecha y hora de inicio.</p>
                    </div>
                    <p id="estado-horarios" aria-live="polite" class="text-sm text-on-surface-variant empty:hidden"></p>
                    <div id="horarios-disponibles" role="group" aria-label="Horarios disponibles" class="flex flex-wrap gap-2 empty:hidden"></div>
                </div>

                <div class="flex flex-col gap-2">
                    <label for="inicio" class="text-sm font-semibold text-primary">Fecha y hora de inicio <span aria-hidden="true">*</span></label>
                    <input id="inicio" name="inicio" type="datetime-local" value="{{ old('inicio') }}" min="{{ now()->format('Y-m-d\TH:i') }}" required @error('inicio') aria-invalid="true" aria-describedby="inicio-error" @enderror class="{{ $claseCampo }}">
                    @error('inicio') <p id="inicio-error" class="text-sm text-error">{{ $message }}</p> @enderror
                </div>
            </fieldset>

            {{-- Paso 6: Motivo, observaciones y urgencia. --}}
            <fieldset class="{{ $clasePaso }} lg:col-span-2">
                <legend class="{{ $claseLeyenda }} px-1">
                    <span class="{{ $claseNumeroPaso }}" aria-hidden="true">6</span>
                    <span><span class="sr-only">Paso 6: </span>Motivo, observaciones y urgencia</span>
                </legend>

                <label class="flex min-h-12 items-center gap-3 rounded-lg bg-error-container/50 px-4 py-3 text-sm font-semibold text-on-error-container has-focus-visible:ring-2 has-focus-visible:ring-error/40">
                    <input type="checkbox" id="urgente" name="urgente" value="1" @checked(old('urgente')) @error('urgente') aria-invalid="true" aria-describedby="urgente-error" @enderror class="size-4 accent-error">
                    Urgencia (prioridad máxima)
                </label>
                @error('urgente') <p id="urgente-error" class="text-sm text-error">{{ $message }}</p> @enderror

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <label for="motivo" class="text-sm font-semibold text-primary">Motivo de la cita</label>
                        <textarea id="motivo" name="motivo" rows="3" maxlength="2000" @error('motivo') aria-invalid="true" aria-describedby="motivo-error" @enderror class="{{ $claseCampo }}">{{ old('motivo') }}</textarea>
                        @error('motivo') <p id="motivo-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-col gap-2">
                        <label for="observaciones" class="text-sm font-semibold text-primary">Observaciones</label>
                        <textarea id="observaciones" name="observaciones" rows="3" maxlength="2000" aria-describedby="ayuda-observaciones @error('observaciones') observaciones-error @enderror" @error('observaciones') aria-invalid="true" @enderror class="{{ $claseCampo }}">{{ old('observaciones') }}</textarea>
                        <p id="ayuda-observaciones" class="text-xs leading-5 text-on-surface-variant">Indicaciones para el equipo (máximo 2000 caracteres).</p>
                        @error('observaciones') <p id="observaciones-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            {{-- Paso 7: Resumen y confirmación. --}}
            <section aria-labelledby="titulo-resumen" class="{{ $clasePaso }} bg-surface-container-low lg:col-span-2">
                <h2 id="titulo-resumen" class="{{ $claseLeyenda }}">
                    <span class="{{ $claseNumeroPaso }}" aria-hidden="true">7</span>
                    <span><span class="sr-only">Paso 7: </span>Resumen y confirmación</span>
                </h2>

                <dl id="resumen-cita" class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Propietario</dt>
                        <dd id="resumen-propietario" class="font-semibold text-on-surface">{{ $resumenPropietario }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Mascota</dt>
                        <dd id="resumen-mascota" class="font-semibold text-on-surface">{{ $resumenMascota }}</dd>
                    </div>
                    <div class="min-w-0 sm:col-span-2">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Servicios</dt>
                        <dd id="resumen-servicios" class="font-semibold text-on-surface">{{ $resumenServicios->isNotEmpty() ? $resumenServicios->pluck('nombre')->join(', ') : 'Sin seleccionar' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Profesional</dt>
                        <dd id="resumen-profesional" class="font-semibold text-on-surface">{{ $resumenProfesional ? trim($resumenProfesional->nombre.' '.$resumenProfesional->apellido) : 'Sin seleccionar' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Fecha y hora</dt>
                        <dd id="resumen-inicio" class="font-semibold text-on-surface">{{ $resumenInicio ?? 'Sin seleccionar' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-on-surface-variant">Urgencia</dt>
                        <dd id="resumen-urgente" class="font-semibold text-on-surface">{{ old('urgente') ? 'Sí, prioridad máxima' : 'No' }}</dd>
                    </div>
                </dl>

                <div class="flex flex-wrap gap-3 border-t border-outline-variant/40 pt-4">
                    <button id="confirmar-cita" type="submit" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary-container px-5 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-wait disabled:opacity-70">
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">event_available</span>
                        <span data-texto-boton>Confirmar cita</span>
                    </button>
                    <a href="{{ route('portal.citas.index') }}" class="min-h-11 content-center rounded-lg px-5 py-2 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Cancelar
                    </a>
                </div>
            </section>
        </form>
    </div>

    <script>
        (() => {
            const pasoPropietario = document.getElementById('paso-propietario');
            const formBusqueda = document.getElementById('form-buscar-propietario');
            const inputBusqueda = document.getElementById('buscar_propietario');
            const bloqueBuscador = document.getElementById('buscador-propietario-bloque');
            const estadoBusqueda = document.getElementById('estado-busqueda-propietario');
            const listaResultados = document.getElementById('resultados-propietario');
            const tarjeta = document.getElementById('tarjeta-propietario');
            const enlaceCambiar = document.getElementById('cambiar-propietario');
            const inputPropietario = document.getElementById('propietario_id');
            const inputModoPropietario = document.getElementById('propietario_modo');
            const enlaceRegistrarNuevo = document.getElementById('registrar-propietario-nuevo');
            const enlaceBuscarExistente = document.getElementById('buscar-propietario-existente');
            const bloquePropietarioNuevo = document.getElementById('bloque-propietario-nuevo');
            const campoNombreNuevo = document.getElementById('propietario_nuevo_nombre');
            const campoApellidoNuevo = document.getElementById('propietario_nuevo_apellido');
            const selectorModoMascota = document.getElementById('selector-modo-mascota');
            const radioMascotaExistente = document.getElementById('mascota_modo_existente');
            const radioMascotaNueva = document.getElementById('mascota_modo_nueva');
            const notaMascotaObligatoria = document.getElementById('nota-mascota-obligatoria');
            const bloqueMascotaExistente = document.getElementById('bloque-mascota-existente');
            const bloqueMascotaNueva = document.getElementById('bloque-mascota-nueva');
            const campoNombreMascotaNueva = document.getElementById('mascota_nueva_nombre');
            const selectMascota = document.getElementById('mascota_id');
            const estadoMascotas = document.getElementById('estado-mascotas');
            const formCita = document.getElementById('form-cita');
            const botonConfirmar = document.getElementById('confirmar-cita');
            const textoBoton = botonConfirmar.querySelector('[data-texto-boton]');
            const selectProfesional = document.getElementById('profesional_id');
            const inputInicio = document.getElementById('inicio');
            const checkUrgente = document.getElementById('urgente');
            const checksServicios = Array.from(formCita.querySelectorAll('input[name="servicios[]"]'));
            const resumen = {
                propietario: document.getElementById('resumen-propietario'),
                mascota: document.getElementById('resumen-mascota'),
                servicios: document.getElementById('resumen-servicios'),
                profesional: document.getElementById('resumen-profesional'),
                inicio: document.getElementById('resumen-inicio'),
                urgente: document.getElementById('resumen-urgente'),
            };
            const pasoHorario = document.getElementById('paso-horario');
            const bloqueConsultaHorarios = document.getElementById('consulta-horarios');
            const inputFechaHorarios = document.getElementById('fecha_horarios');
            const botonConsultarHorarios = document.getElementById('consultar-horarios');
            const estadoHorarios = document.getElementById('estado-horarios');
            const listaHorarios = document.getElementById('horarios-disponibles');
            const urlBuscar = pasoPropietario.dataset.urlBuscar;
            const urlMascotas = pasoPropietario.dataset.urlMascotas;
            const urlHorarios = pasoHorario.dataset.urlHorarios;
            const cabeceras = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
            const sinSeleccionar = 'Sin seleccionar';
            const claseChipHorario = 'inline-flex min-h-11 min-w-20 items-center justify-center rounded-lg border border-outline-variant bg-surface px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary aria-pressed:border-primary aria-pressed:bg-primary-container aria-pressed:text-on-primary aria-pressed:hover:bg-primary';
            let temporizadorBusqueda = null;
            let controladorBusqueda = null;
            let controladorMascotas = null;
            let controladorHorarios = null;
            let fechaHorariosMostrados = '';
            let nombrePropietario = inputPropietario.value
                ? tarjeta.querySelector('[data-propietario-nombre]').textContent.trim()
                : '';

            const esPropietarioNuevo = () => inputModoPropietario.value === 'nuevo';
            const hayMascotasDisponibles = () => Array.from(selectMascota.options).some((opcion) => opcion.value !== '');

            const capitalizar = (texto) => texto ? texto.charAt(0).toUpperCase() + texto.slice(1) : '';

            const crearOpcion = (valor, texto) => {
                const opcion = document.createElement('option');
                opcion.value = valor;
                opcion.textContent = texto;
                return opcion;
            };

            /* Resumen en vivo del paso 7. */
            const actualizarResumen = () => {
                if (esPropietarioNuevo()) {
                    const nombreNuevo = [campoNombreNuevo.value, campoApellidoNuevo.value].map((parte) => parte.trim()).filter(Boolean).join(' ');
                    resumen.propietario.textContent = nombreNuevo ? `${nombreNuevo} (propietario nuevo)` : 'Propietario nuevo (sin nombre)';
                } else {
                    resumen.propietario.textContent = nombrePropietario || sinSeleccionar;
                }

                if (radioMascotaNueva.checked) {
                    const nombreMascota = campoNombreMascotaNueva.value.trim();
                    resumen.mascota.textContent = nombreMascota ? `${nombreMascota} (mascota nueva)` : 'Mascota nueva (sin nombre)';
                } else {
                    const opcionMascota = selectMascota.selectedOptions[0];
                    resumen.mascota.textContent = selectMascota.value && opcionMascota
                        ? opcionMascota.textContent.split(' · ')[0]
                        : sinSeleccionar;
                }

                const serviciosMarcados = checksServicios.filter((check) => check.checked).map((check) => check.dataset.nombre);
                resumen.servicios.textContent = serviciosMarcados.length ? serviciosMarcados.join(', ') : sinSeleccionar;

                resumen.profesional.textContent = selectProfesional.value
                    ? selectProfesional.selectedOptions[0].textContent.trim()
                    : sinSeleccionar;

                const partes = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2})/.exec(inputInicio.value);
                resumen.inicio.textContent = partes ? `${partes[3]}/${partes[2]}/${partes[1]} ${partes[4]}` : sinSeleccionar;

                resumen.urgente.textContent = checkUrgente.checked ? 'Sí, prioridad máxima' : 'No';
            };

            /* Consulta de horarios disponibles del paso 5 (mejora progresiva). */
            const formatearFecha = (fecha) => {
                const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(fecha);
                return partes ? `${partes[3]}/${partes[2]}/${partes[1]}` : fecha;
            };

            const unirConY = (elementos) => elementos.length > 1
                ? `${elementos.slice(0, -1).join(', ')} y ${elementos[elementos.length - 1]}`
                : (elementos[0] ?? '');

            /* Marca como pulsado solo el horario que coincide con el valor actual de «inicio». */
            const sincronizarHorarioMarcado = () => {
                Array.from(listaHorarios.children).forEach((chip) => {
                    chip.setAttribute('aria-pressed', String(inputInicio.value === `${fechaHorariosMostrados}T${chip.dataset.hora}`));
                });
            };

            /*
             * Descarta los horarios mostrados (y cualquier consulta en curso) cuando cambian los
             * datos de los que dependen, para no ofrecer resultados obsoletos.
             */
            const invalidarHorarios = () => {
                const habiaResultados = listaHorarios.childElementCount > 0 || controladorHorarios !== null;
                controladorHorarios?.abort();
                controladorHorarios = null;
                fechaHorariosMostrados = '';
                listaHorarios.replaceChildren();
                bloqueConsultaHorarios.removeAttribute('aria-busy');
                estadoHorarios.textContent = habiaResultados ? 'Los datos de la cita cambiaron. Vuelve a consultar los horarios disponibles.' : '';
            };

            /* Mascota existente seleccionada (solo entonces se envía mascota_id). */
            const mascotaExistenteSeleccionada = () => ! esPropietarioNuevo()
                && radioMascotaExistente.checked
                && ! selectMascota.disabled
                && selectMascota.value !== '';

            /* Extrae el primer mensaje comprensible de una respuesta de validación 422. */
            const primerMensajeValidacion = async (respuesta) => {
                try {
                    const cuerpo = await respuesta.json();
                    const primerError = Object.values(cuerpo?.errors ?? {}).flat().find((mensaje) => typeof mensaje === 'string');
                    return primerError || (typeof cuerpo?.message === 'string' && cuerpo.message) || null;
                } catch {
                    return null;
                }
            };

            const seleccionarHorario = (fecha, hora) => {
                inputInicio.value = `${fecha}T${hora}`;
                inputInicio.removeAttribute('aria-invalid');
                inputInicio.dispatchEvent(new Event('change', { bubbles: true }));
                sincronizarHorarioMarcado();
                estadoHorarios.textContent = `Horario seleccionado: ${formatearFecha(fecha)} a las ${hora}.`;
            };

            const mostrarHorarios = (fecha, horarios, duracionMinutos) => {
                fechaHorariosMostrados = fecha;
                listaHorarios.setAttribute('aria-label', `Horarios disponibles el ${formatearFecha(fecha)}`);

                const chips = horarios.map((hora) => {
                    const chip = document.createElement('button');
                    chip.type = 'button';
                    chip.className = claseChipHorario;
                    chip.dataset.hora = hora;
                    chip.textContent = hora;
                    chip.setAttribute('aria-pressed', 'false');
                    chip.addEventListener('click', () => seleccionarHorario(fecha, hora));
                    return chip;
                });

                listaHorarios.replaceChildren(...chips);
                sincronizarHorarioMarcado();

                const duracion = Number.isInteger(duracionMinutos) ? ` (duración estimada: ${duracionMinutos} min)` : '';
                estadoHorarios.textContent = horarios.length === 1
                    ? `1 horario disponible el ${formatearFecha(fecha)}${duracion}. Selecciónalo para usarlo.`
                    : `${horarios.length} horarios disponibles el ${formatearFecha(fecha)}${duracion}. Selecciona uno.`;
            };

            const consultarHorarios = async () => {
                invalidarHorarios();

                const fecha = inputFechaHorarios.value;
                const serviciosMarcados = checksServicios.filter((check) => check.checked).map((check) => check.value);
                const faltantes = [];

                if (! selectProfesional.value) {
                    faltantes.push('elegir un profesional (paso 4)');
                }
                if (serviciosMarcados.length === 0) {
                    faltantes.push('seleccionar al menos un servicio (paso 3)');
                }
                if (! /^\d{4}-\d{2}-\d{2}$/.test(fecha)) {
                    faltantes.push('indicar el día de la cita');
                }

                if (faltantes.length > 0) {
                    estadoHorarios.textContent = `Para consultar horarios falta ${unirConY(faltantes)}.`;
                    return;
                }

                const controlador = new AbortController();
                controladorHorarios = controlador;
                bloqueConsultaHorarios.setAttribute('aria-busy', 'true');
                estadoHorarios.textContent = 'Consultando horarios…';

                try {
                    const url = new URL(urlHorarios, window.location.origin);
                    url.searchParams.set('profesional_id', selectProfesional.value);
                    url.searchParams.set('fecha', fecha);
                    serviciosMarcados.forEach((servicioId) => url.searchParams.append('servicios[]', servicioId));
                    if (mascotaExistenteSeleccionada()) {
                        url.searchParams.set('mascota_id', selectMascota.value);
                    }

                    const respuesta = await fetch(url, {
                        headers: cabeceras,
                        credentials: 'same-origin',
                        signal: controlador.signal,
                    });

                    if (respuesta.status === 422) {
                        const mensaje = await primerMensajeValidacion(respuesta);
                        estadoHorarios.textContent = mensaje || 'Revisa los datos de la cita e inténtalo de nuevo.';
                        return;
                    }

                    if (respuesta.status === 429) {
                        estadoHorarios.textContent = 'Demasiadas consultas, espera un momento e inténtalo de nuevo.';
                        return;
                    }

                    if (! respuesta.ok) {
                        throw new Error(`HTTP ${respuesta.status}`);
                    }

                    const { data } = await respuesta.json();
                    const horarios = (Array.isArray(data?.horarios) ? data.horarios : [])
                        .filter((hora) => typeof hora === 'string' && /^\d{2}:\d{2}$/.test(hora));

                    if (horarios.length === 0) {
                        estadoHorarios.textContent = 'No hay horarios disponibles ese día para el profesional y los servicios elegidos.';
                        return;
                    }

                    mostrarHorarios(fecha, horarios, data?.duracion_minutos);
                } catch (error) {
                    if (error.name === 'AbortError') {
                        return;
                    }

                    estadoHorarios.textContent = 'No se pudieron consultar los horarios. Revisa tu conexión e inténtalo de nuevo, o escribe la fecha y hora a mano.';
                } finally {
                    if (controladorHorarios === controlador) {
                        controladorHorarios = null;
                        bloqueConsultaHorarios.removeAttribute('aria-busy');
                    }
                }
            };

            /*
             * Si se escribe «inicio» a mano: un día distinto actualiza el día consultado (y descarta
             * los horarios); el mismo día solo sincroniza el horario marcado.
             */
            const alCambiarInicio = () => {
                const fechaInicio = inputInicio.value.slice(0, 10);

                if (/^\d{4}-\d{2}-\d{2}$/.test(fechaInicio) && fechaInicio !== inputFechaHorarios.value) {
                    inputFechaHorarios.value = fechaInicio;
                    invalidarHorarios();
                    return;
                }

                sincronizarHorarioMarcado();
            };

            /*
             * Muestra el selector de mascotas o el alta de una mascota nueva según el radio marcado.
             * El fieldset deshabilitado excluye sus campos del envío y de la validación del navegador.
             */
            const aplicarModoMascota = () => {
                const esNueva = radioMascotaNueva.checked;
                bloqueMascotaNueva.hidden = ! esNueva;
                bloqueMascotaNueva.disabled = ! esNueva;
                bloqueMascotaExistente.hidden = esNueva;
                selectMascota.disabled = esNueva || ! hayMascotasDisponibles();
                invalidarHorarios();
                actualizarResumen();
            };

            /* Un propietario nuevo obliga a registrar una mascota nueva. */
            const aplicarRestriccionMascota = () => {
                const esNuevo = esPropietarioNuevo();
                selectorModoMascota.hidden = esNuevo;
                notaMascotaObligatoria.hidden = ! esNuevo;
                radioMascotaExistente.disabled = esNuevo;

                if (esNuevo) {
                    radioMascotaNueva.checked = true;
                }

                aplicarModoMascota();
            };

            /* Deja el selector de mascotas en un estado sin opciones válidas. */
            const reiniciarMascotas = (textoOpcion, mensaje = '') => {
                selectMascota.replaceChildren(crearOpcion('', textoOpcion));
                selectMascota.disabled = true;
                estadoMascotas.textContent = mensaje;
                invalidarHorarios();
                actualizarResumen();
            };

            const cargarMascotas = async (propietarioId) => {
                controladorMascotas?.abort();
                controladorMascotas = new AbortController();
                reiniciarMascotas('Cargando mascotas…', 'Cargando mascotas…');

                try {
                    const respuesta = await fetch(urlMascotas.replace('__ID__', encodeURIComponent(propietarioId)), {
                        headers: cabeceras,
                        signal: controladorMascotas.signal,
                    });

                    if (respuesta.status === 404) {
                        reiniciarMascotas('Selecciona primero un propietario', 'El propietario seleccionado ya no está activo. Elige otro.');
                        return;
                    }

                    if (! respuesta.ok) {
                        throw new Error(`HTTP ${respuesta.status}`);
                    }

                    const { data: mascotas } = await respuesta.json();

                    if (! Array.isArray(mascotas) || mascotas.length === 0) {
                        reiniciarMascotas('Sin mascotas activas', 'Este propietario no tiene mascotas activas registradas. Registra una mascota nueva.');
                        radioMascotaNueva.checked = true;
                        aplicarModoMascota();
                        return;
                    }

                    const opciones = mascotas.map((mascota) => crearOpcion(
                        String(mascota.id),
                        [mascota.nombre, capitalizar(mascota.especie), mascota.raza].filter(Boolean).join(' · '),
                    ));
                    selectMascota.replaceChildren(crearOpcion('', 'Selecciona una mascota'), ...opciones);
                    estadoMascotas.textContent = mascotas.length === 1
                        ? '1 mascota disponible.'
                        : `${mascotas.length} mascotas disponibles.`;
                    aplicarModoMascota();
                } catch (error) {
                    if (error.name === 'AbortError') {
                        return;
                    }

                    reiniciarMascotas('No se pudieron cargar las mascotas', 'No se pudieron cargar las mascotas. Vuelve a seleccionar el propietario o recarga la página.');
                }
            };

            const seleccionarPropietario = ({ id, nombre, codigo, telefono }) => {
                inputPropietario.value = id;
                nombrePropietario = nombre;
                tarjeta.querySelector('[data-propietario-nombre]').textContent = nombre;
                tarjeta.querySelector('[data-propietario-codigo]').textContent = codigo || '';
                tarjeta.querySelector('[data-propietario-telefono]').textContent = telefono || 'Sin teléfono';
                tarjeta.hidden = false;
                bloqueBuscador.hidden = true;
                radioMascotaExistente.checked = true;
                aplicarModoMascota();
                enlaceCambiar.focus();
                cargarMascotas(id);
            };

            /*
             * Alterna entre buscar un propietario existente y registrar uno nuevo. En ambos casos
             * se descarta la selección previa para no enviar un propietario_id que no corresponde.
             */
            const establecerModoPropietario = (modo) => {
                const esNuevo = modo === 'nuevo';
                controladorMascotas?.abort();
                inputModoPropietario.value = modo;
                inputPropietario.value = '';
                nombrePropietario = '';
                tarjeta.hidden = true;
                bloqueBuscador.hidden = esNuevo;
                bloquePropietarioNuevo.hidden = ! esNuevo;
                bloquePropietarioNuevo.disabled = ! esNuevo;
                reiniciarMascotas('Selecciona primero un propietario');

                if (! esNuevo) {
                    radioMascotaExistente.checked = true;
                }

                aplicarRestriccionMascota();
                (esNuevo ? campoNombreNuevo : inputBusqueda).focus();
            };

            /* Pinta los resultados de la búsqueda como botones (sin innerHTML). */
            const mostrarResultados = (propietarios) => {
                const elementos = propietarios.map((propietario) => {
                    const item = document.createElement('li');
                    item.className = 'flex flex-col gap-2 rounded-lg border border-outline-variant/50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between';

                    const datos = document.createElement('span');
                    datos.className = 'min-w-0';
                    const nombre = document.createElement('span');
                    nombre.className = 'block font-semibold text-on-surface';
                    nombre.textContent = propietario.nombre_completo;
                    const detalle = document.createElement('span');
                    detalle.className = 'block text-xs text-on-surface-variant';
                    detalle.textContent = `Código ${propietario.codigo ?? ''} · Teléfono ${propietario.telefono || 'Sin teléfono'}`;
                    datos.append(nombre, detalle);

                    const boton = document.createElement('button');
                    boton.type = 'button';
                    boton.className = 'min-h-11 shrink-0 rounded-lg bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary';
                    boton.textContent = 'Seleccionar';
                    boton.setAttribute('aria-label', `Seleccionar a ${propietario.nombre_completo}`);
                    boton.addEventListener('click', () => seleccionarPropietario({
                        id: String(propietario.id),
                        nombre: propietario.nombre_completo,
                        codigo: propietario.codigo,
                        telefono: propietario.telefono,
                    }));

                    item.append(datos, boton);
                    return item;
                });

                listaResultados.replaceChildren(...elementos);
            };

            const buscarPropietarios = async () => {
                const termino = inputBusqueda.value.trim();
                controladorBusqueda?.abort();

                if (termino.length < 2) {
                    listaResultados.replaceChildren();
                    estadoBusqueda.textContent = termino.length === 0 ? '' : 'Escribe al menos 2 caracteres para buscar.';
                    return;
                }

                controladorBusqueda = new AbortController();
                estadoBusqueda.textContent = 'Buscando…';

                try {
                    const url = new URL(urlBuscar, window.location.origin);
                    url.searchParams.set('q', termino);
                    const respuesta = await fetch(url, { headers: cabeceras, signal: controladorBusqueda.signal });

                    if (! respuesta.ok) {
                        throw new Error(`HTTP ${respuesta.status}`);
                    }

                    const { data: propietarios } = await respuesta.json();
                    const lista = Array.isArray(propietarios) ? propietarios : [];
                    mostrarResultados(lista);
                    estadoBusqueda.textContent = lista.length === 0
                        ? `No se encontraron propietarios activos que coincidan con «${termino}».`
                        : (lista.length === 1 ? '1 propietario encontrado.' : `${lista.length} propietarios encontrados.`);
                } catch (error) {
                    if (error.name === 'AbortError') {
                        return;
                    }

                    listaResultados.replaceChildren();
                    estadoBusqueda.textContent = 'No se pudo completar la búsqueda. Intenta de nuevo.';
                }
            };

            inputBusqueda.addEventListener('input', () => {
                window.clearTimeout(temporizadorBusqueda);
                temporizadorBusqueda = window.setTimeout(buscarPropietarios, 300);
            });

            formBusqueda.addEventListener('submit', (evento) => {
                evento.preventDefault();
                window.clearTimeout(temporizadorBusqueda);
                buscarPropietarios();
            });

            /* Los enlaces «Seleccionar» renderizados por el servidor también se resuelven sin recargar. */
            listaResultados.addEventListener('click', (evento) => {
                const enlace = evento.target.closest('a[data-seleccionar-propietario]');

                if (! enlace) {
                    return;
                }

                evento.preventDefault();
                seleccionarPropietario({
                    id: enlace.dataset.id,
                    nombre: enlace.dataset.nombre,
                    codigo: enlace.dataset.codigo,
                    telefono: enlace.dataset.telefono,
                });
            });

            enlaceCambiar.addEventListener('click', (evento) => {
                evento.preventDefault();
                establecerModoPropietario('existente');
            });

            enlaceRegistrarNuevo.addEventListener('click', (evento) => {
                evento.preventDefault();
                establecerModoPropietario('nuevo');
            });

            enlaceBuscarExistente.addEventListener('click', (evento) => {
                evento.preventDefault();
                establecerModoPropietario('existente');
            });

            [radioMascotaExistente, radioMascotaNueva].forEach((radio) => {
                radio.addEventListener('change', aplicarModoMascota);
            });

            [campoNombreNuevo, campoApellidoNuevo, campoNombreMascotaNueva].forEach((campo) => {
                campo.addEventListener('input', actualizarResumen);
            });

            [selectMascota, selectProfesional, inputInicio, checkUrgente, ...checksServicios].forEach((campo) => {
                campo.addEventListener('change', actualizarResumen);
            });
            inputInicio.addEventListener('input', actualizarResumen);

            /* Cambios que vuelven obsoletos los horarios mostrados. */
            [selectMascota, selectProfesional, inputFechaHorarios, ...checksServicios].forEach((campo) => {
                campo.addEventListener('change', invalidarHorarios);
            });
            inputInicio.addEventListener('change', alCambiarInicio);
            botonConsultarHorarios.addEventListener('click', consultarHorarios);
            bloqueConsultaHorarios.hidden = false;

            /* Evita el doble envío; el backend sigue validando todo. */
            formCita.addEventListener('submit', () => {
                botonConfirmar.disabled = true;
                textoBoton.textContent = 'Guardando…';
            });

            /* Si el navegador restaura la página desde la caché (botón Atrás), reactiva el botón. */
            window.addEventListener('pageshow', () => {
                botonConfirmar.disabled = false;
                textoBoton.textContent = 'Confirmar cita';
            });

            aplicarRestriccionMascota();
        })();
    </script>
@endsection
