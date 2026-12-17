<?php

namespace App\Services;

use App\Models\CategoriaServicio;
use App\Models\Cita;
use App\Models\CitaServicio;
use App\Models\Servicio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta y edición del catálogo de servicios desde el portal, con registro en la
 * auditoría (nombres de campos, nunca valores).
 *
 * No elimina servicios: se desactivan con `activo`. Un *soft delete* ocultaría
 * el servicio en `Cita::servicios()` y con ello el historial de las citas.
 * Cambiar precio o duración no altera las citas existentes, que conservan los
 * valores copiados en `cita_servicios`.
 */
class ServicioService
{
    /**
     * Mensaje cuando un cambio de categoría alteraría la clasificación
     * quirúrgica de un servicio con citas próximas.
     */
    public const MENSAJE_CAMBIO_QUIRURGICO = 'El servicio tiene citas próximas sin cancelar: cambiar a esta categoría alteraría si se considera quirúrgico. Cancela o completa esas citas antes de cambiarla.';

    public function __construct(private AuditoriaService $auditoriaService) {}

    /**
     * Registra un servicio y deja constancia de `servicio_registrado`.
     *
     * @param  array{codigo: string, nombre: string, descripcion: ?string, categoria_id: ?int, duracion_minutos: int, precio: string, activo: bool}  $datos
     */
    public function registrar(array $datos, int $userId, ?string $ip, ?string $userAgent): Servicio
    {
        return DB::transaction(function () use ($datos, $userId, $ip, $userAgent): Servicio {
            $servicio = Servicio::query()->create($datos);

            $this->auditoriaService->registrar(
                'servicio_registrado',
                'servicio',
                $servicio->id,
                null,
                $this->auditoriaService->resumenAlta($servicio->codigo, $datos),
                $userId,
                $ip,
                $userAgent,
            );

            return $servicio;
        }, attempts: 3);
    }

    /**
     * Actualiza el servicio bloqueándolo durante la transacción y, si cambió
     * algún campo, registra `servicio_actualizado`.
     *
     * Si el cambio de categoría altera la clasificación quirúrgica
     * (`Servicio::esQuirurgico()`) y el servicio tiene citas que ocupan la agenda y que
     * aún no terminan, se rechaza: esas citas se agendaron con la regla
     * anterior (separaciones y exclusión de quirófano).
     *
     * @param  array{codigo: string, nombre: string, descripcion: ?string, categoria_id: ?int, duracion_minutos: int, precio: string, activo: bool}  $datos
     *
     * @throws ValidationException
     */
    public function actualizar(
        Servicio $servicio,
        array $datos,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): Servicio {
        return DB::transaction(function () use ($servicio, $datos, $userId, $ip, $userAgent): Servicio {
            $bloqueado = Servicio::query()
                ->whereKey($servicio->getKey())
                ->with('categoria')
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $this->cambiaClasificacionQuirurgica($bloqueado, $datos['categoria_id'])
                && $this->tieneCitasProximas($bloqueado)
            ) {
                throw ValidationException::withMessages([
                    'categoria_id' => self::MENSAJE_CAMBIO_QUIRURGICO,
                ]);
            }

            $bloqueado->update($datos);

            $this->auditoriaService->registrarEdicion(
                'servicio_actualizado',
                'servicio',
                $bloqueado,
                $userId,
                $ip,
                $userAgent,
            );

            return $bloqueado;
        }, attempts: 3);
    }

    /**
     * Indica si asignar la categoría indicada cambia si el servicio es quirúrgico.
     */
    private function cambiaClasificacionQuirurgica(Servicio $servicio, ?int $categoriaId): bool
    {
        if ($categoriaId === $servicio->categoria_id) {
            return false;
        }

        $nuevaEsQuirurgica = $categoriaId !== null
            && (CategoriaServicio::query()->find($categoriaId)?->esQuirurgica() ?? false);

        return $servicio->esQuirurgico() !== $nuevaEsQuirurgica;
    }

    /**
     * Indica si el servicio figura en citas que ocupan la agenda
     * (`Cita::ocupaAgenda()`: ni canceladas ni inasistencias) y aún no terminan.
     */
    private function tieneCitasProximas(Servicio $servicio): bool
    {
        return Cita::query()
            ->ocupaAgenda()
            ->where('fin', '>', now())
            ->whereHas('servicios', fn (Builder $query) => $query->whereKey($servicio->getKey()))
            ->exists();
    }

    /**
     * Servicios que más se han agendado, para ofrecerlos primero al capturar una cita.
     *
     * @return list<int>
     */
    public function masFrecuentes(int $limite = 8): array
    {
        return CitaServicio::query()
            ->selectRaw('servicio_id, count(*) as total')
            ->groupBy('servicio_id')
            ->orderByDesc('total')
            ->orderBy('servicio_id')
            ->limit($limite)
            ->pluck('servicio_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
