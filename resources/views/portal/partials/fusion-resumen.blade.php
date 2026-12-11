{{--
    Resumen y confirmación de una fusión de registros duplicados (propietarios o mascotas).
    Solo muestra números: nunca contenido clínico.

    Variables:
    - $grupos (array<string, list<array{etiqueta: string, cantidad: int, detalle?: string}>>):
      conteos agrupados por tema; la clave es el título del grupo.
    - $bloqueos (list<string>): motivos que impiden la fusión (vacío si puede hacerse).
    - $huella (string): huella de la vista previa que se reenvía en el formulario.
    - $accion (string): URL del POST que ejecuta la fusión.
    - $textoBoton (string): texto del botón de confirmación.
    - $urlCancelar (string): URL del enlace «Cancelar» (la ficha del registro conservado).
    - $descripcionRegistro (string): «el propietario X» / «la mascota X» que se fusiona.
    - $avisoCuenta (string|null, opcional): explicación de lo que pasa con la cuenta de usuario.
    - $avisoCuentaBloquea (bool, opcional): true si la situación de la cuenta impide la fusión.

    Los errores de `confirmacion` y `palabra_confirmacion` se muestran además junto a su control;
    la vista muestra todos (incluidos `duplicado`, `huella`, `cuenta`) arriba con <x-alerta-errores>.
--}}
@php
    $avisoCuenta = $avisoCuenta ?? null;
    $avisoCuentaBloquea = $avisoCuentaBloquea ?? false;
    $hayBloqueos = $bloqueos !== [];
    $totalMovimientos = collect($grupos)->flatten(1)->sum('cantidad');
@endphp

<section aria-labelledby="fusion-conteos-titulo" class="flex min-w-0 flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
    <div>
        <h2 id="fusion-conteos-titulo" class="text-xl font-bold text-primary">Qué se moverá al registro conservado</h2>
        <p class="mt-1 text-sm text-on-surface-variant">
            @if ($totalMovimientos === 0)
                El registro que se fusiona no tiene información asociada: solo quedará marcado como fusionado.
            @else
                Todo el historial asociado pasa al registro que se conserva. Solo se muestran cantidades.
            @endif
        </p>
    </div>

    <div class="grid min-w-0 gap-4 md:grid-cols-2">
        @foreach ($grupos as $titulo => $filas)
            <div class="min-w-0 rounded-xl border border-outline-variant/50">
                <h3 class="border-b border-outline-variant/50 bg-surface-container-low px-4 py-2 text-sm font-bold text-primary">{{ $titulo }}</h3>
                <dl class="divide-y divide-outline-variant/40">
                    @foreach ($filas as $fila)
                        <div class="flex items-start justify-between gap-4 px-4 py-3">
                            <dt class="min-w-0 text-sm text-on-surface">
                                {{ $fila['etiqueta'] }}
                                @if (filled($fila['detalle'] ?? null))
                                    <span class="block text-xs text-on-surface-variant">{{ $fila['detalle'] }}</span>
                                @endif
                            </dt>
                            <dd @class([
                                'shrink-0 text-right font-bold tabular-nums',
                                'text-primary' => $fila['cantidad'] > 0,
                                'text-on-surface-variant' => $fila['cantidad'] === 0,
                            ])>{{ number_format($fila['cantidad']) }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endforeach
    </div>

    @if (filled($avisoCuenta))
        <div @class([
            'rounded-xl border px-4 py-3 text-sm',
            'border-error/30 bg-error-container text-on-error-container' => $avisoCuentaBloquea,
            'border-outline-variant/50 bg-surface-container-low text-on-surface' => ! $avisoCuentaBloquea,
        ])>
            <p class="font-bold">Cuenta de usuario del cliente</p>
            <p class="mt-1 leading-6">{{ $avisoCuenta }}</p>
        </div>
    @endif
</section>

@if ($hayBloqueos)
    <section id="fusion-bloqueos" aria-labelledby="fusion-bloqueos-titulo" class="flex flex-col gap-2 rounded-2xl border border-error/30 bg-error-container px-5 py-4 text-on-error-container">
        <h2 id="fusion-bloqueos-titulo" class="font-bold">No se puede fusionar todavía</h2>
        <ul class="list-inside list-disc text-sm leading-6">
            @foreach ($bloqueos as $bloqueo)
                <li>{{ $bloqueo }}</li>
            @endforeach
        </ul>
        <p class="text-sm">Resuelve lo anterior y vuelve a abrir la vista previa.</p>
    </section>
@endif

<form method="POST" action="{{ $accion }}" data-confirmacion="" aria-labelledby="fusion-confirmar-titulo" @if ($hayBloqueos) aria-describedby="fusion-bloqueos" @endif class="flex min-w-0 flex-col gap-5 rounded-2xl border border-error/40 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
    @csrf
    <input type="hidden" name="huella" value="{{ $huella }}">

    <div class="flex items-start gap-3">
        <span class="material-symbols-outlined mt-0.5 text-2xl text-error" aria-hidden="true">lock</span>
        <div>
            <h2 id="fusion-confirmar-titulo" class="text-xl font-bold text-error">Esta operación no se puede deshacer</h2>
            <p class="mt-1 text-sm leading-6 text-on-surface">
                Al confirmar, {{ $descripcionRegistro }} dejará de aparecer en los directorios y su ficha llevará al registro
                que se conserva. No hay forma de separarlos después.
            </p>
        </div>
    </div>

    <fieldset @disabled($hayBloqueos) class="flex min-w-0 flex-col gap-4 disabled:opacity-60">
        <legend class="sr-only">Confirmación de la fusión</legend>

        <div class="flex flex-col gap-2">
            <label class="flex items-start gap-3 text-sm font-semibold text-on-surface">
                <input type="checkbox" name="confirmacion" value="1" required @checked(old('confirmacion')) class="mt-0.5 size-5 shrink-0 accent-error" @error('confirmacion') aria-invalid="true" aria-describedby="confirmacion-error" @enderror>
                Entiendo que la fusión es irreversible.
            </label>
            @error('confirmacion')
                <p id="confirmacion-error" class="text-sm text-error">{{ $message }}</p>
            @enderror
        </div>

        <x-campo name="palabra_confirmacion" label="Escribe FUSIONAR para confirmar" requerido class="min-w-0 sm:max-w-sm">
            <input id="palabra_confirmacion" name="palabra_confirmacion" type="text" required autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" class="campo min-h-12 w-full min-w-0 px-4 py-3 uppercase" @error('palabra_confirmacion') aria-invalid="true" aria-describedby="palabra_confirmacion-error" @enderror>
        </x-campo>
    </fieldset>

    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
        <a href="{{ $urlCancelar }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant px-5 font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Cancelar</a>
        <button type="submit" @disabled($hayBloqueos) class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-error px-5 font-semibold text-on-error hover:bg-on-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-error disabled:cursor-not-allowed disabled:bg-outline disabled:hover:bg-outline">
            {{ $textoBoton }}
        </button>
    </div>
</form>
