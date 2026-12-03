{{--
    Cartilla de la mascota: alergias activas, próximas dosis y historial de vacunas.

    - `$mascota`: con `vacunaciones.vacuna` y `alergiasActivas` cargadas por
      `Mascota::cargarCartilla()` (las vacunaciones llegan ordenadas de la más
      reciente a la más antigua, con una adicional que solo indica que hay más).
    - `$atencionEditable` (opcional): atención abierta desde la que se pueden
      desactivar las alergias; sin ella la cartilla es de solo lectura.
    - `$verDetalleClinico` (opcional, `false` por omisión): muestra la reacción
      y las observaciones de las alergias y el lote de cada vacunación. Sin él
      (Recepcionista) solo se ven la sustancia y la severidad de las alergias,
      las próximas dosis con su estado y el historial de vacunas sin lote
      (nombre y fechas, útiles para informar al cliente).
    Todo el texto se escapa con `{{ }}`.
--}}
@php
    $atencionEditable = $atencionEditable ?? null;
    $verDetalleClinico = (bool) ($verDetalleClinico ?? false);
    $hayMasVacunas = $mascota->vacunaciones->count() > \App\Models\Mascota::LIMITE_CARTILLA;
    $vacunaciones = $mascota->vacunaciones->take(\App\Models\Mascota::LIMITE_CARTILLA);
    $proximasDosis = $vacunaciones
        ->unique('vacuna_id')
        ->filter(fn ($vacunacion) => $vacunacion->proxima_fecha !== null)
        ->sortBy(fn ($vacunacion) => $vacunacion->proxima_fecha->getTimestamp())
        ->values();
    $estilosRefuerzo = [
        'vencido' => ['Vencida', 'bg-error-container text-on-error-container'],
        'proximo' => ['Próxima', 'border border-tertiary bg-surface-container-high text-on-surface'],
        'vigente' => ['Al día', 'bg-secondary-container text-on-secondary-container'],
    ];
@endphp
<section id="cartilla" aria-labelledby="cartilla-titulo" class="flex min-w-0 flex-col gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
    <div>
        <h2 id="cartilla-titulo" class="text-lg font-bold text-primary">Cartilla de {{ $mascota->nombre }}</h2>
        <p class="mt-1 text-sm text-on-surface-variant">Alergias vigentes, refuerzos pendientes e historial de vacunación.</p>
    </div>

    <div class="min-w-0">
        <h3 class="text-sm font-bold text-primary">Alergias activas</h3>
        @forelse ($mascota->alergiasActivas as $alergia)
            <article class="mt-3 flex min-w-0 flex-wrap items-start justify-between gap-3 rounded-xl border border-error/30 bg-error-container/40 p-3">
                <div class="min-w-0 flex-1">
                    <p class="break-words font-semibold text-on-surface">
                        {{ $alergia->sustancia }}
                        @if ($alergia->severidad)
                            <span class="ml-1 rounded-full bg-error-container px-2 py-0.5 text-xs font-semibold text-on-error-container">{{ ucfirst($alergia->severidad) }}</span>
                        @endif
                    </p>
                    @if ($verDetalleClinico && $alergia->reaccion)
                        <p class="mt-1 whitespace-pre-line break-words text-sm text-on-surface-variant">Reacción: {{ $alergia->reaccion }}</p>
                    @endif
                    @if ($verDetalleClinico && $alergia->observaciones)
                        <p class="mt-1 whitespace-pre-line break-words text-sm text-on-surface-variant">{{ $alergia->observaciones }}</p>
                    @endif
                    <p class="mt-1 text-xs text-on-surface-variant">Registrada el {{ $alergia->created_at?->format('d/m/Y') }}</p>
                </div>
                @if ($atencionEditable)
                    <form method="POST" action="{{ route('portal.atenciones.alergias.desactivar', [$atencionEditable, $alergia]) }}" data-confirmacion="¿Desactivar la alergia a {{ $alergia->sustancia }}? Se conservará en el historial.">
                        @csrf
                        <x-boton variante="peligro" class="text-sm">Desactivar</x-boton>
                    </form>
                @endif
            </article>
        @empty
            <p class="mt-2 text-sm text-on-surface-variant">Sin alergias activas registradas.</p>
        @endforelse
    </div>

    <div class="min-w-0 border-t border-outline-variant/40 pt-5">
        <h3 class="text-sm font-bold text-primary">Próximas dosis</h3>
        @forelse ($proximasDosis as $vacunacion)
            @php [$etiquetaRefuerzo, $clasesRefuerzo] = $estilosRefuerzo[$vacunacion->estadoRefuerzo()]; @endphp
            <div class="mt-3 flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-xl bg-surface-container-low p-3">
                <div class="min-w-0">
                    <p class="break-words font-semibold text-on-surface">{{ $vacunacion->vacuna?->nombre ?? 'Vacuna sin catálogo' }}</p>
                    <p class="mt-1 text-xs text-on-surface-variant">Refuerzo el {{ $vacunacion->proxima_fecha->format('d/m/Y') }}</p>
                </div>
                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $clasesRefuerzo }}">{{ $etiquetaRefuerzo }}</span>
            </div>
        @empty
            <p class="mt-2 text-sm text-on-surface-variant">No hay refuerzos programados.</p>
        @endforelse
    </div>

    <div class="min-w-0 border-t border-outline-variant/40 pt-5">
        <h3 class="text-sm font-bold text-primary">Historial de vacunación</h3>
        @if ($hayMasVacunas)
            <p class="mt-1 text-sm text-on-surface-variant">Se muestran las {{ $vacunaciones->count() }} vacunaciones más recientes.</p>
        @endif
        <ul class="mt-3 flex flex-col gap-2">
            @forelse ($vacunaciones as $vacunacion)
                <li class="flex min-w-0 flex-wrap items-start justify-between gap-2 rounded-xl border border-outline-variant/40 p-3 text-sm">
                    <div class="min-w-0">
                        <p class="break-words font-semibold text-on-surface">{{ $vacunacion->vacuna?->nombre ?? 'Vacuna sin catálogo' }}</p>
                        <p class="mt-1 text-xs text-on-surface-variant">
                            Aplicada el {{ $vacunacion->fecha_aplicacion->format('d/m/Y') }}
                            @if ($verDetalleClinico && $vacunacion->lote)
                                · Lote <span class="break-all">{{ $vacunacion->lote }}</span>
                            @endif
                        </p>
                    </div>
                    <p class="text-xs text-on-surface-variant">{{ $vacunacion->proxima_fecha ? 'Refuerzo: '.$vacunacion->proxima_fecha->format('d/m/Y') : 'Sin refuerzo definido' }}</p>
                </li>
            @empty
                <li class="text-sm text-on-surface-variant">No hay vacunas registradas.</li>
            @endforelse
        </ul>
    </div>
</section>
