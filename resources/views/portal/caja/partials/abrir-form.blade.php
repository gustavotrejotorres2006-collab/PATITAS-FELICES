{{--
    Formulario para abrir el turno de caja.

    `$destino` (opcional): `venta` vuelve a «Cobrar una venta» al abrir; si no,
    se muestra «Mi caja».
--}}
<form method="POST" action="{{ route('portal.caja.abrir') }}" class="tarjeta-bento flex min-w-0 flex-col gap-5 p-5 sm:p-7">
    @csrf
    @if (($destino ?? null) !== null)
        <input type="hidden" name="destino" value="{{ $destino }}">
    @endif
    <x-campo name="monto_inicial" label="Fondo inicial" requerido ayuda="Efectivo en la caja al iniciar el turno, con hasta dos decimales.">
        <input id="monto_inicial" name="monto_inicial" type="number" inputmode="decimal" min="0" max="{{ \App\Services\CajaService::MONTO_MAXIMO }}" step="0.01" value="{{ old('monto_inicial') }}" required class="campo min-h-12 w-full min-w-0 px-4 py-3" aria-describedby="monto_inicial-ayuda @error('monto_inicial') monto_inicial-error @enderror" @error('monto_inicial') aria-invalid="true" @enderror>
    </x-campo>
    <div class="flex justify-end">
        <x-boton>Abrir caja</x-boton>
    </div>
</form>
