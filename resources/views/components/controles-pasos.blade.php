{{-- Botones «Atrás» y «Continuar» de un formulario guiado (`asistentePasos`), solo desde `lg`. --}}
<div data-asistente hidden {{ $attributes->class('hidden flex-col gap-2 lg:flex') }}>
    <p x-ref="aviso" role="alert" class="text-sm text-error empty:hidden"></p>
    <div class="flex justify-between gap-3">
        <button type="button" x-ref="anterior" x-on:click="anterior" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-outline-variant px-5 text-sm font-semibold text-primary hover:bg-surface-container-low disabled:invisible">
            <x-marca.icono nombre="arrow_back" class="text-lg" />
            Atrás
        </button>
        <button type="button" x-ref="siguiente" x-on:click="siguiente" class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary-container px-5 text-sm font-semibold text-on-primary hover:bg-primary">
            Continuar
            <x-marca.icono nombre="arrow_forward" class="text-lg" />
        </button>
    </div>
</div>
