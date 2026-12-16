<?php

/**
 * Guarda de U6: la fuente local `resources/fonts/material-symbols-outlined.woff2` es un
 * subconjunto que solo contiene los iconos de `resources/fonts/material-symbols.json`.
 * Un icono usado en una vista que falte en la lista se mostraría como texto, así que
 * esta prueba compara la lista con los iconos que realmente usan las vistas Blade y
 * comprueba que los layouts precargan la fuente local sin depender de Google Fonts.
 *
 * Se consideran usos de icono:
 * - El contenido literal de un elemento con la clase `material-symbols-outlined`, o
 *   los literales de una expresión Blade dentro de él (por ejemplo, un ternario).
 * - Los valores de las claves `'icon' => '…'` de los arreglos que alimentan esos
 *   elementos mediante `{{ $item['icon'] }}`.
 */

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Lista de iconos de `resources/fonts/material-symbols.json`, en su orden original.
 *
 * @return list<string>
 */
function iconosDeLaLista(): array
{
    $lista = File::json(resource_path('fonts/material-symbols.json'));

    expect($lista)->toBeArray()->toBeList()->each->toBeString();

    return $lista;
}

/**
 * Bloques `@font-face` de una hoja CSS con su cuerpo y los bloques `@layer` que los
 * envuelven. Los comentarios se descartan, pero no el contenido de las cadenas, que
 * puede contener `/*` (por ejemplo, la ruta de `@source`).
 *
 * @return list<array{prelude: string, cuerpo: string, capas: list<string>}>
 */
function bloquesFontFaceDe(string $css): array
{
    $css = preg_replace_callback(
        '#(\'[^\']*\'|"[^"]*")|/\*.*?\*/#s',
        fn (array $coincidencia): string => $coincidencia[1] ?? '',
        $css,
    );
    $bloques = [];
    $pila = [];
    $inicioPrelude = 0;
    $longitud = strlen($css);

    for ($i = 0; $i < $longitud; $i++) {
        $caracter = $css[$i];

        if ($caracter === ';') {
            $inicioPrelude = $i + 1;
        } elseif ($caracter === '{') {
            $prelude = trim(substr($css, $inicioPrelude, $i - $inicioPrelude));
            $pila[] = ['prelude' => $prelude, 'inicio' => $i + 1];
            $inicioPrelude = $i + 1;
        } elseif ($caracter === '}') {
            $bloque = array_pop($pila);
            $inicioPrelude = $i + 1;

            if ($bloque !== null && str_starts_with($bloque['prelude'], '@font-face')) {
                $bloques[] = [
                    'prelude' => $bloque['prelude'],
                    'cuerpo' => substr($css, $bloque['inicio'], $i - $bloque['inicio']),
                    'capas' => array_values(array_filter(
                        array_column($pila, 'prelude'),
                        fn (string $prelude): bool => str_starts_with($prelude, '@layer'),
                    )),
                ];
            }
        }
    }

    expect($pila)->toBe([]);

    return $bloques;
}

/**
 * Literales `'nombre_icono'` de una expresión, excluidas las claves de arreglo como
 * `['icon']`. En un ternario solo cuentan las ramas: se descarta la condición, que
 * puede comparar con literales que no son iconos (`$estado === 'activo' ? … : …`).
 *
 * @return list<string>
 */
function iconosLiteralesDe(string $expresion): array
{
    if (preg_match('/^.*?(?<!\?)\?(?![?\-])(.*)$/s', $expresion, $ternario) === 1) {
        $expresion = $ternario[1];
    }

    preg_match_all("/(?<!\[)'([a-z0-9_]+)'(?!\])/", $expresion, $coincidencias);

    return $coincidencias[1];
}

/**
 * Iconos usados en todas las vistas Blade, con la vista donde aparece cada uno.
 *
 * @return array{iconos: array<string, list<string>>, sinResolver: list<string>}
 */
