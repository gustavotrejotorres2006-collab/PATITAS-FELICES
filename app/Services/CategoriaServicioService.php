<?php

namespace App\Services;

use App\Models\CategoriaServicio;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición de categorías de servicio desde el portal, con registro en
 * la auditoría (nombres de campos, nunca valores).
 */
class CategoriaServicioService
{
    /**
     * Mensaje cuando un renombrado cambiaría la clasificación quirúrgica de
     * los servicios de la categoría.
     */
    public const MENSAJE_CAMBIO_QUIRURGICO = 'Cambiar el nombre alteraría si sus servicios se consideran quirúrgicos.';

    public function __construct(private AuditoriaService $auditoriaService) {}

    /**
     * Registra una categoría y deja constancia de `categoria_servicio_registrada`.
     *
     * @param  array{nombre: string, activo: bool}  $datos
     */
    public function registrar(array $datos, int $userId, ?string $ip, ?string $userAgent): CategoriaServicio
    {
        return DB::transaction(function () use ($datos, $userId, $ip, $userAgent): CategoriaServicio {
            $categoria = CategoriaServicio::query()->create($datos);

            $this->auditoriaService->registrar(
                'categoria_servicio_registrada',
                'categoria_servicio',
                $categoria->id,
                null,
                $this->auditoriaService->resumenAlta(null, $datos),
                $userId,
                $ip,
                $userAgent,
            );

            return $categoria;
        }, attempts: 3);
    }

    /**
     * Actualiza la categoría bloqueándola durante la transacción y, si cambió
     * algún campo, registra `categoria_servicio_actualizada`.
     *
     * La clasificación quirúrgica de un servicio depende del nombre de su
     * categoría (`CategoriaServicio::nombreEsQuirurgico()`): si la categoría
     * tiene servicios (incluidos los eliminados, que conservan historial de
     * citas), se rechaza un nombre que cambie esa clasificación.
     *
     * @param  array{nombre: string, activo: bool}  $datos
     *
     * @throws ValidationException
     */
    public function actualizar(
        CategoriaServicio $categoria,
        array $datos,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): CategoriaServicio {
        return DB::transaction(function () use ($categoria, $datos, $userId, $ip, $userAgent): CategoriaServicio {
            $bloqueada = CategoriaServicio::query()
                ->whereKey($categoria->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $cambiaClasificacion = $bloqueada->esQuirurgica() !== CategoriaServicio::nombreEsQuirurgico($datos['nombre']);

            if ($cambiaClasificacion && $bloqueada->servicios()->withTrashed()->exists()) {
                throw ValidationException::withMessages([
                    'nombre' => self::MENSAJE_CAMBIO_QUIRURGICO,
                ]);
            }

            $bloqueada->update($datos);

            $this->auditoriaService->registrarEdicion(
                'categoria_servicio_actualizada',
                'categoria_servicio',
                $bloqueada,
                $userId,
                $ip,
                $userAgent,
            );

            return $bloqueada;
        }, attempts: 3);
    }
}
