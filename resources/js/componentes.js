/**
 * Componentes de captura (Alpine CSP: solo métodos y propiedades). El DOM se crea con
 * createElement/textContent, nunca con innerHTML.
 *
 * - `select[data-buscable]`: convierte un <select> largo en una lista en la que se puede escribir.
 * - `pildorasMas`: panel «Más» de x-pildoras-plegables.
 * - `selectorServicios`: buscador, categorías y elegidos de x-selector-servicios.
 * - `asistentePasos`: captura por pasos, solo desde `lg`.
 * - `pestanas`: paneles de una pantalla larga, solo desde `lg`.
 * - `filtroFilas`: filtra las filas `[data-fila]` de una tabla sin paginar.
 */
const MAXIMO_OPCIONES = 50;
const MONEDA = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

let contadorListas = 0;

/** Sin mayúsculas ni acentos, para comparar lo escrito con las opciones. */
const normalizar = (texto) => String(texto ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .trim();

const coincide = (texto, termino) => termino.split(/\s+/).every((parte) => texto.includes(parte));

const crear = (etiqueta, clase = '', texto = '') => {
    const elemento = document.createElement(etiqueta);
    elemento.className = clase;
    elemento.textContent = texto;

    return elemento;
};

/**
 * Icono propio de un solo trazo, con el mismo estilo que <x-marca.icono>.
 *
 * @param {string} trazo atributo `d` sobre una rejilla de 48 px
 * @param {string} clases
 */
function dibujar(trazo, clases) {
    const espacio = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(espacio, 'svg');
    const linea = document.createElementNS(espacio, 'path');

    for (const [nombre, valor] of Object.entries({ viewBox: '0 0 48 48', class: clases, fill: 'none', stroke: 'currentColor', 'stroke-width': '3.5', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })) {
        svg.setAttribute(nombre, valor);
    }

    linea.setAttribute('d', trazo);
    svg.append(linea);

    return svg;
}

/**
 * Mejora un <select>: el control nativo sigue en el formulario (envía el valor y valida),
 * pero queda oculto detrás de un campo de texto con lista filtrable.
 *
 * @param {HTMLSelectElement} select
 */
function mejorarSelect(select) {
    contadorListas += 1;
    const idLista = `lista-buscable-${contadorListas}`;
    const contenedor = crear('div', 'relative min-w-0');
    const entrada = crear('input', `${select.className} w-full pr-10`);
    const flecha = dibujar('m13 19 11 11 11-11', 'icono pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-on-surface-variant');
    const lista = crear('ul', 'absolute inset-x-0 top-full z-40 mt-1 max-h-72 overflow-y-auto rounded-xl border border-outline-variant bg-surface-container-lowest p-1 text-sm shadow-lg');
    const aviso = crear('p', 'mt-1 text-sm text-error');
    let visibles = [];
    let activa = -1;

    entrada.type = 'text';
    entrada.id = select.id ? `${select.id}-busqueda` : `${idLista}-busqueda`;
    entrada.autocomplete = 'off';
    entrada.setAttribute('role', 'combobox');
    entrada.setAttribute('aria-autocomplete', 'list');
    entrada.setAttribute('aria-expanded', 'false');
    entrada.setAttribute('aria-controls', idLista);
    lista.id = idLista;
    lista.setAttribute('role', 'listbox');
    lista.hidden = true;
    aviso.hidden = true;

    const etiqueta = select.id ? document.querySelector(`label[for="${CSS.escape(select.id)}"]`) : null;

    if (etiqueta) {
        etiqueta.htmlFor = entrada.id;
    } else {
        entrada.setAttribute('aria-label', select.getAttribute('aria-label')
            ?? select.closest('label')?.firstChild?.textContent?.trim()
            ?? 'Escribe para buscar');
    }

    select.before(contenedor);
    contenedor.append(select, entrada, flecha, lista, aviso);
    select.classList.add('select-buscable');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');

    const opciones = () => [...select.options];
    const textoElegido = () => (select.value === '' ? '' : select.selectedOptions[0]?.textContent.trim() ?? '');

    const sincronizar = () => {
        entrada.value = textoElegido();
        entrada.placeholder = opciones().find((opcion) => opcion.value === '')?.textContent.trim() ?? 'Escribe para buscar';
        entrada.disabled = select.disabled;
        ['aria-invalid', 'aria-describedby'].forEach((atributo) => {
            const valor = select.getAttribute(atributo);

            if (valor === null) {
                entrada.removeAttribute(atributo);
            } else {
                entrada.setAttribute(atributo, valor);
            }
        });
    };

    const cerrar = () => {
        lista.hidden = true;
        entrada.setAttribute('aria-expanded', 'false');
        entrada.removeAttribute('aria-activedescendant');
        activa = -1;
    };

    const marcar = (indice) => {
        activa = indice;
        visibles.forEach((item, posicion) => item.setAttribute('aria-selected', String(posicion === activa)));

        if (visibles[activa]) {
            entrada.setAttribute('aria-activedescendant', visibles[activa].id);
            visibles[activa].scrollIntoView({ block: 'nearest' });
        }
    };

    const elegir = (valor) => {
        const cambio = select.value !== valor;
        select.value = valor;
        cerrar();
        aviso.hidden = true;
        sincronizar();

        if (cambio) {
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };

    const abrir = (termino = '') => {
        if (select.disabled) {
            return;
        }

        const buscado = normalizar(termino);
        const halladas = opciones().filter((opcion) => {
            if (buscado === '') {
                return true;
            }

            const grupo = opcion.parentElement.tagName === 'OPTGROUP' ? opcion.parentElement.label : '';

            return opcion.value !== '' && coincide(normalizar(`${opcion.textContent} ${opcion.dataset.buscar ?? ''} ${grupo}`), buscado);
        });

        const items = halladas.slice(0, MAXIMO_OPCIONES).map((opcion, posicion) => {
            const item = crear('li', 'min-h-10 cursor-pointer content-center rounded-lg px-3 py-2 text-on-surface hover:bg-surface-container-low aria-selected:bg-secondary-container aria-selected:text-on-secondary-container', opcion.textContent.trim());
            item.id = `${idLista}-${posicion}`;
            item.setAttribute('role', 'option');
            item.dataset.valor = opcion.value;

            return item;
        });

        visibles = [...items];

        if (halladas.length === 0) {
            items.push(crear('li', 'px-3 py-2 text-on-surface-variant', 'Sin resultados'));
        } else if (halladas.length > MAXIMO_OPCIONES) {
            items.push(crear('li', 'px-3 py-2 text-xs text-on-surface-variant', `Hay ${halladas.length}: escribe para acotar.`));
        }

        lista.replaceChildren(...items);
        lista.hidden = false;
        entrada.setAttribute('aria-expanded', 'true');
        marcar(buscado === '' ? visibles.findIndex((item) => item.dataset.valor === select.value) : 0);
    };

    entrada.addEventListener('focus', () => entrada.select());
    entrada.addEventListener('click', () => abrir());
    entrada.addEventListener('input', (evento) => {
        // La escritura es solo búsqueda: no debe contar como cambio del formulario.
        evento.stopPropagation();
        abrir(entrada.value);
    });
    entrada.addEventListener('change', (evento) => evento.stopPropagation());
    entrada.addEventListener('keydown', (evento) => {
        if (evento.key === 'ArrowDown' || evento.key === 'ArrowUp') {
            evento.preventDefault();

            if (lista.hidden) {
                abrir();

                return;
            }

            const paso = evento.key === 'ArrowDown' ? 1 : -1;
            marcar((activa + paso + visibles.length) % Math.max(visibles.length, 1));
        } else if (evento.key === 'Enter' && !lista.hidden) {
            evento.preventDefault();

            if (visibles[activa]) {
                elegir(visibles[activa].dataset.valor);
            }
        } else if (evento.key === 'Escape' && !lista.hidden) {
            evento.preventDefault();
            cerrar();
            sincronizar();
        }
    });
    entrada.addEventListener('blur', () => {
        // Borrar el texto a propósito deja la selección vacía.
        if (entrada.value.trim() === '' && select.value !== '' && opciones().some((opcion) => opcion.value === '')) {
            elegir('');
        }

        cerrar();
        sincronizar();
    });
    // Evita que el clic en la lista quite el foco antes de elegir.
    lista.addEventListener('mousedown', (evento) => evento.preventDefault());
    lista.addEventListener('click', (evento) => {
        const item = evento.target.closest('[data-valor]');

        if (item) {
            evento.preventDefault();
            elegir(item.dataset.valor);
        }
    });

    select.addEventListener('change', sincronizar);
    select.addEventListener('invalid', (evento) => {
        evento.preventDefault();
        aviso.textContent = 'Elige una opción de la lista.';
        aviso.hidden = false;
        entrada.setAttribute('aria-invalid', 'true');
        entrada.focus();
    });

    // Otros scripts asignan `select.value` sin lanzar eventos.
    const nativo = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    Object.defineProperty(select, 'value', {
        configurable: true,
        get() {
            return nativo.get.call(select);
        },
        set(valor) {
            nativo.set.call(select, valor);
            sincronizar();
        },
    });

    const observador = new MutationObserver(sincronizar);
    observador.observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'aria-invalid'] });
    sincronizar();
}

