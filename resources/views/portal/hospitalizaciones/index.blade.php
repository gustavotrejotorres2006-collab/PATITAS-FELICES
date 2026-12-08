@extends('layouts.portal')

@section('title', 'Quirófano y hospitalización')
@section('portal-section', 'Atención clínica')
@section('page-heading', 'Quirófano y hospitalización')
@section('meta-description', 'Programa cirugías, administra hospitalizaciones y controla monitoreos clínicos.')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <span aria-current="page" class="font-semibold text-primary">Quirófano y hospitalización</span>
    </nav>
@endsection

{{--
    Tablero hospitalario organizado en pestañas (enlaces GET `?pestana=`).
    El controlador entrega `$pestana` ∈ {cirugias, hospitalizacion, espacios};
    si falta o no es válida se usa `hospitalizacion`. Solo se renderiza el
    parcial de la pestaña activa. Cada formulario muestra los errores de su
    propia bolsa; los de la bolsa `default` se muestran arriba como alerta general.
--}}
@php
    /* Clave => [etiqueta completa, etiqueta corta para móvil]. */
    $pestanasDelTablero = [
        'cirugias' => ['Cirugías', 'Cirugías'],
        'hospitalizacion' => ['Hospitalización', 'Internados'],
        'espacios' => ['Espacios clínicos', 'Espacios'],
    ];
    $pestanaActiva = array_key_exists($pestana ?? '', $pestanasDelTablero) ? $pestana : 'hospitalizacion';
@endphp

@section('content')
    <x-alerta-exito variante="destacada" class="mb-5" />

    {{-- La alerta de monitoreo se muestra en todas las pestañas: es un aviso de seguridad del paciente. --}}
    @if ($hospitalizaciones->isNotEmpty())
        <section
            id="monitoring-alert"
            role="alert"
            aria-live="assertive"
            data-monitoring-alert
            data-monitoring-schedule="{{ $hospitalizaciones->map(fn ($hospitalization): string => $hospitalization->proximoMonitoreoAt()->toIso8601String())->values()->toJson() }}"
            @if ($hospitalizacionesVencidas->isEmpty()) style="display: none;" @endif
            class="mb-6 flex flex-col gap-4 rounded-2xl border border-error/40 bg-error-container p-5 text-on-error-container sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h2 class="font-bold">Monitoreo hospitalario vencido</h2>
                <p class="mt-1 text-sm leading-6">
                    Hay <span id="monitoring-alert-count">{{ $hospitalizacionesVencidas->count() }}</span> paciente(s) que requieren monitoreo.
                    @if ($esAdministrador)
                        Debe registrarlo el veterinario responsable de cada paciente.
                    @else
                        Regístralo cuanto antes.
                    @endif
                </p>
            </div>
            <div class="flex shrink-0 flex-wrap gap-3">
                @if ($pestanaActiva !== 'hospitalizacion')
                    <a href="{{ route('portal.hospitalizaciones.index', ['pestana' => 'hospitalizacion']) }}" class="inline-flex min-h-11 items-center rounded-lg border border-error/40 px-4 py-2 text-sm font-bold text-on-error-container hover:bg-error/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                        Ver pacientes hospitalizados
                    </a>
                @endif
                <button id="monitoring-alarm" type="button" class="min-h-11 shrink-0 rounded-lg bg-error px-4 py-2 text-sm font-bold text-on-error focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                    Activar alarma sonora
                </button>
            </div>
        </section>
    @endif

    @include('portal.hospitalizaciones.partials.pestanas', [
        'pestanas' => $pestanasDelTablero,
        'pestanaActiva' => $pestanaActiva,
    ])

    <x-alerta-errores class="mb-5" />

    <div id="panel-hospitalario">
        @include('portal.hospitalizaciones.partials.'.$pestanaActiva)
    </div>

    @if ($hospitalizaciones->isNotEmpty())
        <script nonce="{{ Vite::cspNonce() }}">
            (() => {
                const alarmButton = document.getElementById('monitoring-alarm');
                const monitoringAlert = document.getElementById('monitoring-alert');
                const monitoringAlertCount = document.getElementById('monitoring-alert-count');
                const monitoringCards = Array.from(document.querySelectorAll('[data-monitoring-card]'));
                let monitoringSchedule = [];
                let alarmTimer = null;
                let audioContext = null;

                try {
                    monitoringSchedule = JSON.parse(monitoringAlert.dataset.monitoringSchedule || '[]');
                } catch (error) {
                    monitoringSchedule = [];
                }

                /*
                 * El conteo se calcula con el calendario de todos los pacientes internados
                 * (presente en cualquier pestaña); las insignias solo existen en la pestaña
                 * de hospitalización.
                 */
                const updateMonitoringAlerts = () => {
                    const now = Date.now();
                    const dueCount = monitoringSchedule.filter((nextAt) => Date.parse(nextAt) <= now).length;

                    monitoringCards.forEach((card) => {
                        const badge = card.querySelector('[data-monitoring-due-badge]');
                        badge.hidden = Date.parse(card.dataset.monitoringNextAt) > now;
                    });

                    monitoringAlert.style.display = dueCount === 0 ? 'none' : '';
                    monitoringAlertCount.textContent = String(dueCount);
                };

                alarmButton.addEventListener('click', async () => {
                    if (alarmTimer) {
                        window.clearInterval(alarmTimer);
                        alarmTimer = null;
                        alarmButton.textContent = 'Activar alarma sonora';
                        return;
                    }

                    audioContext ??= new AudioContext();
                    await audioContext.resume();

                    const playTone = () => {
                        const oscillator = audioContext.createOscillator();
                        const volume = audioContext.createGain();
                        oscillator.frequency.value = 880;
                        volume.gain.value = 0.12;
                        oscillator.connect(volume);
                        volume.connect(audioContext.destination);
                        oscillator.start();
                        oscillator.stop(audioContext.currentTime + 0.35);
                    };

                    playTone();
                    alarmTimer = window.setInterval(playTone, 15000);
                    alarmButton.textContent = 'Desactivar alarma sonora';
                });

                updateMonitoringAlerts();
                window.setInterval(updateMonitoringAlerts, 15000);
            })();
        </script>
    @endif
@endsection
