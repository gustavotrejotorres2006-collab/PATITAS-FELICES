<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Autorización de un Administrador para operaciones sensibles del mostrador,
 * como en el punto de venta de una tienda: si quien opera no es
 * Administrador, un Administrador activo elige su cuenta y escribe su
 * contraseña en el mismo formulario.
 *
 * - El Administrador y el Superadministrador se autorizan a sí mismos.
 * - Los intentos fallidos se limitan por usuario solicitante
 *   (`INTENTOS_MAXIMOS` en `VENTANA_SEGUNDOS`) y se auditan como
 *   `autorizacion_rechazada`, sin guardar la contraseña.
 * - El error es el mismo si la cuenta no existe, no es Administrador, está
 *   inactiva o la contraseña no coincide, para no revelar cuál falló.
 */
class AutorizacionAdministradorService
{
    public const INTENTOS_MAXIMOS = 5;

    public const VENTANA_SEGUNDOS = 900;

    public const MENSAJE_RECHAZO = 'El administrador o la contraseña no son correctos.';

    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * Administradores activos que pueden autorizar, ordenados por nombre.
     *
     * @return Collection<int, User>
     */
    public function autorizadores(): Collection
    {
        return User::query()
            ->with('role:id,nombre')
            ->where('estado', 'activo')
            ->whereHas('role', fn ($query) => $query->whereIn('nombre', ['Administrador', 'Superadministrador']))
            ->orderBy('name')
            ->get(['id', 'name', 'role_id'])
            ->filter(fn (User $usuario): bool => $usuario->esAdministrador())
            ->values()
            ->toBase();
    }

    /**
     * Devuelve el Administrador que autoriza la acción: el propio solicitante
     * si es Administrador, o el indicado si su contraseña coincide.
     *
     * @throws ValidationException En `autorizador_password` si la autorización falla o se agotaron los intentos.
     */
    public function autorizar(
        User $solicitante,
        ?int $administradorId,
        ?string $password,
        string $accion,
        ?string $ip = null,
        ?string $userAgent = null,
    ): User {
        if ($solicitante->esAdministrador()) {
            return $solicitante;
        }

        $clave = 'autorizacion-administrador|'.$solicitante->id;

        if (RateLimiter::tooManyAttempts($clave, self::INTENTOS_MAXIMOS)) {
            $minutos = max(1, (int) ceil(RateLimiter::availableIn($clave) / 60));

            throw ValidationException::withMessages([
                'autorizador_password' => "Demasiados intentos de autorización. Espera {$minutos} min antes de volver a intentarlo.",
            ]);
        }

        $administrador = $administradorId === null
            ? null
            : User::query()->with('role:id,nombre')->whereKey($administradorId)->where('estado', 'activo')->first();

        $valida = $administrador !== null
            && $administrador->esAdministrador()
            && Hash::check((string) $password, (string) $administrador->getAuthPassword());

        if (! $valida) {
            RateLimiter::hit($clave, self::VENTANA_SEGUNDOS);

            $this->auditoriaService->registrar(
                'autorizacion_rechazada',
                'user',
                $solicitante->id,
                null,
                ['accion' => $accion, 'administrador_id' => $administradorId],
                $solicitante->id,
                $ip,
                $userAgent,
            );

            throw ValidationException::withMessages(['autorizador_password' => self::MENSAJE_RECHAZO]);
        }

        RateLimiter::clear($clave);

        return $administrador;
    }
}
