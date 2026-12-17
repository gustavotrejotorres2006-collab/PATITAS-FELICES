<?php

namespace App\Services;

use App\Models\Especie;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MascotaService
{
    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * Especies activas en orden, con sus razas activas, para el select de raza
     * dependiente de la especie en los formularios de mascota. La raza de tipo
     * `otra` («Otra raza») indica que se escriba la raza como texto libre.
     *
     * @return Collection<int, Especie>
     */
    public function especiesCatalogo(): Collection
    {
        return Especie::query()
            ->activas()
            ->ordenadas()
            ->with(['razas' => fn (HasMany $query) => $query->activas()->ordenadas()->select(['id', 'especie_id', 'nombre', 'tipo', 'orden'])])
            ->get(['id', 'clave', 'nombre', 'orden']);
    }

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
     * Mascotas activas y no fusionadas con vínculo activo con el propietario,
     * ordenadas por nombre, con las columnas necesarias para agendar una cita.
     *
     * @return Collection<int, Mascota>
     */
    public function activasDePropietario(Propietario $propietario): Collection
    {
        return Mascota::query()
            ->activaDePropietario($propietario->id)
            ->sinFusionar()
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
     * Vincula la mascota con el propietario. Si `$principal` es verdadero,
     * retira la marca de principal de los demás vínculos activos. Al crear un
     * vínculo nuevo registra `fecha_inicio` con la fecha actual.
     *
     * La primera sentencia de la transacción bloquea la fila de la mascota
     * (también si tiene eliminación lógica), de modo que los cambios
     * concurrentes de sus vínculos se serializan y las lecturas posteriores ven
     * lo confirmado por quien tenía el candado. Solo se usa la llave de
     * `$mascota`, por lo que una instancia obsoleta no altera el resultado. Los
     * índices únicos `(mascota_id, propietario_id)` y de principal activo son la
     * última defensa: si otro proceso escribió sin el candado, la violación se
     * traduce en un error de validación.
     *
     * @throws ValidationException Si la escritura viola un índice único de los vínculos.
     */
    public function assignOwner(Mascota $mascota, Propietario $propietario, bool $principal = false): void
    {
        try {
            $this->vincularPropietario($mascota, $propietario, $principal);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'propietario' => 'Otro cambio simultáneo modificó los propietarios de la mascota. Inténtalo de nuevo.',
            ]);
        }
    }

    /**
     * Escritura transaccional de `assignOwner()`.
     */
    private function vincularPropietario(Mascota $mascota, Propietario $propietario, bool $principal): void
    {
        DB::transaction(function () use ($mascota, $propietario, $principal): void {
            Mascota::withTrashed()->whereKey($mascota->getKey())->lockForUpdate()->firstOrFail(['id']);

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
     * Marca como validada una mascota registrada por el cliente desde su
     * portal (origen `portal`). Bloquea la fila; si la mascota es de origen
     * `clinica` (no requiere validación) o si otra petición ya la validó, no
     * cambia nada y devuelve `false`. `validado_por` y
     * `validado_at` no son asignables en masa, por eso se usa `forceFill()`.
     * La auditoría solo guarda ids.
     *
     * @return bool `true` si la mascota se validó en esta llamada.
     */
    public function validar(Mascota $mascota, User $actor, ?string $ip, ?string $userAgent): bool
    {
        return DB::transaction(function () use ($mascota, $actor, $ip, $userAgent): bool {
            $bloqueada = Mascota::query()
                ->whereKey($mascota->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $bloqueada->estaPendienteDeValidar()) {
                return false;
            }

            $bloqueada->forceFill([
                'validado_por' => $actor->getKey(),
                'validado_at' => now(),
            ])->save();

            $this->auditoriaService->registrar(
                'mascota_validada',
                'mascota',
                $bloqueada->id,
                null,
                ['validado_por' => $actor->getKey()],
                (int) $actor->getKey(),
                $ip,
                $userAgent,
            );

            return true;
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
