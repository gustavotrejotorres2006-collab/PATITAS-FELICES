{{--
    Precarga de Material Symbols Outlined compartida por los layouts `portal` y `public`.

    La fuente se sirve localmente (resources/fonts/material-symbols-outlined.woff2, ~8,5 KB)
    y se declara en resources/css/app.css; así ya no se bloquea el renderizado esperando
    la hoja de estilos de Google Fonts. Es un subconjunto que solo contiene los iconos
    listados en resources/fonts/material-symbols.json.

    Al usar un icono nuevo en cualquier vista:
      1. Añádelo a resources/fonts/material-symbols.json.
      2. Ejecuta `npm run iconos:actualizar` (regenera el woff2 desde Google Fonts).
      3. Ejecuta `npm run build`.
    Si no, se mostrará su nombre en texto en lugar del glifo.
--}}
<link rel="preload" as="font" type="font/woff2" crossorigin href="{{ Vite::asset('resources/fonts/material-symbols-outlined.woff2') }}">
