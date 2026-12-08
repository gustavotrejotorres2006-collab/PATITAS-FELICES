@extends('layouts.portal')

@section('title', 'Detalle de venta')
@section('portal-section', 'Ventas')
@section('page-heading', 'Detalle de venta')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.ventas.index') }}" class="font-semibold text-primary">Ventas</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page" class="break-all">{{ $venta->folio }}</span>
    </nav>
@endsection

@section('content')
    @use('App\Services\Dinero')
    @php
        $importe = fn (mixed $valor): string => Dinero::formatear(Dinero::aCentavos((string) $valor));
        $etiquetasMetodo = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia'];
    @endphp
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <div class="min-w-0">
            <h2 class="text-2xl font-bold break-all text-primary">{{ $venta->folio }}</h2>
            <p class="mt-1 text-on-surface-variant">Venta {{ $venta->estado }} el {{ $venta->fecha?->format('d/m/Y H:i') }}{{ $venta->usuario ? ' por '.$venta->usuario->name : '' }}, en la caja #{{ $venta->caja_id }}.</p>
        </div>

        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Cliente</dt>
                <dd class="mt-1 font-bold break-words text-primary">{{ $venta->propietario ? $venta->propietario->codigo.' · '.trim($venta->propietario->nombre.' '.$venta->propietario->apellido) : 'Mostrador' }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Cita</dt>
                <dd class="mt-1 font-bold break-all text-primary">{{ $venta->cita?->folio ?? '—' }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Atención</dt>
                <dd class="mt-1 font-bold break-all text-primary">{{ $venta->atencion?->folio ?? '—' }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Total</dt>
                <dd class="mt-1 text-xl font-bold text-primary">{{ $importe($venta->total) }}</dd>
            </div>
        </dl>

        @if (filled($venta->observaciones))
            <p class="rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-4 py-3 text-sm break-words text-on-surface-variant">{{ $venta->observaciones }}</p>
        @endif

        <div class="min-w-0 overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[48rem] border-collapse text-left text-sm">
                    <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-semibold">Concepto</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Cantidad</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Precio</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Importe</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Lotes consumidos</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant/40">
                        @foreach ($venta->detalles as $detalle)
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-semibold break-words text-on-surface">{{ $detalle->descripcion }}</p>
                                    <p class="mt-1 text-xs text-on-surface-variant">{{ $detalle->tipo === 'producto' ? 'Producto '.($detalle->producto?->codigo ?? '') : 'Servicio '.($detalle->servicio?->codigo ?? '') }}</p>
                                </td>
                                <td class="px-5 py-3 text-right whitespace-nowrap text-on-surface">{{ $detalle->tipo === 'producto' ? number_format((float) $detalle->cantidad, 3).' '.($detalle->producto?->unidad_base ?? '') : number_format((float) $detalle->cantidad, 0) }}</td>
                                <td class="px-5 py-3 text-right whitespace-nowrap text-on-surface-variant">{{ $importe($detalle->precio_unitario) }}</td>
                                <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-on-surface">{{ $importe($detalle->total) }}</td>
                                <td class="px-5 py-3 text-on-surface-variant">
                                    @forelse ($detalle->lotes as $consumo)
                                        <p class="break-words">{{ $consumo->lote?->numero_lote ?? 'Lote #'.$consumo->lote_id }} · {{ number_format((float) $consumo->cantidad, 3) }}{{ $consumo->lote?->fecha_caducidad ? ' · cad. '.$consumo->lote->fecha_caducidad->format('d/m/Y') : '' }}</p>
                                    @empty
                                        —
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <section aria-labelledby="pagos-titulo" class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm">
            <h3 id="pagos-titulo" class="font-bold text-primary">Pagos</h3>
            <dl class="mt-3 flex flex-col divide-y divide-outline-variant/40 text-sm">
                @foreach ($venta->pagos as $pago)
                    <div class="flex items-center justify-between gap-3 py-2">
                        <dt class="text-on-surface-variant">{{ $etiquetasMetodo[$pago->metodo] ?? $pago->metodo }}</dt>
                        <dd class="font-semibold whitespace-nowrap text-on-surface">{{ $importe($pago->monto) }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </section>
@endsection
