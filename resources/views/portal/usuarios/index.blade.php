@extends('layouts.portal')

@section('title', 'Usuarios')
@section('portal-section', 'Administración')
@section('page-heading', 'Usuarios')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Usuarios</span>
    </nav>
@endsection

@section('portal-header-actions')
    <a href="{{ route('portal.usuarios.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">person_add</span>
        Nuevo usuario
    </a>
@endsection

@section('content')
    @php
        $hayFiltros = $search !== '' || $rol !== null || $estado !== null;
        $claseFiltro = 'min-h-12 rounded-lg border border-outline-variant bg-surface-container-lowest px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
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
        <form method="GET" action="{{ route('portal.usuarios.index') }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <label for="buscar-usuario" class="sr-only">Buscar usuarios</label>
            <input id="buscar-usuario" name="buscar" type="search" value="{{ $search }}" maxlength="100" placeholder="Nombre o correo" class="{{ $claseFiltro }} flex-1">
            <label for="filtro-rol" class="sr-only">Rol</label>
            <select id="filtro-rol" name="rol" class="{{ $claseFiltro }}">
                <option value="">Todos los roles</option>
                @foreach ($roles as $opcionRol)
                    <option value="{{ $opcionRol }}" @selected($rol === $opcionRol)>{{ $opcionRol }}</option>
                @endforeach
            </select>
            <label for="filtro-estado" class="sr-only">Estado</label>
            <select id="filtro-estado" name="estado" class="{{ $claseFiltro }}">
                <option value="" @selected($estado === null)>Activos e inactivos</option>
                <option value="activo" @selected($estado === 'activo')>Solo activos</option>
                <option value="inactivo" @selected($estado === 'inactivo')>Solo inactivos</option>
            </select>
            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary hover:bg-primary">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                Buscar
            </button>
            @if ($hayFiltros)
                <a href="{{ route('portal.usuarios.index') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant px-4 py-3 font-semibold text-primary">Limpiar</a>
            @endif
        </form>

        <div class="overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            @forelse ($usuarios as $usuario)
                <article class="flex flex-col gap-3 border-b border-outline-variant/40 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex min-w-0 flex-col gap-1">
                        <h3 class="font-bold text-primary">{{ $usuario->name }}@if ($usuario->is(auth()->user())) <span class="text-sm font-normal text-on-surface-variant">(tu cuenta)</span>@endif</h3>
                        <p class="break-all text-sm text-on-surface-variant">{{ $usuario->email }}</p>
                        <span class="text-xs text-on-surface-variant">{{ $usuario->role?->nombre ?? 'Sin rol' }}{{ $usuario->role && ! $usuario->role->activo ? ' (rol desactivado)' : '' }} · {{ $usuario->estado === 'activo' ? 'Activa' : 'Inactiva' }}{{ $usuario->profesional ? ' · Vinculada a un profesional' : '' }}</span>
                    </div>
                    @if (auth()->user()->puedeGestionarCuenta($usuario))
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('portal.usuarios.edit', $usuario) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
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
                        <h3 class="font-bold text-primary">{{ $hayFiltros ? 'No encontramos usuarios' : 'Aún no hay usuarios del personal' }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $hayFiltros ? 'Prueba con otros filtros.' : 'Registra las cuentas del personal que accede al portal.' }}</p>
                    </div>
                </div>
            @endforelse
        </div>
        {{ $usuarios->links() }}
    </section>
@endsection
