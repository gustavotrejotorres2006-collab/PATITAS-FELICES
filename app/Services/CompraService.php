<?php

namespace App\Services;

use App\Models\Compra;
use App\Models\Proveedor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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

    /**
     * Compras por página en el listado.
     */
    public const COMPRAS_POR_PAGINA = 15;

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
     * Listado paginado de compras, de la más reciente a la más antigua, con su
     * proveedor (aunque se haya eliminado) y el número de líneas.
     *
     * Filtros opcionales ya validados: `proveedor_id` y el rango de `fecha`
     * semiabierto `[desde, hasta + 1 día)`, que funciona igual con la columna
     * `date` de MariaDB que con el texto `Y-m-d 00:00:00` de SQLite.
     *
     * También admite `buscar` (folio, folio del proveedor o nombre del
     * proveedor, sin acentos), `orden` (recientes, antiguas, total_desc) y
     * `por_pagina`.
     *
     * @param  array{proveedor_id?: ?int, desde?: ?CarbonImmutable, hasta?: ?CarbonImmutable, buscar?: string, orden?: ?string, por_pagina?: int}  $filtros
     * @return LengthAwarePaginator<int, Compra>
     */
    public function listar(array $filtros): LengthAwarePaginator
    {
        $proveedorId = $filtros['proveedor_id'] ?? null;
        $desde = $filtros['desde'] ?? null;
        $hasta = $filtros['hasta'] ?? null;

        return Compra::query()
            ->with(['proveedor' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'nombre', 'estado'])])
            ->withCount('detalles')
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, [
                'compras.folio',
                'compras.folio_proveedor',
                'proveedor' => [
                    '__restriccion' => fn (Builder $proveedor) => $proveedor->withTrashed(),
                    'proveedores.nombre',
                ],
            ], $filtros['buscar'] ?? ''))
            ->when($proveedorId !== null, fn (Builder $query) => $query->where('proveedor_id', $proveedorId))
            ->when($desde !== null, fn (Builder $query) => $query->where('fecha', '>=', $desde->toDateString()))
            ->when($hasta !== null, fn (Builder $query) => $query->where('fecha', '<', $hasta->addDay()->toDateString()))
            ->tap(fn (Builder $query) => match ($filtros['orden'] ?? null) {
                'antiguas' => $query->orderBy('fecha')->orderBy('id'),
                'total_desc' => $query->orderByDesc('total'),
                default => $query->orderByDesc('fecha'),
            })
            ->orderByDesc('id')
            ->paginate($filtros['por_pagina'] ?? self::COMPRAS_POR_PAGINA)
            ->withQueryString();
    }

    /**
     * Carga el detalle de la compra: proveedor y usuario que la recibió, y por
     * línea el producto (aunque se haya eliminado) y el lote creado.
     */
    public function detalle(Compra $compra): Compra
    {
        return $compra->load([
            'proveedor' => fn (BelongsTo $query) => $query->withTrashed(),
            'creador:id,name',
            'detalles' => fn (HasMany $query) => $query->orderBy('id'),
            'detalles.producto' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'codigo', 'nombre', 'unidad_base']),
            'detalles.lote:id,compra_detalle_id,numero_lote,fecha_caducidad',
        ]);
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
