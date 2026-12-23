<?php

namespace App\Services;

/**
 * Datos ya validados de una cuenta de Google con el correo confirmado por
 * Google. Solo la crea `AccesoGoogleService::identidad()`; se puede guardar en
 * la sesión como arreglo mientras el cliente resuelve un conflicto de correo.
 */
final readonly class IdentidadGoogle
{
    /**
     * @param  bool  $esAutoridad  Google administra el buzón (Gmail o Workspace del mismo dominio).
     */
    public function __construct(
        public string $googleId,
        public string $correo,
        public string $nombre,
        public ?string $avatar,
        public bool $esAutoridad,
    ) {}

    /**
     * @return array{googleId: string, correo: string, nombre: string, avatar: ?string, esAutoridad: bool}
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param  array{googleId: string, correo: string, nombre: string, avatar: ?string, esAutoridad: bool}  $datos
     */
    public static function desdeArreglo(array $datos): self
    {
        return new self(...$datos);
    }
}
