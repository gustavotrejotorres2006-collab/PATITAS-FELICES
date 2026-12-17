<?php

namespace App\Services;

use App\Models\CategoriaProducto;
use App\Models\Especie;
use App\Models\Marca;
use App\Models\Producto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as BaseCollection;

class TiendaService
{
    public const PRODUCTOS_POR_PAGINA = 12;

    /**
     * Columnas en las que busca el texto del catálogo.
     */
    public const COLUMNAS_BUSQUEDA = ['productos.nombre', 'productos.descripcion_tienda', 'productos.codigo'];

    public function __construct(private ReservaInventarioService $reservas) {}

    /**
     * Catálogo publicado, paginado y con existencias que ya descuentan
     * reservas, con filtros opcionales ya validados (`FiltrarTiendaRequest`):
     * `buscar` (nombre, descripción de la tienda o código, sin acentos),
     * `categoria` (slug de raíz, que incluye sus subcategorías, o de
     * subcategoría), `especie` (clave, por el pivote `especie_producto`),
     * `marca` (slug), `etapa` y `tamano` (incluyen los productos marcados
     * «todas»), `precio_min`, `precio_max`, `disponible`, `orden` (relevancia,
     * precio_asc, precio_desc, novedad) y `por_pagina`.
     *
     * `categorias` es el árbol de categorías activas (raíces con
     * `subcategorias`), cada una con `total`: los productos que coinciden con
     * los demás filtros (sin el de categoría). `conteoCategorias` es la misma
     * información plana, solo con las categorías que tienen productos.
     *
     * @param  array{buscar?: string, categoria?: ?string, especie?: ?string, marca?: ?string, etapa?: ?string, tamano?: ?string, precio_min?: ?string, precio_max?: ?string, disponible?: bool, orden?: ?string, por_pagina?: int}  $filtros
     * @return array{productos: LengthAwarePaginator<int, Producto>, existencias: array<int, int>, categorias: Collection<int, CategoriaProducto>, conteoCategorias: BaseCollection<int, array{id: int, nombre: string, slug: string, parent_id: ?int, total: int}>}
     */
    public function catalogo(array $filtros = []): array
    {
        $productos = $this->publicados()
            ->tap(fn (Builder $query) => $this->aplicarFiltros($query, $filtros))
            ->when($filtros['categoria'] ?? null, fn (Builder $query, string $slug) => $this->filtrarCategoria($query, $slug))
            ->with(['categoria:id,parent_id,nombre,slug', 'marca:id,nombre,slug'])
            ->tap(fn (Builder $query) => $this->ordenar($query, $filtros['orden'] ?? null, $filtros['buscar'] ?? ''))
            ->orderBy('productos.nombre')
            ->orderBy('productos.id')
            ->paginate($filtros['por_pagina'] ?? self::PRODUCTOS_POR_PAGINA)
            ->withQueryString();

        $conteos = $this->conteoPorCategoria($filtros);
        $categorias = $this->arbolCategorias($conteos);

        return [
            'productos' => $productos,
            'existencias' => $this->reservas->existenciaDisponibleTienda($productos->getCollection()->modelKeys()),
            'categorias' => $categorias,
            'conteoCategorias' => $this->conteoPlano($categorias),
        ];
    }

    /**
     * Opciones de los filtros de la tienda para la vista: especies y marcas
     * activas y las etapas y tamaños, todas como valor => etiqueta.
     *
     * @return array{especies: array<string, string>, marcas: array<string, string>, etapas: array<string, string>, tamanos: array<string, string>}
     */
    public function opcionesFiltros(): array
    {
        return [
            'especies' => Especie::query()->activas()->ordenadas()->pluck('nombre', 'clave')->all(),
            'marcas' => Marca::query()->activas()->orderBy('nombre')->pluck('nombre', 'slug')->all(),
            'etapas' => Producto::ETIQUETAS_ETAPAS_VIDA,
            'tamanos' => Producto::ETIQUETAS_TAMANOS_MASCOTA,
        ];
    }

