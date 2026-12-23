{{--
    Confirmación previa y protección contra doble envío para operaciones importantes.

    Uso: añade data-confirmacion="Mensaje de la pregunta" a un <form>. Al enviarlo se pide
    confirmación con window.confirm(); si se acepta, los botones de envío se deshabilitan para
    evitar un segundo envío. Es una mejora progresiva: sin JS el formulario se envía igual y el
    backend sigue validando y autorizando la operación.

    Se incluye una sola vez desde layouts.portal y layouts.cliente; usa delegación de
    eventos, por lo que también cubre formularios añadidos después de cargar la página.
--}}
<script nonce="{{ Vite::cspNonce() }}">
    (() => {
        document.addEventListener('submit', (evento) => {
            const formulario = evento.target;

            if (! (formulario instanceof HTMLFormElement) || ! formulario.hasAttribute('data-confirmacion') || evento.defaultPrevented) {
                return;
            }

            if (formulario.dataset.enviando === 'true') {
                evento.preventDefault();
                return;
            }

            const mensaje = formulario.dataset.confirmacion.trim();

            if (mensaje !== '' && ! window.confirm(mensaje)) {
                evento.preventDefault();
                return;
            }

            formulario.dataset.enviando = 'true';
            formulario.setAttribute('aria-busy', 'true');
            formulario.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach((boton) => {
                boton.disabled = true;
            });
        });

        /* Si el navegador restaura la página desde la caché (botón Atrás), reactiva los formularios. */
        window.addEventListener('pageshow', () => {
            document.querySelectorAll('form[data-confirmacion][data-enviando]').forEach((formulario) => {
                delete formulario.dataset.enviando;
                formulario.removeAttribute('aria-busy');
                formulario.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach((boton) => {
                    boton.disabled = false;
                });
            });
        });
    })();
</script>
