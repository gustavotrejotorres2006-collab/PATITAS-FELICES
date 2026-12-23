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
        cerrado: true,

        abrir() {
            const panel = this.$refs.panel;

            // En celular la ventana es modal (ocupa casi todo); en escritorio la página sigue usable.
            if (window.matchMedia('(min-width: 40rem)').matches) {
                panel.show();
            } else {
                panel.showModal();
            }

            this.cerrado = false;
            this.$refs.campo.focus();
            this.cargar().then(() => this.flechas());
        },

        /** Oculta la ventana y conserva la conversación. */
        minimizar() {
            this.$refs.panel.close();
        },

        /** Cierra y borra la conversación. */
        cerrar() {
            this.temporizadores.forEach((id) => window.clearTimeout(id));
            this.temporizadores = [];
            this.$refs.conversacion.replaceChildren();
            this.$refs.escribiendo.hidden = true;
            this.$refs.zona.scrollTop = 0;
            this.$refs.sugerencias.scrollLeft = 0;
            this.$refs.panel.close();
        },

        alCerrar() {
            this.cerrado = true;
            this.$nextTick(() => this.$refs.boton.focus({ preventScroll: true }));
        },

        /** Un clic en el fondo de la ventana modal la minimiza. */
        fondo(evento) {
            if (evento.target === this.$refs.panel && this.$refs.panel.matches(':modal')) {
                this.minimizar();
            }
        },

        /**
         * Con el puntero en cualquier parte de la ventana solo se mueve la conversación
         * (o, sobre la franja, las preguntas sugeridas): nunca la página, ni siquiera al llegar a un extremo. Ctrl + rueda sigue haciendo zoom.
         */
        rueda(evento) {
            if (evento.ctrlKey) {
                return;
            }

            evento.preventDefault();

            const unidad = evento.deltaMode === 1 ? 16 : 1;

            if (evento.target.closest('.asistente-franja')) {
                this.$refs.sugerencias.scrollLeft += (evento.deltaX || evento.deltaY) * unidad;

                return;
            }

            this.$refs.zona.scrollTop += evento.deltaY * unidad;
        },

        /** Muestra cada flecha solo cuando queda algo que ver hacia ese lado. */
        flechas() {
            const carril = this.$refs.sugerencias;
            const resto = carril.scrollWidth - carril.clientWidth - carril.scrollLeft;

            this.$refs.antes.style.visibility = carril.scrollLeft > 1 ? 'visible' : 'hidden';
            this.$refs.despues.style.visibility = resto > 1 ? 'visible' : 'hidden';
        },

        retroceder() {
            this.$refs.sugerencias.scrollLeft -= this.$refs.sugerencias.clientWidth * 0.8;
        },

        avanzar() {
            this.$refs.sugerencias.scrollLeft += this.$refs.sugerencias.clientWidth * 0.8;
        },

        /** Flechas izquierda y derecha para pasar de una pregunta sugerida a otra. */
        teclas(evento) {
            const paso = { ArrowLeft: -1, ArrowRight: 1 }[evento.key];
            const botones = Array.from(this.$refs.sugerencias.querySelectorAll('button[data-tema]'));
            const destino = botones[botones.indexOf(document.activeElement) + paso];

            if (paso && destino) {
                evento.preventDefault();
                destino.focus();
                destino.scrollIntoView({ block: 'nearest', inline: 'center' });
            }
        },

        /** Pide las respuestas una sola vez; si falla, el siguiente intento vuelve a pedirlas. */
        cargar() {
            this.carga ??= window.fetch(this.$root.dataset.url, { credentials: 'same-origin' })
                .then((respuesta) => (respuesta.ok ? respuesta.text() : Promise.reject(respuesta.status)))
                .then((html) => {
                    const fragmento = new DOMParser().parseFromString(html, 'text/html').body.firstElementChild;

                    this.$refs.sugerencias.replaceChildren(document.importNode(fragmento.querySelector('ul'), true));
                    window.requestAnimationFrame(() => this.flechas());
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
            const aviso = this.$refs.saludo.cloneNode(true);

            aviso.removeAttribute('x-ref');
            aviso.querySelector('.asistente-burbuja').textContent = texto;
            this.$refs.conversacion.append(aviso);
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
