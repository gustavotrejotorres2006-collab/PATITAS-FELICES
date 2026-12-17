@extends('layouts.portal')

@section('title', 'Nuevo profesional')
@section('page-heading', 'Nuevo profesional')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.profesionales.index') }}" class="font-semibold text-primary">Profesionales</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Nuevo</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-4xl flex-col gap-6">
        <div>
            <h2 class="text-2xl font-bold text-primary">Registrar profesional</h2>
            <p class="mt-1 text-on-surface-variant">Completa los datos del perfil y las especialidades.</p>
        </div>
        <form method="POST" action="{{ route('portal.profesionales.store') }}" x-data="asistentePasos" class="tarjeta-bento flex flex-col gap-6 p-5 sm:p-7">
            @csrf
            <x-barra-pasos :pasos="[['Datos', '#nombre'], ['Cuenta de acceso', '#usuario_email'], ['Especialidades', null]]" />
            @include('portal.profesionales.partials.form')
            <x-controles-pasos />
            <div data-paso="3" class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.profesionales.index') }}" class="inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <x-boton class="justify-center gap-2">Registrar profesional</x-boton>
            </div>
        </form>
    </section>
@endsection
