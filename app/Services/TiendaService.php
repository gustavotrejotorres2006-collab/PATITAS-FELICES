<?php

namespace App\Services;

use App\Models\CategoriaProducto;
use App\Models\Producto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
     * `categoria_id`, `precio_min`, `precio_max`, `disponible`, `orden`
     * (relevancia, precio_asc, precio_desc, novedad) y `por_pagina`.
     *
     * `conteoCategorias` trae el conteo de productos por categoría con los demás
     * filtros aplicados (sin el de categoría), para la barra lateral.
     *
     * @param  array{buscar?: string, categoria_id?: ?int, precio_min?: ?string, precio_max?: ?string, disponible?: bool, orden?: ?string, por_pagina?: int}  $filtros
     * @return array{productos: LengthAwarePaginator<int, Producto>, existencias: array<int, int>, conteoCategorias: BaseCollection<int, array{id: int, nombre: string, total: int}>}
     */
    public function catalogo(array $filtros = []): array
    {
        $productos = $this->publicados()
            ->tap(fn (Builder $query) => $this->aplicarFiltros($query, $filtros))
            ->when($filtros['categoria_id'] ?? null, fn (Builder $query, int $categoriaId) => $query->where('productos.categoria_id', $categoriaId))
            ->with('categoria:id,nombre')
            ->tap(fn (Builder $query) => $this->ordenar($query, $filtros['orden'] ?? null, $filtros['buscar'] ?? ''))
            ->orderBy('productos.nombre')
            ->orderBy('productos.id')
            ->paginate($filtros['por_pagina'] ?? self::PRODUCTOS_POR_PAGINA)
            ->withQueryString();

        return [
            'productos' => $productos,
            'existencias' => $this->reservas->existenciaDisponibleTienda($productos->getCollection()->modelKeys()),
            'conteoCategorias' => $this->conteoPorCategoria($filtros),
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
            ->with('categoria:id,nombre')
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
            ->when($filtros['disponible'] ?? false, fn (Builder $query) => $this->reservas->soloDisponiblesTienda($query));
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
     * Conteo de productos visibles por categoría con los filtros aplicados,
     * excepto el de categoría.
     *
     * @param  array<string, mixed>  $filtros
     * @return BaseCollection<int, array{id: int, nombre: string, total: int}>
     */
    private function conteoPorCategoria(array $filtros): BaseCollection
    {
        $conteos = $this->publicados()
            ->tap(fn (Builder $query) => $this->aplicarFiltros($query, $filtros))
            ->whereNotNull('productos.categoria_id')
            ->groupBy('productos.categoria_id')
            ->selectRaw('productos.categoria_id, COUNT(*) as total')
            ->pluck('total', 'categoria_id');

        if ($conteos->isEmpty()) {
            return collect();
        }

        return CategoriaProducto::query()
            ->whereKey($conteos->keys()->all())
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn (CategoriaProducto $categoria): array => [
                'id' => $categoria->id,
                'nombre' => $categoria->nombre,
                'total' => (int) $conteos->get($categoria->id),
            ])
            ->values();
    }
}
