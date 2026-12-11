@extends('layouts.portal')

@section('title', $propietario->nombre.' '.$propietario->apellido)
@section('portal-section', 'Directorio')
@section('page-heading', $propietario->nombre.' '.$propietario->apellido)
@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route(auth()->user()?->portalHomeRouteName() ?? 'portal.citas.index') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.propietarios.index') }}" class="font-semibold text-primary">Propietarios</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $propietario->nombre }} {{ $propietario->apellido }}</span>
    </nav>
@endsection

@section('portal-header-actions')
    <div class="flex flex-wrap items-center gap-2">
        @if ($propietario->estado === 'activo')
            <a href="{{ route('portal.citas.create', ['propietario_id' => $propietario->id]) }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">event_available</span>
                Agendar cita
            </a>
        @endif
        @if ($puedeEditar ?? false)
            <a href="{{ route('portal.propietarios.edit', $propietario) }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
                Editar
            </a>
        @endif
        @if ($puedeFusionar ?? false)
            <a href="{{ route('portal.propietarios.fusion.create', $propietario) }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">group</span>
                Fusionar duplicado
            </a>
        @endif
    </div>
@endsection

@section('content')
    <section class="flex flex-col gap-6">
        <x-alerta-exito variante="suave" />

        @if (($puedeFusionar ?? false) && ($posiblesDuplicados ?? collect())->isNotEmpty())
            @include('portal.propietarios.partials.posibles-duplicados-ficha', ['propietario' => $propietario, 'posiblesDuplicados' => $posiblesDuplicados])
        @endif

        <article class="grid gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:grid-cols-2 sm:p-6">
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Código de cliente</p>
                <p class="mt-1 font-semibold text-primary">{{ $propietario->codigo }}</p>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Teléfono</p>
                <p class="mt-1 text-on-surface">{{ $propietario->telefono ?: 'No registrado' }}</p>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Correo electrónico</p>
                <p class="mt-1 break-all text-on-surface">{{ $propietario->email ?: 'No registrado' }}</p>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Dirección</p>
                <p class="mt-1 whitespace-pre-line text-on-surface">{{ $propietario->direccion ?: 'No registrada' }}</p>
            </div>
        </article>

        @if ($puedeVincular ?? false)
            @php
                $vinculacionActiva = $vinculacionActiva ?? null;
            @endphp
            <section aria-labelledby="cuenta-cliente-titulo" class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div>
                    <h2 id="cuenta-cliente-titulo" class="text-xl font-bold text-primary">Cuenta de cliente</h2>
                    @if ($vinculacionActiva)
                        <p class="mt-1 font-semibold text-on-surface">{{ $vinculacionActiva->cuenta?->name ?? 'Cuenta no disponible' }}</p>
                        <p class="break-all text-sm text-on-surface-variant">{{ $vinculacionActiva->cuenta?->email }}</p>
                        @if ($vinculacionActiva->vinculada_at)
                            <p class="mt-1 text-sm text-on-surface-variant">Vinculada desde el {{ $vinculacionActiva->vinculada_at->format('d/m/Y H:i') }}</p>
                        @endif
                        @if ($vinculacionActiva->cuenta && auth()->user()?->esAdministrador())
                            <div class="mt-3">
                                @include('portal.propietarios.partials.estado-cuenta-cliente', ['cuenta' => $vinculacionActiva->cuenta])
                            </div>
                        @endif
                    @else
                        <p class="mt-1 text-sm text-on-surface-variant">Sin cuenta vinculada</p>
                    @endif
                </div>
                <a href="{{ route('portal.propietarios.vinculacion.create', $propietario) }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">{{ $vinculacionActiva ? 'edit' : 'person_add' }}</span>
                    {{ $vinculacionActiva ? 'Gestionar vinculación' : 'Vincular con una cuenta' }}
                </a>
            </section>
        @endif

        <section class="flex flex-col gap-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold text-primary">Mascotas</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Mascotas vinculadas a este propietario.</p>
                </div>
                @if ($propietario->estado === 'activo')
                    <a href="{{ route('portal.propietarios.mascotas.create', request()->boolean('volver_a_cita') ? [$propietario, 'volver_a_cita' => 1] : $propietario) }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
                        Registrar mascota
                    </a>
                @else
                    <p role="note" class="flex items-start gap-3 rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">lock</span>
                        Propietario inactivo: no se pueden registrar mascotas nuevas.
                    </p>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @forelse ($propietario->mascotas as $mascota)
                    <article class="flex flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <h3 class="text-lg font-bold text-primary">
                                <a href="{{ route('portal.mascotas.show', $mascota) }}" class="rounded-sm hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">{{ $mascota->nombre }}</a>
                            </h3>
                            <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $mascota->codigo }}</span>
                        </div>
                        <p class="text-sm capitalize text-on-surface-variant">{{ $mascota->especie }}{{ $mascota->raza ? ' · '.$mascota->raza : '' }}</p>
                        @if ($mascota->estaPendienteDeValidar())
                            <p class="inline-flex w-fit rounded-full border border-tertiary/40 bg-surface-container-high px-3 py-1 text-xs font-semibold text-on-surface">Pendiente de validar</p>
                        @endif
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-outline-variant bg-surface-container-lowest px-5 py-8 text-center sm:col-span-2 xl:col-span-3">
                        <p class="font-semibold text-primary">Todavía no hay mascotas registradas para este propietario.</p>
                        @if ($propietario->estado === 'activo')
                            <p class="mt-1 text-sm text-on-surface-variant">Usa “Registrar mascota” para agregar la primera.</p>
                        @endif
                    </div>
                @endforelse
            </div>
        </section>
    </section>
@endsection
