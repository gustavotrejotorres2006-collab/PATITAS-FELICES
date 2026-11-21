<?php

/**
 * Guarda de U6: el parcial `layouts/partials/material-symbols.blade.php` limita la
 * fuente de Material Symbols con `icon_names`. Un icono usado en una vista que falte
 * en la lista se mostraría como texto, así que esta prueba compara la lista con los
 * iconos que realmente usan las vistas Blade.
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
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Lista `icon_names` declarada en el parcial, en su orden original.
 *
 * @return list<string>
 */
function iconosDelParcial(): array
{
    $contenido = File::get(resource_path('views/layouts/partials/material-symbols.blade.php'));

    expect(preg_match('/[?&]icon_names=([^&"]+)/', $contenido, $coincidencia))->toBe(1);

    return explode(',', $coincidencia[1]);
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

    ksort($iconos);

    return ['iconos' => $iconos, 'sinResolver' => $sinResolver];
}

it('declara en icon_names todos los iconos que usan las vistas', function (): void {
    ['iconos' => $iconos, 'sinResolver' => $sinResolver] = iconosUsadosEnVistas();

    expect($sinResolver)->toBe([])
        ->and($iconos)->not->toBeEmpty()
        ->and(array_values(array_diff(array_keys($iconos), iconosDelParcial())))->toBe([]);
});

it('mantiene icon_names en orden alfabético y sin duplicados', function (): void {
    $parcial = iconosDelParcial();
    $ordenada = $parcial;
    sort($ordenada, SORT_STRING);

    expect($parcial)->toBe($ordenada)
        ->and($parcial)->toBe(array_values(array_unique($parcial)));
});

it('no declara en icon_names iconos que ninguna vista usa', function (): void {
    $usados = array_keys(iconosUsadosEnVistas()['iconos']);

    expect(array_values(array_diff(iconosDelParcial(), $usados)))->toBe([]);
});

it('carga la fuente recortada en los layouts público y del portal', function (): void {
    $enlace = 'icon_names='.implode(',', iconosDelParcial()).'&display=swap';

    $this->get(route('login'))->assertOk()->assertSee($enlace, false);
    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.dashboard'))
        ->assertOk()
        ->assertSee($enlace, false);
});
