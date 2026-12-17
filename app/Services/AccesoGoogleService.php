<?php

namespace App\Services;

use App\Models\Propietario;
use App\Models\User;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\AbstractUser as SocialiteUser;

/**
 * Resuelve la cuenta de cliente (rol «Propietario») que inicia sesión con Google.
 *
 * Reglas:
 * - Solo se aceptan correos que Google marca como verificados.
 * - Una cuenta del personal nunca inicia sesión con Google, aunque el correo coincida.
 * - Una cuenta de Propietario existente sin `google_id` se asocia a la cuenta
 *   de Google solo si está activa, con rol activo y Google es autoridad del
 *   correo (ver `googleEsAutoridadDelCorreo()`); si no, la asocia la clínica.
 *   Si el correo de esa cuenta no estaba verificado, Google la reclama: como
 *   Google demuestra la propiedad del buzón, se marca el correo como
 *   verificado y se invalidan la contraseña y el `remember_token` que eligió
 *   quien la registró. Así, registrar antes un correo ajeno no da la cuenta.
 * - Si no hay cuenta, se crea una de Propietario con contraseña inutilizable.
 * - Nunca se vincula la cuenta con una ficha de `propietarios`: eso lo hace un
 *   Administrador mediante `VinculacionPropietarioService`.
 *
 * Todos los rechazos lanzan `ValidationException` con la clave `email`, que la
 * vista de inicio de sesión ya muestra.
 */
class AccesoGoogleService
{
    /**
     * Rechazo genérico: no revela si la cuenta existe, está inactiva o tiene otro rol.
     */
    public const MENSAJE_GENERICO = 'No es posible iniciar sesión con esta cuenta de Google. Comunícate con la clínica.';

    /**
     * Rechazo cuando Google no confirma el correo de la cuenta.
     */
    public const MENSAJE_CORREO_NO_VERIFICADO = 'Google no confirmó el correo electrónico de tu cuenta. Verifícalo en Google e inténtalo de nuevo.';

    /**
     * Rechazo cuando el correo pertenece a una cuenta del personal.
     */
    public const MENSAJE_CUENTA_PERSONAL = 'Esta cuenta de correo pertenece al personal de la clínica; inicia sesión con tu contraseña.';

    /**
     * Rechazo cuando la cuenta de cliente ya está asociada a otra cuenta de Google.
     */
    public const MENSAJE_OTRA_CUENTA_GOOGLE = 'Tu cuenta de cliente ya está asociada a otra cuenta de Google.';

    /**
     * Longitud máxima de `users.avatar_url`.
     */
    private const MAXIMO_AVATAR = 2048;

    /**
     * Longitud máxima de `users.name`.
     */
    private const MAXIMO_NOMBRE = 255;

    /**
     * Dominios de correo administrados por Google (cuentas de consumidor).
     */
    private const DOMINIOS_GOOGLE = ['gmail.com', 'googlemail.com'];

    public function __construct(
        private RoleService $roleService,
        private AuditoriaService $auditoriaService,
    ) {}