function iconosUsadosEnVistas(): array
{
    $iconos = [];
    $sinResolver = [];

    foreach (File::allFiles(resource_path('views')) as $archivo) {
        if (! str_ends_with($archivo->getFilename(), '.blade.php')) {
            continue;
        }

        $vista = $archivo->getRelativePathname();
        $contenido = $archivo->getContents();

        preg_match_all(
            '/<(\w+)\b[^>]*\bclass="[^"]*\bmaterial-symbols-outlined\b[^"]*"[^>]*>(.*?)<\/\1>/s',
            $contenido,
            $elementos,
        );

        foreach ($elementos[2] as $interior) {
            $interior = trim($interior);

            if (preg_match('/^[a-z0-9_]+$/', $interior) === 1) {
                $iconos[$interior][] = $vista;

                continue;
            }

            if (preg_match('/^\{\{(.+)\}\}$/s', $interior, $expresion) !== 1) {
                $sinResolver[] = "{$vista}: {$interior}";

                continue;
            }

            foreach (iconosLiteralesDe($expresion[1]) as $icono) {
                $iconos[$icono][] = $vista;
            }
        }

        preg_match_all("/'icon'\s*=>\s*([^,\]]+)/", $contenido, $valores);

        foreach ($valores[1] as $valor) {
            foreach (iconosLiteralesDe($valor) as $icono) {
                $iconos[$icono][] = $vista;
            }
        }
    }

    /*
     * Los menús del portal y de /mi-cuenta declaran sus iconos en NavegacionService
     * (cuarto argumento de `enlace()` y tercero de `grupo()`), no en una vista.
     */
    preg_match_all(
        "/->(?:enlace\\('[^']+', '[^']+', '[^']+'|grupo\\('[^']+', '[^']+'), '([a-z0-9_]+)'/",
        File::get(app_path('Services/NavegacionService.php')),
        $enlaces,
    );

    foreach ($enlaces[1] as $icono) {
        $iconos[$icono][] = 'NavegacionService.php';
    }

    ksort($iconos);

    return ['iconos' => $iconos, 'sinResolver' => $sinResolver];
}

it('declara en la lista todos los iconos que usan las vistas', function (): void {
    ['iconos' => $iconos, 'sinResolver' => $sinResolver] = iconosUsadosEnVistas();

    expect($sinResolver)->toBe([])
        ->and($iconos)->not->toBeEmpty()
        ->and(array_values(array_diff(array_keys($iconos), iconosDeLaLista())))->toBe([]);
});

it('mantiene la lista en orden alfabético y sin duplicados', function (): void {
    $lista = iconosDeLaLista();
    $ordenada = $lista;
    sort($ordenada, SORT_STRING);

    expect($lista)->toBe($ordenada)
        ->and($lista)->toBe(array_values(array_unique($lista)));
});

it('no declara en la lista iconos que ninguna vista usa', function (): void {
    $usados = array_keys(iconosUsadosEnVistas()['iconos']);

    expect(array_values(array_diff(iconosDeLaLista(), $usados)))->toBe([]);
});

it('incluye el subconjunto woff2 de la fuente', function (): void {
    $fuente = resource_path('fonts/material-symbols-outlined.woff2');

    expect(File::exists($fuente))->toBeTrue()
        ->and(file_get_contents($fuente, length: 4))->toBe('wOF2');
});

it('declara la fuente en app.css fuera de cualquier @layer', function (): void {
    $bloques = array_values(array_filter(
        bloquesFontFaceDe(File::get(resource_path('css/app.css'))),
        fn (array $bloque): bool => str_contains($bloque['cuerpo'], "'Material Symbols Outlined'"),
    ));

    expect($bloques)->toHaveCount(1)
        ->and($bloques[0]['capas'])->toBe([])
        ->and($bloques[0]['cuerpo'])->toContain("url('../fonts/material-symbols-outlined.woff2')");
});

it('precarga la fuente local en los layouts público y del portal sin usar Google Fonts', function (): void {
    /*
     * Un `public/hot` del servidor de desarrollo de Vite haría que `Vite::asset()` y
     * `@vite` apunten al servidor en lugar de al manifest de `public/build`: se usa un
     * archivo «hot» inexistente para que la prueba no dependa del entorno.
     */
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));

    $ruta = Vite::asset('resources/fonts/material-symbols-outlined.woff2');
    $precarga = '/<link\b(?=[^>]*\brel="preload")(?=[^>]*\bas="font")(?=[^>]*\btype="font\/woff2")'
        .'(?=[^>]*\bhref="'.preg_quote($ruta, '/').'")[^>]*>/';

    expect($ruta)->toContain('/build/assets/material-symbols-outlined-');

    $respuestas = [
        $this->get(route('login')),
        $this->actingAs(UserFactory::new()->administrador()->create())->get(route('portal.dashboard')),
    ];

    foreach ($respuestas as $respuesta) {
        $respuesta->assertOk()
            ->assertDontSee('fonts.googleapis.com', false)
            ->assertDontSee('fonts.gstatic.com', false);

        expect(preg_match($precarga, $respuesta->getContent()))->toBe(1);
    }
});
