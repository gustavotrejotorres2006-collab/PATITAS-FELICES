<?php

namespace App\Exceptions;

use App\Services\IdentidadGoogle;
use RuntimeException;

/**
 * El correo de la cuenta de Google ya pertenece a una cuenta de cliente que
 * nunca demostró controlar ese buzón. No se unen automáticamente: el cliente
 * decide en la pantalla `auth.google.conflicto`.
 */
class CorreoSinVerificarException extends RuntimeException
{
    public function __construct(public readonly IdentidadGoogle $identidad)
    {
        parent::__construct('El correo de Google pertenece a una cuenta sin verificar.');
    }
}
