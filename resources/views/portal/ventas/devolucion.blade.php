@extends('layouts.portal')

@section('title', 'Registrar devolución')
@section('page-heading', 'Registrar devolución')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.ventas.index') }}" class="font-semibold text-primary">Ventas</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.ventas.show', $venta) }}" class="font-semibold break-all text-primary">{{ $venta->folio }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Devolución</span>
    </nav>
@endsection

@section('content')
    @use('App\Services\Dinero')
    @php
        $etiquetasMetodo = ['efectivo' => 'efectivo', 'tarjeta' => 'tarjeta', 'transferencia' => 'transferencia'];
        $metodos = $venta->pagos->pluck('metodo')->unique()->map(fn (string $metodo): string => $etiquetasMetodo[$metodo] ?? $metodo)->join(', ', ' y ');
        $pendientes = $lineas->filter(fn (array $linea): bool => $linea['disponible'] > 0);
    @endphp
    <section class="mx-auto flex max-w-4xl min-w-0 flex-col gap-6">
        <x-alerta-errores />

        <div class="min-w-0">
            <h2 class="text-2xl font-bold break-all text-primary">Devolver {{ $venta->folio }}</h2>
            <p class="mt-1 text-on-surface-variant">
                Venta del {{ $venta->fecha?->format('d/m/Y H:i') }} por {{ Dinero::formatear(Dinero::aCentavos((string) $venta->total)) }}, pagada con {{ $metodos }}.
                El reembolso se entrega con el mismo método. Plazo: {{ $plazoDias }} días, hasta el {{ $fechaLimite->format('d/m/Y') }}.
            </p>
        </div>

        @if (! $admite || $pendientes->isEmpty())
            <div class="tarjeta-bento flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-on-surface-variant">
                    {{ $pendientes->isEmpty() || $venta->estado === 'devuelta' ? 'Esta venta ya se devolvió por completo.' : 'El plazo para devolver esta venta ya venció.' }}
                </p>
                <a href="{{ route('portal.ventas.show', $venta) }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:w-auto">Volver a la venta</a>
            </div>
        @elseif ($caja === null)
            <div class="tarjeta-bento flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-on-surface-variant">Abre tu caja antes de registrar una devolución: el reembolso sale de tu turno.</p>
                <a href="{{ route('portal.caja.index') }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:w-auto">Ir a mi caja</a>
            </div>
        @else
            <form method="POST" action="{{ route('portal.ventas.devoluciones.store', $venta) }}" data-confirmacion="¿Registrar la devolución y entregar el reembolso?" class="tarjeta-bento flex min-w-0 flex-col gap-6 p-5 sm:p-7">
                @csrf

                @include('portal.ventas.partials.devolucion-campos')

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('portal.ventas.show', $venta) }}" class="inline-flex min-h-12 items-center justify-center rounded-full border border-outline-variant px-5 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                    <x-boton type="submit">Registrar devolución</x-boton>
                </div>
            </form>
        @endif
    </section>
@endsection
