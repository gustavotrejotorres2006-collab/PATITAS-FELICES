<?php

namespace App\Services;

use App\Models\Auditoria;
use Illuminate\Database\Eloquent\Model;

/**
 * Registra eventos en la bitácora de auditoría (`auditoria`).
 */
class AuditoriaService
{
    /**
     * Columnas derivadas que el modelo calcula a partir de otros campos (por
     * ejemplo, mediante un mutator) y que, por tanto, no representan una
     * edición del usuario. Se excluyen de `campos` en `registrarEdicion()`.
     *
     * @var list<string>
     */
    public const array CAMPOS_DERIVADOS = ['telefono_normalizado'];

    /**
     * Guarda un evento de auditoría.
     *
     * @param  array<string, mixed>|null  $anteriores  Datos previos al cambio.
     * @param  array<string, mixed>|null  $nuevos  Datos posteriores al cambio.
     */
    public function registrar(
        string $accion,
        string $entidad,
        ?int $entidadId,
        ?array $anteriores,
        ?array $nuevos,
        ?int $userId,
        ?string $ip,
        ?string $userAgent,
    ): Auditoria {
        return Auditoria::query()->create([
            'user_id' => $userId,
            'accion' => $accion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'datos_anteriores' => $anteriores,
            'datos_nuevos' => $nuevos,
            'ip' => $ip,
            'user_agent' => $userAgent,
        ]);
    }

    /**
     * Registra la edición de un modelo recién guardado solo si cambió algún
     * campo. Guarda los nombres de los campos modificados (según
     * `getChanges()`, sin `updated_at` ni las columnas de
     * `CAMPOS_DERIVADOS`), nunca sus valores. Si solo cambiaron columnas
     * excluidas, no registra nada y devuelve `null`.
     *
     * `$resumenAnterior` y `$resumenNuevo` (opcionales) permiten añadir un
     * resumen sin texto libre ni datos personales del estado anterior y del
     * posterior; el nuevo se combina con `campos` en los datos nuevos.
     *
     * @param  array<string, mixed>|null  $resumenAnterior
     * @param  array<string, mixed>  $resumenNuevo
     */
    public function registrarEdicion(
        string $accion,
        string $entidad,
        Model $modelo,
        ?int $userId,
        ?string $ip,
        ?string $userAgent,
        ?array $resumenAnterior = null,
        array $resumenNuevo = [],
    ): ?Auditoria {
        $campos = array_values(array_diff(
            array_map('strval', array_keys($modelo->getChanges())),
            [$modelo->getUpdatedAtColumn(), ...self::CAMPOS_DERIVADOS],
        ));

        if ($campos === []) {
            return null;
        }

        return $this->registrar(
            $accion,
            $entidad,
            (int) $modelo->getKey(),
            $resumenAnterior,
            [...$resumenNuevo, 'campos' => $campos],
            $userId,
            $ip,
            $userAgent,
        );
    }

    /**
     * Resume un alta sin duplicar datos personales en la bitácora: guarda el
     * código asignado y la lista de campos informados, nunca sus valores.
     *
     * @param  array<string, mixed>  $datos
     * @return array{codigo: ?string, campos: list<string>}
     */
    public function resumenAlta(?string $codigo, array $datos): array
    {
        $informados = array_filter(
            $datos,
            fn (mixed $valor): bool => $valor !== null && $valor !== '',
        );

        return [
            'codigo' => $codigo,
            'campos' => array_values(array_map('strval', array_keys($informados))),
        ];
    }
}
