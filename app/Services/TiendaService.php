<?php

namespace App\Services;

use App\Models\Producto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class TiendaService
{
    public const PRODUCTOS_POR_PAGINA = 12;

    public function __construct(private ReservaInventarioService $reservas) {}

    /**
     * Catálogo publicado, paginado y con existencias que ya descuentan reservas.
     *
     * @return array{productos: LengthAwarePaginator<int, Producto>, existencias: array<int, int>}
     */
    public function catalogo(): array
    {
        $productos = Producto::query()
            ->where('estado', 'activo')
            ->where('venta_publico', true)
            ->where('uso_interno', false)
            ->where('publicado_tienda', true)
            ->with('categoria:id,nombre')
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate(self::PRODUCTOS_POR_PAGINA)
            ->withQueryString();

        return [
            'productos' => $productos,
            'existencias' => $this->reservas->existenciaDisponibleTienda($productos->getCollection()->modelKeys()),
        ];
    }

    /**
     * Busca un producto que siga publicado y vendible en la tienda.
     *
     * @throws ModelNotFoundException
     */
    public function productoPublicado(Producto $producto): Producto
    {
        return Producto::query()
            ->whereKey($producto->getKey())
            ->where('estado', 'activo')
            ->where('venta_publico', true)
            ->where('uso_interno', false)
            ->where('publicado_tienda', true)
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

        return Producto::query()
            ->whereKey($ids->all())
            ->where('estado', 'activo')
            ->where('venta_publico', true)
            ->where('uso_interno', false)
            ->where('publicado_tienda', true)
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
}
