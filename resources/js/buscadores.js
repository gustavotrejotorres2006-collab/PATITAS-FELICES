/**
 * Buscadores y filtros del portal (Alpine CSP: solo métodos y propiedades).
 */
const escritorio = () => window.matchMedia('(min-width: 60rem)');

export function registrarBuscadores(Alpine) {
    /*
     * Panel de filtros de x-buscador y de la tienda: desde `lg` está en la página y en
     * móvil es un <dialog> modal que sube desde abajo (foco atrapado y Escape nativos).
     */
    Alpine.data('panelFiltros', () => ({
        abierto: false,
        consulta: null,
        alCambiarAncho: null,

        init() {
            this.consulta = escritorio();
            this.alCambiarAncho = () => {
                if (this.consulta.matches && this.$refs.panel?.open) {
                    this.$refs.panel.close();
                }
            };
            this.consulta.addEventListener('change', this.alCambiarAncho);
        },

        destroy() {
            this.consulta.removeEventListener('change', this.alCambiarAncho);
        },

        abrir() {
            this.$refs.panel.showModal();
            this.abierto = true;
        },

        cerrar() {
            this.$refs.panel.close();
        },

        alCerrar() {
            this.abierto = false;
        },

        clicFuera(event) {
            if (event.target === this.$refs.panel) {
                this.cerrar();
            }
        },

        // Los selectores de orden aplican al cambiar; sin JavaScript queda el botón.
        enviar(event) {
            event.target.form?.requestSubmit();
        },
    }));

    /*
     * Selector dependiente (especie → raza, categoría → subcategoría): el hijo llega
     * completo con `data-padre` en cada opción y aquí se deja solo lo que corresponde.
     * Una opción con `data-libre` muestra el campo de texto para escribir otro valor.
     */
    Alpine.data('selectorDependiente', () => ({
        opciones: [],
        libre: false,

        init() {
            const hijo = this.$refs.hijo;
            this.opciones = [...hijo.querySelectorAll('option[data-padre]')];
            this.filtrar();
            this.revisarLibre();
        },

        cambiarPadre() {
            this.filtrar();
            this.revisarLibre();
        },

        filtrar() {
            const padre = this.$refs.padre.value;
            const hijo = this.$refs.hijo;
            const elegida = hijo.value;

            hijo.querySelectorAll('optgroup').forEach((grupo) => grupo.remove());
            this.opciones.forEach((opcion) => opcion.remove());
            this.opciones
                .filter((opcion) => padre === '' || opcion.dataset.padre === padre)
                .forEach((opcion) => hijo.append(opcion));

            const sigue = [...hijo.options].some((opcion) => opcion.value === elegida);
            hijo.value = sigue ? elegida : '';
            hijo.disabled = padre === '';
        },

        revisarLibre() {
            this.libre = this.$refs.hijo.selectedOptions[0]?.dataset.libre !== undefined;
        },

        get sinLibre() {
            return !this.libre;
        },
    }));
}