/** Panel «Más» de las píldoras: busca dentro de la lista completa. */
const filtroFilas = () => ({
    filtrar() {
        const valor = (nombre) => this.$root.querySelector(`[data-filtro="${nombre}"]`)?.value ?? '';
        const termino = normalizar(valor('texto'));
        const categoria = valor('categoria');
        const stock = valor('stock');
        let halladas = 0;

        this.$root.querySelectorAll('[data-fila]').forEach((fila) => {
            const visible = (termino === '' || coincide(normalizar(fila.dataset.texto), termino))
                && (categoria === '' || fila.dataset.categoria === categoria)
                && (stock === '' || fila.dataset.stock === stock);

            fila.hidden = !visible;
            halladas += visible ? 1 : 0;
        });

        this.$refs.vacio.hidden = halladas > 0;
    },
});

const pildorasMas = () => ({
    filtrar(event) {
        const termino = normalizar(event.target.value);
        let hallados = 0;

        this.$root.querySelectorAll('[data-opcion]').forEach((item) => {
            const visible = termino === '' || coincide(normalizar(item.dataset.opcion), termino);
            item.hidden = !visible;
            hallados += visible ? 1 : 0;
        });

        this.$refs.vacio.hidden = hallados > 0;
    },

    cerrar() {
        this.$refs.mas?.removeAttribute('open');
    },
});

