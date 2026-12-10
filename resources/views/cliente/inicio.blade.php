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

@php
    $tieneFichas = $fichas->isNotEmpty();
    $claseBotonPrimario = 'inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary';
    $claseBotonSecundario = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary';
@endphp

@section('content')
    <div class="flex flex-col gap-2">
        <p class="text-sm font-bold uppercase tracking-widest text-secondary">Mi cuenta</p>
        <h1 class="text-balance break-words text-3xl font-bold tracking-tight text-primary sm:text-4xl">Hola, {{ $usuario->name }}</h1>
        <p class="max-w-2xl leading-7 text-on-surface-variant">
            @if ($tieneFichas)
                Aquí ves a tus mascotas, sus próximas vacunas y tus citas en la clínica.
            @else
                Para ver a tus mascotas y tus citas, primero vinculamos tu cuenta con tu ficha de la clínica.
            @endif
        </p>
    </div>

    @if ($solicitudPendiente)
        <section aria-labelledby="solicitud-titulo" class="flex flex-col gap-3 rounded-2xl border border-secondary/30 bg-secondary-container/30 p-5 sm:flex-row sm:items-start sm:gap-4 sm:p-6">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-secondary-container text-on-secondary-container">
                <span class="material-symbols-outlined" aria-hidden="true">schedule</span>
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
            <section role="status" class="rounded-2xl border border-dashed border-outline-variant bg-surface-container-lowest p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Tu correo no está verificado; comunícate con la clínica.</h2>
                <p class="mt-1 leading-7 text-on-surface-variant">Mientras tanto no podemos vincular tu cuenta con una ficha. Encontrarás nuestros datos al final de la página.</p>
            </section>
        @elseif ($solicitudRechazadaReciente)
            <section role="status" class="rounded-2xl border border-dashed border-outline-variant bg-surface-container-lowest p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Tu solicitud anterior fue rechazada</h2>
                <p class="mt-1 leading-7 text-on-surface-variant">Comunícate con la clínica para vincular tu ficha. Encontrarás nuestros datos al final de la página.</p>
            </section>
        @endif

        @if ($hayFichaSugerida)
            <section aria-labelledby="sugerida-titulo" class="flex flex-col gap-5 rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-8">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-primary-container text-on-primary">
                        <span class="material-symbols-outlined text-2xl" aria-hidden="true">group</span>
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
                        <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
                    </button>
                </form>
            </section>
        @endif

        @if ($puedeRegistrarFicha)
            <section aria-labelledby="alta-titulo" class="flex flex-col gap-5 rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-8">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-secondary-container/60 text-on-secondary-container">
                        <span class="material-symbols-outlined text-2xl" aria-hidden="true">person_add</span>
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
                        <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
                    </a>
                </div>
            </section>
        @endif

        @if (! $solicitudPendiente && ! $hayFichaSugerida && ! $puedeRegistrarFicha && ! $correoSinVerificar && ! $solicitudRechazadaReciente)
            <section class="rounded-2xl border border-dashed border-outline-variant bg-surface-container-lowest p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Aún no vemos una ficha vinculada a tu cuenta</h2>
                <p class="mt-1 leading-7 text-on-surface-variant">Comunícate con la clínica o pide ayuda en tu próxima visita para vincular tu cuenta. Encontrarás nuestros datos al final de la página.</p>
            </section>
        @endif
    @endunless

    @if ($tieneFichas)
        <section aria-labelledby="mascotas-titulo" class="flex flex-col gap-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="mascotas-titulo" class="text-xl font-bold text-primary">Tus mascotas</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Toca una mascota para ver sus vacunas y desparasitaciones.</p>
                </div>
                <a href="{{ route('cliente.mascotas.create') }}" class="{{ $claseBotonSecundario }}">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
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

        <section aria-labelledby="citas-titulo" class="flex flex-col gap-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 id="citas-titulo" class="text-xl font-bold text-primary">Próximas citas</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Agenda un nuevo horario para tu mascota desde el portal.</p>
                    <a href="{{ route('cliente.citas.create') }}" class="mt-2 inline-flex min-h-11 w-fit items-center gap-2 rounded-lg px-3 text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">add</span>
                        Agendar cita
                    </a>
                </div>
                <a href="{{ route('cliente.citas.index') }}" class="{{ $claseBotonSecundario }}">
                    Ver todas
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                </a>
            </div>

            @forelse ($proximasCitas as $cita)
                @include('cliente.partials.cita', ['cita' => $cita])
            @empty
                <p class="rounded-2xl border border-dashed border-outline-variant px-4 py-5 text-sm leading-6 text-on-surface-variant">No tienes citas programadas.</p>
            @endforelse
        </section>

        <section aria-labelledby="fichas-titulo" class="flex flex-col gap-4">
            <h2 id="fichas-titulo" class="text-xl font-bold text-primary">{{ $fichas->count() > 1 ? 'Tus fichas en la clínica' : 'Tu ficha en la clínica' }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($fichas as $ficha)
                    <article class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm">
                        <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Ficha {{ $ficha->codigo }}</p>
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

    <aside class="flex items-start gap-3 rounded-2xl bg-surface-container-low p-4 text-sm leading-6 text-on-surface-variant">
        <span class="material-symbols-outlined shrink-0 text-xl text-primary" aria-hidden="true">medical_information</span>
        <p>Por privacidad, aquí solo verás datos generales, vacunas y citas. Los diagnósticos, tratamientos y notas clínicas se consultan directamente en la clínica.</p>
    </aside>
@endsection
