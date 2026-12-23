<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Recuperación de contraseña por correo de las cuentas de cliente (rol «Propietario»).
 *
 * Solo las cuentas de Propietario activas reciben el enlace: las contraseñas
 * del personal las gestiona un Administrador desde el portal. La respuesta al
 * solicitar el enlace es siempre la misma (`MENSAJE_ENLACE_SOLICITADO`) para no
 * revelar si el correo existe ni de qué tipo de cuenta es.
 *
 * Restablecer la contraseña demuestra el control del buzón, así que también
 * marca el correo como verificado. Si no lo estaba, además quita la cuenta de
 * Google vinculada: pudo ponerla quien registró un correo ajeno. Al cambiar el hash de la contraseña,
 * `AuthenticateSession` cierra las sesiones abiertas en otros dispositivos.
 */
class RecuperacionContrasenaService
{
    /**
     * Respuesta única al solicitar el enlace, exista o no la cuenta.
     */
    public const MENSAJE_ENLACE_SOLICITADO = 'Si el correo pertenece a una cuenta de cliente, te enviaremos un enlace para restablecer tu contraseña. Revisa también la carpeta de correo no deseado.';

    /**
     * Rechazo cuando el enlace no es válido, venció o la cuenta ya no puede usarlo.
     */
    public const MENSAJE_ENLACE_INVALIDO = 'El enlace para restablecer la contraseña no es válido o ya venció. Solicita uno nuevo.';

    public function __construct(private AuditoriaService $auditoriaService) {}

    /**
     * Programa el envío del enlace para después de enviar la respuesta HTTP
     * (`defer()`, sin colas): la búsqueda de la cuenta y el envío SMTP no
     * alteran el tiempo de respuesta, así que no se puede averiguar por tiempo
     * si el correo tiene cuenta.
     */
    public function solicitarEnlace(string $correo): void
    {
        defer(fn () => $this->enviarEnlace($correo), 'enviar-enlace-restablecimiento');
    }

    /**
     * Envía el enlace de restablecimiento si el correo es de una cuenta de
     * Propietario activa. No lanza excepciones: los fallos del transporte se
     * registran sin datos personales y la respuesta al usuario no cambia.
     */
    public function enviarEnlace(string $correo): void
    {
        $correo = Str::lower(trim($correo));
        $cuenta = $this->cuentaClienteActiva($correo);

        if ($cuenta === null) {
            return;
        }

        try {
            Password::broker()->sendResetLink(['email' => $cuenta->email]);
        } catch (Throwable $excepcion) {
            Log::warning('No se pudo enviar el enlace de restablecimiento de contraseña.', [
                'usuario_id' => $cuenta->id,
                'excepcion' => $excepcion::class,
            ]);
        }
    }

    /**
     * Restablece la contraseña con el token del enlace.
     *
     * @param  array{token: string, email: string, password: string}  $datos
     *
     * @throws ValidationException Si el token no es válido o la cuenta no es de Propietario activa.
     */
    public function restablecer(array $datos, ?string $ip = null, ?string $userAgent = null): User
    {
        $titular = $this->cuentaClienteActiva(Str::lower(trim($datos['email'])));

        if ($titular === null) {
            throw ValidationException::withMessages(['email' => [self::MENSAJE_ENLACE_INVALIDO]]);
        }

        $restablecida = null;

        $estado = Password::broker()->reset(
            ['email' => $titular->email, 'token' => $datos['token'], 'password' => $datos['password']],
            function (User $cuenta, string $contrasena) use ($titular, &$restablecida, $ip, $userAgent): void {
                if ($cuenta->isNot($titular)) {
                    return;
                }

                $cuenta->forceFill([
                    'password' => $contrasena,
                    'remember_token' => Str::random(60),
                ]);

                if ($cuenta->email_verified_at === null) {
                    $cuenta->forceFill([
                        'email_verified_at' => now(),
                        'google_id' => null,
                        'avatar_url' => null,
                    ]);
                }

                $cuenta->save();

                $this->auditoriaService->registrar(
                    'contrasena_restablecida',
                    'usuario',
                    $cuenta->id,
                    null,
                    ['origen' => 'correo'],
                    $cuenta->id,
                    $ip,
                    $userAgent,
                );

                event(new PasswordReset($cuenta));
                $restablecida = $cuenta;
            },
        );

        if ($estado !== Password::PASSWORD_RESET || ! $restablecida instanceof User) {
            throw ValidationException::withMessages(['email' => [self::MENSAJE_ENLACE_INVALIDO]]);
        }

        return $restablecida;
    }

    /**
     * Cuenta de Propietario activa con ese correo (sin distinguir mayúsculas), o NULL.
     */
    private function cuentaClienteActiva(string $correo): ?User
    {
        return User::query()
            ->cuentaPropietarioActiva()
            ->whereRaw('LOWER(users.email) = ?', [Str::lower($correo)])
            ->orderBy('id')
            ->first();
    }
}
