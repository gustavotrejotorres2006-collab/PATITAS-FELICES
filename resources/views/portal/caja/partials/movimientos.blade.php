{{--
    Movimientos manuales de la caja (ya cargados con `CajaService::detalle()`).
--}}
<section aria-labelledby="movimientos-titulo-{{ $caja->id }}" class="min-w-0 overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
    <h3 id="movimientos-titulo-{{ $caja->id }}" class="border-b border-outline-variant/40 px-5 py-4 font-bold text-primary">Movimientos manuales</h3>
    @if ($caja->movimientos->isEmpty())
        <p class="px-5 py-8 text-center text-sm text-on-surface-variant">Sin ingresos ni retiros registrados.</p>
    @else
        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[36rem] border-collapse text-left text-sm">
                <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-semibold">Hora</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Tipo</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Concepto</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Registró</th>
                        <th scope="col" class="px-5 py-3 text-right font-semibold">Monto</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/40">
                    @foreach ($caja->movimientos as $movimiento)
                        @php($esRetiro = $movimiento->tipo === \App\Services\CajaService::MOVIMIENTO_RETIRO)
                        <tr>
                            <td class="px-5 py-3 whitespace-nowrap text-on-surface-variant">{{ $movimiento->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="px-5 py-3">
                                <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $esRetiro ? 'bg-error-container text-on-error-container' : 'bg-secondary-container text-on-secondary-container' }}">{{ $esRetiro ? 'Retiro' : 'Ingreso' }}</span>
                            </td>
                            <td class="px-5 py-3 break-words text-on-surface">{{ $movimiento->concepto }}</td>
                            <td class="px-5 py-3 break-words text-on-surface-variant">{{ $movimiento->usuario?->name ?? '—' }}</td>
                            <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-on-surface">{{ $esRetiro ? '−' : '+' }} {{ \App\Services\Dinero::formatear(\App\Services\Dinero::aCentavos((string) $movimiento->monto)) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
