/**
 * Regenera resources/fonts/material-symbols-outlined.woff2 a partir de Google Fonts.
 *
 * Lee la lista de iconos de material-symbols.json, la ordena alfabéticamente (requisito
 * de `icon_names`), descarga el CSS del subconjunto, extrae la URL del woff2 y reemplaza
 * el archivo local. No tiene dependencias: usa `fetch` nativo de Node 18+.
 *
 * Uso: npm run iconos:actualizar && npm run build
 */
import { readFile, writeFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const directorio = dirname(fileURLToPath(import.meta.url));
const rutaLista = join(directorio, 'material-symbols.json');
const rutaFuente = join(directorio, 'material-symbols-outlined.woff2');

/** Ejes idénticos a los que usan las vistas: tamaño óptico variable, peso 400, sin relleno. */
const EJES = 'opsz,wght,FILL,GRAD@20..48,400,0,0';

/** Google Fonts solo entrega woff2 a navegadores modernos, por eso se envía un User-Agent de Chrome. */
const USER_AGENT =
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';

async function descargar(url) {
    const respuesta = await fetch(url, { headers: { 'User-Agent': USER_AGENT } });

    if (!respuesta.ok) {
        throw new Error(`La descarga de ${url} respondió ${respuesta.status} ${respuesta.statusText}.`);
    }

    return respuesta;
}

async function principal() {
    const lista = JSON.parse(await readFile(rutaLista, 'utf8'));

    if (!Array.isArray(lista) || lista.length === 0 || !lista.every((icono) => /^[a-z0-9_]+$/.test(icono))) {
        throw new Error('material-symbols.json debe ser un arreglo no vacío de nombres de icono (a-z, 0-9, _).');
    }

    const iconos = [...new Set(lista)].sort();

    if (iconos.join() !== lista.join()) {
        console.warn('Aviso: la lista contenía duplicados o no estaba ordenada; se usará ordenada y sin duplicados.');
    }

    const urlCss =
        'https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:' +
        `${EJES}&icon_names=${iconos.join(',')}&display=swap`;

    console.log(`Descargando el CSS de Google Fonts para ${iconos.length} iconos...`);
    const css = await (await descargar(urlCss)).text();

    const coincidencia = css.match(/src:\s*url\(([^)]+)\)\s*format\(['"]woff2['"]\)/);

    if (!coincidencia) {
        throw new Error('No se encontró la URL del woff2 en el CSS recibido:\n' + css);
    }

    console.log('Descargando la fuente woff2...');
    const fuente = Buffer.from(await (await descargar(coincidencia[1])).arrayBuffer());

    if (fuente.subarray(0, 4).toString('latin1') !== 'wOF2') {
        throw new Error('El archivo descargado no es un woff2 válido.');
    }

    await writeFile(rutaFuente, fuente);

    console.log(`Fuente actualizada: ${rutaFuente} (${(fuente.length / 1024).toFixed(1)} KB).`);
    console.log('Ejecuta ahora `npm run build` para publicar el cambio.');
}

principal().catch((error) => {
    console.error(`Error al actualizar Material Symbols: ${error.message}`);
    process.exitCode = 1;
});
