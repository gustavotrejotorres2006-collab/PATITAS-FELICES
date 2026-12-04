@extends('layouts.portal')

@section('title', 'Editar categoría de servicio')
@section('portal-section', 'Catálogo')
@section('page-heading', 'Editar categoría de servicio')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.categorias-servicio.index') }}" class="font-semibold text-primary">Categorías</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $categoria->nombre }}</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-2xl flex-col gap-6">
        <div>
            <h2 class="text-2xl font-bold text-primary">Editar categoría</h2>
            <p class="mt-1 text-on-surface-variant">Desactiva la categoría para dejar de asignarla a servicios sin borrar su historial.</p>
        </div>
        <form method="POST" action="{{ route('portal.categorias-servicio.update', $categoria) }}" class="flex flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
            @csrf
            @method('PUT')
            @include('portal.categorias-servicio.partials.form')
            <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.categorias-servicio.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary">Guardar cambios</button>
            </div>
        </form>
    </section>
@endsection