const selectorServicios = () => ({
    categoria: '',
    todos: false,

    init() {
        this.filas = [...this.$root.querySelectorAll('[data-servicio]')];
        this.$refs.herramientas.hidden = false;
        this.$refs.lista.classList.add('max-h-96', 'overflow-y-auto', 'p-1');
        this.$root.addEventListener('change', () => this.pintar());
        this.pintar();
    },

    casilla(fila) {
        return fila.querySelector('input[type="checkbox"]');
    },

    filtrar() {
        this.pintar();
    },

    elegirCategoria(event) {
        this.categoria = event.currentTarget.dataset.categoria;
        this.$root.querySelectorAll('button[data-categoria]').forEach((boton) => {
            boton.setAttribute('aria-pressed', String(boton === event.currentTarget));
        });
        this.pintar();
    },

    verCategorias(event) {
        this.$root.querySelectorAll('[data-categoria-extra]').forEach((boton) => { boton.hidden = false; });
        event.currentTarget.hidden = true;
    },

    verTodos() {
        this.todos = !this.todos;
        this.pintar();
    },

    pintar() {
        const termino = normalizar(this.$refs.buscar.value);
        const acotado = termino !== '' || this.categoria !== '';
        let visibles = 0;

        this.filas.forEach((fila) => {
            const marcada = this.casilla(fila).checked;
            const pasa = acotado
                ? (this.categoria === '' || fila.dataset.categoria === this.categoria)
                    && (termino === '' || coincide(normalizar(fila.dataset.texto), termino))
                : this.todos || marcada || fila.dataset.frecuente !== undefined;
            fila.hidden = !pasa;
            visibles += pasa ? 1 : 0;
        });

        this.$refs.vacio.hidden = visibles > 0;
        this.$refs.conteo.textContent = acotado
            ? `${visibles} ${visibles === 1 ? 'servicio encontrado' : 'servicios encontrados'}`
            : (this.todos ? `${this.filas.length} servicios` : 'Los más usados y los que ya elegiste');
        this.$refs.verTodos.hidden = acotado || this.filas.every((fila) => fila.dataset.frecuente !== undefined);
        this.$refs.verTodos.textContent = this.todos ? 'Ver solo los más usados' : `Ver los ${this.filas.length} servicios`;
        this.pintarElegidos();
    },

    pintarElegidos() {
        const elegidas = this.filas.filter((fila) => this.casilla(fila).checked);
        const chips = elegidas.map((fila) => {
            const item = crear('li');
            const boton = crear('button', 'inline-flex min-h-10 items-center gap-1 rounded-full bg-primary-container px-4 text-sm font-semibold text-on-primary', fila.dataset.nombre);
            const icono = dibujar('m13 13 22 22m0-22L13 35', 'icono text-base');
            boton.type = 'button';
            boton.setAttribute('aria-label', `Quitar ${fila.dataset.nombre}`);
            boton.append(icono);
            boton.addEventListener('click', () => {
                const casilla = this.casilla(fila);
                casilla.checked = false;
                casilla.dispatchEvent(new Event('change', { bubbles: true }));
            });
            item.append(boton);

            return item;
        });
        const minutos = elegidas.reduce((total, fila) => total + Number(fila.dataset.duracion || 0), 0);
        const precio = elegidas.reduce((total, fila) => total + Number(fila.dataset.precio || 0), 0);

        this.$refs.chips.replaceChildren(...chips);
        this.$refs.totales.textContent = elegidas.length === 0
            ? 'Sin servicios elegidos'
            : `${elegidas.length} ${elegidas.length === 1 ? 'servicio' : 'servicios'} · ${minutos} min · ${MONEDA.format(precio)}`;
    },
});

