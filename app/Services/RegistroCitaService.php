<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Servicio;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Orquesta el registro de una cita desde el portal: resuelve las entidades
 * involucradas y delega las reglas de agenda en `CitaService::schedule()`.
 *
 * Punto de extensión (U4): la resolución del propietario y de la mascota se
 * concentra en `resolverPropietario()` y `resolverMascota()`, de modo que la
 * rama «propietario/mascota nuevos» pueda crearlos dentro de esta misma
 * transacción antes de agendar, sin cambiar el contrato de `registrar()`.
 */
class RegistroCitaService
{
    public function __construct(private CitaService $citaService) {}

    /**
     * Registra la cita de forma atómica.
     *
     * @param  array{propietario_id: int, mascota_id: int, profesional_id: int, servicios: list<int>, inicio: CarbonImmutable, urgente: bool, motivo: ?string, observaciones: ?string}  $datos
     *
     * @throws ValidationException
     */
    public function registrar(array $datos, int $userId): Cita
    {
        return DB::transaction(function () use ($datos, $userId): Cita {
            $propietario = $this->resolverPropietario($datos);
            $mascota = $this->resolverMascota($datos);
            $profesional = Profesional::query()->findOrFail($datos['profesional_id']);

            $servicios = Servicio::query()
                ->whereKey($datos['servicios'])
                ->with('categoria')
                ->get();

            if ($servicios->count() !== count($datos['servicios'])) {
                throw ValidationException::withMessages([
                    'servicios' => 'Uno o más servicios ya no están disponibles.',
                ]);
            }

            return $this->citaService->schedule(
                $mascota,
                $propietario,
                $profesional,
                $servicios,
                $datos['inicio'],
                $datos['urgente'],
                $datos['motivo'],
                $userId,
                $datos['observaciones'],
            );
        }, attempts: 3);
    }

    /**
     * Obtiene el propietario existente indicado en los datos.
     *
     * @param  array{propietario_id: int}  $datos
     */
    private function resolverPropietario(array $datos): Propietario
    {
        return Propietario::query()->findOrFail($datos['propietario_id']);
    }

    /**
     * Obtiene la mascota existente indicada en los datos.
     *
     * @param  array{mascota_id: int}  $datos
     */
    private function resolverMascota(array $datos): Mascota
    {
        return Mascota::query()->findOrFail($datos['mascota_id']);
    }
}
