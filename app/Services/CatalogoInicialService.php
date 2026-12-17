<?php

namespace App\Services;

use App\Models\CategoriaProducto;
use App\Models\CategoriaServicio;
use App\Models\DatosEjemploRegistro;
use App\Models\Producto;
use App\Models\Servicio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Carga el catálogo inicial de la clínica (categorías, servicios y productos
 * de tienda) definido en `database/data/catalogo-inicial/catalogo.php` y, si
 * existe `clasificacion.php` en el mismo directorio, los catálogos de
 * clasificación (especies y razas, especialidades, marcas, grupos de
 * categorías y atributos de productos) mediante `CatalogoClasificacionService`.
 *
 * Es idempotente y no destructivo: solo crea lo que falta y nunca modifica,
 * restaura ni borra registros existentes, de modo que los precios y textos
 * que la clínica edite desde el portal se conservan. Un servicio o producto se
 * considera existente si ya hay uno con el mismo código o nombre, incluidos
 * los dados de baja. Los registros marcados como datos de ejemplo no cuentan,
 * para que el catálogo quede completo cuando se borren con
 * `datos-ejemplo:borrar`. Lo que crea este servicio no se marca como dato de
 * ejemplo.
 */
class CatalogoInicialService
{
    public const DIRECTORIO_FOTOS_PUBLICAS = 'productos/catalogo';

    /**
     * Resumen de clasificación cuando el directorio no trae `clasificacion.php`.
     *
     * @var array{especies: int, razas: int, mascotas_vinculadas: int, especialidades: int, marcas: int, grupos: int, productos_clasificados: int}
     */
    private const CLASIFICACION_VACIA = [
        'especies' => 0,
        'razas' => 0,
        'mascotas_vinculadas' => 0,
        'especialidades' => 0,
        'marcas' => 0,
        'grupos' => 0,
        'productos_clasificados' => 0,
    ];

    public function __construct(
        private AuditoriaService $auditoriaService,
        private CatalogoClasificacionService $catalogoClasificacionService,
        private ?string $directorioCatalogo = null,
    ) {}

