@props(['pago', 'concepto' => 'Pago en línea'])

@php
    $recibo = $pago->datosRecibo();
@endphp

{{-- Se muestra solo con el pago aprobado en el servidor; la animación corre una vez tras volver de Mercado Pago. --}}
<div
    x-data="reciboPago"
    x-cloak
    x-show="abierto"
    x-on:keydown.escape.window="cerrar"
    class="recibo-pago-fondo"
    role="dialog"
    aria-modal="true"
    aria-labelledby="recibo-pago-titulo"
>
    <div class="recibo-pago" x-bind:data-estado="estado">
        <div class="recibo-pago__capa recibo-pago__capa--entrada" aria-hidden="true">
            <p class="text-xs font-semibold uppercase tracking-widest text-white/50">Resumen</p>
            <p class="mt-1 text-lg font-bold text-white">{{ $concepto }}</p>
            <div class="mt-4 flex items-center justify-between border-t border-dashed border-white/15 pt-4 text-sm text-white/70">
                <span>Total</span>
                <span class="text-xl font-bold text-white">{{ $recibo['monto'] }}</span>
            </div>
        </div>

        <div class="recibo-pago__capa recibo-pago__capa--circulo" aria-hidden="true">
            <span class="recibo-pago__onda"></span>
            <span class="recibo-pago__onda recibo-pago__onda--tardia"></span>
            <svg viewBox="0 0 52 52" class="size-12" fill="none" stroke="#22c55e" stroke-width="4" stroke-linecap="round" stroke-linejoin="round">
                <path class="recibo-pago__trazo" d="M14 27l8 8 16-17" />
            </svg>
        </div>

        <div class="recibo-pago__capa recibo-pago__capa--recibo">
            <svg viewBox="0 0 52 52" class="size-12" fill="none" stroke="#22c55e" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="26" cy="26" r="23" stroke-opacity=".35" />
                <path d="M14 27l8 8 16-17" />
            </svg>
            <h2 id="recibo-pago-titulo" class="mt-3 text-xl font-bold text-white">Pago exitoso</h2>
            <p class="mt-1 text-4xl font-bold tracking-tight text-white">{{ $recibo['monto'] }}</p>
            <dl class="mt-5 w-full divide-y divide-dashed divide-white/15 text-sm">
                <div class="flex justify-between gap-4 py-2">
                    <dt class="text-white/50">ID de transacción</dt>
                    <dd class="break-all text-right font-semibold text-white">{{ $recibo['transaccion'] }}</dd>
                </div>
                <div class="flex justify-between gap-4 py-2">
                    <dt class="text-white/50">Fecha y hora</dt>
                    <dd class="text-right font-semibold text-white">{{ $recibo['fecha'] }}</dd>
                </div>
                <div class="flex justify-between gap-4 py-2">
                    <dt class="text-white/50">Método de pago</dt>
                    <dd class="text-right font-semibold text-white">{{ $recibo['metodo'] }}</dd>
                </div>
            </dl>
            <button type="button" x-on:click="cerrar" class="mt-5 min-h-11 w-full rounded-xl border border-white/15 px-4 text-sm font-semibold text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#22c55e]">Continuar</button>
        </div>
    </div>
</div>
