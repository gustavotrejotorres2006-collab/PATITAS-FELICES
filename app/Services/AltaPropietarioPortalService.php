<?php

namespace App\Services;

use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
use App\Models\VinculacionPropietario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alta propia desde el portal de clientes: el Propietario registra su ficha
 * (origen `portal`) y las mascotas de sus fichas vinculadas.
 *
 * Reutiliza `PropietarioService` y `MascotaService` para el registro y la
 * auditoría (que solo guarda el código y los nombres de los campos
 * informados, nunca sus valores) y `VinculacionPropietarioService` para la
 * vinculación de la ficha nueva con la cuenta que la creó.
 */
class AltaPropietarioPortalService
{
    /**
     * Mensaje cuando ya existe una ficha de la clínica con el correo de la cuenta.
     */
    public const MENSAJE_FICHA_EXISTENTE = 'La clínica ya tiene una ficha registrada con tu correo. Solicita la vinculación desde el inicio de tu cuenta o comunícate con la clínica.';

    /**
     * Mensaje cuando la cuenta ya tiene una ficha vinculada.
     */
    public const MENSAJE_YA_VINCULADA = 'Tu cuenta ya tiene una ficha de propietario vinculada.';

    /**
     * Mensaje cuando la cuenta tiene una solicitud de vinculación en revisión.
     */
    public const MENSAJE_SOLICITUD_PENDIENTE = 'Tienes una solicitud de vinculación en revisión. Espera a que la clínica la confirme.';

    /**
     * Mensaje cuando la cuenta no tiene el correo verificado.
     */
    public const MENSAJE_CORREO_NO_VERIFICADO = 'Tu cuenta aún no tiene el correo verificado. Comunícate con la clínica.';

    /**
     * Mensaje cuando la ficha elegida para la mascota no es del cliente.
     */
    public const MENSAJE_FICHA_AJENA = 'Selecciona una de tus fichas de propietario.';

    /**
     * Máximo de mascotas activas sin validar por la clínica que puede tener
     * una ficha antes de que el cliente registre otra desde el portal.
     */
    public const MAXIMO_MASCOTAS_SIN_VALIDAR = 10;

    /**
     * Mensaje cuando la ficha alcanza `MAXIMO_MASCOTAS_SIN_VALIDAR`.
     */
    public const MENSAJE_TOPE_MASCOTAS_SIN_VALIDAR = 'Ya registraste varias mascotas pendientes de validar. La clínica las confirmará en tu próxima visita.';

    public function __construct(
        private PropietarioService $propietarioService,
        private MascotaService $mascotaService,
        private VinculacionPropietarioService $vinculacionService,
    ) {}

    /**
     * Motivo por el que la cuenta no puede registrar su propia ficha, o NULL
     * si puede hacerlo. Lectura sin bloqueo: `registrarFicha()` lo vuelve a
     * evaluar con la cuenta bloqueada.
     *
     * Sin correo saliente, la cuenta sin verificar puede registrar su ficha.
     * En ese caso no se compara su correo con el de las fichas: el aviso
     * revelaría a cualquiera si un correo ajeno pertenece a un cliente.
     */
    public function motivoBloqueoAlta(User $cuenta): ?string
    {
        $verificado = $cuenta->email_verified_at !== null;

        if (! $verificado && CorreoTransaccionalService::disponible()) {
            return self::MENSAJE_CORREO_NO_VERIFICADO;
        }

        $tieneFicha = Propietario::query()->where('propietarios.user_id', $cuenta->getKey())->exists()
            || VinculacionPropietario::query()->activa()->where('vinculaciones_propietario.user_id', $cuenta->getKey())->exists();

        if ($tieneFicha) {
            return self::MENSAJE_YA_VINCULADA;
        }

        if ($this->vinculacionService->solicitudPendienteDe($cuenta) !== null) {
            return self::MENSAJE_SOLICITUD_PENDIENTE;
        }

        if (! $verificado) {
            return null;
        }

        $correo = Str::lower(trim((string) $cuenta->email));

        $existeFichaConCorreo = $correo === '' || Propietario::query()
            ->activo()
            ->sinFusionar()
            ->whereRaw('LOWER(propietarios.email) = ?', [$correo])
            ->exists();

        return $existeFichaConCorreo ? self::MENSAJE_FICHA_EXISTENTE : null;
    }

