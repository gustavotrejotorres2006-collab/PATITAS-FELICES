/**
 * Avisos flotantes de <x-avisos> (Alpine CSP: solo métodos y propiedades).
 *
 * - `data-duracion` (ms): tiempo visible; sin él, el aviso solo se cierra a mano.
 * - El tiempo se detiene con el puntero o el foco encima, o con la pestaña oculta.
 * - El texto se vuelve a insertar al iniciar para que los lectores de pantalla lo
 *   anuncien: no leen el contenido que una región viva ya traía al cargar la página.
 */
const ESPERA_ANUNCIO = 150;
const TECLA_CIERRE = 'Escape';

export function registrarAvisos(Alpine) {
    Alpine.data('aviso', () => ({
        visible: true,
        restante: 0,
        inicio: 0,
        temporizador: null,
        alCambiarPestana: null,

        init() {
            const texto = this.$refs.texto;
            const mensaje = texto.textContent;

            texto.textContent = '';
            window.setTimeout(() => { texto.textContent = mensaje; }, ESPERA_ANUNCIO);

            this.restante = Number(this.$root.dataset.duracion ?? 0);
            this.alCambiarPestana = () => (document.hidden ? this.pausar() : this.reanudar());
            document.addEventListener('visibilitychange', this.alCambiarPestana);

            if (!document.hidden) {
                this.reanudar();
            }
        },

        destroy() {
            window.clearTimeout(this.temporizador);
            document.removeEventListener('visibilitychange', this.alCambiarPestana);
        },

        pausar() {
            if (this.temporizador === null) {
                return;
            }

            window.clearTimeout(this.temporizador);
            this.temporizador = null;
            this.restante -= Date.now() - this.inicio;
        },

        reanudar() {
            const enUso = this.$root.matches(':hover') || this.$root.contains(document.activeElement);

            if (!this.visible || this.temporizador !== null || this.restante <= 0 || enUso) {
                return;
            }

            this.inicio = Date.now();
            this.temporizador = window.setTimeout(() => { this.visible = false; }, this.restante);
        },

        // Al salir el foco, `document.activeElement` se actualiza después del evento.
        salir() {
            window.setTimeout(() => this.reanudar(), 0);
        },

        tecla(event) {
            if (event.key === TECLA_CIERRE) {
                this.cerrar();
            }
        },

        cerrar() {
            const contenido = document.getElementById('contenido');

            this.pausar();

            // El foco no debe perderse al ocultar el botón que lo tiene.
            if (contenido && this.$root.contains(document.activeElement)) {
                contenido.setAttribute('tabindex', '-1');
                contenido.focus({ preventScroll: true });
            }

            this.visible = false;
        },
    }));
}
