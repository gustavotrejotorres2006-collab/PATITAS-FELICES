<?php

namespace App\Services;

use App\Models\Compra;
use App\Models\Proveedor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compras y catálogo de proveedores.
 *
 * Los proveedores no se eliminan desde el portal: se desactivan con
 * `estado = 'inactivo'` para conservar el historial de compras. Un proveedor
 * inactivo no aparece en el selector de «Recibir compra» y
 * `InventarioService::receivePurchase()` lo rechaza.
 */
class CompraService
{
    /**
     * Mensaje cuando se intenta recibir una compra de un proveedor inactivo.
     */
    public const MENSAJE_PROVEEDOR_INACTIVO = 'El proveedor seleccionado no existe o está inactivo.';

    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Compra
    {
        return Compra::query()->create($data);
    }

    public function findById(int $id): ?Compra
    {
        return Compra::query()->find($id);
    }

    /**
     * @return Collection<int, Compra>
     */
    public function listPending(): Collection
    {
        return Compra::query()->where('estado', 'pendiente')->get();
    }

    /**
     * Actualiza los datos de contacto del proveedor bloqueándolo durante la
     * transacción y, si cambió algún campo, registra `proveedor_actualizado`
     * (solo nombres de campos: teléfono, correo y dirección son datos de contacto).
     *
     * @param  array{nombre: string, telefono: ?string, email: ?string, direccion: ?string}  $datos
     */
    public function actualizarProveedor(
        Proveedor $proveedor,
        array $datos,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): Proveedor {
        return DB::transaction(function () use ($proveedor, $datos, $userId, $ip, $userAgent): Proveedor {
            $bloqueado = Proveedor::query()
                ->whereKey($proveedor->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $bloqueado->update($datos);

            $this->auditoriaService->registrarEdicion(
                'proveedor_actualizado',
                'proveedor',
                $bloqueado,
                $userId,
                $ip,
                $userAgent,
            );

            return $bloqueado;
        }, attempts: 3);
    }

    /**
     * Activa o desactiva el proveedor y registra `proveedor_estado_cambiado`.
     * Si el estado no cambia no se guarda ni se audita nada.
     *
     * @param  'activo'|'inactivo'  $estado
     */
    public function cambiarEstadoProveedor(
        Proveedor $proveedor,
        string $estado,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): Proveedor {
        return DB::transaction(function () use ($proveedor, $estado, $userId, $ip, $userAgent): Proveedor {
            $bloqueado = Proveedor::query()
                ->whereKey($proveedor->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $estadoAnterior = $bloqueado->estado;

            if ($estadoAnterior === $estado) {
                return $bloqueado;
            }

            $bloqueado->update(['estado' => $estado]);

            $this->auditoriaService->registrar(
                'proveedor_estado_cambiado',
                'proveedor',
                $bloqueado->id,
                ['estado' => $estadoAnterior],
                ['estado' => $estado],
                $userId,
                $ip,
                $userAgent,
            );

            return $bloqueado;
        }, attempts: 3);
    }
}
