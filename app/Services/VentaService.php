<?php

namespace App\Services;

use App\Models\Venta;
use App\Models\VentaDetalle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

class VentaService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Venta
    {
        return Venta::query()->create($data);
    }

    public function findById(int $id): ?Venta
    {
        return Venta::query()->find($id);
    }

    /**
     * Ventas cuya `fecha` cae en el día actual de la zona horaria de la
     * aplicación, mediante un rango semiabierto [00:00:00 de hoy, 00:00:00 de
     * mañana): equivale a `whereDate()` sin envolver la columna en una función.
     *
     * @return Collection<int, Venta>
     */
    public function listToday(): Collection
    {
        $inicioDeHoy = CarbonImmutable::today();

        return Venta::query()
            ->where('fecha', '>=', $inicioDeHoy)
            ->where('fecha', '<', $inicioDeHoy->addDay())
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addDetail(Venta $venta, array $data): VentaDetalle
    {
        $data['venta_id'] = $venta->id;

        return VentaDetalle::query()->create($data);
    }
}
