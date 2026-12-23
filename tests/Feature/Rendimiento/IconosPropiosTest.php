<?php

/**
 * Guarda de los iconos propios: un nombre sin dibujo en `components/marca/icono`
 * se mostraría como la huella de respaldo sin avisar, así que aquí se comparan
 * los nombres que usan las vistas y los menús con los dibujos que existen.
 */

use Illuminate\Support\Facades\File;
use Tests\TestCase;

uses(TestCase::class);

/**
 * @return list<string>
 */
function dibujosDisponibles(): array
{
    preg_match_all("/^        '([a-z0-9_]+)' => /m", File::get(resource_path('views/components/marca/icono.blade.php')), $coincidencias);

    return $coincidencias[1];
}

/**
 * Nombres escritos literalmente en `nombre="…"`, en las claves `icon`/`icono` y en NavegacionService.
 *
 * @return list<string>
 */
function iconosPedidos(): array
{
    $pedidos = [];

    foreach (File::allFiles(resource_path('views')) as $archivo) {
        $contenido = $archivo->getContents();

        preg_match_all('/<x-marca\.icono\s+nombre="([^"]+)"/', $contenido, $literales);
        preg_match_all("/'(?:icon|icono|dibujo)'\\s*=>\\s*'([a-z0-9_]+)'/", $contenido, $claves);

        array_push($pedidos, ...$literales[1], ...$claves[1]);
    }

    preg_match_all(
        "/->(?:enlace\\('[^']+', '[^']+', '[^']+'|grupo\\('[^']+', '[^']+'), '([a-z0-9_]+)'/",
        File::get(app_path('Services/NavegacionService.php')),
        $menus,
    );

    array_push($pedidos, ...$menus[1]);

    return array_values(array_unique($pedidos));
}

it('tiene un dibujo propio para cada icono que piden las vistas y los menús', function (): void {
    expect(iconosPedidos())->not->toBeEmpty()
        ->and(array_values(array_diff(iconosPedidos(), dibujosDisponibles())))->toBe([]);
});

it('no usa la fuente Material Symbols en ninguna vista', function (): void {
    $conFuente = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($archivo): bool => str_contains($archivo->getContents(), 'material-symbols'))
        ->map->getRelativePathname()
        ->values()
        ->all();

    expect($conFuente)->toBe([]);
});
