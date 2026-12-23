{{--
    Asistente virtual de preguntas frecuentes: botón flotante y panel tipo chat.

    No es una persona ni un modelo de IA: elige respuestas preparadas por palabras clave
    (resources/js/asistente.js). Las respuestas se piden al abrir el panel, para no
    cargar consultas ni texto ajeno en cada página.

    Props:
    - posicion: clases de separación inferior, según la barra flotante de cada layout.
--}}
@props(['posicion' => 'bottom-6'])

<div x-data="asistente" data-url="{{ route('preguntas-frecuentes') }}">
    <button
        type="button"
        x-on:click="abrir"
        aria-haspopup="dialog"
        aria-label="Abrir el asistente de preguntas frecuentes"
        title="Preguntas frecuentes"
        class="fixed right-4 {{ $posicion }} z-40 mb-[env(safe-area-inset-bottom)] grid size-16 place-items-center rounded-full border border-tarjeta-borde bg-tarjeta shadow-lg transition-transform duration-200 hover:-translate-y-0.5 active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary motion-reduce:transition-none"
    >
        <x-marca.soporte class="size-13" />
    </button>

    <dialog x-ref="panel" x-on:click="fondo" aria-labelledby="asistente-titulo" class="asistente-panel">
        <div class="flex h-full min-h-0 flex-col">
            <header class="flex items-center gap-3 border-b border-tarjeta-borde px-4 py-3">
                <x-marca.soporte class="size-12" />
                <div class="min-w-0 flex-1">
                    <h2 id="asistente-titulo" class="text-base font-bold text-primary">Canela y Frijol</h2>
                    <p class="text-xs text-on-surface-variant">Asistente virtual de preguntas frecuentes</p>
                </div>
                <button type="button" x-on:click="cerrar" aria-label="Cerrar el asistente" class="grid size-11 shrink-0 place-items-center rounded-full text-on-surface-variant hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    <x-marca.icono nombre="close" class="text-xl" />
                </button>
            </header>

            <div x-ref="zona" tabindex="0" aria-label="Conversación" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 py-4 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary">
                <p class="asistente-burbuja">¡Hola! Respondo dudas frecuentes sobre citas, tienda, pagos y devoluciones. Elige una pregunta o escribe la tuya.</p>
                <div x-ref="sugerencias" x-on:click="sugerida"></div>
                <div x-ref="conversacion" role="log" aria-live="polite" class="mt-3 flex flex-col gap-3 empty:mt-0"></div>
                <p x-ref="escribiendo" role="status" class="asistente-burbuja asistente-escribiendo mt-3" hidden>
                    <span class="sr-only">Escribiendo…</span>
                    <span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span>
                </p>
            </div>

            <div class="border-t border-tarjeta-borde px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
                <form x-on:submit.prevent="preguntar" class="flex items-center gap-2">
                    <label for="asistente-campo" class="sr-only">Escribe tu pregunta</label>
                    <input id="asistente-campo" x-ref="campo" type="text" maxlength="200" autocomplete="off" enterkeyhint="send" placeholder="Escribe tu pregunta" class="campo min-h-11 min-w-0 flex-1 px-4">
                    <button type="submit" aria-label="Enviar pregunta" class="grid size-11 shrink-0 place-items-center rounded-full bg-primary-container text-on-primary hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <x-marca.icono nombre="arrow_forward" class="text-xl" />
                    </button>
                </form>
            </div>
        </div>
    </dialog>

    <div x-ref="respuestas" hidden></div>
</div>
