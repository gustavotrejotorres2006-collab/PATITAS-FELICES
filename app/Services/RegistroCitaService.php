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
 * Orquesta el registro de una cita desde el portal: resuelve (o registra) el
 * propietario y la mascota, y delega las reglas de agenda en
 * `CitaService::schedule()`.
 *
 * Todo ocurre en una única transacción externa. Los servicios internos
 * (`PropietarioService::registrar`, `MascotaService::registrarParaPropietario`,
 * `MascotaService::assignOwner`, `CitaService::schedule`) abren a su vez
 * `DB::transaction`, que Laravel convierte en *savepoints*: si cualquiera de
 * ellos lanza una excepción, se revierte su *savepoint*, la excepción se
 * propaga y la transacción externa se revierte por completo, de modo que no
 * quedan propietario, mascota, vínculo ni auditorías huérfanos.
 */
class RegistroCitaService
{
    public function __construct(
        private CitaService $citaService,
        private PropietarioService $propietarioService,
        private MascotaService $mascotaService,
    ) {}

    /**
     * Registra la cita de forma atómica.
     *
     * @param  array{propietario_modo?: 'existente'|'nuevo', propietario_id?: ?int, propietario_nuevo?: ?array<string, mixed>, mascota_modo?: 'existente'|'nueva', mascota_id?: ?int, mascota_nueva?: ?array<string, mixed>, profesional_id: int, servicios: list<int>, inicio: CarbonImmutable, urgente: bool, motivo: ?string, observaciones: ?string}  $datos
     *
     * @throws ValidationException
     */
    public function registrar(array $datos, int $userId, ?string $ip = null, ?string $userAgent = null): Cita
    {
        return DB::transaction(function () use ($datos, $userId, $ip, $userAgent): Cita {
            $propietario = $this->resolverPropietario($datos, $userId, $ip, $userAgent);
            $mascota = $this->resolverMascota($datos, $propietario, $userId, $ip, $userAgent);
            $profesional = Profesional::query()->findOrFail($datos['profesional_id']);

            $servicios = Servicio::query()
                ->whereKey($datos['servicios'])
                ->where('activo', true)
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
     * Obtiene el propietario existente o registra uno nuevo sin cuenta.
     *
     * @param  array{propietario_modo?: string, propietario_id?: ?int, propietario_nuevo?: ?array<string, mixed>}  $datos
     */
    private function resolverPropietario(array $datos, int $userId, ?string $ip, ?string $userAgent): Propietario
    {
        if (($datos['propietario_modo'] ?? 'existente') === 'nuevo') {
            return $this->propietarioService->registrar(
                $datos['propietario_nuevo'] ?? [],
                $userId,
                $ip,
                $userAgent,
            );
        }

        return Propietario::query()->findOrFail($datos['propietario_id']);
    }

    /**
     * Obtiene la mascota existente o registra una nueva vinculada como
     * principal al propietario resuelto.
     *
     * @param  array{mascota_modo?: string, mascota_id?: ?int, mascota_nueva?: ?array<string, mixed>}  $datos
     */
    private function resolverMascota(
        array $datos,
        Propietario $propietario,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): Mascota {
        if (($datos['mascota_modo'] ?? 'existente') === 'nueva') {
            return $this->mascotaService->registrarParaPropietario(
                $propietario,
                $datos['mascota_nueva'] ?? [],
                $userId,
                $ip,
                $userAgent,
            );
        }

        return Mascota::query()->findOrFail($datos['mascota_id']);
    }
}
