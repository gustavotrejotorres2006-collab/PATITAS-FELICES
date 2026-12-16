<?php

namespace App\Services;

use App\Models\CategoriaProducto;
use App\Models\CategoriaServicio;
use App\Models\DatosEjemploRegistro;
use App\Models\Especialidad;
use App\Models\Especie;
use App\Models\Marca;
use App\Models\Mascota;
use App\Models\Producto;
use App\Models\Raza;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Carga los catálogos de clasificación (`clasificacion.php`): especies y
 * razas, especialidades, marcas, agrupación en dos niveles de las categorías
 * de servicio y de producto, y los atributos filtrables de los productos del
 * catálogo inicial.
 *
 * Igual que `CatalogoInicialService`, es idempotente y no pisa ediciones de
 * la clínica: crea lo que falta, rellena solo valores vacíos (marca,
 * contenido, etapa de vida, tamaño, especies de destino, grupo de una
 * categoría sin grupo) y mueve un producto de categoría solo si sigue en la
 * categoría de origen indicada. Se ejecuta dentro de la transacción de
 * `CatalogoInicialService::cargar()`.
 */
class CatalogoClasificacionService
{
    /**
     * @param  array{
     *     especies: list<array{clave: string, nombre: string, mestizo: string|null, razas: list<string>}>,
     *     especialidades: list<array{nombre: string, descripcion: string}>,
     *     marcas: list<string>,
     *     grupos_servicio: array<string, list<string>>,
     *     grupos_productos: array<string, list<string>>,
     *     recategorizar: array<string, string>
     * }  $clasificacion
     * @param  list<array<string, mixed>>  $productos  Productos de `catalogo.php` con sus atributos.
     * @return array{especies: int, razas: int, mascotas_vinculadas: int, especialidades: int, marcas: int, grupos: int, productos_clasificados: int}
     */
    public function cargar(array $clasificacion, array $productos): array
    {
        $especies = $this->asegurarEspecies($clasificacion['especies']);

        return [
            'especies' => $especies['especies'],
            'razas' => $especies['razas'],
            'mascotas_vinculadas' => $this->vincularMascotas(),
            'especialidades' => $this->asegurarEspecialidades($clasificacion['especialidades']),
            'marcas' => $this->asegurarMarcas($clasificacion['marcas']),
            'grupos' => $this->agrupar(CategoriaServicio::class, $clasificacion['grupos_servicio'])
                + $this->agrupar(CategoriaProducto::class, $clasificacion['grupos_productos']),
            'productos_clasificados' => $this->clasificarProductos($productos, $clasificacion['recategorizar']),
        ];
    }

    /**
     * Crea las especies y razas que falten. Una especie creada por la
     * migración a partir del texto existente (nombre igual a la clave con
     * mayúscula inicial y orden 0) recibe el nombre y el orden del catálogo.
     *
     * @param  list<array{clave: string, nombre: string, mestizo: string|null, razas: list<string>}>  $catalogo
     * @return array{especies: int, razas: int}
     */
    private function asegurarEspecies(array $catalogo): array
    {
        $existentes = Especie::query()->with('razas:id,especie_id,nombre')->get()->keyBy('clave');
        $especiesCreadas = 0;
        $razasCreadas = 0;

        foreach ($catalogo as $posicion => $datos) {
            $orden = ($posicion + 1) * 10;
            $especie = $existentes->get($datos['clave']);

            if ($especie === null) {
                $especie = Especie::query()->create([
                    'clave' => $datos['clave'],
                    'nombre' => $datos['nombre'],
                    'orden' => $orden,
                    'activo' => true,
                ]);
                $especie->setRelation('razas', new Collection);
                $especiesCreadas++;
            } elseif ($especie->orden === 0 && $especie->nombre === Str::ucfirst($especie->clave)) {
                $especie->update(['nombre' => $datos['nombre'], 'orden' => $orden]);
            }

            $razasCreadas += $this->asegurarRazas($especie, $datos);
        }

        return ['especies' => $especiesCreadas, 'razas' => $razasCreadas];
    }