    /**
     * Registra la ficha del propio cliente con el correo de la cuenta (no
     * editable), origen `portal`, y la vincula a esa cuenta con el método
     * `alta_portal`. Un correo sin verificar no se copia a la ficha: podría
     * ser de otra persona y el personal lo tomaría por un contacto válido.
     *
     * Bloquea la cuenta antes de revalidar para que dos envíos simultáneos no
     * creen dos fichas.
     *
     * @param  array<string, mixed>  $datos  Nombre, apellido, teléfono y dirección validados.
     *
     * @throws ValidationException Si la cuenta no puede registrar su ficha.
     */
    public function registrarFicha(User $cuenta, array $datos, ?string $ip, ?string $userAgent): Propietario
    {
        return DB::transaction(function () use ($cuenta, $datos, $ip, $userAgent): Propietario {
            $cuentaBloqueada = User::query()
                ->cuentaPropietarioActiva()
                ->whereKey($cuenta->getKey())
                ->lockForUpdate()
                ->first(['users.id', 'users.email', 'users.email_verified_at']);

            if ($cuentaBloqueada === null) {
                throw ValidationException::withMessages([
                    'alta' => [AccesoGoogleService::MENSAJE_GENERICO],
                ]);
            }

            $motivo = $this->motivoBloqueoAlta($cuentaBloqueada);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['alta' => [$motivo]]);
            }

            $datosFicha = [
                'nombre' => $datos['nombre'] ?? null,
                'apellido' => $datos['apellido'] ?? null,
                'telefono' => $datos['telefono'] ?? null,
                'direccion' => $datos['direccion'] ?? null,
                'email' => $cuentaBloqueada->email_verified_at === null
                    ? null
                    : Str::lower(trim((string) $cuentaBloqueada->email)),
            ];

            $propietario = $this->propietarioService->registrar($datosFicha, $cuentaBloqueada->id, $ip, $userAgent);
            $propietario->forceFill(['origen' => Propietario::ORIGEN_PORTAL])->save();

            $this->vinculacionService->vincularAltaPortal($propietario, $cuentaBloqueada, $ip, $userAgent);

            return $propietario->refresh();
        }, attempts: 3);
    }

    /**
     * Registra una mascota en una ficha vinculada (activa) a la cuenta, con
     * origen `portal` (fijado con `forceFill()` porque no es asignable en
     * masa). Queda sin validar (`validado_por` NULL) hasta que el personal la
     * revise en la visita. La ficha admite como máximo
     * `MAXIMO_MASCOTAS_SIN_VALIDAR` mascotas activas de origen `portal` sin
     * validar (las registradas por la clínica no cuentan); el bloqueo de la
     * ficha serializa el conteo.
     *
     * @param  array<string, mixed>  $datos  Datos de la mascota validados.
     *
     * @throws ValidationException Si la ficha no pertenece a la cuenta, no está activa o alcanzó el tope.
     */
    public function registrarMascota(User $cuenta, Propietario $propietario, array $datos, ?string $ip, ?string $userAgent): Mascota
    {
        return DB::transaction(function () use ($cuenta, $propietario, $datos, $ip, $userAgent): Mascota {
            $fichaBloqueada = Propietario::query()
                ->whereKey($propietario->getKey())
                ->where('propietarios.user_id', $cuenta->getKey())
                ->activo()
                ->sinFusionar()
                ->lockForUpdate()
                ->first();

            $vinculada = $fichaBloqueada !== null && VinculacionPropietario::query()
                ->activa()
                ->where('vinculaciones_propietario.propietario_id', $fichaBloqueada->id)
                ->where('vinculaciones_propietario.user_id', $cuenta->getKey())
                ->exists();

            if (! $vinculada) {
                throw ValidationException::withMessages([
                    'propietario_id' => [self::MENSAJE_FICHA_AJENA],
                ]);
            }

            $mascotasSinValidar = $fichaBloqueada->mascotas()
                ->wherePivot('estado', 'activo')
                ->where('mascotas.estado', 'activo')
                ->where('mascotas.origen', Mascota::ORIGEN_PORTAL)
                ->whereNull('mascotas.validado_at')
                ->count();

            if ($mascotasSinValidar >= self::MAXIMO_MASCOTAS_SIN_VALIDAR) {
                throw ValidationException::withMessages([
                    'propietario_id' => [self::MENSAJE_TOPE_MASCOTAS_SIN_VALIDAR],
                ]);
            }

            $mascota = $this->mascotaService->registrarParaPropietario(
                $fichaBloqueada,
                $datos,
                (int) $cuenta->getKey(),
                $ip,
                $userAgent,
            );
            $mascota->forceFill(['origen' => Mascota::ORIGEN_PORTAL])->save();

            return $mascota;
        }, attempts: 3);
    }
}
