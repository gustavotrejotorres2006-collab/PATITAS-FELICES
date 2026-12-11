import Alpine from '@alpinejs/csp';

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

        try {
            localStorage.setItem('theme', this.current);
        } catch (error) {
            console.warn('No se pudo guardar la preferencia de tema.', error);
        }
    },
});

Alpine.data('themeToggle', () => ({
    get isDark() {
        return Alpine.store('theme').current === 'dark';
    },

    toggle() {
        Alpine.store('theme').toggle();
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

window.addEventListener('storage', (event) => {
    if (event.key === 'theme' || event.key === null) {
        Alpine.store('theme').apply(event.newValue);
    }
});

Alpine.start();