    /**
     * Crea las categorías, servicios y productos que falten y copia sus
     * fotografías al disco público. Si algo falla, revierte la transacción y
     * elimina las fotografías copiadas en esta ejecución.
     *
     * @return array{categorias_servicio: int, servicios: int, categorias_productos: int, productos: int, fotos: int, especies: int, razas: int, mascotas_vinculadas: int, especialidades: int, marcas: int, grupos: int, productos_clasificados: int}
     */
    public function cargar(): array
    {
        $catalogo = $this->leerCatalogo();
        $clasificacion = $this->leerClasificacion();
        $fotosCopiadas = [];

        try {
            return DB::transaction(function () use ($catalogo, $clasificacion, &$fotosCopiadas): array {
                $categoriasServicio = $this->asegurarCategorias(CategoriaServicio::class, $catalogo['categorias_servicio']);
                $categoriasProductos = $this->asegurarCategorias(CategoriaProducto::class, $catalogo['categorias_productos']);

                $servicios = $this->crearServicios($catalogo['servicios'], $categoriasServicio['modelos']);
                $productos = $this->crearProductos($catalogo['productos'], $categoriasProductos['modelos'], $fotosCopiadas);

                $resumen = [
                    'categorias_servicio' => $categoriasServicio['creadas'],
                    'servicios' => $servicios,
                    'categorias_productos' => $categoriasProductos['creadas'],
                    'productos' => $productos['creados'],
                    'fotos' => $productos['fotos'],
                    ...($clasificacion === null
                        ? self::CLASIFICACION_VACIA
                        : $this->catalogoClasificacionService->cargar($clasificacion, $catalogo['productos'])),
                ];

                if (array_sum($resumen) > 0) {
                    $this->registrarAuditoria($resumen);
                }

                return $resumen;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($fotosCopiadas);

            throw $exception;
        }
    }

    /**
     * Directorio con `catalogo.php`, `fotos/` y `CREDITOS.md`.
     */
    public function directorioCatalogo(): string
    {
        return $this->directorioCatalogo ?? database_path('data/catalogo-inicial');
    }

    /**
     * @return array{
     *     categorias_servicio: list<string>,
     *     servicios: list<array{codigo: string, categoria: string, nombre: string, descripcion: string, duracion: int, precio: string}>,
     *     categorias_productos: list<string>,
     *     productos: list<array{codigo: string, categoria: string, nombre: string, descripcion: string, unidad: string, costo: string, precio: string, lote: bool, caducidad: bool, foto: string}>
     * }
     */
    private function leerCatalogo(): array
    {
        $ruta = $this->directorioCatalogo().DIRECTORY_SEPARATOR.'catalogo.php';

        if (! is_file($ruta)) {
            throw new RuntimeException('No se encontró el archivo del catálogo inicial: '.$ruta);
        }

        return require $ruta;
    }

    /**
     * Catálogos de clasificación (`clasificacion.php`), opcionales.
     *
     * @return array<string, mixed>|null
     */
    private function leerClasificacion(): ?array
    {
        $ruta = $this->directorioCatalogo().DIRECTORY_SEPARATOR.'clasificacion.php';

        return is_file($ruta) ? require $ruta : null;
    }

    /**
     * Reutiliza las categorías existentes con el mismo nombre (sin distinguir
     * mayúsculas ni acentos, igual que la intercalación de MariaDB) y crea las
     * que falten.
     *
     * @param  class-string<CategoriaServicio|CategoriaProducto>  $modelo
     * @param  list<string>  $nombres
     * @return array{modelos: array<string, Model>, creadas: int}
     */
    private function asegurarCategorias(string $modelo, array $nombres): array
    {
        $existentes = $modelo::query()->get()
            ->keyBy(fn (Model $categoria): string => $this->normalizar((string) $categoria->getAttribute('nombre')));
        $modelos = [];
        $creadas = 0;

        foreach ($nombres as $nombre) {
            $clave = $this->normalizar($nombre);

            if (! $existentes->has($clave)) {
                $existentes->put($clave, $modelo::query()->create(['nombre' => $nombre, 'activo' => true]));
                $creadas++;
            }

            $modelos[$nombre] = $existentes->get($clave);
        }

        return ['modelos' => $modelos, 'creadas' => $creadas];
    }

    /**
     * @param  list<array{codigo: string, categoria: string, nombre: string, descripcion: string, duracion: int, precio: string}>  $servicios
     * @param  array<string, Model>  $categorias
     */
    private function crearServicios(array $servicios, array $categorias): int
    {
        $existentes = $this->clavesExistentes(Servicio::class, 'servicios');
        $creados = 0;

        foreach ($servicios as $datos) {
            if ($this->yaExiste($existentes, $datos['codigo'], $datos['nombre'])) {
                continue;
            }

            Servicio::query()->create([
                'categoria_id' => $categorias[$datos['categoria']]->getKey(),
                'codigo' => $datos['codigo'],
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'],
                'duracion_minutos' => $datos['duracion'],
                'precio' => $datos['precio'],
                'activo' => true,
            ]);
            $creados++;
        }

        return $creados;
    }

    /**
     * Crea los productos que falten, publicados en la tienda y sin
     * existencias (el inventario entra con compras reales).
     *
     * @param  list<array{codigo: string, categoria: string, nombre: string, descripcion: string, unidad: string, costo: string, precio: string, lote: bool, caducidad: bool, foto: string}>  $productos
     * @param  array<string, Model>  $categorias
     * @param  list<string>  $fotosCopiadas
     * @return array{creados: int, fotos: int}
     */
    private function crearProductos(array $productos, array $categorias, array &$fotosCopiadas): array
    {
        $existentes = $this->clavesExistentes(Producto::class, 'productos');
        $creados = 0;
        $fotos = 0;

        foreach ($productos as $datos) {
            if ($this->yaExiste($existentes, $datos['codigo'], $datos['nombre'])) {
                continue;
            }

            $fotoPath = $this->publicarFoto($datos['foto'], $fotosCopiadas);

            Producto::query()->create([
                'categoria_id' => $categorias[$datos['categoria']]->getKey(),
                'codigo' => $datos['codigo'],
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'],
                'unidad_base' => $datos['unidad'],
                'costo_referencia' => $datos['costo'],
                'precio_venta' => $datos['precio'],
                'stock_minimo' => '2.000',
                'venta_publico' => true,
                'uso_interno' => false,
                'maneja_lote' => $datos['lote'],
                'maneja_caducidad' => $datos['caducidad'],
                'estado' => 'activo',
                'publicado_tienda' => true,
                'descripcion_tienda' => $datos['descripcion'],
                'foto_path' => $fotoPath,
            ]);
            $creados++;

            if ($fotoPath !== null) {
                $fotos++;
            }
        }

        return ['creados' => $creados, 'fotos' => $fotos];
    }

    /**
     * Copia la fotografía al disco público si existe en el catálogo. Si ya
     * estaba publicada de una ejecución anterior se reutiliza sin copiarla.
     *
     * @param  list<string>  $fotosCopiadas
     */
    private function publicarFoto(string $archivo, array &$fotosCopiadas): ?string
    {
        $archivo = basename($archivo);
        $origen = $this->directorioCatalogo().DIRECTORY_SEPARATOR.'fotos'.DIRECTORY_SEPARATOR.$archivo;

        if ($archivo === '' || ! is_file($origen)) {
            return null;
        }

        $destino = self::DIRECTORIO_FOTOS_PUBLICAS.'/'.$archivo;
        $disco = Storage::disk('public');

        if ($disco->exists($destino)) {
            return $destino;
        }

        $contenido = file_get_contents($origen);

        if ($contenido === false || ! $disco->put($destino, $contenido, 'public')) {
            throw new RuntimeException('No se pudo copiar la fotografía del catálogo: '.$archivo);
        }

        $fotosCopiadas[] = $destino;

        return $destino;
    }

    /**
     * Códigos y nombres normalizados de los registros existentes, incluidos
     * los dados de baja y excluidos los marcados como datos de ejemplo.
     *
     * @param  class-string<Servicio|Producto>  $modelo
     * @return array{codigos: array<string, true>, nombres: array<string, true>}
     */
    private function clavesExistentes(string $modelo, string $tabla): array
    {
        $idsDeEjemplo = DatosEjemploRegistro::query()
            ->where('tabla', $tabla)
            ->pluck('registro_id')
            ->all();

        $registros = $modelo::query()
            ->withTrashed()
            ->whereNotIn('id', $idsDeEjemplo)
            ->get(['codigo', 'nombre']);

        return [
            'codigos' => $registros->mapWithKeys(fn (Model $registro): array => [$this->normalizar((string) $registro->getAttribute('codigo')) => true])->all(),
            'nombres' => $registros->mapWithKeys(fn (Model $registro): array => [$this->normalizar((string) $registro->getAttribute('nombre')) => true])->all(),
        ];
    }

    /**
     * @param  array{codigos: array<string, true>, nombres: array<string, true>}  $existentes
     */
    private function yaExiste(array $existentes, string $codigo, string $nombre): bool
    {
        return isset($existentes['codigos'][$this->normalizar($codigo)])
            || isset($existentes['nombres'][$this->normalizar($nombre)]);
    }

    private function normalizar(string $valor): string
    {
        return Str::lower(Str::ascii(trim($valor)));
    }

    /**
     * @param  array<string, int>  $resumen
     */
    private function registrarAuditoria(array $resumen): void
    {
        $this->auditoriaService->registrar(
            'catalogo_inicial_cargado',
            'catalogo_inicial',
            null,
            null,
            [
                'entorno' => app()->environment(),
                'fecha' => now()->toIso8601String(),
                'resumen' => $resumen,
            ],
            null,
            null,
            'consola',
        );
    }
}
