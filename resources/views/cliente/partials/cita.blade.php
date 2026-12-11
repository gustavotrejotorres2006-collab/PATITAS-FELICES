{{--
    Cita del cliente en formato de tarjeta (solo lectura).

    - `$cita` (Cita): folio, inicio, fin, estado, `etiquetaEstado()`,
      `mascota?` (nombre), `profesional?` (nombre, apellido) y `servicios`
      (nombre). Nunca muestra el motivo ni las observaciones.
    - `$mostrarAnio` (bool, opcional): incluye el año en la fecha (historial).

    La fecha se traduce con `locale('es')` en la propia instancia, porque el
    idioma de la aplicación puede no ser español.
--}}
@php
    $mostrarAnio = $mostrarAnio ?? false;
    $inicioCita = $cita->inicio?->copy()->locale('es');
    $fechaCita = $inicioCita
        ? str($inicioCita->isoFormat($mostrarAnio ? 'dddd D [de] MMMM [de] YYYY' : 'dddd D [de] MMMM'))->ucfirst()->toString()
        : 'Fecha por confirmar';
    $horarioCita = $inicioCita
        ? $inicioCita->format('H:i').($cita->fin ? ' a '.$cita->fin->format('H:i') : '').' h'
        : null;
    $clasesEstadoCita = [
        'pendiente' => 'border border-tertiary/40 bg-surface-container-high text-on-surface',
        'pendiente_pago' => 'border border-tertiary/40 bg-surface-container-high text-on-surface',
        'confirmada' => 'bg-secondary-container text-on-secondary-container',
        'completada' => 'bg-surface-container text-on-surface-variant',
        'cancelada' => 'bg-error-container text-on-error-container',
        'no_asistio' => 'bg-error-container text-on-error-container',
        'expirada' => 'bg-error-container text-on-error-container',
    ];
    $servicios = $cita->servicios->pluck('nombre')->filter()->join(', ');
    $profesional = $cita->profesional ? trim($cita->profesional->nombre.' '.$cita->profesional->apellido) : null;
@endphp
<article class="flex min-w-0 flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm sm:flex-row sm:items-start sm:gap-4">
    <div class="flex min-w-0 flex-1 items-start gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-surface-container text-primary">
            <span class="material-symbols-outlined text-xl" aria-hidden="true">event_available</span>
        </span>
        <div class="min-w-0 flex-1">
            <h3 class="break-words font-bold text-primary">
                <time datetime="{{ $cita->inicio?->toIso8601String() }}">{{ $fechaCita }}</time>
            </h3>
            @if ($horarioCita)
                <p class="mt-0.5 flex items-center gap-1 text-sm font-semibold text-on-surface">
                    <span class="material-symbols-outlined text-base text-on-surface-variant" aria-hidden="true">schedule</span>
                    {{ $horarioCita }}
                </p>
            @endif
            <dl class="mt-2 grid gap-1 text-sm text-on-surface-variant">
                <div class="flex flex-wrap gap-x-1">
                    <dt class="font-semibold">Mascota:</dt>
                    <dd class="break-words text-on-surface">{{ $cita->mascota?->nombre ?? 'Sin mascota asignada' }}</dd>
                </div>
                @if (filled($servicios))
                    <div class="flex flex-wrap gap-x-1">
                        <dt class="font-semibold">Servicios:</dt>
                        <dd class="break-words text-on-surface">{{ $servicios }}</dd>
                    </div>
                @endif
                @if (filled($profesional))
                    <div class="flex flex-wrap gap-x-1">
                        <dt class="font-semibold">Te atiende:</dt>
                        <dd class="break-words text-on-surface">{{ $profesional }}</dd>
                    </div>
                @endif
                @if (filled($cita->folio))
                    <div class="flex flex-wrap gap-x-1">
                        <dt class="font-semibold">Folio:</dt>
                        <dd class="break-all text-on-surface">{{ $cita->folio }}</dd>
                    </div>
                @endif
            </dl>
        </div>
    </div>
    <div class="flex shrink-0 flex-row items-center gap-2 sm:flex-col sm:items-end">
        <span class="self-start rounded-full px-3 py-1 text-xs font-semibold {{ $clasesEstadoCita[$cita->estado] ?? 'bg-surface-container text-on-surface-variant' }}">{{ $cita->etiquetaEstado() }}</span>
        <a href="{{ route('cliente.citas.show', $cita->id) }}" class="min-h-11 rounded-lg px-3 py-2 text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            Ver cita
        </a>
    </div>
</article>
