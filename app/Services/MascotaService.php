<?php

namespace App\Services;

use App\Models\Mascota;
use App\Models\Propietario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MascotaService
{
    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Mascota
    {
        $data['codigo'] ??= 'M-'.Str::upper((string) Str::ulid());

        return Mascota::query()->create($data);
    }

    public function findById(int $id): ?Mascota
    {
        return Mascota::query()->find($id);
    }

    /**
     * @return Collection<int, Mascota>
     */
    public function listByOwner(Propietario $propietario): Collection
    {
        return $propietario->mascotas()->get();
    }

    /**
     * Mascotas activas con vínculo activo con el propietario, ordenadas por
     * nombre, con las columnas necesarias para agendar una cita.
     *
     * @return Collection<int, Mascota>
     */
    public function activasDePropietario(Propietario $propietario): Collection
    {
        return Mascota::query()
            ->activaDePropietario($propietario->id)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'especie', 'raza']);
    }

    /**
     * Actualiza la mascota y, si cambió algún campo, registra
     * `mascota_actualizada` en la auditoría con los nombres de los campos
     * modificados (nunca sus valores).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(
        Mascota $mascota,
        array $data,
        ?int $userId = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Mascota {
        return DB::transaction(function () use ($mascota, $data, $userId, $ip, $userAgent): Mascota {
            $mascota->update($data);

            $this->auditoriaService->registrarEdicion(
                'mascota_actualizada',
                'mascota',
                $mascota,
                $userId,
                $ip,
                $userAgent,
            );

            return $mascota->fresh();
        }, attempts: 3);
    }

    /**
     * Vincula la mascota con el propietario. Bloquea la fila de la mascota
     * para serializar cambios concurrentes de sus vínculos; si `$principal`
     * es verdadero, retira la marca de principal de los demás vínculos activos.
     * Al crear un vínculo nuevo registra `fecha_inicio` con la fecha actual.
     */
    public function assignOwner(Mascota $mascota, Propietario $propietario, bool $principal = false): void
    {
        DB::transaction(function () use ($mascota, $propietario, $principal): void {
            Mascota::query()->whereKey($mascota->getKey())->lockForUpdate()->first(['id']);

            $relacion = $mascota->propietarios();

            if ($principal) {
                $relacion->newPivotQuery()
                    ->where('mascota_id', $mascota->getKey())
                    ->where('estado', 'activo')
                    ->where('es_principal', true)
                    ->where('propietario_id', '!=', $propietario->getKey())
                    ->update(['es_principal' => false]);
            }

            $atributos = [
                'es_principal' => $principal,
                'estado' => 'activo',
            ];

            $vinculoExiste = $relacion->newPivotQuery()
                ->where('mascota_id', $mascota->getKey())
                ->where('propietario_id', $propietario->getKey())
                ->exists();

            if ($vinculoExiste) {
                $relacion->updateExistingPivot($propietario->getKey(), $atributos);

                return;
            }

            $relacion->attach($propietario->getKey(), [
                ...$atributos,
                'fecha_inicio' => today()->toDateString(),
            ]);
        }, attempts: 3);
    }

    /**
     * Registra una mascota y la vincula como principal con un propietario
     * activo, dejando constancia en la auditoría sin copiar los valores.
     *
     * @param  array<string, mixed>  $datos
     *
     * @throws ValidationException Si el propietario no está activo.
     */
    public function registrarParaPropietario(
        Propietario $propietario,
        array $datos,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): Mascota {
        return DB::transaction(function () use ($propietario, $datos, $userId, $ip, $userAgent): Mascota {
            $propietarioBloqueado = Propietario::query()
                ->whereKey($propietario->getKey())
                ->lockForUpdate()
                ->first(['id', 'estado']);

            if ($propietarioBloqueado?->estado !== 'activo') {
                throw ValidationException::withMessages([
                    'propietario' => 'El propietario no está activo; no se le pueden registrar mascotas.',
                ]);
            }

            unset($datos['codigo'], $datos['estado'], $datos['validado_por'], $datos['validado_at']);

            $mascota = $this->create($datos);
            $this->assignOwner($mascota, $propietario, true);

            $this->auditoriaService->registrar(
                'mascota_registrada',
                'mascota',
                $mascota->id,
                null,
                [
                    ...$this->auditoriaService->resumenAlta($mascota->codigo, $datos),
                    'propietario_id' => $propietario->getKey(),
                ],
                $userId,
                $ip,
                $userAgent,
            );

            return $mascota;
        }, attempts: 3);
    }
}
