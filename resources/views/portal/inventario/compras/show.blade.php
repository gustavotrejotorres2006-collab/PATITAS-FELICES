@extends('layouts.portal')

@section('title', 'Detalle de compra')
@section('portal-section', 'Administración')
@section('page-heading', 'Detalle de compra')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">Inventario</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.inventario.compras.index') }}" class="font-semibold text-primary">Compras</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page" class="break-all">{{ $compra->folio }}</span>
    </nav>
@endsection

@section('content')
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <div class="min-w-0">
            <h2 class="text-2xl font-bold break-all text-primary">{{ $compra->folio }}</h2>
            <p class="mt-1 text-on-surface-variant">Compra {{ $compra->estado }} el {{ $compra->fecha?->format('d/m/Y') }}{{ $compra->creador ? ' por '.$compra->creador->name : '' }}.</p>
        </div>

        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Proveedor</dt>
                <dd class="mt-1 font-bold break-words text-primary">{{ $compra->proveedor?->nombre ?? 'Sin proveedor' }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Folio del proveedor</dt>
                <dd class="mt-1 font-bold break-words text-primary">{{ $compra->folio_proveedor ?? '—' }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Líneas</dt>
                <dd class="mt-1 font-bold text-primary">{{ $compra->detalles->count() }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Total</dt>
                <dd class="mt-1 text-xl font-bold text-primary">${{ number_format((float) $compra->total, 2) }}</dd>
            </div>
        </dl>

        @if (filled($compra->observaciones))
            <p class="rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-4 py-3 text-sm break-words text-on-surface-variant">{{ $compra->observaciones }}</p>
        @endif

        <div class="min-w-0 overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[48rem] border-collapse text-left text-sm">
                    <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-semibold">Producto</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Cantidad</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Costo unitario</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Subtotal</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Lote</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Caducidad</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant/40">
                        @foreach ($compra->detalles as $detalle)
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-semibold break-words text-on-surface">{{ $detalle->producto?->nombre ?? 'Producto eliminado' }}</p>
                                    <p class="mt-1 text-xs text-on-surface-variant">{{ $detalle->producto?->codigo }}</p>
                                </td>
                                <td class="px-5 py-3 text-right whitespace-nowrap text-on-surface">{{ number_format((float) $detalle->cantidad, 3) }} {{ $detalle->producto?->unidad_base }}</td>
                                <td class="px-5 py-3 text-right whitespace-nowrap text-on-surface-variant">${{ number_format((float) $detalle->costo_unitario, 4) }}</td>
                                <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-on-surface">${{ number_format((float) $detalle->subtotal, 2) }}</td>
                                <td class="px-5 py-3 break-words text-on-surface-variant">{{ $detalle->lote?->numero_lote ?? '—' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap text-on-surface-variant">{{ $detalle->lote?->fecha_caducidad?->format('d/m/Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection
