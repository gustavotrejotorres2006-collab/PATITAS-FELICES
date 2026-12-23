@extends('layouts.portal')

@use('App\Services\Dinero')

@section('title', 'Devolver pedido '.$pedido->folio)
@section('page-heading', 'Registrar devolución')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.pedidos.index') }}" class="font-semibold text-primary">Pedidos en línea</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.pedidos.show', $pedido) }}" class="font-semibold break-all text-primary">{{ $pedido->folio }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Devolución</span>
    </nav>
@endsection

@section('content')
    @php
        $pendientes = $lineas->filter(fn (array $linea): bool => $linea['disponible'] > 0);
    @endphp
    <section class="mx-auto flex max-w-4xl min-w-0 flex-col gap-6">
        <x-alerta-errores />

        <div class="min-w-0">
            <h2 class="text-2xl font-bold break-all text-primary">Devolver {{ $pedido->folio }}</h2>
            <p class="mt-1 text-on-surface-variant">
                Pagado en línea el {{ $venta->fecha?->format('d/m/Y H:i') }} por {{ Dinero::formatear(Dinero::aCentavos((string) $venta->total)) }}.
                El reembolso se hace por Mercado Pago; no entregues efectivo. Plazo: {{ $plazoDias }} días, hasta el {{ $fechaLimite->format('d/m/Y') }}.
            </p>
        </div>

        @if ($impedimento !== null)
            <div class="tarjeta-bento flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-on-surface-variant">{{ $impedimento }}</p>
                <a href="{{ route('portal.pedidos.show', $pedido) }}" class="inline-flex min-h-11 w-full shrink-0 items-center justify-center rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:w-auto">Volver al pedido</a>
            </div>
        @else
            <form method="POST" action="{{ route('portal.pedidos.devoluciones.store', $pedido) }}" data-confirmacion="¿Registrar la devolución y reembolsar por Mercado Pago?" class="tarjeta-bento flex min-w-0 flex-col gap-6 p-5 sm:p-7">
                @csrf
                <input type="hidden" name="clave" value="{{ $clave }}">

                @include('portal.ventas.partials.devolucion-campos')

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('portal.pedidos.show', $pedido) }}" class="inline-flex min-h-12 items-center justify-center rounded-full border border-outline-variant px-5 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                    <x-boton type="submit">Registrar devolución</x-boton>
                </div>
            </form>
        @endif
    </section>
@endsection
