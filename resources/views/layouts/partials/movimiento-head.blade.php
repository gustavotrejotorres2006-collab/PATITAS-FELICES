{{--
    Movimiento de los paneles con sidebar (portal del personal y /mi-cuenta), ver
    resources/js/movimiento-portal.js. Se decide antes de pintar para que el
    preloader, la cascada y la entrada del <main> no parpadeen:

    - html[data-movimiento]: hay movimiento (no se marca con prefers-reduced-motion).
    - html[data-preloader]: primera página de la sesión (sessionStorage).
    - html[data-entrada]: se llegó desde el menú lateral (anunciarNavegacionPortal).
--}}
<script nonce="{{ Vite::cspNonce() }}">
    (function () {
        var raiz = document.documentElement;

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        raiz.dataset.movimiento = 'completo';

        try {
            if (!sessionStorage.getItem('portal-preloader')) {
                sessionStorage.setItem('portal-preloader', '1');
                raiz.dataset.preloader = 'si';
            } else if (sessionStorage.getItem('portal-transicion')) {
                raiz.dataset.entrada = 'si';
            }

            sessionStorage.removeItem('portal-transicion');
        } catch (error) {
            // Sin sessionStorage no hay preloader ni transición entre páginas.
        }
    })();
</script>