    /**
     * Indica si el inicio de sesión con Google está configurado. Es la única
     * condición que usan el botón de la vista y `GoogleController`.
     */
    public static function habilitado(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /**
     * Devuelve la cuenta de Propietario que corresponde a la cuenta de Google:
     * la asociada por `google_id`, una existente con el mismo correo (a la que
     * se asocia el `google_id`) o una nueva.
     *
     * @throws ValidationException Si la cuenta de Google no puede iniciar sesión.
     */
    public function resolverCuenta(SocialiteUser $googleUser, ?string $ip = null, ?string $userAgent = null): User
    {
        $googleId = trim((string) $googleUser->getId());
        $correo = Str::lower(trim((string) $googleUser->getEmail()));

        if ($googleId === '' || $correo === '') {
            $this->rechazar(self::MENSAJE_GENERICO);
        }

        if (! $this->correoVerificado($googleUser)) {
            $this->rechazar(self::MENSAJE_CORREO_NO_VERIFICADO);
        }

        $avatar = $this->avatarValido($googleUser->getAvatar());

        try {
            return DB::transaction(
                fn (): User => $this->resolverEnTransaccion($googleUser, $googleId, $correo, $avatar, $ip, $userAgent),
                attempts: 3,
            );
        } catch (UniqueConstraintViolationException|DeadlockException) {
            $this->rechazar(self::MENSAJE_GENERICO);
        }
    }

    /**
     * Ficha de propietario registrada en la clínica (origen `clinica`),
     * activa, sin cuenta y sin fusionar cuyo correo coincide (sin distinguir
     * mayúsculas) con el de la cuenta. Las fichas del portal nunca se
     * sugieren: su correo lo fijó el cliente y solo se vinculan con
     * verificación presencial. Es solo una
     * sugerencia para que un Administrador verifique y vincule; nunca se
     * vincula automáticamente. NULL si no hay exactamente una coincidencia.
     *
     * Se conserva `LOWER(...)` porque los correos de `propietarios` no se
     * guardan normalizados; la consulta no bloquea filas.
     */
    public function fichaSugerida(User $cuenta): ?Propietario
    {
        $correo = Str::lower(trim((string) $cuenta->email));

        if ($correo === '') {
            return null;
        }

        $fichas = Propietario::query()
            ->activo()
            ->sinCuenta()
            ->sinFusionar()
            ->where('propietarios.origen', Propietario::ORIGEN_CLINICA)
            ->whereRaw('LOWER(propietarios.email) = ?', [$correo])
            ->orderBy('propietarios.id')
            ->limit(2)
            ->get();

        return $fichas->count() === 1 ? $fichas->first() : null;
    }

    /**
     * Resuelve la cuenta dentro de la transacción, bloqueando las filas leídas.
     *
     * La búsqueda por correo no distingue mayúsculas (`LOWER(users.email)`),
     * porque SQLite compara con `=` de forma sensible y un correo del personal
     * guardado como `Ana@Clinica.mx` no se detectaría:
     * 1. Primero, sin bloquear, se rechaza si alguna cuenta del personal tiene
     *    ese correo; si hubiera varias coincidencias, prevalece este rechazo.
     * 2. Después se localiza el id con una lectura sin bloqueo (el menor, si
     *    hubiera varias) y se bloquea solo esa fila por clave primaria con
     *    `lockForUpdate()`, evitando bloqueos de hueco o de tabla completa.
     *
     * Entre la lectura y el bloqueo otra transacción podría crear la cuenta;
     * el índice único de `users.email` lo impide y la excepción se rechaza
     * con el mensaje genérico en `resolverCuenta()`.
     *
     * @throws ValidationException
     */
    private function resolverEnTransaccion(
        SocialiteUser $googleUser,
        string $googleId,
        string $correo,
        ?string $avatar,
        ?string $ip,
        ?string $userAgent,
    ): User {
        $porGoogle = User::query()
            ->where('users.google_id', $googleId)
            ->lockForUpdate()
            ->first();

        if ($porGoogle !== null) {
            if (! $this->esCuentaPropietarioActiva($porGoogle)) {
                $this->rechazar(self::MENSAJE_GENERICO);
            }

            return $this->actualizarAvatar($porGoogle, $avatar);
        }

        if (User::query()->personal()->whereRaw('LOWER(users.email) = ?', [$correo])->exists()) {
            $this->rechazar(self::MENSAJE_CUENTA_PERSONAL);
        }

        $idPorCorreo = User::query()
            ->whereRaw('LOWER(users.email) = ?', [$correo])
            ->orderBy('id')
            ->value('id');

        $porCorreo = $idPorCorreo === null
            ? null
            : User::query()->whereKey($idPorCorreo)->lockForUpdate()->first();

        if ($porCorreo !== null) {
            return $this->asociarCuentaExistente($porCorreo, $googleUser, $googleId, $correo, $avatar, $ip, $userAgent);
        }

        return $this->crearCuenta($googleUser, $googleId, $correo, $avatar, $ip, $userAgent);
    }

    /**
     * Asocia la cuenta de Google a una cuenta de Propietario existente sin
     * `google_id` (por ejemplo, registrada con correo y contraseña).
     *
     * Si el correo no estaba verificado, la cuenta se reclama: su contraseña
     * la eligió alguien que no demostró controlar el buzón, así que se
     * reemplaza por una aleatoria (el titular puede restablecerla por correo)
     * y se rota el `remember_token`. Al cambiar el hash de la contraseña,
     * `AuthenticateSession` cierra las sesiones abiertas con la anterior.
     *
     * Solo se asocia si Google es autoridad del correo: de lo contrario,
     * alguien podría crear una cuenta de Google con un correo ajeno (Google la
     * marca como verificada tras confirmar el buzón una vez, aunque luego el
     * correo cambie de dueño) y tomar la cuenta existente. En ese caso se
     * rechaza con el mensaje genérico y la asociación la hace la clínica.
     *
     * @throws ValidationException
     */
    private function asociarCuentaExistente(
        User $cuenta,
        SocialiteUser $googleUser,
        string $googleId,
        string $correo,
        ?string $avatar,
        ?string $ip,
        ?string $userAgent,
    ): User {
        if (User::query()->personal()->whereKey($cuenta->getKey())->exists()) {
            $this->rechazar(self::MENSAJE_CUENTA_PERSONAL);
        }

        if (! $this->esCuentaPropietarioActiva($cuenta)) {
            $this->rechazar(self::MENSAJE_GENERICO);
        }

        if ($cuenta->google_id !== null) {
            $this->rechazar(self::MENSAJE_OTRA_CUENTA_GOOGLE);
        }

        if (! $this->googleEsAutoridadDelCorreo($googleUser, $correo)) {
            $this->rechazar(self::MENSAJE_GENERICO);
        }

        $reclamada = $cuenta->email_verified_at === null;

        $cuenta->forceFill(['google_id' => $googleId]);

        if ($avatar !== null) {
            $cuenta->forceFill(['avatar_url' => $avatar]);
        }

        if ($reclamada) {
            $cuenta->forceFill([
                'email_verified_at' => now(),
                'password' => Str::random(64),
                'remember_token' => Str::random(60),
            ]);
        }

        $cuenta->save();

        $this->auditoriaService->registrar(
            'cuenta_google_asociada',
            'usuario',
            $cuenta->id,
            ['google_asociado' => false],
            $reclamada
                ? ['google_asociado' => true, 'correo_verificado' => true, 'contrasena_invalidada' => true]
                : ['google_asociado' => true],
            $cuenta->id,
            $ip,
            $userAgent,
        );

        return $cuenta;
    }

    /**
     * Crea la cuenta de Propietario con una contraseña aleatoria que nadie
     * conoce (el cast `hashed` la cifra), de modo que solo puede entrar con Google.
     *
     * @throws ValidationException
     */
    private function crearCuenta(
        SocialiteUser $googleUser,
        string $googleId,
        string $correo,
        ?string $avatar,
        ?string $ip,
        ?string $userAgent,
    ): User {
        try {
            $rol = $this->roleService->rolPropietario();
        } catch (ValidationException) {
            $this->rechazar(self::MENSAJE_GENERICO);
        }

        $cuenta = new User([
            'name' => $this->nombreDesdeGoogle($googleUser, $correo),
            'email' => $correo,
            'password' => Str::random(64),
        ]);

        $cuenta->forceFill([
            'role_id' => $rol->id,
            'estado' => 'activo',
            'google_id' => $googleId,
            'avatar_url' => $avatar,
            'email_verified_at' => now(),
        ])->save();

        $this->auditoriaService->registrar(
            'cuenta_cliente_registrada',
            'usuario',
            $cuenta->id,
            null,
            ['origen' => 'google', 'role_id' => $rol->id, 'estado' => 'activo'],
            $cuenta->id,
            $ip,
            $userAgent,
        );

        return $cuenta;
    }

    /**
     * Actualiza el avatar si Google envía uno válido y distinto del guardado.
     */
    private function actualizarAvatar(User $cuenta, ?string $avatar): User
    {
        if ($avatar !== null && $cuenta->avatar_url !== $avatar) {
            $cuenta->forceFill(['avatar_url' => $avatar])->save();
        }

        return $cuenta;
    }

    /**
     * Indica si la cuenta es de Propietario, está activa y su rol está activo.
     */
    private function esCuentaPropietarioActiva(User $cuenta): bool
    {
        return User::query()->cuentaPropietarioActiva()->whereKey($cuenta->getKey())->exists();
    }

    /**
     * Google informa `email_verified` en los datos crudos como booleano o como texto.
     */
    private function correoVerificado(SocialiteUser $googleUser): bool
    {
        $verificado = $googleUser->getRaw()['email_verified'] ?? null;

        return $verificado === true || $verificado === 'true';
    }

    /**
     * Google es autoridad del correo si es una cuenta de consumidor
     * (`@gmail.com`, `@googlemail.com`) o si el reclamo `hd` de Google
     * Workspace coincide (sin distinguir mayúsculas) con el dominio del correo.
     */
    private function googleEsAutoridadDelCorreo(SocialiteUser $googleUser, string $correo): bool
    {
        $dominio = Str::lower(Str::afterLast($correo, '@'));

        if (in_array($dominio, self::DOMINIOS_GOOGLE, true)) {
            return true;
        }

        $dominioAlojado = $googleUser->getRaw()['hd'] ?? null;

        return is_string($dominioAlojado)
            && $dominioAlojado !== ''
            && Str::lower(trim($dominioAlojado)) === $dominio;
    }

    /**
     * Devuelve la URL del avatar solo si es `https` y cabe en la columna.
     */
    private function avatarValido(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > self::MAXIMO_AVATAR || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https' ? $url : null;
    }

    /**
     * Nombre del perfil de Google o, si viene vacío, el prefijo del correo.
     */
    private function nombreDesdeGoogle(SocialiteUser $googleUser, string $correo): string
    {
        $nombre = trim((string) $googleUser->getName());

        if ($nombre === '') {
            $nombre = Str::before($correo, '@');
        }

        return mb_substr($nombre, 0, self::MAXIMO_NOMBRE);
    }

    /**
     * Lanza el rechazo con la clave `email` que muestra la vista de inicio de sesión.
     *
     * @throws ValidationException
     */
    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['email' => [$mensaje]]);
    }
}
