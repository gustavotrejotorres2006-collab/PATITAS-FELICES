{{--
    Avisos flotantes con el resultado de la última acción. Se incluye una sola vez
    en cada layout; los controladores solo dejan el mensaje en la sesión:

    - `->with('success', 'Mascota Luna registrada.')`: confirmación. Se cierra sola.
    - `->with('status', '…')`: indicación que hay que leer (correos de verificación o
      de recuperación). No se cierra sola.
    - Errores de validación (`con-errores`): no se cierran solos y no sustituyen a los
      mensajes junto a cada campo ni a <x-alerta-errores>.

    Queda fijo bajo la cabecera, así que se ve con cualquier desplazamiento y no tapa la
    barra inferior del móvil. Sin JavaScript se muestra igual. Lógica: resources/js/avisos.js.
--}}
@props(['conErrores' => false])

@php
    $avisos = [];

    foreach (['success' => true, 'status' => false] as $clave => $seCierraSolo) {
        $mensaje = session($clave);

        if (is_string($mensaje) && trim($mensaje) !== '') {
            // Más texto, más tiempo de lectura: de 7 a 15 segundos.
            $avisos[] = [
                'error' => false,
                'texto' => $mensaje,
                'duracion' => $seCierraSolo ? min(15000, max(7000, mb_strlen($mensaje) * 90)) : null,
            ];
        }
    }

    if ($conErrores) {
        $mensajes = collect(($errors ?? new \Illuminate\Support\ViewErrorBag)->getBags())
            ->flatMap(fn (\Illuminate\Contracts\Support\MessageBag $bolsa): array => $bolsa->all())
            ->unique();

        if ($mensajes->isNotEmpty()) {
            $avisos[] = [
                'error' => true,
                'texto' => $mensajes->count() === 1
                    ? $mensajes->first()
                    : 'No se guardó: hay '.$mensajes->count().' datos por revisar en la página.',
                'duracion' => null,
            ];
        }
    }
@endphp

@if ($avisos !== [])
    <div class="pointer-events-none fixed inset-x-4 top-20 z-[55] flex flex-col gap-3 sm:left-auto sm:right-6 sm:w-96 print:hidden">
        @foreach ($avisos as $aviso)
            <div
                x-data="aviso"
                x-show="visible"
                x-transition.opacity
                x-on:mouseenter="pausar"
                x-on:mouseleave="reanudar"
                x-on:focusin="pausar"
                x-on:focusout="salir"
                x-on:keydown="tecla"
                data-aviso="{{ $aviso['error'] ? 'error' : 'exito' }}"
                @if ($aviso['duracion'] !== null) data-duracion="{{ $aviso['duracion'] }}" @endif
                @class([
                    'pointer-events-auto flex items-center gap-3 rounded-2xl border py-2 pr-2 pl-3 shadow-xl transition duration-300 ease-out starting:-translate-y-3 starting:opacity-0 motion-reduce:transition-none',
                    'border-secondary/50 bg-surface-container-lowest text-on-surface' => ! $aviso['error'],
                    'border-error/50 bg-error-container text-on-error-container' => $aviso['error'],
                ])
            >
                <x-marca.cara :quien="$aviso['error'] ? 'frijol' : 'canela'" class="size-10 shrink-0" />
                <p x-ref="texto" role="{{ $aviso['error'] ? 'alert' : 'status' }}" class="min-w-0 flex-1 text-sm leading-5 font-semibold break-words">{{ $aviso['texto'] }}</p>
                <button type="button" x-on:click="cerrar" aria-label="Cerrar aviso" class="grid size-11 shrink-0 place-items-center self-start rounded-full transition-colors hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    <x-marca.icono nombre="close" class="text-xl" />
                </button>
            </div>
        @endforeach
    </div>
@endif
