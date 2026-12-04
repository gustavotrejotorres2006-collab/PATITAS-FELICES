@extends('layouts.portal')

@section('title', 'Mi caja')
@section('portal-section', 'Caja')
@section('page-heading', 'Mi caja')

@section('portal-header-actions')
    <a href="{{ route('portal.cajas.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">summarize</span>
        Historial de cajas
    </a>
@endsection

@section('content')
    @php
        $claseCampo = 'min-h-12 w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    @endphp
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />

        @if ($caja === null)
            <x-alerta-errores :excepto="['monto_inicial']" />
            <div class="mx-auto flex w-full max-w-xl min-w-0 flex-col gap-5">
                <div>
                    <h2 class="text-2xl font-bold text-primary">Abrir turno</h2>
                    <p class="mt-1 text-on-surface-variant">No tienes una caja abierta. Indica el efectivo con el que inicias el turno.</p>
                </div>
                <form method="POST" action="{{ route('portal.caja.abrir') }}" class="flex min-w-0 flex-col gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
                    @csrf
                    <x-campo name="monto_inicial" label="Fondo inicial" requerido ayuda="Efectivo en la caja al iniciar el turno, con hasta dos decimales.">
                        <input id="monto_inicial" name="monto_inicial" type="number" inputmode="decimal" min="0" max="{{ \App\Services\CajaService::MONTO_MAXIMO }}" step="0.01" value="{{ old('monto_inicial') }}" required class="{{ $claseCampo }}" aria-describedby="monto_inicial-ayuda @error('monto_inicial') monto_inicial-error @enderror" @error('monto_inicial') aria-invalid="true" @enderror>
                    </x-campo>
                    <div class="flex justify-end">
                        <x-boton>Abrir caja</x-boton>
                    </div>
                </form>
            </div>
        @else
            <x-alerta-errores />
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <h2 class="text-2xl font-bold text-primary">Turno abierto</h2>
                    <p class="mt-1 text-on-surface-variant">Abierto el {{ $caja->abierta_at?->format('d/m/Y \a \l\a\s H:i') }}.</p>
                </div>
                <a href="{{ route('portal.caja.cierre', $caja) }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:w-auto">Cerrar caja</a>
            </div>
            <div class="grid min-w-0 grid-cols-1 gap-5 lg:grid-cols-2 lg:items-start">
                @include('portal.caja.partials.arqueo', ['caja' => $caja, 'arqueo' => $arqueo])
                @include('portal.caja.partials.movimiento-form', ['caja' => $caja, 'puedeRetirar' => $puedeRetirar])
            </div>
            @include('portal.caja.partials.movimientos', ['caja' => $caja])
        @endif
    </section>
@endsection
