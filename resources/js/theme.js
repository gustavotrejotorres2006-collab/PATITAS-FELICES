import Alpine from '@alpinejs/csp';
import { registrarNavegacion } from './navegacion';
import { registrarMovimientoPortal } from './movimiento-portal';
import { registrarFormularios } from './formularios';
import { registrarBuscadores } from './buscadores';
import { registrarAsistente } from './asistente';
import { registrarAvisos } from './avisos';
import { activarListasBuscables, registrarComponentes } from './componentes';

registrarNavegacion(Alpine);
registrarMovimientoPortal(Alpine);
registrarFormularios(Alpine);
registrarBuscadores(Alpine);
registrarComponentes(Alpine);
registrarAsistente(Alpine);
registrarAvisos(Alpine);

const root = document.documentElement;
let transitionTimeout;

Alpine.store('theme', {
    current: root.classList.contains('dark') ? 'dark' : 'light',

    apply(theme, animate = true) {
        this.current = theme === 'light' ? 'light' : 'dark';

        if (animate) {
            root.classList.add('theme-transitioning');
            window.clearTimeout(transitionTimeout);
            transitionTimeout = window.setTimeout(() => root.classList.remove('theme-transitioning'), 400);
        }

        root.classList.toggle('dark', this.current === 'dark');
    },

    toggle() {
        this.apply(this.current === 'dark' ? 'light' : 'dark');
        this.save();
    },

    save() {
        try {
            localStorage.setItem('theme', this.current);
        } catch (error) {
            console.warn('No se pudo guardar la preferencia de tema.', error);
        }
    },
});

Alpine.data('themeToggle', () => ({
    activo: false,
    arrastrado: false,
    inicioX: 0,
    inicioP: 0,

    get isDark() {
        return Alpine.store('theme').current === 'dark';
    },

    // El teclado y los lectores de pantalla activan `click` sin puntero (detail 0).
    clic(event) {
        if (event.detail === 0) {
            Alpine.store('theme').toggle();
        }
    },

    press(event) {
        if (event.button > 0) {
            return;
        }

        this.activo = true;
        this.arrastrado = false;
        this.inicioX = event.clientX;
        this.inicioP = this.isDark ? 0 : 1;
        this.$el.classList.add('is-pressed');
        this.$el.setPointerCapture(event.pointerId);
    },

    move(event) {
        if (!this.activo) {
            return;
        }

        const dx = event.clientX - this.inicioX;

        if (!this.arrastrado && Math.abs(dx) < 6) {
            return;
        }

        if (!this.arrastrado) {
            this.arrastrado = true;
            this.$el.classList.add('is-dragging');
        }

        const avance = Math.min(1, Math.max(0, this.inicioP + dx / 40));
        this.$el.style.setProperty('--p', avance);

        // El tema de la página cambia en vivo al cruzar la mitad del recorrido; se guarda al soltar.
        const tema = avance > 0.5 ? 'light' : 'dark';

        if (tema !== Alpine.store('theme').current) {
            Alpine.store('theme').apply(tema);
        }
    },

    release(event) {
        if (!this.activo) {
            return;
        }

        this.activo = false;

        const el = this.$el;
        const store = Alpine.store('theme');

        el.classList.remove('is-pressed', 'is-dragging');
        el.style.removeProperty('--p');

        if (el.hasPointerCapture(event.pointerId)) {
            el.releasePointerCapture(event.pointerId);
        }

        if (event.type === 'pointercancel') {
            store.apply(this.inicioP === 1 ? 'light' : 'dark');
        } else if (this.arrastrado) {
            store.save();
        } else {
            store.toggle();
        }
    },
}));

Alpine.data('reciboPago', () => ({
    abierto: true,
    estado: 'entrada',
    temporizadores: [],

    init() {
        const sinMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (sinMovimiento) {
            this.estado = 'recibo';
            return;
        }

        this.temporizadores.push(
            window.setTimeout(() => { this.estado = 'circulo'; }, 900),
            window.setTimeout(() => { this.estado = 'recibo'; }, 2100),
        );
    },

    cerrar() {
        this.temporizadores.forEach((id) => window.clearTimeout(id));
        this.abierto = false;
    },
}));

// Un campo inválido dentro de una sección plegada se despliega para mostrar el aviso.
document.addEventListener('invalid', (event) => {
    event.target.closest('details')?.setAttribute('open', '');
}, true);

window.addEventListener('storage', (event) => {
    if (event.key === 'theme' || event.key === null) {
        Alpine.store('theme').apply(event.newValue);
    }
});

Alpine.start();
activarListasBuscables();

// Si una navegación se interrumpe, el navegador rechaza la promesa de la transición; no es un error.
for (const evento of ['pageswap', 'pagereveal']) {
    window.addEventListener(evento, (event) => event.viewTransition?.ready.catch(() => {}));
}
