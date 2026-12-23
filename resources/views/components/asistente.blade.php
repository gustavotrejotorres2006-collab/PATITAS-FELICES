{{--
    Asistente virtual de preguntas frecuentes: botón flotante y ventana de chat anclada abajo a la
    derecha (en celular ocupa casi toda la pantalla).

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
        x-ref="boton"
        x-show="cerrado"
        x-on:click="abrir"
        aria-haspopup="dialog"
        aria-label="Abrir el asistente de preguntas frecuentes"
        title="Preguntas frecuentes"
        class="fixed right-4 {{ $posicion }} z-40 mb-[env(safe-area-inset-bottom)] grid size-16 place-items-center rounded-full border border-tarjeta-borde bg-tarjeta shadow-lg transition-transform duration-200 hover:-translate-y-0.5 active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary motion-reduce:transition-none"
    >
        <x-marca.soporte class="size-13" />
    </button>

    {{-- data-lenis-prevent: el desplazamiento suave del sitio no debe tomar la rueda dentro del chat. --}}
    <dialog
        x-ref="panel"
        x-on:click="fondo"
        x-on:wheel="rueda"
        x-on:close="alCerrar"
        x-on:keydown.escape="minimizar"
        data-lenis-prevent
        aria-labelledby="asistente-titulo"
        class="asistente-panel"
    >
        <div class="flex h-full min-h-0 flex-col">
            <header class="flex items-center gap-2 border-b border-tarjeta-borde py-2 pr-2 pl-3 shadow-sm">
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-surface-container-low">
                    <x-marca.soporte class="size-10" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 id="asistente-titulo" class="truncate text-[15px] leading-tight font-bold text-primary">Canela y Frijol</h2>
                    <p class="text-xs leading-tight text-on-surface-variant">Asistente virtual de preguntas frecuentes</p>
                </div>
                <button type="button" x-on:click="minimizar" aria-label="Minimizar el chat" title="Minimizar" class="grid size-10 shrink-0 place-items-center rounded-full text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-secondary">
                    <x-marca.icono nombre="minimizar" class="text-xl" />
                </button>
                <button type="button" x-on:click="cerrar" aria-label="Cerrar el chat" title="Cerrar y borrar la conversación" class="grid size-10 shrink-0 place-items-center rounded-full text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-secondary">
                    <x-marca.icono nombre="close" class="text-xl" />
                </button>
            </header>

            <div x-ref="zona" tabindex="0" aria-label="Conversación" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 py-4 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary">
                <div x-ref="saludo" class="asistente-fila">
                    <x-marca.soporte class="size-8" />
                    <p class="asistente-burbuja">¡Hola! Respondo dudas frecuentes sobre citas, tienda, pagos y devoluciones. Elige una pregunta o escribe la tuya.</p>
                </div>
                <div x-ref="conversacion" role="log" aria-live="polite" class="mt-3 flex flex-col gap-3 empty:mt-0"></div>
                <div x-ref="escribiendo" role="status" class="asistente-fila mt-3" hidden>
                    <x-marca.soporte class="size-8" />
                    <p class="asistente-burbuja asistente-escribiendo">
                        <span class="sr-only">Escribiendo…</span>
                        <span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span>
                    </p>
                </div>
            </div>

            <div class="border-t border-tarjeta-borde px-3 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))]">
                {{-- Preguntas sugeridas siempre a la mano; las flechas solo se ven si no caben. --}}
                <div class="asistente-franja -mx-2 mb-1.5 flex items-center">
                    <button type="button" x-ref="antes" x-on:click="retroceder" tabindex="-1" aria-label="Ver preguntas anteriores" class="grid h-9 w-7 shrink-0 place-items-center rounded-full text-primary hover:bg-surface-container-low">
                        <x-marca.icono nombre="arrow_back" class="text-base" />
                    </button>
                    <div x-ref="sugerencias" x-on:click="sugerida" x-on:scroll="flechas" x-on:keydown="teclas" class="asistente-carril"></div>
                    <button type="button" x-ref="despues" x-on:click="avanzar" tabindex="-1" aria-label="Ver más preguntas" class="grid h-9 w-7 shrink-0 place-items-center rounded-full text-primary hover:bg-surface-container-low">
                        <x-marca.icono nombre="arrow_forward" class="text-base" />
                    </button>
                </div>
                <form x-on:submit.prevent="preguntar" class="flex items-center gap-2">
                    <label for="asistente-campo" class="sr-only">Escribe tu pregunta</label>
                    <input id="asistente-campo" x-ref="campo" type="text" maxlength="200" autocomplete="off" enterkeyhint="send" placeholder="Escribe tu pregunta" class="asistente-campo">
                    <button type="submit" aria-label="Enviar pregunta" class="grid size-10 shrink-0 place-items-center rounded-full bg-primary-container text-on-primary hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <x-marca.icono nombre="arrow_forward" class="text-xl" />
                    </button>
                </form>
            </div>
        </div>
    </dialog>

    <div x-ref="respuestas" hidden></div>
</div>
