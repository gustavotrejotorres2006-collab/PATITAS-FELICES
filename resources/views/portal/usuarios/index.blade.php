@extends('layouts.portal')

@section('title', 'Usuarios')
@section('page-heading', 'Usuarios')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Usuarios</span>
    </nav>
@endsection

@section('portal-header-actions')
    <a href="{{ route('portal.usuarios.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <x-marca.icono nombre="person_add" class="text-lg" />
        Nuevo usuario
    </a>
@endsection

@section('content')
    @php
        $hayFiltros = $search !== '' || $rol !== null || $estado !== null;
        $claseFiltro = 'campo min-h-12 bg-surface-container-lowest px-4 py-3';
    @endphp
    <section class="flex flex-col gap-5">
        <x-alerta-exito />
        @error('estado')
            <p role="alert" class="rounded-lg border border-error/30 bg-error-container/50 px-4 py-3 text-sm font-semibold text-error">{{ $message }}</p>
        @enderror
        <div>
            <h2 class="text-2xl font-bold text-primary">Cuentas del personal</h2>
            <p class="mt-1 text-on-surface-variant">Administra quién accede al portal. Las cuentas no se eliminan: desactívalas para retirar el acceso y conservar el historial. Las cuentas de veterinario se crean desde la <a href="{{ route('portal.profesionales.index') }}" class="font-semibold text-primary">ficha del profesional</a>.</p>
        </div>
        <x-buscador :ordenes="$ordenes ?? []" :orden="$orden ?? null" :accion="route('portal.usuarios.index')" id="usuarios" etiqueta="Buscar usuarios" placeholder="Nombre o correo" :valor="$search" :chips="$chips ?? []" :url-limpiar="$urlLimpiar ?? null" :hay-filtros="$hayFiltros" :total="$usuarios->total()">
            <x-slot:categorias>
                <x-pildoras-filtro campo="rol" :opciones="collect($roles)->mapWithKeys(fn (string $opcion): array => [$opcion => $opcion])" etiqueta="Roles" todas="Todos los roles" />
            </x-slot:categorias>
            <x-slot:conservar>
                <input type="hidden" name="rol" value="{{ $rol }}">
            </x-slot:conservar>
            <x-slot:filtros>
                <x-campo-filtro para="filtro-estado" etiqueta="Estado">
                    <select id="filtro-estado" name="estado" class="{{ $claseFiltro }} w-full">
                        <option value="" @selected($estado === null)>Activos e inactivos</option>
                        <option value="activo" @selected($estado === 'activo')>Solo activos</option>
                        <option value="inactivo" @selected($estado === 'inactivo')>Solo inactivos</option>
                    </select>
                </x-campo-filtro>
            </x-slot:filtros>
        </x-buscador>

        <div class="tarjeta-bento overflow-hidden">
            @forelse ($usuarios as $usuario)
                <article class="flex flex-col gap-3 border-b border-outline-variant/40 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex min-w-0 flex-col gap-1">
                        <h3 class="font-bold text-primary">{{ $usuario->name }}@if ($usuario->is(auth()->user())) <span class="text-sm font-normal text-on-surface-variant">(tu cuenta)</span>@endif</h3>
                        <p class="break-all text-sm text-on-surface-variant">{{ $usuario->email }}</p>
                        <span class="text-xs text-on-surface-variant">{{ $usuario->role?->nombre ?? 'Sin rol' }}{{ $usuario->role && ! $usuario->role->activo ? ' (rol desactivado)' : '' }} · {{ $usuario->estado === 'activo' ? 'Activa' : 'Inactiva' }}{{ $usuario->profesional ? ' · Vinculada a un profesional' : '' }}</span>
                    </div>
                    @if (auth()->user()->puedeGestionarCuenta($usuario))
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('portal.usuarios.edit', $usuario) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                            <x-marca.icono nombre="edit" class="text-lg" />
                            Editar
                        </a>
                        @include('portal.usuarios.partials.estado', ['usuario' => $usuario])
                    </div>
                    @else
                    <span class="text-xs text-on-surface-variant">Solo el Superadministrador gestiona esta cuenta</span>
                    @endif
                </article>
            @empty
                <div class="grid min-h-44 place-items-center px-6 py-10 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <x-marca.cara quien="frijol" class="size-24" />
                        <h3 class="font-bold text-primary">{{ $hayFiltros ? 'No encontramos usuarios' : 'Aún no hay usuarios del personal' }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $hayFiltros ? 'Prueba con otros filtros.' : 'Registra las cuentas del personal que accede al portal.' }}</p>
                    </div>
                </div>
            @endforelse
        </div>
        {{ $usuarios->links() }}
    </section>
@endsection
