{{--
    Página de error 500 autónoma: HTML y CSS en línea, sin @vite, sin
    autenticación, sin base de datos ni rutas con nombre, para que pueda
    mostrarse aunque falle cualquiera de esos servicios. Los colores
    reproducen los tokens principales de resources/css/app.css.
--}}
<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>Error del servidor · Patitas Felices</title>
        <style>
            :root {
                color-scheme: light;
                --superficie: #f4f5f7;
                --tarjeta: #ffffff;
                --borde: rgb(228 228 231 / 0.7);
                --primario: #112175;
                --texto: #111840;
                --texto-suave: #454651;
                --secundario: #585798;
                --boton: #2c3a8c;
                --texto-boton: #ffffff;
            }

            /*
             * Misma paleta neutra que el resto del sitio. Esta página no carga
             * Vite (debe funcionar aunque falle todo), así que sigue el tema
             * del sistema operativo en lugar del selector del sitio.
             */
            @media (prefers-color-scheme: dark) {
                :root {
                    color-scheme: dark;
                    --superficie: #0d0f10;
                    --tarjeta: #16181b;
                    --borde: rgb(255 255 255 / 0.1);
                    --primario: #c3ccff;
                    --texto: #e5e5f2;
                    --texto-suave: #c4c6d6;
                    --secundario: #c4c0ff;
                    --boton: #aab7ff;
                    --texto-boton: #111a49;
                }
            }

            * { box-sizing: border-box; }

            body {
                margin: 0;
                min-height: 100vh;
                display: grid;
                place-items: center;
                padding: 1rem;
                background: var(--superficie);
                color: var(--texto);
                font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
                line-height: 1.6;
            }

            main {
                width: 100%;
                max-width: 36rem;
                padding: 2rem 1.5rem;
                border: 1px solid var(--borde);
                border-radius: 1.5rem;
                background: var(--tarjeta);
                text-align: center;
            }

            .codigo {
                margin: 0;
                font-size: 0.875rem;
                font-weight: 700;
                letter-spacing: 0.15em;
                text-transform: uppercase;
                color: var(--secundario);
            }

            h1 {
                margin: 0.75rem 0;
                font-size: clamp(1.75rem, 5vw, 2.25rem);
                line-height: 1.2;
                color: var(--primario);
            }

            p { color: var(--texto-suave); }

            a {
                display: inline-flex;
                align-items: center;
                min-height: 2.75rem;
                margin-top: 0.5rem;
                padding: 0.625rem 1.25rem;
                border-radius: 9999px;
                background: var(--boton);
                color: var(--texto-boton);
                font-weight: 600;
                text-decoration: none;
            }

            a:hover { opacity: 0.9; }

            a:focus-visible {
                outline: 2px solid var(--secundario);
                outline-offset: 2px;
            }
        </style>
    </head>
    <body>
        <main>
            <p class="codigo">Error 500</p>
            <h1>Algo salió mal</h1>
            <p>Ocurrió un problema inesperado en el servidor. Ya quedó registrado; inténtalo de nuevo en unos minutos.</p>
            <p>Si el problema continúa, comunícate con la clínica.</p>
            <a href="/">Volver al inicio</a>
        </main>
    </body>
</html>