    /**
     * Crea las razas que falten de una especie: primero la opción de mestizo
     * (si aplica), después las razas en orden alfabético y al final «Otra
     * raza».
     *
     * @param  array{clave: string, nombre: string, mestizo: string|null, razas: list<string>}  $datos
     */
    private function asegurarRazas(Especie $especie, array $datos): int
    {
        $razas = collect($datos['razas'])
            ->sort(fn (string $a, string $b): int => strcmp(Str::ascii($a), Str::ascii($b)))
            ->map(fn (string $nombre): array => ['nombre' => $nombre, 'tipo' => Raza::TIPO_RAZA, 'orden' => 100]);

        if ($datos['mestizo'] !== null) {
            $razas->prepend(['nombre' => $datos['mestizo'], 'tipo' => Raza::TIPO_MESTIZO, 'orden' => 10]);
        }

        $razas->push(['nombre' => 'Otra raza', 'tipo' => Raza::TIPO_OTRA, 'orden' => 900]);

        $existentes = $especie->razas
            ->mapWithKeys(fn (Raza $raza): array => [Raza::normalizarNombre($raza->nombre) => true])
            ->all();
        $creadas = 0;

        foreach ($razas as $raza) {
            if (isset($existentes[Raza::normalizarNombre($raza['nombre'])])) {
                continue;
            }

            $especie->razas()->create([...$raza, 'activo' => true]);
            $existentes[Raza::normalizarNombre($raza['nombre'])] = true;
            $creadas++;
        }

        return $creadas;
    }

    /**
     * Completa `especie_id` y `raza_id` de las mascotas que aún no los tienen
     * cuando su texto coincide con el catálogo. Escribe solo esas columnas,
     * sin alterar `updated_at` ni el resto de la ficha.
     */
    private function vincularMascotas(): int
    {
        $especies = Especie::query()->pluck('id', 'clave');
        $vinculadas = 0;

        Mascota::query()
            ->withTrashed()
            ->where(fn ($query) => $query
                ->whereNull('especie_id')
                ->orWhere(fn ($query) => $query->whereNull('raza_id')->whereNotNull('raza')->where('raza', '!=', '')))
            ->select(['id', 'especie', 'especie_id', 'raza', 'raza_id'])
            ->chunkById(200, function (Collection $mascotas) use ($especies, &$vinculadas): void {
                foreach ($mascotas as $mascota) {
                    $especieId = $mascota->especie_id ?? $especies->get(Especie::normalizarClave($mascota->especie));
                    $razaId = $mascota->raza_id ?? Raza::idPorNombre($especieId, $mascota->raza);

                    if ($especieId === $mascota->especie_id && $razaId === $mascota->raza_id) {
                        continue;
                    }

                    Mascota::query()->withTrashed()->whereKey($mascota->id)->toBase()
                        ->update(['especie_id' => $especieId, 'raza_id' => $razaId]);
                    $vinculadas++;
                }
            });

        return $vinculadas;
    }

    /**
     * @param  list<array{nombre: string, descripcion: string}>  $especialidades
     */
    private function asegurarEspecialidades(array $especialidades): int
    {
        $existentes = $this->nombresNormalizados(Especialidad::query()->pluck('nombre')->all());
        $creadas = 0;

        foreach ($especialidades as $datos) {
            if (isset($existentes[$this->normalizar($datos['nombre'])])) {
                continue;
            }

            Especialidad::query()->create([...$datos, 'activo' => true]);
            $existentes[$this->normalizar($datos['nombre'])] = true;
            $creadas++;
        }

        return $creadas;
    }

    /**
     * @param  list<string>  $marcas
     */
    private function asegurarMarcas(array $marcas): int
    {
        $existentes = $this->nombresNormalizados(Marca::query()->pluck('nombre')->all());
        $creadas = 0;

        foreach ($marcas as $nombre) {
            if (isset($existentes[$this->normalizar($nombre)])) {
                continue;
            }

            Marca::query()->create(['nombre' => $nombre, 'activo' => true]);
            $existentes[$this->normalizar($nombre)] = true;
            $creadas++;
        }

        return $creadas;
    }

