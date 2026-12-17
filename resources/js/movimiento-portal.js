/**
 * Movimiento del panel administrativo (portal).
 *
 * - Preloader: solo la primera vez en la sesión; el script del <head> del layout decide
 *   si se muestra (`html[data-preloader]`) y aquí se retira a los 800 ms, descubriendo la
 *   página desde la esquina superior izquierda.
 * - Cascada: las tarjetas `[data-bento-card]` entran escalonadas (`x-cascada`).
 * - Contador: `x-contador` cuenta de 0 al valor de `data-contador` conservando el formato
 *   del texto que pintó el servidor (separadores, decimales, prefijos como «$»).
 * - Transición del <main>: solo en navegadores sin View Transitions entre documentos, al
 *   navegar desde el menú lateral el contenido sale y entra con opacidad y desenfoque
 *   (`html[data-entrada]`).
 *
 * Con `prefers-reduced-motion: reduce` el <head> no marca `html[data-movimiento]` y nada
 * de esto se anima. Solo se usan transform, opacity, filter y clip-path (sin reflujo).
 */
const raiz = document.documentElement;
const salidaSuave = 'cubic-bezier(0.22, 1, 0.36, 1)';
const CLAVE_TRANSICION = 'portal-transicion';

/**
 * Indica si el <head> habilitó el movimiento para esta carga.
 *
 * @returns {boolean}
 */
const hayMovimiento = () => raiz.dataset.movimiento === 'completo'
    && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const esperar = (milisegundos) => new Promise((resolver) => {
    window.setTimeout(resolver, milisegundos);
});

/**
 * Retira el preloader (si se mostró) y resuelve cuando la página ya está a la vista,
 * para que la cascada y los contadores no corran detrás de la pantalla de carga.
 *
 * @returns {Promise<void>}
 */
const revelarPagina = () => {
    const preloader = document.querySelector('[data-preloader-portal]');

    if (raiz.dataset.preloader !== 'si' || !preloader) {
        return Promise.resolve();
    }

    if (!hayMovimiento()) {
        delete raiz.dataset.preloader;

        return Promise.resolve();
    }

    // Mientras el preloader tapa la página, su contenido no recibe foco ni clics.
    const contenido = document.querySelectorAll('[data-oculto-por-preloader]');

    contenido.forEach((elemento) => { elemento.inert = true; });

    // Los 800 ms se cuentan desde el inicio de la navegación, no desde que cargó este módulo.
    return esperar(Math.max(0, 800 - performance.now())).then(() => {
        const salida = preloader.animate([
            { clipPath: 'circle(150% at 100% 100%)', opacity: 1 },
            { clipPath: 'circle(0% at 100% 100%)', opacity: 0 },
        ], { duration: 700, easing: 'cubic-bezier(0.65, 0, 0.35, 1)', fill: 'forwards' });

        // El contenido vuelve a recibir foco cuando el preloader ya no tapa nada.
        const liberar = () => {
            contenido.forEach((elemento) => { elemento.inert = false; });
            delete raiz.dataset.preloader;
        };

        salida.finished.then(() => {
            liberar();
            salida.cancel();
        }).catch(liberar);

        // La cascada arranca cuando ya se descubrió parte del contenido.
        return esperar(250);
    });
};

const paginaRevelada = revelarPagina();

/**
 * Entrada del <main> tras navegar desde el menú lateral.
 */
const animarEntradaMain = () => {
    const main = document.getElementById('contenido');

    if (raiz.dataset.entrada !== 'si' || !main) {
        return;
    }

    delete raiz.dataset.entrada;

    if (!hayMovimiento()) {
        return;
    }

    // `fill: backwards` mantiene el estado inicial sin dejar el filtro puesto al terminar
    // (un `filter` permanente cambiaría el bloque contenedor de los `position: fixed`).
    main.animate([
        { opacity: 0, filter: 'blur(4px)' },
        { opacity: 1, filter: 'blur(0)' },
    ], { duration: 300, easing: 'ease-out', fill: 'backwards' });
};

/**
 * Salida del <main> antes de cargar otra sección desde el menú lateral; la página
 * destino completa la transición con la entrada.
 */
export function anunciarNavegacionPortal() {
    if (!hayMovimiento()) {
        return;
    }

    try {
        sessionStorage.setItem(CLAVE_TRANSICION, '1');
    } catch (error) {
        return;
    }

    document.getElementById('contenido')?.animate([
        { opacity: 1, filter: 'blur(0)' },
        { opacity: 0, filter: 'blur(4px)' },
    ], { duration: 240, easing: 'ease-in', fill: 'forwards' });
}

/**
 * Descompone el texto pintado por el servidor en prefijo, número y sufijo para
 * reproducir su formato durante la cuenta.
 *
 * @param {string} texto
 * @returns {{prefijo: string, sufijo: string, decimales: number, agrupado: boolean}|null}
 */