    /**
     * Busca un producto que siga publicado y vendible en la tienda.
     *
     * @throws ModelNotFoundException
     */
    public function productoPublicado(Producto $producto): Producto
    {
        return $this->publicados()
            ->whereKey($producto->getKey())
            ->with(['categoria:id,parent_id,nombre,slug', 'categoria.padre:id,nombre,slug', 'marca:id,nombre,slug', 'especies:id,clave,nombre'])
            ->firstOrFail();
    }

    /**
     * Productos publicados del carrito; las claves que ya no son vendibles se excluyen.
     *
     * @param  array<int, int|string>  $productoIds
     * @return Collection<int, Producto>
     */
    public function productosDelCarrito(array $productoIds): Collection
    {
        $ids = collect($productoIds)
            ->map(fn (int|string $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return new Collection;
        }

        return $this->publicados()
            ->whereKey($ids->all())
            ->orderBy('nombre')
            ->orderBy('id')
            ->get();
    }

    /**
     * Existencia disponible para los productos visibles del carrito.
     *
     * @param  array<int, int|string>  $productoIds
     * @return array<int, int>
     */
    public function existenciasDelCarrito(array $productoIds): array
    {
        return $this->reservas->existenciaDisponibleTienda($productoIds);
    }

    /**
     * Productos visibles en la tienda: activos, de venta al público, no de uso
     * interno y publicados. Toda consulta del catálogo parte de aquí.
     *
     * @return Builder<Producto>
     */
    private function publicados(): Builder
    {
        return Producto::query()
            ->where('productos.estado', 'activo')
            ->where('productos.venta_publico', true)
            ->where('productos.uso_interno', false)
            ->where('productos.publicado_tienda', true);
    }

    /**
     * Filtros comunes al listado y al conteo por categoría.
     *
     * @param  Builder<Producto>  $query
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarFiltros(Builder $query, array $filtros): void
    {
        BusquedaTexto::aplicar($query, self::COLUMNAS_BUSQUEDA, $filtros['buscar'] ?? '');

        $query
            ->when($filtros['precio_min'] ?? null, fn (Builder $query, string $minimo) => $query->where('productos.precio_venta', '>=', $minimo))
            ->when($filtros['precio_max'] ?? null, fn (Builder $query, string $maximo) => $query->where('productos.precio_venta', '<=', $maximo))
            ->when($filtros['disponible'] ?? false, fn (Builder $query) => $this->reservas->soloDisponiblesTienda($query))
            ->when($filtros['especie'] ?? null, fn (Builder $query, string $clave) => $query->whereHas(
                'especies',
                fn (Builder $especie) => $especie->where('especies.clave', $clave),
            ))
            ->when($filtros['marca'] ?? null, fn (Builder $query, string $slug) => $query->whereHas(
                'marca',
                fn (Builder $marca) => $marca->where('marcas.slug', $slug),
            ))
            ->when($filtros['etapa'] ?? null, fn (Builder $query, string $etapa) => $query->whereIn('productos.etapa_vida', array_unique([$etapa, 'todas'])))
            ->when($filtros['tamano'] ?? null, fn (Builder $query, string $tamano) => $query->whereIn('productos.tamano_mascota', array_unique([$tamano, 'todas'])));
    }

    /**
     * Limita a una categoría por slug; una raíz incluye sus subcategorías.
     *
     * @param  Builder<Producto>  $query
     */
    private function filtrarCategoria(Builder $query, string $slug): void
    {
        $categoria = CategoriaProducto::query()->where('slug', $slug)->first(['id', 'parent_id']);

        if ($categoria === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $ids = $categoria->parent_id === null
            ? CategoriaProducto::query()->where('parent_id', $categoria->id)->pluck('id')->push($categoria->id)->all()
            : [$categoria->id];

        $query->whereIn('productos.categoria_id', $ids);
    }

    /**
     * Orden del catálogo. La relevancia, con término de búsqueda, pone primero
     * los nombres que empiezan por la primera palabra y luego los que la
     * contienen; sin término equivale al orden alfabético.
     *
     * @param  Builder<Producto>  $query
     */
    private function ordenar(Builder $query, ?string $orden, string $termino): void
    {
        match ($orden) {
            'precio_asc' => $query->orderBy('productos.precio_venta'),
            'precio_desc' => $query->orderByDesc('productos.precio_venta'),
            'novedad' => $query->orderByDesc('productos.created_at'),
            default => $this->ordenarPorRelevancia($query, $termino),
        };
    }

    /**
     * @param  Builder<Producto>  $query
     */
    private function ordenarPorRelevancia(Builder $query, string $termino): void
    {
        $palabra = BusquedaTexto::palabras($termino)[0] ?? null;

        if ($palabra === null) {
            return;
        }

        $nombre = BusquedaTexto::expresion($query, 'productos.nombre');
        $escapada = BusquedaTexto::escaparLike($palabra);

        $query->orderByRaw(
            "CASE WHEN {$nombre} LIKE ? ESCAPE ? THEN 0 WHEN {$nombre} LIKE ? ESCAPE ? THEN 1 ELSE 2 END",
            ["{$escapada}%", '\\', "%{$escapada}%", '\\'],
        );
    }

    /**
     * Conteo de productos visibles por categoría asignada, con los filtros
     * aplicados excepto el de categoría.
     *
     * @param  array<string, mixed>  $filtros
     * @return BaseCollection<int, int>
     */
    private function conteoPorCategoria(array $filtros): BaseCollection
    {
        return $this->publicados()
            ->tap(fn (Builder $query) => $this->aplicarFiltros($query, $filtros))
            ->whereNotNull('productos.categoria_id')
            ->groupBy('productos.categoria_id')
            ->selectRaw('productos.categoria_id, COUNT(*) as total')
            ->pluck('total', 'categoria_id')
            ->map(fn (mixed $total): int => (int) $total);
    }

    /**
     * Árbol de categorías activas con su `total`: la raíz suma lo asignado a
     * ella y a sus subcategorías.
     *
     * @param  BaseCollection<int, int>  $conteos
     * @return Collection<int, CategoriaProducto>
     */
    private function arbolCategorias(BaseCollection $conteos): Collection
    {
        $raices = CategoriaProducto::query()
            ->raices()
            ->where('activo', true)
            ->with(['subcategorias' => fn (HasMany $query) => $query->where('activo', true)->select(['id', 'parent_id', 'nombre', 'slug', 'orden'])])
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get(['id', 'parent_id', 'nombre', 'slug', 'orden']);

        foreach ($raices as $raiz) {
            foreach ($raiz->subcategorias as $subcategoria) {
                $subcategoria->setAttribute('total', $conteos->get($subcategoria->id, 0));
            }

            $raiz->setAttribute('total', $conteos->get($raiz->id, 0) + $raiz->subcategorias->sum('total'));
        }

        return $raices;
    }

    /**
     * Versión plana del árbol, solo con las categorías que tienen productos.
     *
     * @param  Collection<int, CategoriaProducto>  $categorias
     * @return BaseCollection<int, array{id: int, nombre: string, slug: string, parent_id: ?int, total: int}>
     */
    private function conteoPlano(Collection $categorias): BaseCollection
    {
        return $categorias
            ->flatMap(fn (CategoriaProducto $raiz): array => [$raiz, ...$raiz->subcategorias->all()])
            ->filter(fn (CategoriaProducto $categoria): bool => $categoria->total > 0)
            ->map(fn (CategoriaProducto $categoria): array => [
                'id' => $categoria->id,
                'nombre' => $categoria->nombre,
                'slug' => $categoria->slug,
                'parent_id' => $categoria->parent_id,
                'total' => $categoria->total,
            ])
            ->values()
            ->toBase();
    }
}
