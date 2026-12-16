<?php

namespace App\Services;

use App\Models\LoteInventario;
use App\Models\Pedido;
use App\Models\PedidoDetalle;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;

class ReservaInventarioService
{
    /**
     * Existencias vigentes menos las cantidades reservadas en pedidos vigentes.
     *
     * El llamador bloquea primero los productos en orden ascendente de id.
     * Las cantidades se devuelven en milésimas para evitar comparaciones
     * imprecisas con decimales.
     *
     * @param  array<int, int|string>  $productoIds
     * @return array<int, int>
     */
    public function existenciaDisponibleTienda(array $productoIds, ?int $pedidoIdExcluir = null): array
    {
        $ids = collect($productoIds)
            ->map(fn (int|string $id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->sort()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $existencias = LoteInventario::query()
            ->whereIn('producto_id', $ids)
            ->vigente()
            ->selectRaw('producto_id, SUM(cantidad_disponible) as existencia')
            ->groupBy('producto_id')
            ->pluck('existencia', 'producto_id');

        $reservas = PedidoDetalle::query()
            ->whereIn('pedido_detalles.producto_id', $ids)
            ->whereHas('pedido', fn (Builder $query) => $query
                ->where('estado', Pedido::ESTADO_PENDIENTE_PAGO)
                ->where('reservado_hasta', '>', now())
                ->when($pedidoIdExcluir !== null, fn (Builder $query) => $query->where('pedidos.id', '!=', $pedidoIdExcluir)))
            ->selectRaw('pedido_detalles.producto_id, SUM(pedido_detalles.cantidad) as reservado')
            ->groupBy('pedido_detalles.producto_id')
            ->pluck('reservado', 'pedido_detalles.producto_id');

        return $ids->mapWithKeys(function (int $id) use ($existencias, $reservas): array {
            $existencia = (int) round((float) ($existencias->get($id) ?? 0) * 1000);
            $reservada = (int) round((float) ($reservas->get($id) ?? 0) * 1000);

            return [$id => max(0, $existencia - $reservada)];
        })->all();
    }

    /**
     * Limita una consulta de productos a los que tienen existencia disponible
     * en la tienda: lotes vigentes menos lo reservado en pedidos pendientes de
     * pago con reserva vigente, la misma regla que `existenciaDisponibleTienda()`
     * pero resuelta en SQL para poder filtrar y paginar.
     *
     * @param  Builder<Producto>  $productos
     */
    public function soloDisponiblesTienda(Builder $productos): void
    {
        $existencia = LoteInventario::query()
            ->vigente()
            ->whereColumn('lotes_inventario.producto_id', 'productos.id')
            ->selectRaw('COALESCE(SUM(lotes_inventario.cantidad_disponible), 0)');

        $reservado = PedidoDetalle::query()
            ->join('pedidos', 'pedidos.id', '=', 'pedido_detalles.pedido_id')
            ->whereColumn('pedido_detalles.producto_id', 'productos.id')
            ->where('pedidos.estado', Pedido::ESTADO_PENDIENTE_PAGO)
            ->where('pedidos.reservado_hasta', '>', now())
            ->selectRaw('COALESCE(SUM(pedido_detalles.cantidad), 0)');

        $productos->whereRaw(
            '('.$existencia->toSql().') - ('.$reservado->toSql().') > 0',
            [...$existencia->getBindings(), ...$reservado->getBindings()],
        );
    }
}
