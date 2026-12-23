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
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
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
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="120" height="120" aria-hidden="true">
<svg x="18" y="13" width="30" height="30" viewBox="282 226 128 132">
<g stroke="#1d1f4a" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round">
    <path d="M294 296l2-62 42 28Zm104 0l-2-62-42 28Z" fill="#7a75cc"/>
    <path d="M304 270v-18l14 11Zm84 0v-18l-14 11Z" fill="#f49aa6" stroke="none"/>
    <ellipse cx="346" cy="304" rx="57" ry="48" fill="#7a75cc"/>
    <ellipse cx="325" cy="300" rx="11" ry="13" fill="#ffc857"/>
    <ellipse cx="367" cy="300" rx="11" ry="13" fill="#ffc857"/>
    <path d="M325 292v16m42-16v16" fill="none" stroke-width="6"/>
    <path d="M340 320h12l-6 7Z" fill="#f49aa6" stroke="#f49aa6" stroke-width="3"/>
    <path d="M346 327c-3 7-12 7-14 1m14-1c3 7 12 7 14 1" fill="none"/>
</g>
</svg>
<svg x="-1" y="4" width="37" height="37" viewBox="74 126 244 244">
<g stroke="#1d1f4a" stroke-width="7" stroke-linecap="round" stroke-linejoin="round">
    <ellipse cx="196" cy="214" rx="82" ry="76" fill="#e0975a"/>
    <path d="M196 140c-14 24-18 58-28 86h58c-12-28-16-62-30-86Z" fill="#fdeeda" stroke="none"/>
    <path d="M132 164c-42-10-66 44-50 94 10 30 44 26 52-10l14-62c4-14-2-20-16-22Z" fill="#b86a3c"/>
    <path d="M260 164c42-10 66 44 50 94-10 30-44 26-52-10l-14-62c-4-14 2-20 16-22Z" fill="#b86a3c"/>
    <ellipse cx="196" cy="244" rx="48" ry="35" fill="#fdeeda" stroke="none"/>
    <circle cx="166" cy="206" r="11" fill="#1d1f4a" stroke="none"/>
    <circle cx="226" cy="206" r="11" fill="#1d1f4a" stroke="none"/>
    <circle cx="170" cy="202" r="3.5" fill="#fff" stroke="none"/>
    <circle cx="230" cy="202" r="3.5" fill="#fff" stroke="none"/>
    <path d="M187 261c0 24 19 24 19 0" fill="#f49aa6"/>
    <path d="M181 230c0-10 30-10 30 0 0 8-9 15-15 15s-15-7-15-15Z" fill="#1d1f4a"/>
    <path d="M196 245v11c-6 11-20 10-24 1m24-1c6 11 20 10 24 1" fill="none"/>
</g>
</svg>
</svg>
            <h1>Algo salió mal</h1>
            <p>Ocurrió un problema inesperado en el servidor. Ya quedó registrado; inténtalo de nuevo en unos minutos.</p>
            <p>Si el problema continúa, comunícate con la clínica.</p>
            <a href="/">Volver al inicio</a>
        </main>
    </body>
</html>
