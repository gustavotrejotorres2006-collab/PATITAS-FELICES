<?php

namespace App\Services;

use App\Models\Auditoria;

/**
 * Registra eventos en la bitácora de auditoría (`auditoria`).
 */
class AuditoriaService
{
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
