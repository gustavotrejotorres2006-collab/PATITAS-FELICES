@extends('layouts.cliente')

@section('title', 'Detalle de cita')

@section('content')
    <div class="flex flex-col gap-2">
        <p class="text-sm font-bold uppercase tracking-widest text-secondary">Mi cuenta</p>
        <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Detalle de cita</h1>
        <p class="max-w-2xl leading-7 text-on-surface-variant">Consulta la información de tu cita. Para agendar, cambiar o cancelar, comunícate con la clínica.</p>
    </div>

    @include('cliente.partials.cita', ['cita' => $cita, 'mostrarAnio' => true])

    <a href="{{ route('cliente.citas.index') }}" class="inline-flex min-h-11 w-fit items-center gap-2 rounded-lg px-3 text-sm font-semibold text-primary hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Volver a mis citas
    </a>
@endsection
