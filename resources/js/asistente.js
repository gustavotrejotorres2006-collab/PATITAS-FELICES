/**
 * Asistente de preguntas frecuentes (Alpine CSP). Sin servicios externos: las respuestas
 * llegan en <template> desde el servidor al abrir el panel y aquí solo se eligen por palabras clave.
 */

/** Sin mayúsculas, acentos ni signos, para comparar lo escrito con las claves. */
export const normalizar = (texto) => String(texto ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();

/** Las claves cortas («iva», «mal») exigen la palabra exacta; las demás, el inicio de palabra. */
const contiene = (texto, clave) => (clave.length <= 4
    ? ` ${texto} `.includes(` ${clave} `)
    : ` ${texto}`.includes(` ${clave}`));

/**
 * Id de la entrada que mejor responde, o null. Gana la de mayor peso total de claves halladas.
 *
 * @param {string} consulta
 * @param {{id: string, peso: number, claves: string[]}[]} entradas
 */
export const buscarRespuesta = (consulta, entradas) => {
    const texto = normalizar(consulta);
    let mejor = null;
    let puntos = 0;

    entradas.forEach((entrada) => {
        const total = entrada.claves.filter((clave) => contiene(texto, clave)).length * entrada.peso;

        if (total > puntos) {
            mejor = entrada.id;
            puntos = total;
        }
    });

    return mejor;
};

const ESPERA_MS = 600;

export const registrarAsistente = (Alpine) => {
    Alpine.data('asistente', () => ({
        temporizadores: [],
        carga: null,

        abrir() {
            this.$refs.panel.showModal();
            this.$refs.campo.focus();
            this.cargar();
        },

        /** Pide las respuestas una sola vez; si falla, el siguiente intento vuelve a pedirlas. */
        cargar() {
            this.carga ??= window.fetch(this.$root.dataset.url, { credentials: 'same-origin' })
                .then((respuesta) => (respuesta.ok ? respuesta.text() : Promise.reject(respuesta.status)))
                .then((html) => {
                    const fragmento = new DOMParser().parseFromString(html, 'text/html').body.firstElementChild;

                    this.$refs.sugerencias.replaceChildren(document.importNode(fragmento.querySelector('ul'), true));
                    this.$refs.respuestas.replaceChildren(
                        ...Array.from(fragmento.querySelectorAll('template'), (plantilla) => document.importNode(plantilla, true)),
                    );

                    return true;
                })
                .catch(() => {
                    this.carga = null;
                    this.avisar('No pude cargar las respuestas. Revisa tu conexión e inténtalo de nuevo.');

                    return false;
                });

            return this.carga;
        },

        avisar(texto) {
            const aviso = document.createElement('p');

            aviso.className = 'asistente-burbuja';
            aviso.textContent = texto;
            this.$refs.conversacion.append(aviso);
        },

        cerrar() {
            this.$refs.panel.close();
        },

        /** Un clic en el fondo (fuera del contenido) cierra el panel. */
        fondo(evento) {
            if (evento.target === this.$refs.panel) {
                this.cerrar();
            }
        },

        async preguntar() {
            const texto = this.$refs.campo.value.trim();

            if (texto === '') {
                return;
            }

            if (await this.cargar()) {
                this.$refs.campo.value = '';
                this.responder(texto, buscarRespuesta(texto, this.entradas()));
            }
        },

        sugerida(evento) {
            const boton = evento.target.closest('button[data-tema]');

            if (boton) {
                this.responder(boton.textContent.trim(), boton.dataset.tema);
            }
        },

        entradas() {
            return Array.from(this.$refs.respuestas.querySelectorAll('template[data-tema]'), (plantilla) => ({
                id: plantilla.dataset.tema,
                peso: Number(plantilla.dataset.peso),
                claves: plantilla.dataset.claves.split('|'),
            }));
        },

        responder(pregunta, tema) {
            const plantilla = this.$refs.respuestas.querySelector(`template[data-tema="${tema ?? 'desconocida'}"]`);
            const propia = document.createElement('p');

            propia.className = 'asistente-burbuja asistente-burbuja--propia';
            propia.textContent = pregunta;
            this.$refs.conversacion.append(propia);
            this.$refs.escribiendo.hidden = false;
            this.alFinal(propia);

            const espera = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 100 : ESPERA_MS;

            this.temporizadores.push(window.setTimeout(() => {
                const respuesta = plantilla.content.firstElementChild.cloneNode(true);

                this.$refs.escribiendo.hidden = true;
                this.$refs.conversacion.append(respuesta);
                this.alFinal(propia);
            }, espera));
        },

        /** Deja la pregunta arriba, para leer la respuesta desde su inicio. */
        alFinal(pregunta) {
            const zona = this.$refs.zona;

            zona.scrollTop += pregunta.getBoundingClientRect().top - zona.getBoundingClientRect().top - 12;
        },

        destroy() {
            this.temporizadores.forEach((id) => window.clearTimeout(id));
        },
    }));
};
