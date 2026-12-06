@extends('layouts.public')

@section('title', 'Mi cuenta')
@section('meta-description', 'Consulta el historial de revisiones, vacunas aplicadas, citas y beneficios de lealtad en Patitas Felices.')

@section('public-navigation')
    <a href="{{ route('home') }}" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Inicio</a>
    <a href="{{ route('home') }}#servicios" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Servicios</a>
    <a href="{{ route('home') }}#contactos" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Contactos</a>
@endsection

@section('mobile-navigation')
    <a href="{{ route('home') }}" class="shrink-0 rounded-full bg-surface-container px-4 py-2 text-sm font-semibold text-primary">Inicio</a>
    <a href="{{ route('home') }}#servicios" class="shrink-0 rounded-full bg-surface-container px-4 py-2 text-sm font-semibold text-primary">Servicios</a>
    <a href="{{ route('home') }}#contactos" class="shrink-0 rounded-full bg-surface-container px-4 py-2 text-sm font-semibold text-primary">Contactos</a>
@endsection

@section('header-actions')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-outline-variant bg-surface-container-lowest px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-error-container hover:text-on-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">logout</span>
            <span>Cerrar sesión</span>
        </button>
    </form>
@endsection

@section('content')
    <section class="px-4 py-10 sm:px-6 lg:px-8">
        <div class="mx-auto flex max-w-7xl flex-col gap-8">
            @if (session('success'))
                <p role="status" class="rounded-xl border border-secondary/30 bg-secondary-container/40 px-4 py-3 text-sm font-semibold text-on-secondary-container">
                    {{ session('success') }}
                </p>
            @endif

            <div class="flex flex-col justify-between gap-4 rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-6 shadow-sm sm:flex-row sm:items-center sm:p-8">
                <div>
                    <p class="text-sm font-bold uppercase tracking-widest text-secondary">Mi cuenta de propietario</p>
                    <h1 class="mt-1 text-2xl font-bold tracking-tight text-primary sm:text-3xl">
                        Hola, {{ auth()->user()->name }}
                    </h1>
                    <p class="mt-2 text-sm leading-6 text-on-surface-variant">
                        {{ $propietario?->codigo ? 'Código de cliente: '.$propietario->codigo.' · ' : '' }}
                        Para agendar o modificar citas con prioridad clínica, comunícate con Recepción al
                        <a href="tel:5523448965" class="font-semibold text-primary underline underline-offset-2">5523448965</a>.
                    </p>
                </div>

                <div class="rounded-2xl bg-surface-container-low px-5 py-4 text-left sm:text-right">
                    <p class="text-xs font-bold uppercase tracking-wider text-secondary">Programa de Lealtad</p>
                    <p class="mt-1 text-2xl font-bold text-primary">
                        {{ $descuentoActual > 0 ? $descuentoActual.'% de descuento' : $revisionesRegistradas.' revisiones' }}
                    </p>
                    <p class="mt-1 text-xs text-on-surface-variant">
                        @if ($proximaMeta !== null)
                            Te faltan {{ $proximaMeta['objetivo'] - $revisionesRegistradas }} {{ ($proximaMeta['objetivo'] - $revisionesRegistradas) === 1 ? 'revisión' : 'revisiones' }} para {{ $proximaMeta['descuento'] }}% en tu siguiente revisión.
                        @else
                            Alcanzaste el beneficio máximo del 20% por fidelidad.
                        @endif
                    </p>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <section aria-label="Mis mascotas" class="rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-6 shadow-sm">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-xl font-bold text-primary">Mis mascotas</h2>
                        <span class="material-symbols-outlined text-2xl text-secondary" aria-hidden="true">pets</span>
                    </div>

                    @if ($propietario === null || $propietario->mascotas->isEmpty())
                        <div class="rounded-2xl bg-surface-container-low p-6 text-center">
                            <p class="font-semibold text-primary">Aún no tienes mascotas vinculadas</p>
                            <p class="mt-1 text-sm leading-6 text-on-surface-variant">
                                Acude a Recepción o llama al 5523448965 para registrar a tu mascota antes de programar su primera cita.
                            </p>
                        </div>
                    @else
                        <div class="flex flex-col gap-4">
                            @foreach ($propietario->mascotas as $mascota)
                                @php
                                    $ultimaAtencion = $mascota->atenciones->first();
                                    $ultimoDiagnostico = $ultimaAtencion?->diagnosticos->first()?->diagnostico?->nombre;
                                    $vacunasAplicadas = $mascota->atenciones->flatMap->vacunaciones->count();
                                @endphp
                                <article class="rounded-2xl border border-outline-variant/50 bg-surface p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <h3 class="text-lg font-bold text-primary">{{ $mascota->nombre }}</h3>
                                            <p class="text-xs font-medium text-on-surface-variant">
                                                {{ ucfirst($mascota->especie) }}{{ $mascota->raza ? ' · '.$mascota->raza : '' }}
                                            </p>
                                        </div>
                                        <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-primary">
                                            {{ $vacunasAplicadas }} {{ $vacunasAplicadas === 1 ? 'vacuna aplicada' : 'vacunas aplicadas' }}
                                        </span>
                                    </div>
                                    <p class="mt-3 text-sm text-on-surface-variant">
                                        <span class="font-semibold text-on-surface">Último estado:</span>
                                        {{ $ultimoDiagnostico ?? ($ultimaAtencion ? 'Revisión registrada el '.$ultimaAtencion->fecha_atencion->format('d/m/Y') : 'Sin revisiones registradas') }}
                                    </p>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </section>

                <section aria-label="Mis citas" class="rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-6 shadow-sm">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <h2 class="text-xl font-bold text-primary">Próximas citas e historial</h2>
                        <span class="material-symbols-outlined text-2xl text-secondary" aria-hidden="true">calendar_month</span>
                    </div>

                    @if ($citas->isEmpty())
                        <div class="rounded-2xl bg-surface-container-low p-6 text-center">
                            <p class="font-semibold text-primary">Sin citas registradas</p>
                            <p class="mt-1 text-sm leading-6 text-on-surface-variant">
                                Horario regular de Lunes a Domingo de 8:00 a 20:00 h. Las citas se agendan según prioridad: Urgencia, Cirugía, Revisión, Limpieza Dental y Corte y Baño.
                            </p>
                        </div>
                    @else
                        <div class="flex flex-col gap-3">
                            @foreach ($citas as $cita)
                                <article class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-outline-variant/50 bg-surface p-4">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="font-bold text-primary">{{ $cita->mascota?->nombre ?? 'Mascota' }}</p>
                                            @if ($cita->urgente)
                                                <span class="rounded-full bg-error-container px-2.5 py-0.5 text-xs font-semibold text-on-error-container">Urgencia</span>
                                            @endif
                                        </div>
                                        <p class="mt-1 text-xs text-on-surface-variant">
                                            {{ $cita->inicio->format('d/m/Y H:i') }} · {{ $cita->servicios->pluck('nombre')->join(', ') ?: 'Consulta' }}
                                        </p>
                                    </div>
                                    <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">
                                        {{ ucfirst($cita->estado) }}
                                    </span>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </section>
            </div>
        </div>
    </section>
@endsection
