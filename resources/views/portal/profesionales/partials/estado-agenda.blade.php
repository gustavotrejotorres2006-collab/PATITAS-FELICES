{{--
    Insignia del estado de agenda de un profesional.
    Recibe: $profesional (App\Models\Profesional).
    Estados: 'con_horario' (activo con horarios), 'libre' (activo sin horarios: se agenda a cualquier hora)
    e 'inactivo' (no recibe citas ni cirugías).
--}}
@php
    $estadoAgenda = $profesional->estadoAgenda();

    $claseEstadoAgenda = match ($estadoAgenda) {
        'con_horario' => 'bg-secondary-container text-on-secondary-container',
        'libre' => 'bg-surface-container text-primary',
        default => 'bg-surface-container text-on-surface-variant',
    };

    $descripcionEstadoAgenda = match ($estadoAgenda) {
        'con_horario' => 'Recibe citas en los días y horarios configurados.',
        'libre' => 'Sin horarios configurados: se puede agendar a cualquier hora.',
        default => 'No recibe citas ni cirugías mientras esté inactivo.',
    };
@endphp
<span class="{{ $claseEstadoAgenda }} w-fit rounded-full px-3 py-1 text-xs font-bold" title="{{ $descripcionEstadoAgenda }}">
    {{ $profesional->etiquetaEstadoAgenda() }}
    <span class="sr-only">. {{ $descripcionEstadoAgenda }}</span>
</span>
