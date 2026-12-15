import { anunciarNavegacionPortal } from './movimiento-portal';

const raiz = document.documentElement;
const sinMovimiento = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const esClicNormal = (event) => event.button === 0
    && !event.defaultPrevented
    && !event.metaKey
    && !event.ctrlKey
    && !event.shiftKey
    && !event.altKey;

// Deja correr la animación del cambio de pestaña antes de cargar la página destino.
const navegarTrasAnimacion = (destino) => {
    window.setTimeout(() => {
        window.location.href = destino;
    }, sinMovimiento() ? 0 : 260);
};

export function registrarNavegacion(Alpine) {
    // Barra flotante del portal de clientes: la pestaña pulsada se expande y la anterior se contrae.
    Alpine.data('navLiquido', () => ({
        ir(event) {
            const enlace = event.currentTarget;

            if (!esClicNormal(event) || enlace.hasAttribute('aria-current')) {
                return;
            }

            event.preventDefault();
            this.$root.querySelectorAll('[aria-current]').forEach((actual) => actual.removeAttribute('aria-current'));
            enlace.setAttribute('aria-current', 'page');
            navegarTrasAnimacion(enlace.href);
        },
    }));

    // Panel «Menú» del personal en móvil: <dialog> modal con todas las secciones del sidebar.
    Alpine.data('menuMovil', () => ({
        abierto: false,

        abrir() {
            this.$refs.dialogo.showModal();
            this.abierto = true;
        },

        cerrar() {
            this.$refs.dialogo.close();
        },

        // Escape, el botón «Cerrar» o un clic fuera terminan aquí por el evento `close`.
        alCerrar() {
            this.abierto = false;
        },

        // Un clic en el fondo oscurecido llega al propio <dialog>, no a su contenido.
        clicFuera(event) {
            if (event.target === this.$refs.dialogo) {
                this.cerrar();
            }
        },
    }));

    // Menú lateral del portal administrativo: colapsable, con tooltips e indicador deslizante.
    Alpine.data('sidebarPortal', () => ({
        init() {
            this.sincronizarBoton();
            this.colocarIndicador(this.$el.querySelector('[data-portal-item][aria-current]'), false);
        },

        get colapsado() {
            return raiz.dataset.sidebar === 'colapsado';
        },

        alternar() {
            this.ocultarEtiqueta();
            raiz.dataset.sidebar = this.colapsado ? 'expandido' : 'colapsado';
            this.sincronizarBoton();

            try {
                localStorage.setItem('portal-sidebar', raiz.dataset.sidebar);
            } catch (error) {
                console.warn('No se pudo guardar el estado del menú lateral.', error);
            }
        },

        sincronizarBoton() {
            const boton = this.$refs.alternar;

            boton.setAttribute('aria-expanded', this.colapsado ? 'false' : 'true');
            boton.setAttribute('aria-label', this.colapsado ? 'Expandir menú lateral' : 'Contraer menú lateral');
        },

        colocarIndicador(item, animar = true) {
            const indicador = this.$refs.indicador;

            if (!item || !indicador) {
                return;
            }

            indicador.classList.toggle('sin-transicion', !animar);
            indicador.style.transform = `translateY(${item.offsetTop}px)`;
            indicador.style.opacity = '1';

            if (!animar) {
                // Fuerza el cálculo de estilos para que la siguiente asignación sí se anime.
                void indicador.offsetHeight;
                indicador.classList.remove('sin-transicion');
            }
        },

        navegar(event) {
            const enlace = event.currentTarget;

            if (!esClicNormal(event) || enlace.hasAttribute('aria-current')) {
                return;
            }

            event.preventDefault();
            this.$el.querySelectorAll('[data-portal-item][aria-current]').forEach((actual) => actual.removeAttribute('aria-current'));
            enlace.setAttribute('aria-current', 'page');
            this.colocarIndicador(enlace);
            anunciarNavegacionPortal();
            navegarTrasAnimacion(enlace.href);
        },

        mostrarEtiqueta(event) {
            const etiqueta = this.$refs.etiqueta;

            if (!this.colapsado || !etiqueta) {
                return;
            }

            const item = event.currentTarget;
            const caja = this.$el.getBoundingClientRect();
            const cajaItem = item.getBoundingClientRect();

            etiqueta.textContent = item.dataset.etiqueta;
            etiqueta.style.top = `${cajaItem.top - caja.top + cajaItem.height / 2}px`;
            etiqueta.classList.add('visible');
        },

        ocultarEtiqueta() {
            this.$refs.etiqueta?.classList.remove('visible');
        },
    }));
}
