@extends('layouts.portal')

@section('title', 'Cerrar caja')
@section('portal-section', 'Caja')
@section('page-heading', 'Cerrar caja')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.cajas.index') }}" class="font-semibold text-primary">Cajas</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Cierre de la caja #{{ $caja->id }}</span>
    </nav>
@endsection

@section('content')
    @php
        $claseCampo = 'min-h-12 w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
        $esperado = \App\Services\Dinero::formatear($arqueo['esperado_efectivo']);
    @endphp
    <section class="mx-auto flex w-full max-w-2xl min-w-0 flex-col gap-5">
        <x-alerta-errores :excepto="['monto_contado', 'observaciones']" />
        <div class="min-w-0">
            <h2 class="text-2xl font-bold break-words text-primary">Caja de {{ $caja->usuario?->name ?? 'usuario eliminado' }}</h2>
            <p class="mt-1 text-on-surface-variant">Abierta el {{ $caja->abierta_at?->format('d/m/Y \a \l\a\s H:i') }}. Cuenta el efectivo y regístralo; la diferencia se calcula contra el efectivo esperado.</p>
        </div>

        @include('portal.caja.partials.arqueo', ['caja' => $caja, 'arqueo' => $arqueo])

        <form method="POST" action="{{ route('portal.caja.cerrar', $caja) }}" data-confirmacion="¿Cerrar la caja #{{ $caja->id }}? El efectivo esperado es {{ $esperado }}. Una caja cerrada no admite más movimientos." class="flex min-w-0 flex-col gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
            @csrf
            <x-campo name="monto_contado" label="Efectivo contado" requerido ayuda="Total de efectivo físico en la caja, con hasta dos decimales.">
                <input id="monto_contado" name="monto_contado" type="number" inputmode="decimal" min="0" max="{{ \App\Services\CajaService::MONTO_MAXIMO }}" step="0.01" value="{{ old('monto_contado') }}" required class="{{ $claseCampo }}" aria-describedby="monto_contado-ayuda @error('monto_contado') monto_contado-error @enderror" @error('monto_contado') aria-invalid="true" @enderror>
            </x-campo>
            <x-campo name="observaciones" label="Observaciones">
                <textarea id="observaciones" name="observaciones" rows="3" maxlength="1000" class="w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30" @error('observaciones') aria-invalid="true" aria-describedby="observaciones-error" @enderror>{{ old('observaciones') }}</textarea>
            </x-campo>
            <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.cajas.show', $caja) }}" class="inline-flex min-h-11 items-center rounded-lg px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <x-boton>Cerrar caja</x-boton>
            </div>
        </form>
    </section>
@endsection
