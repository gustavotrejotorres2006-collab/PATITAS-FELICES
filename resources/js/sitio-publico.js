/**
 * Movimiento del sitio público de Patitas Felices.
 *
 * - Momento principal: al entrar, un rastro de huellas recorre la tarjeta del
 *   hero mientras el titular se revela por líneas.
 * - Continuidad: desplazamiento suave (Lenis) también en los enlaces internos,
 *   moviendo el foco a la sección destino.
 * - Apoyo: las tarjetas de servicios entran en secuencia una sola vez, la banda
 *   de compromiso se abre con un recorte y, con ratón, la tarjeta del hero se
 *   inclina hacia el puntero y los botones principales son magnéticos.
 *
 * El contenido es visible por defecto: el script en línea del `<head>` marca
 * `html.animaciones` solo cuando hay movimiento permitido, y esa clase se
 * retira si este módulo no llega a ejecutarse (ver `public/home.blade.php`).
 */
import Lenis from 'lenis';
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { SplitText } from 'gsap/SplitText';

gsap.registerPlugin(ScrollTrigger, SplitText);

const raiz = document.documentElement;
const movimientoReducido = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const punteroFino = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
const salidaSuave = 'expo.out';

/**
 * Desplazamiento suave sincronizado con ScrollTrigger y enlaces internos accesibles.
 *
 * @returns {Lenis|null}
 */
function iniciarDesplazamiento() {
    if (movimientoReducido) {
        return null;
    }

    const lenis = new Lenis({ lerp: 0.1, wheelMultiplier: 0.9 });

    lenis.on('scroll', ScrollTrigger.update);
    gsap.ticker.add((tiempo) => lenis.raf(tiempo * 1000));
    gsap.ticker.lagSmoothing(0);

    document.querySelectorAll('a[href^="#"]').forEach((enlace) => {
        const destino = document.querySelector(enlace.getAttribute('href'));

        if (!destino) {
            return;
        }

        enlace.addEventListener('click', (evento) => {
            evento.preventDefault();
            lenis.scrollTo(destino, {
                offset: -16,
                duration: 1.1,
                onComplete: () => {
                    if (!destino.hasAttribute('tabindex')) {
                        destino.setAttribute('tabindex', '-1');
                    }

                    destino.focus({ preventScroll: true });
                },
            });
            history.replaceState(null, '', enlace.getAttribute('href'));
        });
    });

    return lenis;
}

/**
 * Entrada del hero: titular por líneas, texto de apoyo y rastro de huellas.
 */
function animarEntrada() {
    const titular = document.querySelector('[data-animar="titular"]');
    const apoyo = document.querySelectorAll('[data-animar="apoyo"]');
    const tarjeta = document.querySelector('[data-animar="tarjeta-hero"]');
    const huellas = document.querySelectorAll('[data-animar="huella"]');
    const insignia = document.querySelector('[data-animar="insignia"]');
    const foto = document.querySelector('[data-animar="foto"]');
    const lineaDeTiempo = gsap.timeline({ defaults: { ease: salidaSuave } });

    if (titular) {
        // Con `autoSplit` el titular se vuelve a dividir al cargar la fuente o cambiar
        // el ancho; devolver el tween desde `onSplit` permite que SplitText lo
        // recree sobre las líneas nuevas sin perder la entrada.
        SplitText.create(titular, {
            type: 'lines',
            mask: 'lines',
            autoSplit: true,
            onSplit(division) {
                gsap.set(titular, { autoAlpha: 1 });

                return gsap.from(division.lines, { yPercent: 110, duration: 0.9, stagger: 0.09, ease: salidaSuave });
            },
        });
    }

    lineaDeTiempo.to(apoyo, { autoAlpha: 1, y: 0, duration: 0.7, stagger: 0.08 }, 0.35);

    if (tarjeta) {
        lineaDeTiempo.to(tarjeta, { autoAlpha: 1, scale: 1, duration: 0.9 }, 0.15);
    }

    if (foto) {
        // La foto se asienta (de 1.12 a 1) mientras la tarjeta aparece.
        lineaDeTiempo.to(foto, { scale: 1, duration: 1.6 }, 0.15);
    }

    if (insignia) {
        lineaDeTiempo.to(insignia, { autoAlpha: 1, y: 0, duration: 0.8 }, 0.4);
    }

    if (huellas.length > 0) {
        lineaDeTiempo
            .to(huellas, { autoAlpha: 1, scale: 1, duration: 0.35, stagger: 0.12, ease: 'back.out(2)' }, 0.7)
            .to(huellas, { autoAlpha: 0.22, duration: 0.6, stagger: 0.12, ease: 'power1.out' }, 1.05);
    }
}

