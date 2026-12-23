<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Registro propio de cuentas de cliente (rol «Propietario») con correo y contraseña.
 *
 * Reglas:
 * - La cuenta nace activa y con el correo SIN verificar: hasta que el cliente
 *   abre el enlace de verificación, `mi-cuenta` lo envía a la pantalla de
 *   verificación (`VerificarCorreoSiEsPosible`). Si la clínica no puede enviar
 *   correos, entra sin verificar y sin acceso a fichas de la clínica.
 * - Si el correo ya pertenece a cualquier cuenta (del personal, de Google o
 *   de otro registro) se rechaza con un mensaje genérico que no revela de qué
 *   tipo de cuenta se trata.
 * - Nunca se vincula con una ficha de `propietarios` ni con una cuenta de
 *   Google: Google lo vincula el cliente desde «Mi cuenta» (ver
 *   `AccesoGoogleService`) y la ficha la vincula la clínica.
 */
class RegistroClienteService
{
    /**
     * Rechazo genérico cuando el correo ya está registrado.
     */
    public const MENSAJE_CORREO_REGISTRADO = 'No es posible crear una cuenta con este correo. Si ya tienes una, inicia sesión con ella.';

    /**
     * Aviso cuando la cuenta se creó pero el correo de verificación no se pudo enviar.
     */
    public const MENSAJE_ENVIO_FALLIDO = 'Tu cuenta se creó, pero no pudimos enviar el correo de verificación. Solicita un nuevo enlace en unos minutos.';

    public function __construct(
        private RoleService $roleService,
        private AuditoriaService $auditoriaService,
    ) {}

    /**
     * Crea la cuenta de cliente y le envía el correo de verificación.
     *
     * Devuelve la cuenta y si el correo de verificación se envió: un fallo del
     * transporte no deshace el registro, el cliente puede pedir otro enlace.
     * Sin correo saliente configurado no se intenta el envío.
     *
     * @param  array{name: string, apellidos: string, email: string, telefono: string, password: string}  $datos
     * @return array{cuenta: User, correo_enviado: bool}
     *
     * @throws ValidationException Si el correo ya está registrado o el rol Propietario está desactivado.
     */
    public function registrar(array $datos, ?string $ip = null, ?string $userAgent = null): array
    {
        $correo = Str::lower(trim($datos['email']));

        try {
            $cuenta = DB::transaction(fn (): User => $this->crearCuenta($datos, $correo, $ip, $userAgent), attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $this->rechazar(self::MENSAJE_CORREO_REGISTRADO);
        }

        return [
            'cuenta' => $cuenta,
            'correo_enviado' => CorreoTransaccionalService::disponible() && $this->enviarVerificacion($cuenta),
        ];
    }

    /**
     * Envía (o reenvía) el enlace de verificación. Devuelve falso si el
     * transporte de correo falla; el detalle se registra sin datos personales.
     */
    public function enviarVerificacion(User $cuenta): bool
    {
        try {
            $cuenta->sendEmailVerificationNotification();

            return true;
        } catch (Throwable $excepcion) {
            Log::warning('No se pudo enviar el correo de verificación.', [
                'usuario_id' => $cuenta->id,
                'excepcion' => $excepcion::class,
            ]);

            return false;
        }
    }

    /**
     * Crea la cuenta dentro de la transacción. La comprobación del correo no
     * distingue mayúsculas porque hay cuentas del personal guardadas con
     * mayúsculas; el índice único de `users.email` cubre la carrera entre la
     * comprobación y la inserción.
     *
     * @param  array{name: string, apellidos: string, email: string, telefono: string, password: string}  $datos
     *
     * @throws ValidationException
     */
    private function crearCuenta(array $datos, string $correo, ?string $ip, ?string $userAgent): User
    {
        if (User::query()->whereRaw('LOWER(users.email) = ?', [$correo])->exists()) {
            $this->rechazar(self::MENSAJE_CORREO_REGISTRADO);
        }

        $rol = $this->roleService->rolPropietario();

        $cuenta = new User([
            'name' => trim($datos['name']).' '.trim($datos['apellidos']),
            'apellidos' => trim($datos['apellidos']),
            'email' => $correo,
            'telefono' => trim($datos['telefono']),
            'password' => $datos['password'],
        ]);

        $cuenta->forceFill([
            'role_id' => $rol->id,
            'estado' => 'activo',
            'email_verified_at' => null,
        ])->save();

        $this->auditoriaService->registrar(
            'cuenta_cliente_registrada',
            'usuario',
            $cuenta->id,
            null,
            ['origen' => 'correo', 'role_id' => $rol->id, 'estado' => 'activo'],
            $cuenta->id,
            $ip,
            $userAgent,
        );

        return $cuenta;
    }

    /**
     * @throws ValidationException
     */
    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['email' => [$mensaje]]);
    }
}
