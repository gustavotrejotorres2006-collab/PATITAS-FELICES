@extends('layouts.portal')

@section('title', 'Detalle de caja')
@section('portal-section', 'Caja')
@section('page-heading', 'Detalle de caja')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.cajas.index') }}" class="font-semibold text-primary">Cajas</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Caja #{{ $caja->id }}</span>
    </nav>
@endsection

@section('content')
    @php
        $abierta = $caja->estado === \App\Services\CajaService::ESTADO_ABIERTA;
    @endphp
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <x-alerta-errores />
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h2 class="text-2xl font-bold break-words text-primary">Caja #{{ $caja->id }} · {{ $caja->usuario?->name ?? 'Usuario eliminado' }}</h2>
                <p class="mt-1 text-on-surface-variant">
                    Abierta el {{ $caja->abierta_at?->format('d/m/Y H:i') }}@if (! $abierta && $caja->cerrada_at) y cerrada el {{ $caja->cerrada_at->format('d/m/Y H:i') }}@endif.
                </p>
            </div>
            <span class="w-fit rounded-full px-3 py-1 text-xs font-semibold {{ $abierta ? 'bg-secondary-container text-on-secondary-container' : 'bg-surface-container text-on-surface-variant' }}">{{ $abierta ? 'Abierta' : 'Cerrada' }}</span>
        </div>

        @if (! $abierta && filled($caja->observaciones_cierre))
            <p class="rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-4 py-3 text-sm break-words text-on-surface-variant">{{ $caja->observaciones_cierre }}</p>
        @endif

        <div class="grid min-w-0 grid-cols-1 gap-5 lg:grid-cols-2 lg:items-start">
            @include('portal.caja.partials.arqueo', ['caja' => $caja, 'arqueo' => $arqueo])
            @if ($abierta)
                <div class="flex min-w-0 flex-col gap-5">
                    @include('portal.caja.partials.movimiento-form', ['caja' => $caja, 'puedeRetirar' => $puedeRetirar])
                    <a href="{{ route('portal.caja.cierre', $caja) }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:w-auto sm:self-end">Cerrar caja</a>
                </div>
            @endif
        </div>

        @include('portal.caja.partials.movimientos', ['caja' => $caja])
    </section>
@endsection
