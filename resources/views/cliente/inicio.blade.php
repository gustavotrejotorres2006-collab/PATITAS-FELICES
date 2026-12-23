{{--
    Inicio del portal de clientes.

    Variables (InicioController):
    - $usuario (User), $fichas (Collection<Propietario>), $mascotas (Collection<Mascota>),
      $proximasCitas (Collection<Cita>, máx. 5), $solicitudPendiente (?VinculacionPropietario),
      $hayFichaSugerida (bool), $nombreFichaSugerida (?string, solo el nombre de pila),
      $puedeRegistrarFicha (bool), $solicitudRechazadaReciente (bool: la clínica rechazó hace
      menos de 30 días la solicitud de la ficha que se sugeriría), $correoSinVerificar (bool).

    Sin fichas vinculadas se muestra el siguiente paso posible (solicitar la
    vinculación de la ficha sugerida, esperar la revisión o registrar la
    ficha); con fichas, el resumen de mascotas, próximas citas y datos de
    contacto. Los errores (`vinculacion`, `alta`, `propietario_id`…) y el
    aviso de éxito los muestra el layout.
--}}
@extends('layouts.cliente')

@section('title', 'Mi cuenta')
@section('page-heading', 'Mi cuenta')

@php
    $tieneFichas = $fichas->isNotEmpty();
    $claseBotonPrimario = 'inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary';
    $claseBotonSecundario = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-full border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary';
@endphp