/**
 * Captura por pasos en un solo formulario, únicamente desde `lg`. Los elementos con
 * `data-paso="n"` se muestran de uno en uno; en móvil la clase `paso-oculto` no hace nada,
 * así que la página se ve completa como siempre.
 */
const asistentePasos = () => ({
    paso: 1,
    caducaDesde: null,

    init() {
        this.consulta = window.matchMedia('(min-width: 60rem)');
        this.total = Math.max(...[...this.$root.querySelectorAll('[data-ir]')].map((boton) => Number(boton.dataset.ir)));
        this.$root.querySelectorAll('[data-asistente]').forEach((elemento) => { elemento.hidden = false; });
        this.$root.dataset.guiado = '';

        const conError = this.$root.querySelector('[data-paso] [aria-invalid="true"], [data-paso] [id$="-error"]');
        this.paso = Number(conError?.closest('[data-paso]').dataset.paso ?? this.$root.dataset.inicial ?? 1);

        this.$root.addEventListener('input', () => this.actualizar());
        this.$root.addEventListener('change', (evento) => this.alCambiar(evento));
        this.$root.addEventListener('keydown', (evento) => this.alTeclear(evento));
        // Un campo inválido en un paso oculto bloquearía el envío sin mensaje: se abre su paso.
        this.$root.addEventListener('invalid', (evento) => {
            const contenedor = evento.target.closest('[data-paso]');

            if (contenedor && this.consulta.matches && !this.abriendo) {
                this.abriendo = true;
                this.paso = Number(contenedor.dataset.paso);
                this.pintar();
                window.setTimeout(() => { this.abriendo = false; }, 0);
            }
        }, true);

        // Los valores que otros scripts escriben en el resumen se reflejan en la barra de pasos.
        const observados = [...this.$root.querySelectorAll('[data-valor-de]')]
            .map((elemento) => this.$root.querySelector(elemento.dataset.valorDe))
            .filter(Boolean);
        this.observador = new MutationObserver(() => this.actualizar());
        observados.forEach((elemento) => this.observador.observe(elemento, { childList: true, characterData: true, subtree: true }));

        this.pintar();
    },

    destroy() {
        this.observador?.disconnect();
    },

    elementos(paso) {
        return [...this.$root.querySelectorAll(`[data-paso="${paso}"]`)];
    },

    /** Primer problema del paso: un control inválido o una exigencia sin cumplir. */
    problema(paso) {
        for (const elemento of this.elementos(paso)) {
            const control = [...elemento.querySelectorAll('input, select, textarea')]
                .find((campo) => campo.willValidate && !campo.validity.valid);

            if (control) {
                return { control };
            }

            const exigencias = [elemento, ...elemento.querySelectorAll('[data-exige-marcado], [data-exige-existe]')];

            for (const exigencia of exigencias) {
                const marcado = exigencia.dataset.exigeMarcado;
                const existe = exigencia.dataset.exigeExiste;

                if (marcado && !this.$root.querySelector(`input[name="${marcado}"]:checked`)) {
                    return { mensaje: exigencia.dataset.mensaje };
                }

                if (existe && !this.$root.querySelector(existe)) {
                    return { mensaje: exigencia.dataset.mensaje };
                }
            }
        }

        return null;
    },

    /** Último paso al que se puede saltar: el primero que aún tiene algo pendiente. */
    alcanzable() {
        let paso = 1;

        while (paso < this.total && this.elementos(paso + 1).length > 0 && !this.problema(paso)
            && (this.caducaDesde === null || paso + 1 < this.caducaDesde)) {
            paso += 1;
        }

        return paso;
    },

    alCambiar(evento) {
        const caduca = evento.target.closest('[data-caduca]');

        if (caduca) {
            this.caducaDesde = Number(caduca.dataset.caduca);
        }

        const invalida = evento.target.closest('[data-invalida]');

        if (invalida && this.consulta.matches) {
            const destino = this.$root.querySelector(invalida.dataset.invalida);

            if (destino && destino !== evento.target && destino.value !== '') {
                destino.value = '';
                destino.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        this.actualizar();
    },

    alTeclear(evento) {
        const campo = evento.target;

        if (evento.key !== 'Enter' || evento.defaultPrevented || !this.consulta.matches
            || !campo.matches('input:not([type="search"]):not([type="submit"]):not([type="button"])')
            || !campo.closest('[data-paso]') || this.paso >= this.total) {
            return;
        }

        evento.preventDefault();
        this.siguiente();
    },

    ir(event) {
        this.cambiar(Number(event.currentTarget.dataset.ir));
    },

    anterior() {
        this.cambiar(this.paso - 1);
    },

    siguiente() {
        const problema = this.problema(this.paso);

        if (problema) {
            this.$refs.aviso.textContent = problema.mensaje ?? 'Completa los campos marcados para continuar.';
            problema.control?.reportValidity();

            return;
        }

        this.cambiar(this.paso + 1);
    },

    cambiar(paso) {
        this.paso = Math.min(Math.max(paso, 1), this.total);
        this.$refs.aviso.textContent = '';
        this.pintar();

        const titulo = this.elementos(this.paso)[0]?.querySelector('legend, h2, h3');

        if (titulo) {
            titulo.tabIndex = -1;
            titulo.focus({ preventScroll: true });
        }

        this.$root.scrollIntoView({ block: 'start' });
    },

    pintar() {
        this.$root.querySelectorAll('[data-paso]').forEach((elemento) => {
            elemento.classList.toggle('paso-oculto', Number(elemento.dataset.paso) !== this.paso);
        });
        // Contenedores que solo se muestran si alguno de sus pasos está activo.
        this.$root.querySelectorAll('[data-pasos-visible]').forEach((elemento) => {
            elemento.classList.toggle('paso-oculto', !elemento.dataset.pasosVisible.split(' ').includes(String(this.paso)));
        });
        this.actualizar();
    },

    actualizar() {
        const alcanzable = this.alcanzable();

        this.$root.querySelectorAll('[data-ir]').forEach((boton) => {
            const numero = Number(boton.dataset.ir);
            boton.disabled = numero > alcanzable && numero !== this.paso;

            if (numero === this.paso) {
                boton.setAttribute('aria-current', 'step');
            } else {
                boton.removeAttribute('aria-current');
            }
        });
        this.$root.querySelectorAll('[data-valor-de]').forEach((elemento) => {
            const origen = this.$root.querySelector(elemento.dataset.valorDe);
            const numero = Number(elemento.closest('[data-ir]')?.dataset.ir ?? 0);
            const valor = origen?.tagName === 'SELECT'
                ? (origen.value === '' ? '' : origen.selectedOptions[0].textContent)
                : origen?.textContent;
            const texto = origen && (numero === 0 || numero < alcanzable) ? valor.trim() : '';

            if (elemento.textContent !== texto) {
                elemento.textContent = texto;
            }
        });

        if (this.$refs.anterior) {
            this.$refs.anterior.disabled = this.paso === 1;
            this.$refs.siguiente.hidden = this.paso >= this.total || this.elementos(this.paso + 1).length === 0;
        }
    },
});

/**
 * Mejora los `select[data-buscable]` presentes y los que se añadan después (líneas de venta
 * o de compra clonadas de un <template>).
 */
export function activarListasBuscables() {
    const mejorados = new WeakSet();
    const mejorar = (raiz) => {
        const selects = raiz.matches?.('select[data-buscable]') ? [raiz] : raiz.querySelectorAll('select[data-buscable]');

        selects.forEach((select) => {
            if (!mejorados.has(select)) {
                mejorados.add(select);
                mejorarSelect(select);
            }
        });
    };

    mejorar(document);
    new MutationObserver((cambios) => {
        cambios.forEach((cambio) => cambio.addedNodes.forEach((nodo) => {
            if (nodo instanceof Element) {
                mejorar(nodo);
            }
        }));
    }).observe(document.body, { childList: true, subtree: true });
}

/** Muestra un panel a la vez desde `lg`; en móvil todos quedan visibles. */
const pestanas = () => ({
    init() {
        this.$refs.barra.hidden = false;
        const conError = this.$root.querySelector('[data-panel] [aria-invalid="true"]');
        this.mostrar(conError?.closest('[data-panel]').dataset.panel ?? this.$root.dataset.inicial);
    },

    elegir(event) {
        this.mostrar(event.currentTarget.dataset.pestana);
    },

    mostrar(panel) {
        this.$root.querySelectorAll('[data-panel]').forEach((elemento) => {
            elemento.classList.toggle('paso-oculto', elemento.dataset.panel !== panel);
        });
        this.$root.querySelectorAll('[data-pestana]').forEach((boton) => {
            boton.setAttribute('aria-pressed', String(boton.dataset.pestana === panel));
        });
    },
});

export function registrarComponentes(Alpine) {
    Alpine.data('filtroFilas', filtroFilas);
    Alpine.data('pildorasMas', pildorasMas);
    Alpine.data('selectorServicios', selectorServicios);
    Alpine.data('asistentePasos', asistentePasos);
    Alpine.data('pestanas', pestanas);
}