const leerFormato = (texto) => {
    const coincidencia = texto.match(/^(\D*?)(-?\d[\d,]*(?:\.(\d+))?)(\D*)$/);

    if (!coincidencia) {
        return null;
    }

    return {
        prefijo: coincidencia[1],
        sufijo: coincidencia[4],
        decimales: coincidencia[3]?.length ?? 0,
        agrupado: coincidencia[2].includes(','),
    };
};

/**
 * easeOutExpo: arranca rápido y se asienta suave en el valor final.
 *
 * @param {number} t
 * @returns {number}
 */
const easeOutExpo = (t) => (t >= 1 ? 1 : 1 - 2 ** (-10 * t));

/**
 * Pone el contador en 0 y devuelve la función que cuenta hasta el valor final en 900 ms;
 * al terminar deja el texto original exacto. Devuelve null si no hay nada que contar.
 *
 * @param {HTMLElement} el
 * @returns {(() => void)|null}
 */
const prepararContador = (el) => {
    const textoFinal = el.textContent.trim();
    const valorFinal = Number.parseFloat(el.dataset.contador);
    const formato = leerFormato(textoFinal);

    if (!formato || !Number.isFinite(valorFinal) || valorFinal === 0) {
        return null;
    }

    const numero = new Intl.NumberFormat('es-MX', {
        minimumFractionDigits: formato.decimales,
        maximumFractionDigits: formato.decimales,
        useGrouping: formato.agrupado,
    });
    /*
     * Los lectores de pantalla siempre leen el valor final: el número que cuenta va en un
     * <span aria-hidden> y el valor del servidor en un <span class="sr-only">. Al terminar
     * se devuelve el texto original como un solo nodo.
     */
    const animado = document.createElement('span');
    const accesible = document.createElement('span');

    animado.setAttribute('aria-hidden', 'true');
    accesible.className = 'sr-only';
    accesible.textContent = textoFinal;

    const pintar = (valor) => {
        animado.textContent = `${formato.prefijo}${numero.format(valor)}${formato.sufijo}`;
    };
    const duracion = 900;
    let inicio = null;

    // Se pinta 0 de inmediato para que el valor final no se vea antes de empezar la cuenta.
    pintar(0);
    el.replaceChildren(animado, accesible);

    const paso = (ahora) => {
        inicio ??= ahora;
        const avance = Math.min(1, (ahora - inicio) / duracion);

        if (avance < 1) {
            pintar(valorFinal * easeOutExpo(avance));
            window.requestAnimationFrame(paso);
        } else {
            el.textContent = textoFinal;
        }
    };

    return () => window.requestAnimationFrame(paso);
};

/**
 * Registra las directivas de movimiento del portal y la entrada del <main>.
 *
 * @param {import('alpinejs').Alpine} Alpine
 */
export function registrarMovimientoPortal(Alpine) {
    /*
     * x-contador: el valor crudo va en `data-contador` y el texto visible ya viene
     * formateado del servidor. Empieza cuando la página está a la vista y el elemento
     * entra en pantalla.
     */
    Alpine.directive('contador', (el, _, { cleanup }) => {
        if (!hayMovimiento()) {
            return;
        }

        const contar = prepararContador(el);
        let observador = null;

        if (!contar) {
            return;
        }

        paginaRevelada.then(() => {
            observador = new IntersectionObserver((entradas) => {
                if (entradas.some((entrada) => entrada.isIntersecting)) {
                    observador.disconnect();
                    contar();
                }
            });
            observador.observe(el);
        });

        cleanup(() => observador?.disconnect());
    });

    /*
     * x-cascada: los hijos `[data-bento-card]` suben 1rem y aparecen escalonados 60 ms.
     * Se anima `transform`, no `translate`: el hover de la tarjeta usa la propiedad
     * individual `translate` y ambas se suman sin pisarse.
     */
    Alpine.directive('cascada', (el) => {
        const tarjetas = [...el.querySelectorAll('[data-bento-card]')];

        if (!hayMovimiento()) {
            tarjetas.forEach((tarjeta) => { tarjeta.dataset.revelado = ''; });

            return;
        }

        paginaRevelada.then(() => {
            tarjetas.forEach((tarjeta, indice) => {
                tarjeta.animate([
                    { opacity: 0, transform: 'translateY(1rem)' },
                    { opacity: 1, transform: 'translateY(0)' },
                ], { duration: 550, delay: indice * 60, easing: salidaSuave, fill: 'backwards' });
                tarjeta.dataset.revelado = '';
            });
        });
    });

    animarEntradaMain();

    // Al volver con «Atrás» desde la caché del navegador, el <main> conserva la salida.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            document.getElementById('contenido')?.getAnimations().forEach((animacion) => animacion.cancel());
        }
    });
}
