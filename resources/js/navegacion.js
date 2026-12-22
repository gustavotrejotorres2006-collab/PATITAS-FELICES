import { anunciarNavegacionPortal } from './movimiento-portal';

const raiz = document.documentElement;
const sinMovimiento = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const esClicNormal = (event) => event.button === 0
    && !event.defaultPrevented
    && !event.metaKey
    && !event.ctrlKey
    && !event.shiftKey
    && !event.altKey;

// Con View Transitions entre documentos (app.css) el navegador anima el cambio de página.
const transicionNativa = 'onpagereveal' in window;

// Sin ellas, deja correr la animación del cambio de pestaña antes de cargar la página destino.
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

            this.$root.querySelectorAll('[aria-current]').forEach((actual) => actual.removeAttribute('aria-current'));
            enlace.setAttribute('aria-current', 'page');

            if (!transicionNativa) {
                event.preventDefault();
                navegarTrasAnimacion(enlace.href);
            }
        },
    }));

    // Panel «Menú» del personal en móvil: <dialog> modal con todas las secciones del sidebar.
    Alpine.data('menuMovil', () => ({
        abierto: false,

        abrir() {
            this.$refs.dialogo.showModal();
            this.abierto = true;
            // Con los grupos, la sección actual puede quedar más abajo: se lleva a la vista.
            this.$refs.dialogo.querySelector('nav [aria-current]')?.scrollIntoView({ block: 'nearest' });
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
            this.restaurarEstado();
            this.colocarIndicador(this.objetivoIndicador(), false);
            this.mostrarActivo();
            // Los grupos reabiertos disparan `toggle` después de init: ese reacomodo no se anima.
            window.setTimeout(() => {
                this.listo = true;
                this.$root.dataset.listo = '';
                this.seguirGrupos();
            }, 100);
            window.addEventListener('pagehide', () => this.guardarEstado());
        },

        // Mientras un grupo se abre o se cierra, lo que está debajo se desplaza en cada
        // cuadro: el indicador lo acompaña si cambió de lugar la sección que marca.
        seguirGrupos() {
            const observador = new ResizeObserver(() => {
                const item = this.objetivoIndicador();

                if (item && item.offsetTop !== this.topeIndicador) {
                    this.colocarIndicador(item, false);
                }
            });

            this.$root.querySelectorAll('details[data-grupo]').forEach((grupo) => observador.observe(grupo));
        },

        // Clave de sessionStorage por área (portal o mi-cuenta): grupos abiertos y scroll del menú.
        get claveEstado() {
            return `sidebar-estado:${window.location.pathname.split('/')[1] || 'inicio'}`;
        },

        get nav() {
            return this.$root.querySelector('.portal-nav');
        },

        // Reabre los grupos que el usuario dejó abiertos y recupera el scroll del menú.
        // El grupo de la sección actual ya llega abierto desde el servidor.
        restaurarEstado() {
            let estado = null;

            try {
                estado = JSON.parse(sessionStorage.getItem(this.claveEstado) ?? 'null');
            } catch (error) {
                return;
            }

            if (!estado) {
                return;
            }

            this.restaurando = true;
            (estado.grupos ?? []).forEach((clave) => {
                const grupo = this.$root.querySelector(`details[data-grupo="${CSS.escape(clave)}"]`);

                if (grupo) {
                    grupo.open = true;
                }
            });
            this.restaurando = false;

            if (this.nav && Number.isFinite(estado.scroll)) {
                this.nav.scrollTop = estado.scroll;
            }
        },

        guardarEstado() {
            const grupos = [...this.$root.querySelectorAll('details[data-grupo][open]')].map((grupo) => grupo.dataset.grupo);

            try {
                sessionStorage.setItem(this.claveEstado, JSON.stringify({ grupos, scroll: this.nav?.scrollTop ?? 0 }));
            } catch (error) {
                // Sin sessionStorage (modo privado estricto) el menú solo no recuerda su estado.
            }
        },

        // Lleva a la vista la sección actual si el scroll restaurado la dejó fuera.
        mostrarActivo() {
            const objetivo = this.objetivoIndicador();
            const nav = this.nav;

            if (!objetivo || !nav) {
                return;
            }

            const cajaNav = nav.getBoundingClientRect();
            const caja = objetivo.getBoundingClientRect();

            if (caja.top < cajaNav.top || caja.bottom > cajaNav.bottom) {
                objetivo.scrollIntoView({ block: 'nearest' });
            }
        },

        // El indicador marca la sección actual; si su grupo está cerrado (o el menú
        // está colapsado y solo se ven los iconos de los grupos), marca el grupo.
        objetivoIndicador() {
            const activo = this.$root.querySelector('[data-portal-item][aria-current]');
            const grupo = activo?.closest('details[data-grupo]');

            if (grupo && (!grupo.open || this.colapsado)) {
                return grupo.querySelector('summary');
            }

            return activo;
        },

        // Con el menú colapsado, pulsar un grupo expande el menú y abre el grupo.
        abrirGrupo(event) {
            if (!this.colapsado) {
                return;
            }

            event.preventDefault();
            this.alternar();
            event.currentTarget.parentElement.open = true;
        },

        alAlternarGrupo() {
            this.colocarIndicador(this.objetivoIndicador(), this.listo === true);

            if (!this.restaurando) {
                this.guardarEstado();
            }
        },

        get colapsado() {
            return raiz.dataset.sidebar === 'colapsado';
        },

        alternar() {
            this.ocultarEtiqueta();
            raiz.dataset.sidebar = this.colapsado ? 'expandido' : 'colapsado';
            this.sincronizarBoton();
            this.colocarIndicador(this.objetivoIndicador());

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

            this.topeIndicador = item.offsetTop;
            indicador.classList.toggle('sin-transicion', !animar);
            indicador.style.transform = `translate(${item.offsetLeft}px, ${item.offsetTop}px)`;
            indicador.style.width = `${item.offsetWidth}px`;
            indicador.style.height = `${item.offsetHeight}px`;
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

            this.$root.querySelectorAll('[data-portal-item][aria-current]').forEach((actual) => actual.removeAttribute('aria-current'));
            enlace.setAttribute('aria-current', 'page');
            this.colocarIndicador(enlace);
            this.guardarEstado();

            if (!transicionNativa) {
                event.preventDefault();
                anunciarNavegacionPortal();
                navegarTrasAnimacion(enlace.href);
            }
        },

        mostrarEtiqueta(event) {
            const etiqueta = this.$refs.etiqueta;

            if (!this.colapsado || !etiqueta) {
                return;
            }

            const item = event.currentTarget;
            const caja = this.$root.getBoundingClientRect();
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
