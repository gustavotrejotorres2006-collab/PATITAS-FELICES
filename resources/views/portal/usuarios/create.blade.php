@extends('layouts.portal')

@section('title', 'Nuevo usuario')
@section('portal-section', 'Administración')
@section('page-heading', 'Nuevo usuario')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.usuarios.index') }}" class="font-semibold text-primary">Usuarios</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Nuevo</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-2xl flex-col gap-6">
        <div>
            <h2 class="text-2xl font-bold text-primary">Registrar usuario</h2>
            <p class="mt-1 text-on-surface-variant">Crea la cuenta de un Administrador o de una Recepcionista. La cuenta queda activa y puede iniciar sesión de inmediato.</p>
        </div>
        <form method="POST" action="{{ route('portal.usuarios.store') }}" class="flex flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
            @csrf
            @include('portal.usuarios.partials.form')
            <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.usuarios.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <x-boton>Registrar usuario</x-boton>
            </div>
        </form>
    </section>
@endsection
