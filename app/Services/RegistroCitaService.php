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
 *
 * Regla «bloquear antes de leer»: las primeras sentencias de la transacción
 * son los `lockForUpdate()` del profesional y, si ya existe, de la mascota
 * (mismo orden profesional → mascota que `CitaService::schedule()`), antes de
 * cualquier lectura sin bloqueo. Con REPEATABLE READ, InnoDB fija la
 * instantánea en la primera lectura sin bloqueo; si esta ocurriera antes de
 * esperar el candado, las comprobaciones de agenda posteriores no verían la
 * cita que confirmó quien lo tenía. La conexión usa además READ COMMITTED
 * (`config/database.php`).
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
            $profesional = Profesional::query()
                ->whereKey($datos['profesional_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $mascotaExistente = $this->bloquearMascotaExistente($datos);

            $propietario = $this->resolverPropietario($datos, $userId, $ip, $userAgent);
            $mascota = $mascotaExistente
                ?? $this->registrarMascota($datos, $propietario, $userId, $ip, $userAgent);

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
     * Bloquea (`lockForUpdate()`) la mascota existente indicada y la devuelve;
     * devuelve `null` cuando se registrará una mascota nueva. Su estado y su
     * vínculo los comprueba `CitaService::schedule()`.
     *
     * @param  array{mascota_modo?: string, mascota_id?: ?int}  $datos
     */
    private function bloquearMascotaExistente(array $datos): ?Mascota
    {
        if (($datos['mascota_modo'] ?? 'existente') === 'nueva') {
            return null;
        }

        return Mascota::query()
            ->whereKey($datos['mascota_id'])
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Registra una mascota nueva vinculada como principal al propietario
     * resuelto.
     *
     * @param  array{mascota_nueva?: ?array<string, mixed>}  $datos
     */
    private function registrarMascota(
        array $datos,
        Propietario $propietario,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): Mascota {
        return $this->mascotaService->registrarParaPropietario(
            $propietario,
            $datos['mascota_nueva'] ?? [],
            $userId,
            $ip,
            $userAgent,
        );
    }
}