/**
 * Revelados al desplazarse: lista de servicios y banda de compromiso.
 */
function animarAlDesplazar() {
    document.querySelectorAll('[data-animar="seccion"]').forEach((seccion) => {
        gsap.to(seccion, {
            autoAlpha: 1,
            y: 0,
            duration: 0.8,
            ease: salidaSuave,
            scrollTrigger: { trigger: seccion, start: 'top 85%', once: true },
        });
    });

    document.querySelectorAll('[data-animar="lista"]').forEach((lista) => {
        gsap.to(lista.children, {
            autoAlpha: 1,
            y: 0,
            duration: 0.7,
            ease: salidaSuave,
            stagger: { amount: 0.3 },
            scrollTrigger: { trigger: lista, start: 'top 85%', once: true },
        });
    });

    document.querySelectorAll('[data-animar="banda"]').forEach((banda) => {
        gsap.to(banda, {
            clipPath: 'inset(0% 0% 0% 0% round 1.5rem)',
            duration: 1.1,
            ease: 'expo.inOut',
            scrollTrigger: { trigger: banda, start: 'top 80%', once: true },
        });
    });
}

/**
 * Inclinación de la tarjeta del hero hacia el puntero (solo ratón).
 */
function inclinarTarjeta() {
    const tarjeta = document.querySelector('[data-inclinar]');

    if (!tarjeta || !punteroFino) {
        return;
    }

    const superficie = tarjeta.querySelector('[data-inclinar-superficie]') ?? tarjeta;
    const girarX = gsap.quickTo(superficie, 'rotationX', { duration: 0.6, ease: 'power3.out' });
    const girarY = gsap.quickTo(superficie, 'rotationY', { duration: 0.6, ease: 'power3.out' });

    gsap.set(tarjeta, { perspective: 900 });

    tarjeta.addEventListener('pointermove', (evento) => {
        const caja = tarjeta.getBoundingClientRect();
        const x = (evento.clientX - caja.left) / caja.width - 0.5;
        const y = (evento.clientY - caja.top) / caja.height - 0.5;

        girarY(x * 8);
        girarX(y * -8);
    });

    tarjeta.addEventListener('pointerleave', () => {
        girarX(0);
        girarY(0);
    });
}

/**
 * Botones magnéticos: el contenido se acerca al puntero, el área de clic no se mueve.
 */
function botonesMagneticos() {
    if (!punteroFino) {
        return;
    }

    document.querySelectorAll('[data-magnetico]').forEach((boton) => {
        const contenido = boton.querySelector('[data-magnetico-contenido]') ?? boton;
        const moverX = gsap.quickTo(contenido, 'x', { duration: 0.4, ease: 'power3.out' });
        const moverY = gsap.quickTo(contenido, 'y', { duration: 0.4, ease: 'power3.out' });

        boton.addEventListener('pointermove', (evento) => {
            const caja = boton.getBoundingClientRect();

            moverX((evento.clientX - caja.left - caja.width / 2) * 0.25);
            moverY((evento.clientY - caja.top - caja.height / 2) * 0.35);
        });

        boton.addEventListener('pointerleave', () => {
            moverX(0);
            moverY(0);
        });
    });
}

window.__animacionesListas = true;
iniciarDesplazamiento();

if (raiz.classList.contains('animaciones')) {
    animarEntrada();
    animarAlDesplazar();
    inclinarTarjeta();
    botonesMagneticos();
}
