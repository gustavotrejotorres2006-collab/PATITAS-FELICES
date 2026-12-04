@extends('layouts.portal')

@section('title', 'Editar usuario')
@section('portal-section', 'Administración')
@section('page-heading', 'Editar usuario')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.usuarios.index') }}" class="font-semibold text-primary">Usuarios</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $usuario->name }}</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-2xl flex-col gap-6">
        <x-alerta-exito />
        @error('estado')
            <p role="alert" class="rounded-lg border border-error/30 bg-error-container/50 px-4 py-3 text-sm font-semibold text-error">{{ $message }}</p>
        @enderror
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold text-primary">Editar usuario</h2>
                <p class="mt-1 text-on-surface-variant">Cuenta {{ $usuario->estado === 'activo' ? 'activa' : 'inactiva' }}. Para retirar el acceso, desactívala: las cuentas no se eliminan.</p>
            </div>
            @include('portal.usuarios.partials.estado', ['usuario' => $usuario])
        </div>
        <form method="POST" action="{{ route('portal.usuarios.update', $usuario) }}" class="flex flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
            @csrf
            @method('PUT')
            @include('portal.usuarios.partials.form')
            <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.usuarios.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <x-boton>Guardar cambios</x-boton>
            </div>
        </form>
    </section>
@endsection
