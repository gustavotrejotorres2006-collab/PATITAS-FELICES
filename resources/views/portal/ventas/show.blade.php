@extends('layouts.portal')

@use('App\Services\FormatoNumero')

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
        $etiquetasMetodo = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'anticipo' => 'Anticipo de cita', 'mercado_pago' => 'Mercado Pago'];
        $etiquetasEstado = ['pagada' => 'pagada', 'devuelta_parcial' => 'con devolución parcial', 'devuelta' => 'devuelta'];
    @endphp
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <div class="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h2 class="text-2xl font-bold break-all text-primary">{{ $venta->folio }}</h2>
                <p class="mt-1 text-on-surface-variant">Venta {{ $etiquetasEstado[$venta->estado] ?? $venta->estado }} el {{ $venta->fecha?->format('d/m/Y H:i') }}{{ $venta->canal === 'en_linea' ? ' en tienda en línea' : ($venta->usuario ? ' por '.$venta->usuario->name : '') }}{{ $venta->caja_id !== null ? ', en la caja #'.$venta->caja_id : '' }}.</p>
            </div>
            @if ($admiteDevolucion)
                <a href="{{ route('portal.ventas.devoluciones.create', $venta) }}" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-full border border-outline-variant px-4 font-semibold text-primary hover:bg-surface-container-low">
                    Registrar devolución
                </a>
            @endif
        </div>

        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="tarjeta-bento min-w-0 p-4">
                <dt class="text-sm text-on-surface-variant">Cliente</dt>
                <dd class="mt-1 flex min-w-0 flex-col gap-1 font-bold break-words text-primary">
                    @if ($venta->propietario)
                        <span>{{ trim($venta->propietario->nombre.' '.$venta->propietario->apellido) }}</span>
                        <x-codigo :valor="$venta->propietario->codigo" class="text-xs font-semibold text-on-surface-variant" />
                    @else
                        Mostrador
                    @endif
                </dd>
            </div>
            <div class="tarjeta-bento min-w-0 p-4">
                <dt class="text-sm text-on-surface-variant">Cita</dt>
                <dd class="mt-1 min-w-0 font-bold text-primary">@if ($venta->cita)<x-codigo :valor="$venta->cita->folio" />@else — @endif</dd>
            </div>
            <div class="tarjeta-bento min-w-0 p-4">
                <dt class="text-sm text-on-surface-variant">Atención</dt>
                <dd class="mt-1 min-w-0 font-bold text-primary">@if ($venta->atencion)<x-codigo :valor="$venta->atencion->folio" />@else — @endif</dd>
            </div>
            <div class="tarjeta-bento min-w-0 p-4">
                <dt class="text-sm text-on-surface-variant">Total</dt>
                <dd class="mt-1 text-xl font-bold text-primary">{{ $importe($venta->total) }}</dd>
            </div>
        </dl>

        @if (filled($venta->observaciones))
            <p class="rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-4 py-3 text-sm break-words text-on-surface-variant">{{ $venta->observaciones }}</p>
        @endif

        <div class="tarjeta-bento min-w-0 overflow-hidden">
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
                                    <p class="mt-1 text-xs text-on-surface-variant">{{ match ($detalle->tipo) {
                                        'producto' => 'Producto '.($detalle->producto?->codigo ?? ''),
                                        'servicio' => 'Servicio '.($detalle->servicio?->codigo ?? ''),
                                        'cargo' => 'Cargo',
                                        default => $detalle->tipo,
                                    } }}</p>
                                </td>
                                <td class="px-5 py-3 text-right whitespace-nowrap text-on-surface">{{ $detalle->tipo === 'producto' ? FormatoNumero::cantidad((float) $detalle->cantidad).' '.($detalle->producto?->unidad_base ?? '') : FormatoNumero::cantidad($detalle->cantidad) }}</td>
                                <td class="px-5 py-3 text-right whitespace-nowrap text-on-surface-variant">{{ $importe($detalle->precio_unitario) }}</td>
                                <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-on-surface">{{ $importe($detalle->total) }}</td>
                                <td class="px-5 py-3 text-on-surface-variant">
                                    @forelse ($detalle->lotes as $consumo)
                                        <p class="break-words">{{ $consumo->lote?->numero_lote ?? 'Lote #'.$consumo->lote_id }} · {{ FormatoNumero::cantidad((float) $consumo->cantidad) }}{{ $consumo->lote?->fecha_caducidad ? ' · cad. '.$consumo->lote->fecha_caducidad->format('d/m/Y') : '' }}</p>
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

        <section aria-labelledby="pagos-titulo" class="tarjeta-bento min-w-0 p-5">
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

        @if ($venta->devoluciones->isNotEmpty())
            <section aria-labelledby="devoluciones-titulo" class="tarjeta-bento min-w-0 p-5">
                <h3 id="devoluciones-titulo" class="font-bold text-primary">Devoluciones</h3>
                <ul class="mt-3 flex flex-col divide-y divide-outline-variant/40">
                    @php
                        $lineasVenta = $venta->detalles->keyBy('id');
                    @endphp
                    @foreach ($venta->devoluciones as $devolucion)
                        <li class="flex min-w-0 flex-col gap-2 py-3 text-sm">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <p class="font-semibold text-on-surface"><x-codigo :valor="$devolucion->folio" /></p>
                                <p class="font-semibold whitespace-nowrap text-error">−{{ $importe($devolucion->total) }}</p>
                            </div>
                            <p class="text-on-surface-variant">
                                {{ $devolucion->fecha?->format('d/m/Y H:i') }}{{ $devolucion->usuario ? ' · registró '.$devolucion->usuario->name : '' }}{{ $devolucion->autorizador && $devolucion->autorizado_por !== $devolucion->usuario_id ? ' · autorizó '.$devolucion->autorizador->name : '' }}
                            </p>
                            <p class="break-words text-on-surface-variant">Motivo: {{ $devolucion->motivo }}</p>
                            <ul class="flex flex-col gap-1 text-on-surface-variant">
                                @foreach ($devolucion->detalles as $linea)
                                    @php
                                        $lineaVenta = $lineasVenta->get($linea->venta_detalle_id);
                                        $esProducto = $lineaVenta?->tipo === 'producto';
                                    @endphp
                                    <li class="break-words">
                                        {{ $lineaVenta?->descripcion ?? 'Línea #'.$linea->venta_detalle_id }} ·
                                        {{ $esProducto ? FormatoNumero::cantidad((float) $linea->cantidad) : FormatoNumero::cantidad($linea->cantidad) }} ·
                                        {{ $importe($linea->monto) }}
                                        @if ($esProducto)
                                            · {{ $linea->reingresa_inventario ? 'reingresado al inventario' : 'merma' }}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            <p class="text-on-surface-variant">
                                Reembolso:
                                {{ $devolucion->reembolsos->map(fn ($reembolso) => ($etiquetasMetodo[$reembolso->metodo] ?? $reembolso->metodo).' '.$importe($reembolso->monto))->join(', ') }}
                            </p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </section>
@endsection