@section('content')
    @php
        $proximaCita = $proximasCitas->first();
        $inicioProximaCita = $proximaCita?->inicio?->copy()->locale('es');
    @endphp

    {{-- Banner de bienvenida, como el del resumen del portal del personal. --}}
    <section
        aria-labelledby="bienvenida-titulo"
        class="relative overflow-hidden rounded-[24px] border border-transparent bg-banner px-6 py-7 text-white shadow-lg dark:border-white/10 sm:px-8 sm:py-8"
    >
        <div class="pointer-events-none absolute -right-16 -top-20 size-64 rounded-full bg-esmeralda/15 blur-3xl" aria-hidden="true"></div>
        <div @class(['pointer-events-none absolute bottom-4 hidden xl:block', 'right-72' => $tieneFichas, 'right-8' => ! $tieneFichas])><x-marca.asomados class="text-[4.5rem]" /></div>
        <div class="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="flex min-w-0 flex-col gap-2">
                <h2 id="bienvenida-titulo" class="text-balance break-words text-2xl font-bold tracking-tight sm:text-3xl">Hola, {{ $usuario->name }}</h2>
                <p class="max-w-2xl leading-7 text-white/75">
                    @if ($tieneFichas)
                        Aquí ves a tus mascotas, sus próximas vacunas y tus citas en la clínica.
                    @elseif ($correoSinVerificar)
                        Registra tu ficha para agregar a tus mascotas y agendar citas.
                    @else
                        Para ver a tus mascotas y tus citas, primero vinculamos tu cuenta con tu ficha de la clínica.
                    @endif
                </p>
            </div>
            @if ($tieneFichas)
                <div class="flex shrink-0 flex-wrap gap-2">
                    <a href="{{ route('cliente.citas.create') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-esmeralda px-5 py-2.5 text-sm font-bold text-on-esmeralda transition-colors hover:bg-esmeralda/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-esmeralda">
                        Agendar cita
                        <x-marca.icono nombre="arrow_forward" class="text-lg" />
                    </a>
                    <a href="{{ route('cliente.tienda.index') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full border border-white/25 px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                        Ir a la tienda
                    </a>
                </div>
            @endif
        </div>
    </section>

    @if ($tieneFichas)
        {{-- Grid Bento de accesos: la cascada del layout anima [data-bento-card] y x-contador cuenta las mascotas. --}}
        <section aria-label="Resumen de mi cuenta" class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            <a href="{{ route('cliente.mascotas.index') }}" data-bento-card class="tarjeta-bento tarjeta-bento-interactiva group col-span-2 flex min-h-44 min-w-0 flex-col justify-between gap-6 p-4 sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <span class="grid size-11 place-items-center rounded-2xl bg-surface-container text-primary">
                        <x-marca.icono nombre="pets" class="text-2xl" />
                    </span>
                    <x-marca.icono nombre="arrow_forward" class="-rotate-45 text-xl text-on-surface-variant transition-colors group-hover:text-primary" />
                </div>
                <div class="flex flex-col gap-1">
                    <p class="text-sm font-semibold text-on-surface-variant">Mis mascotas</p>
                    <p x-contador data-contador="{{ $mascotas->count() }}" class="text-5xl font-bold tracking-tight text-primary tabular-nums">{{ $mascotas->count() }}</p>
                    <p class="text-xs text-on-surface-variant">{{ $mascotas->count() === 1 ? 'Mascota registrada en tu ficha' : 'Mascotas registradas en tu ficha' }}</p>
                </div>
            </a>

            <a href="{{ $proximaCita ? route('cliente.citas.show', $proximaCita->id) : route('cliente.citas.create') }}" data-bento-card class="tarjeta-bento tarjeta-bento-interactiva group flex min-h-40 min-w-0 flex-col justify-between gap-6 p-4 sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <span class="grid size-11 place-items-center rounded-2xl bg-surface-container text-primary">
                        <x-marca.icono nombre="event_available" class="text-2xl" />
                    </span>
                    <x-marca.icono nombre="arrow_forward" class="-rotate-45 text-xl text-on-surface-variant transition-colors group-hover:text-primary" />
                </div>
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="text-sm font-semibold text-on-surface-variant">Próxima cita</p>
                    @if ($inicioProximaCita)
                        <p class="text-3xl font-bold tracking-tight text-primary tabular-nums">
                            <time datetime="{{ $proximaCita->inicio->toIso8601String() }}">{{ $inicioProximaCita->isoFormat('D MMM') }}</time>
                        </p>
                        <p class="break-words text-xs text-on-surface-variant">{{ $inicioProximaCita->format('H:i') }} h{{ $proximaCita->mascota ? ' · '.$proximaCita->mascota->nombre : '' }}</p>
                    @else
                        <p class="text-xl font-bold tracking-tight text-primary">Sin citas</p>
                        <p class="text-xs text-on-surface-variant">Agenda un horario</p>
                    @endif
                </div>
            </a>

            <a href="{{ route('cliente.pedidos.index') }}" data-bento-card class="tarjeta-bento tarjeta-bento-interactiva group flex min-h-40 min-w-0 flex-col justify-between gap-6 p-4 sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <span class="grid size-11 place-items-center rounded-2xl bg-surface-container text-primary">
                        <x-marca.icono nombre="receipt_long" class="text-2xl" />
                    </span>
                    <x-marca.icono nombre="arrow_forward" class="-rotate-45 text-xl text-on-surface-variant transition-colors group-hover:text-primary" />
                </div>
                <div class="flex flex-col gap-1">
                    <p class="text-sm font-semibold text-on-surface-variant">Mis pedidos</p>
                    <p class="text-xl font-bold tracking-tight text-primary">Ver estado</p>
                    <p class="text-xs text-on-surface-variant">Estado y fecha de recogida</p>
                </div>
            </a>
        </section>
    @endif

    @if ($solicitudPendiente)
        <section aria-labelledby="solicitud-titulo" class="flex flex-col gap-3 rounded-2xl border border-secondary/30 bg-secondary-container/30 p-5 sm:flex-row sm:items-start sm:gap-4 sm:p-6">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-secondary-container text-on-secondary-container">
                <x-marca.icono nombre="schedule" />
            </span>
            <div class="min-w-0">
                <h2 id="solicitud-titulo" class="text-lg font-bold text-primary">Tu solicitud de vinculación está en revisión</h2>
                <p class="mt-1 leading-7 text-on-surface-variant">
                    La enviaste el {{ $solicitudPendiente->created_at?->format('d/m/Y') }}. El personal de la clínica la revisará y, cuando la confirme, verás aquí a tus mascotas y tus citas.
                </p>
            </div>
        </section>
    @endif

    @unless ($tieneFichas)
        @if ($correoSinVerificar)
            <section role="status" class="tarjeta-bento border-dashed p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Aún no confirmamos que tu correo sea tuyo</h2>
                <p class="mt-1 leading-7 text-on-surface-variant">Puedes registrar tu ficha y usar tu cuenta. Si ya eras cliente, por ahora no podemos mostrarte tu historial de la clínica.</p>
                <a href="{{ route('cliente.acceso.show') }}" class="{{ $claseBotonSecundario }} mt-4">
                    Ver formas de entrar
                    <x-marca.icono nombre="arrow_forward" class="text-lg" />
                </a>
            </section>
        @elseif ($solicitudRechazadaReciente)
            <section role="status" class="tarjeta-bento border-dashed p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Tu solicitud anterior fue rechazada</h2>
                <p class="mt-1 leading-7 text-on-surface-variant">Comunícate con la clínica para vincular tu ficha. Encontrarás nuestros datos al final de la página.</p>
            </section>
        @endif

        @if ($hayFichaSugerida)
            <section aria-labelledby="sugerida-titulo" class="tarjeta-bento flex flex-col gap-5 p-5 sm:p-8">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-primary-container text-on-primary">
                        <x-marca.icono nombre="group" class="text-2xl" />
                    </span>
                    <div class="min-w-0">
                        <h2 id="sugerida-titulo" class="text-xl font-bold text-primary">Encontramos una ficha con tu correo</h2>
                        <p class="mt-2 leading-7 text-on-surface-variant">
                            La clínica tiene registrada una ficha a nombre de <span class="font-semibold text-on-surface">{{ $nombreFichaSugerida }}</span> con el mismo correo de tu cuenta. Si eres tú, solicita la vinculación: el personal la revisará antes de mostrarte sus datos.
                        </p>
                    </div>
                </div>
                <form method="POST" action="{{ route('cliente.vinculacion.solicitar') }}" class="flex sm:justify-end">
                    @csrf
                    <button type="submit" class="{{ $claseBotonPrimario }} w-full sm:w-auto">
                        Solicitar vinculación
                        <x-marca.icono nombre="arrow_forward" />
                    </button>
                </form>
            </section>
        @endif

        @if ($puedeRegistrarFicha)
            <section aria-labelledby="alta-titulo" class="tarjeta-bento flex flex-col gap-5 p-5 sm:p-8">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-secondary-container/60 text-on-secondary-container">
                        <x-marca.icono nombre="person_add" class="text-2xl" />
                    </span>
                    <div class="min-w-0">
                        <h2 id="alta-titulo" class="text-xl font-bold text-primary">
                            {{ $hayFichaSugerida ? '¿No es tu ficha?' : 'Registra tu ficha de propietario' }}
                        </h2>
                        <p class="mt-2 leading-7 text-on-surface-variant">
                            Con tus datos de contacto podrás agregar a tus mascotas. El personal los confirmará en tu próxima visita.
                        </p>
                    </div>
                </div>
                <div class="flex sm:justify-end">
                    <a href="{{ route('cliente.alta.create') }}" class="{{ $hayFichaSugerida ? $claseBotonSecundario : $claseBotonPrimario }} w-full sm:w-auto">
                        Registrar mi ficha
                        <x-marca.icono nombre="arrow_forward" />
                    </a>
                </div>
            </section>
        @endif

        @if (! $solicitudPendiente && ! $hayFichaSugerida && ! $puedeRegistrarFicha && ! $correoSinVerificar && ! $solicitudRechazadaReciente)
            <section class="tarjeta-bento border-dashed p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Aún no vemos una ficha vinculada a tu cuenta</h2>
                <p class="mt-1 leading-7 text-on-surface-variant">Comunícate con la clínica o pide ayuda en tu próxima visita para vincular tu cuenta. Encontrarás nuestros datos al final de la página.</p>
            </section>
        @endif
    @endunless

    @if ($tieneFichas)
        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]">
            <section aria-labelledby="mascotas-titulo" data-bento-card class="tarjeta-bento flex min-w-0 flex-col gap-4 p-5 sm:p-6">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="mascotas-titulo" class="text-xl font-bold text-primary">Tus mascotas</h2>
                        <p class="mt-1 text-sm text-on-surface-variant">Toca una mascota para ver sus vacunas y desparasitaciones.</p>
                    </div>
                    <a href="{{ route('cliente.mascotas.create') }}" class="{{ $claseBotonSecundario }}">
                        <x-marca.icono nombre="add" class="text-lg" />
                        Agregar mascota
                    </a>
                </div>

                @if ($mascotas->isNotEmpty())
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($mascotas as $mascota)
                            @include('cliente.partials.tarjeta-mascota', ['mascota' => $mascota])
                        @endforeach
                    </div>
                @else
                    <p class="rounded-2xl border border-dashed border-outline-variant px-4 py-5 text-sm leading-6 text-on-surface-variant">
                        Todavía no hay mascotas en tu ficha. Agrégalas para que la clínica las tenga listas en tu próxima visita.
                    </p>
                @endif
            </section>

            <section aria-labelledby="citas-titulo" data-bento-card class="tarjeta-bento flex min-w-0 flex-col gap-4 p-5 sm:p-6">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="citas-titulo" class="text-xl font-bold text-primary">Próximas citas</h2>
                        <p class="mt-1 text-sm text-on-surface-variant">Agenda un nuevo horario para tu mascota desde el portal.</p>
                    </div>
                    <a href="{{ route('cliente.citas.index') }}" class="{{ $claseBotonSecundario }}">
                        Ver todas
                        <x-marca.icono nombre="arrow_forward" class="text-lg" />
                    </a>
                </div>

                @forelse ($proximasCitas as $cita)
                    @include('cliente.partials.cita', ['cita' => $cita])
                @empty
                    <p class="rounded-2xl border border-dashed border-outline-variant px-4 py-5 text-sm leading-6 text-on-surface-variant">No tienes citas programadas.</p>
                @endforelse
            </section>
        </div>

        <section aria-labelledby="fichas-titulo" class="flex flex-col gap-4">
            <h2 id="fichas-titulo" class="text-xl font-bold text-primary">{{ $fichas->count() > 1 ? 'Tus fichas en la clínica' : 'Tu ficha en la clínica' }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($fichas as $ficha)
                    <article data-bento-card class="tarjeta-bento min-w-0 p-5">
                        <p class="text-sm text-on-surface-variant">Ficha <x-codigo :valor="$ficha->codigo" /></p>
                        <h3 class="mt-1 break-words font-bold text-primary">{{ trim($ficha->nombre.' '.$ficha->apellido) }}</h3>
                        <dl class="mt-3 grid gap-2 text-sm">
                            <div>
                                <dt class="font-semibold text-on-surface-variant">Teléfono</dt>
                                <dd class="text-on-surface">{{ $ficha->telefono ?: 'No registrado' }}</dd>
                            </div>
                            <div>
                                <dt class="font-semibold text-on-surface-variant">Correo</dt>
                                <dd class="break-all text-on-surface">{{ $ficha->email ?: 'No registrado' }}</dd>
                            </div>
                            <div>
                                <dt class="font-semibold text-on-surface-variant">Dirección</dt>
                                <dd class="break-words text-on-surface">{{ $ficha->direccion ?: 'No registrada' }}</dd>
                            </div>
                        </dl>
                    </article>
                @endforeach
            </div>
            <p class="text-sm text-on-surface-variant">¿Algún dato cambió? Avísanos en tu próxima visita o por los medios de contacto de la clínica.</p>
        </section>
    @endif

    @unless ($correoSinVerificar && ! $tieneFichas)
        <section aria-labelledby="acceso-titulo" class="tarjeta-bento flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div class="min-w-0">
                <h2 id="acceso-titulo" class="text-lg font-bold text-primary">Formas de entrar</h2>
                <p class="mt-1 text-sm leading-6 text-on-surface-variant">Revisa tu correo de acceso y vincula o quita tu cuenta de Google.</p>
            </div>
            <a href="{{ route('cliente.acceso.show') }}" class="{{ $claseBotonSecundario }} shrink-0">
                Administrar
                <x-marca.icono nombre="arrow_forward" class="text-lg" />
            </a>
        </section>
    @endunless

    <aside class="flex items-start gap-3 rounded-2xl bg-surface-container-low p-4 text-sm leading-6 text-on-surface-variant">
        <x-marca.icono nombre="medical_information" class="shrink-0 text-xl text-primary" />
        <p>Por privacidad, aquí solo verás datos generales, vacunas y citas. Los diagnósticos, tratamientos y notas clínicas se consultan directamente en la clínica.</p>
    </aside>
@endsection