    /**
     * Crea los grupos (categorías raíz) que falten y asigna a cada uno sus
     * subcategorías que aún no tengan grupo. Una subcategoría inexistente se
     * crea ya dentro de su grupo. Devuelve cuántas categorías creó o agrupó.
     *
     * @param  class-string<CategoriaServicio|CategoriaProducto>  $modelo
     * @param  array<string, list<string>>  $grupos
     */
    private function agrupar(string $modelo, array $grupos): int
    {
        $categorias = $modelo::query()->get()
            ->keyBy(fn (Model $categoria): string => $this->normalizar((string) $categoria->getAttribute('nombre')));
        $cambios = 0;
        $ordenGrupo = 0;

        foreach ($grupos as $nombreGrupo => $subcategorias) {
            $ordenGrupo += 10;
            $grupo = $categorias->get($this->normalizar($nombreGrupo));

            if ($grupo === null) {
                $grupo = $modelo::query()->create(['nombre' => $nombreGrupo, 'orden' => $ordenGrupo, 'activo' => true]);
                $categorias->put($this->normalizar($nombreGrupo), $grupo);
                $cambios++;
            }

            foreach ($subcategorias as $posicion => $nombre) {
                $orden = ($posicion + 1) * 10;
                $subcategoria = $categorias->get($this->normalizar($nombre));

                if ($subcategoria === null) {
                    $subcategoria = $modelo::query()->create([
                        'parent_id' => $grupo->getKey(),
                        'nombre' => $nombre,
                        'orden' => $orden,
                        'activo' => true,
                    ]);
                    $categorias->put($this->normalizar($nombre), $subcategoria);
                    $cambios++;

                    continue;
                }

                if ($subcategoria->getAttribute('parent_id') === null && ! $subcategoria->is($grupo)) {
                    $subcategoria->update([
                        'parent_id' => $grupo->getKey(),
                        'orden' => $subcategoria->getAttribute('orden') ?: $orden,
                    ]);
                    $cambios++;
                }
            }
        }

        return $cambios;
    }

    /**
     * Rellena los atributos vacíos de los productos del catálogo (sin contar
     * los marcados como datos de ejemplo) y aplica la recategorización.
     * Devuelve cuántos productos cambiaron.
     *
     * @param  list<array<string, mixed>>  $catalogo
     * @param  array<string, string>  $recategorizar
     */
    private function clasificarProductos(array $catalogo, array $recategorizar): int
    {
        $idsDeEjemplo = DatosEjemploRegistro::query()->where('tabla', 'productos')->pluck('registro_id')->all();
        $productos = Producto::query()
            ->withTrashed()
            ->whereNotIn('id', $idsDeEjemplo)
            ->whereIn('codigo', array_column($catalogo, 'codigo'))
            ->with(['categoria:id,nombre', 'especies:id'])
            ->get()
            ->keyBy('codigo');
        $marcas = Marca::query()->get(['id', 'nombre'])
            ->keyBy(fn (Marca $marca): string => $this->normalizar($marca->nombre));
        $categorias = CategoriaProducto::query()->get(['id', 'nombre'])
            ->keyBy(fn (CategoriaProducto $categoria): string => $this->normalizar($categoria->nombre));
        $especies = Especie::query()->pluck('id', 'clave');
        $clasificados = 0;

        foreach ($catalogo as $datos) {
            $producto = $productos->get($datos['codigo']);

            if ($producto === null) {
                continue;
            }

            $cambios = array_filter([
                'marca_id' => $producto->marca_id === null && isset($datos['marca']) ? $marcas->get($this->normalizar($datos['marca']))?->id : null,
                'contenido' => blank($producto->contenido) ? ($datos['contenido'] ?? null) : null,
                'etapa_vida' => blank($producto->etapa_vida) ? ($datos['etapa_vida'] ?? null) : null,
                'tamano_mascota' => blank($producto->tamano_mascota) ? ($datos['tamano_mascota'] ?? null) : null,
            ], fn (mixed $valor): bool => $valor !== null);

            $origen = $recategorizar[$datos['codigo']] ?? null;

            if ($origen !== null && $this->normalizar((string) $producto->categoria?->nombre) === $this->normalizar($origen)) {
                $destino = $categorias->get($this->normalizar($datos['categoria']));

                if ($destino !== null) {
                    $cambios['categoria_id'] = $destino->id;
                }
            }

            $idsEspecies = collect($datos['especies'] ?? [])->map(fn (string $clave): ?int => $especies->get($clave))->filter()->values();
            $asignarEspecies = $producto->especies->isEmpty() && $idsEspecies->isNotEmpty();

            if ($cambios === [] && ! $asignarEspecies) {
                continue;
            }

            if ($cambios !== []) {
                $producto->update($cambios);
            }

            if ($asignarEspecies) {
                $producto->especies()->attach($idsEspecies->all());
            }

            $clasificados++;
        }

        return $clasificados;
    }

    /**
     * @param  list<string>  $nombres
     * @return array<string, true>
     */
    private function nombresNormalizados(array $nombres): array
    {
        return collect($nombres)->mapWithKeys(fn (string $nombre): array => [$this->normalizar($nombre) => true])->all();
    }

    private function normalizar(string $valor): string
    {
        return Str::lower(Str::ascii(trim($valor)));
    }
}
