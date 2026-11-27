@extends('layouts.portal')

@section('title', 'Nuevo bloqueo')
@section('portal-section', 'Equipo')
@section('page-heading', 'Nuevo bloqueo de agenda')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.bloqueos-agenda.index') }}" class="font-semibold text-primary">Bloqueos de agenda</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Nuevo</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-2xl flex-col gap-6">
        <div>
            <h2 class="text-2xl font-bold text-primary">Registrar bloqueo</h2>
            <p class="mt-1 text-on-surface-variant">Reserva un intervalo en el que no se podrán agendar citas ni cirugías. Después de registrarlo verás las que ya estaban agendadas en ese horario.</p>
        </div>
        <form method="POST" action="{{ route('portal.bloqueos-agenda.store') }}" class="flex flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
            @csrf
            @include('portal.bloqueos-agenda.partials.form')
            <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.bloqueos-agenda.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary">Registrar bloqueo</button>
            </div>
        </form>
    </section>
@endsection
