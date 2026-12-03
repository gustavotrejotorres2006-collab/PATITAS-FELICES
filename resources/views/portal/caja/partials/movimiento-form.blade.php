{{--
    Formulario de ingreso o retiro manual en una caja abierta (bolsa de errores
    `movimiento`).

    - `caja`: caja abierta en la que se registra el movimiento.
    - `puedeRetirar`: solo el Administrador ve la opción de retiro.
--}}
@php
    $claseCampo = 'min-h-12 w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    $erroresMovimiento = $errors->getBag('movimiento');
@endphp
<form method="POST" action="{{ route('portal.caja.movimientos.store', $caja) }}" class="flex min-w-0 flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm">
    @csrf
    <h3 class="font-bold text-primary">Registrar movimiento</h3>
    <x-alerta-errores bag="movimiento" :excepto="['tipo', 'monto', 'concepto']" />
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <x-campo name="tipo" label="Tipo" bag="movimiento" id="movimiento-tipo" requerido class="min-w-0">
            <select id="movimiento-tipo" name="tipo" required class="{{ $claseCampo }}" @if ($erroresMovimiento->has('tipo')) aria-invalid="true" aria-describedby="movimiento-tipo-error" @endif>
                <option value="ingreso" @selected(old('tipo') === 'ingreso')>Ingreso</option>
                @if ($puedeRetirar)
                    <option value="retiro" @selected(old('tipo') === 'retiro')>Retiro</option>
                @endif
            </select>
        </x-campo>
        <x-campo name="monto" label="Monto" bag="movimiento" id="movimiento-monto" requerido class="min-w-0">
            <input id="movimiento-monto" name="monto" type="number" inputmode="decimal" min="0.01" max="{{ \App\Services\CajaService::MONTO_MAXIMO }}" step="0.01" value="{{ old('monto') }}" required class="{{ $claseCampo }}" @if ($erroresMovimiento->has('monto')) aria-invalid="true" aria-describedby="movimiento-monto-error" @endif>
        </x-campo>
    </div>
    <x-campo name="concepto" label="Concepto" bag="movimiento" id="movimiento-concepto" requerido>
        <input id="movimiento-concepto" name="concepto" value="{{ old('concepto') }}" maxlength="255" required class="{{ $claseCampo }}" @if ($erroresMovimiento->has('concepto')) aria-invalid="true" aria-describedby="movimiento-concepto-error" @endif>
    </x-campo>
    <div class="flex justify-end">
        <x-boton>Registrar</x-boton>
    </div>
</form>
