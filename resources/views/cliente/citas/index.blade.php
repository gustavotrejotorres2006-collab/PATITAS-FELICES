{{--
    Citas del cliente (solo lectura).

    Variables (CitaController@index):
    - $proximasCitas (Collection<Cita>, máx. 50): pendientes, pendientes de pago o confirmadas desde hoy.
    - $historial (LengthAwarePaginator<Cita>): citas pasadas o cerradas, paginadas.
--}}
@extends('layouts.cliente')

@section('title', 'Mis citas')
@section('page-heading', 'Mis citas')

@section('content')
    <div class="flex flex-col gap-2">
        <p class="max-w-2xl leading-7 text-on-surface-variant">Consulta tus próximas citas o agenda un nuevo horario para tu mascota.</p>
        <a href="{{ route('cliente.citas.create') }}" class="inline-flex min-h-12 w-fit items-center gap-2 rounded-full bg-primary px-5 py-3 text-sm font-bold text-on-primary transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span class="material-symbols-outlined text-xl" aria-hidden="true">add</span>
            Agendar cita
        </a>
    </div>

    <section aria-labelledby="proximas-titulo" class="flex flex-col gap-4">
        <h2 id="proximas-titulo" class="text-xl font-bold text-primary">Próximas citas</h2>
        @forelse ($proximasCitas as $cita)
            @include('cliente.partials.cita', ['cita' => $cita])
        @empty
            <div class="tarjeta-bento flex items-start gap-3 border-dashed px-4 py-5">
                <span class="material-symbols-outlined shrink-0 text-xl text-on-surface-variant" aria-hidden="true">event_busy</span>
                <p class="text-sm leading-6 text-on-surface-variant">No tienes citas programadas.</p>
            </div>
        @endforelse
    </section>

    <section aria-labelledby="historial-titulo" class="flex flex-col gap-4">
        <h2 id="historial-titulo" class="text-xl font-bold text-primary">Historial</h2>
        @if (count($conteoEstados) > 1)
            <x-pildoras-filtro campo="estado" etiqueta="Estado de la cita" todas="Todas" :conteos="$conteoEstados" :opciones="[
                'completada' => 'Completada',
                'confirmada' => 'Confirmada',
                'pendiente' => 'Pendiente',
                'pendiente_pago' => 'Pendiente de pago',
                'cancelada' => 'Cancelada',
                'no_asistio' => 'No asistió',
                'expirada' => 'Expirada',
            ]" />
        @endif
        @forelse ($historial as $cita)
            @include('cliente.partials.cita', ['cita' => $cita, 'mostrarAnio' => true])
        @empty
            <p class="rounded-2xl border border-dashed border-outline-variant px-4 py-5 text-sm text-on-surface-variant">Aquí aparecerán tus citas anteriores.</p>
        @endforelse

        @if ($historial->hasPages())
            <div class="min-w-0">
                {{ $historial->links() }}
            </div>
        @endif
    </section>
@endsection
