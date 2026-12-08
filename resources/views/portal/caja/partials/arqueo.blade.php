{{--
    Arqueo de una caja (importes en centavos de `CajaService::calcularArqueo()`).

    - `caja`: la caja; si está cerrada se muestran además el esperado guardado
      al cierre, el efectivo contado y la diferencia.
    - `arqueo`: desglose del efectivo y totales informativos por método.
--}}
@use('App\Services\Dinero')
@php
    $cerrada = $caja->estado !== \App\Services\CajaService::ESTADO_ABIERTA;
    $desglose = [
        ['Fondo inicial', $arqueo['monto_inicial'], ''],
        ['Ventas en efectivo', $arqueo['ventas_efectivo'], '+'],
        ['Ingresos manuales', $arqueo['ingresos'], '+'],
        ['Retiros', $arqueo['retiros'], '−'],
        ['Reembolsos en efectivo', $arqueo['reembolsos_efectivo'], '−'],
    ];
    $informativos = array_filter([
        'Ventas con tarjeta' => $arqueo['ventas_tarjeta'],
        'Ventas por transferencia' => $arqueo['ventas_transferencia'],
        'Otros métodos' => $arqueo['ventas_otros'] ?: null,
    ], fn (?int $valor): bool => $valor !== null);
@endphp
<section aria-labelledby="arqueo-titulo-{{ $caja->id }}" class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm">
    <h3 id="arqueo-titulo-{{ $caja->id }}" class="font-bold text-primary">{{ $cerrada ? 'Arqueo del turno' : 'Arqueo en curso' }}</h3>
    <dl class="mt-4 flex flex-col divide-y divide-outline-variant/40 text-sm">
        @foreach ($desglose as [$concepto, $centavos, $signo])
            <div class="flex items-center justify-between gap-3 py-2">
                <dt class="min-w-0 text-on-surface-variant">{{ $concepto }}</dt>
                <dd class="whitespace-nowrap text-on-surface">{{ $signo }} {{ Dinero::formatear($centavos) }}</dd>
            </div>
        @endforeach
        <div class="flex items-center justify-between gap-3 py-2">
            <dt class="min-w-0 font-semibold text-primary">Efectivo esperado</dt>
            <dd class="text-lg font-bold whitespace-nowrap text-primary" data-esperado>{{ Dinero::formatear($arqueo['esperado_efectivo']) }}</dd>
        </div>
    </dl>
    @if ($cerrada && $caja->monto_contado !== null)
        @php
            $diferencia = Dinero::aCentavos((string) $caja->diferencia);
        @endphp
        <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="min-w-0 rounded-xl bg-surface-container-low p-3">
                <dt class="text-xs text-on-surface-variant">Esperado al cierre</dt>
                <dd class="mt-1 font-bold text-primary">{{ Dinero::formatear(Dinero::aCentavos((string) $caja->monto_esperado)) }}</dd>
            </div>
            <div class="min-w-0 rounded-xl bg-surface-container-low p-3">
                <dt class="text-xs text-on-surface-variant">Efectivo contado</dt>
                <dd class="mt-1 font-bold text-primary">{{ Dinero::formatear(Dinero::aCentavos((string) $caja->monto_contado)) }}</dd>
            </div>
            <div class="min-w-0 rounded-xl {{ $diferencia === 0 ? 'bg-secondary-container/40' : 'bg-error-container' }} p-3">
                <dt class="text-xs {{ $diferencia === 0 ? 'text-on-secondary-container' : 'text-on-error-container' }}">Diferencia</dt>
                <dd class="mt-1 font-bold {{ $diferencia === 0 ? 'text-on-secondary-container' : 'text-on-error-container' }}">{{ $diferencia > 0 ? '+' : '' }}{{ Dinero::formatear($diferencia) }}{{ $diferencia > 0 ? ' (sobrante)' : ($diferencia < 0 ? ' (faltante)' : '') }}</dd>
            </div>
        </dl>
    @endif
    <h4 class="mt-5 text-sm font-semibold text-primary">Cobros que no son efectivo</h4>
    <dl class="mt-2 flex flex-col divide-y divide-outline-variant/40 text-sm">
        @foreach ($informativos as $concepto => $centavos)
            <div class="flex items-center justify-between gap-3 py-2">
                <dt class="min-w-0 text-on-surface-variant">{{ $concepto }}</dt>
                <dd class="whitespace-nowrap text-on-surface">{{ Dinero::formatear($centavos) }}</dd>
            </div>
        @endforeach
    </dl>
</section>
