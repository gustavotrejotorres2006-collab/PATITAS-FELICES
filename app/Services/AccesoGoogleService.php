<?php

namespace App\Services;

use App\Exceptions\CorreoSinVerificarException;
use App\Models\Propietario;
use App\Models\User;
use Closure;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
 * - Si esa cuenta tiene el correo SIN verificar nunca se asocia sola: pudo
 *   registrarla otra persona con un correo ajeno y tener ya sus datos. Se
 *   lanza `CorreoSinVerificarException` y el titular del buzón elige entre
 *   demostrar que la cuenta es suya con su contraseña
 *   (`asociarConContrasena()`) o empezar una cuenta nueva y vacía con su
 *   correo (`crearLiberandoCorreo()`), que cierra la anterior.
 * - Con sesión iniciada, el cliente puede vincular o desvincular Google desde
 *   «Mi cuenta» (`vincular()`, `desvincular()`); desvincular pide su contraseña.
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
     * Rechazo al vincular una cuenta de Google que ya usa otra cuenta o cuyo
     * correo pertenece a otra cuenta de la clínica.
     */
    public const MENSAJE_GOOGLE_EN_USO = 'No podemos vincular esa cuenta de Google porque ya se usa en otra cuenta. Elige otra o comunícate con la clínica.';

    /**
     * Rechazo de la contraseña al resolver un conflicto de correo.
     */
    public const MENSAJE_CONTRASENA_INCORRECTA = 'La contraseña no es correcta.';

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
     * @throws CorreoSinVerificarException Si el correo pertenece a una cuenta de cliente sin verificar.
     */
    public function resolverCuenta(SocialiteUser $googleUser, ?string $ip = null, ?string $userAgent = null): User
    {
        $identidad = $this->identidad($googleUser);

        return $this->enTransaccion(
            fn (): User => $this->resolverEnTransaccion($identidad, $ip, $userAgent),
            self::MENSAJE_GENERICO,
        );
    }

    /**
     * Valida los datos que envía Google: exige id y un correo confirmado.
     *
     * @throws ValidationException
     */
    public function identidad(SocialiteUser $googleUser): IdentidadGoogle
    {
        $googleId = trim((string) $googleUser->getId());
        $correo = Str::lower(trim((string) $googleUser->getEmail()));

        if ($googleId === '' || $correo === '') {
            $this->rechazar(self::MENSAJE_GENERICO);
        }

        if (! $this->correoVerificado($googleUser)) {
            $this->rechazar(self::MENSAJE_CORREO_NO_VERIFICADO);
        }

        return new IdentidadGoogle(
            googleId: $googleId,
            correo: $correo,
            nombre: $this->nombreDesdeGoogle($googleUser, $correo),
            avatar: $this->avatarValido($googleUser->getAvatar()),
            esAutoridad: $this->googleEsAutoridadDelCorreo($googleUser, $correo),
        );
    }

    /**
     * Conflicto de correo, opción «la cuenta es mía»: asocia Google a la
     * cuenta existente si la contraseña es correcta. Conserva la contraseña y
     * los datos, porque ambos accesos son de la misma persona.
     *
     * @throws ValidationException Con la clave `password` si la contraseña no coincide.
     */
    public function asociarConContrasena(IdentidadGoogle $identidad, string $contrasena, ?string $ip = null, ?string $userAgent = null): User
    {
        return $this->enTransaccion(function () use ($identidad, $contrasena, $ip, $userAgent): User {
            $cuenta = $this->bloquearPorCorreo($identidad->correo);

            if ($cuenta === null || ! $this->esCuentaPropietarioActiva($cuenta) || ! Hash::check($contrasena, $cuenta->password)) {
                throw ValidationException::withMessages(['password' => [self::MENSAJE_CONTRASENA_INCORRECTA]]);
            }

            if ($cuenta->google_id !== null) {
                $this->rechazar(self::MENSAJE_OTRA_CUENTA_GOOGLE);
            }

            $this->rechazarSiGoogleEstaEnUso($identidad, $cuenta);

            return $this->asociar($cuenta, $identidad, $ip, $userAgent);
        }, self::MENSAJE_GENERICO);
    }

    /**
     * Conflicto de correo, opción «empezar una cuenta nueva»: el titular del
     * buzón recupera su correo sin heredar nada de quien lo registró. La
     * cuenta anterior se desactiva, pierde el correo, la contraseña y su
     * Google, y conserva sus registros para que la clínica pueda revisarlos.
     *
     * Exige que Google sea autoridad del correo: una cuenta de Google creada
     * con un correo de otro proveedor no basta para cerrar la cuenta de otro.
     *
     * @throws ValidationException
     */
    public function crearLiberandoCorreo(IdentidadGoogle $identidad, ?string $ip = null, ?string $userAgent = null): User
    {
        return $this->enTransaccion(function () use ($identidad, $ip, $userAgent): User {
            $anterior = $this->bloquearPorCorreo($identidad->correo);

            if (! $identidad->esAutoridad
                || ($anterior !== null && ($anterior->email_verified_at !== null || ! $this->esCuentaPropietarioActiva($anterior)))) {
                $this->rechazar(self::MENSAJE_GENERICO);
            }

            if ($anterior !== null) {
                $this->liberarCorreo($anterior, $ip, $userAgent);
            }

            return $this->crearCuenta($identidad, $ip, $userAgent);
        }, self::MENSAJE_GENERICO);
    }

    /**
     * Vincula una cuenta de Google a la cuenta con sesión iniciada. El correo
     * de Google puede ser distinto del de la cuenta; solo si es el mismo y
     * Google es autoridad de él, queda verificado.
     *
     * @throws ValidationException Con la clave `google`.
     */
    public function vincular(User $usuario, IdentidadGoogle $identidad, ?string $ip = null, ?string $userAgent = null): User
    {
        return $this->enTransaccion(function () use ($usuario, $identidad, $ip, $userAgent): User {
            $cuenta = User::query()->cuentaPropietarioActiva()->whereKey($usuario->getKey())->lockForUpdate()->first();

            if ($cuenta === null) {
                $this->rechazar(self::MENSAJE_GENERICO, 'google');
            }

            if ($cuenta->google_id === $identidad->googleId) {
                return $cuenta;
            }

            if ($cuenta->google_id !== null) {
                $this->rechazar(self::MENSAJE_OTRA_CUENTA_GOOGLE, 'google');
            }

            $this->rechazarSiGoogleEstaEnUso($identidad, $cuenta, 'google');

            return $this->asociar($cuenta, $identidad, $ip, $userAgent);
        }, self::MENSAJE_GOOGLE_EN_USO, 'google');
    }

    /**
     * Crea o cambia la contraseña con la que la cuenta entra con su correo.
     */
    public function crearContrasena(User $usuario, string $contrasena, ?string $ip = null, ?string $userAgent = null): void
    {
        DB::transaction(function () use ($usuario, $contrasena, $ip, $userAgent): void {
            $accion = $usuario->sin_contrasena ? 'contrasena_creada' : 'contrasena_cambiada';

            $usuario->forceFill(['password' => $contrasena, 'remember_token' => Str::random(60)])->save();

            $this->auditoriaService->registrar($accion, 'usuario', $usuario->id, null, ['origen' => 'mi_cuenta'], $usuario->id, $ip, $userAgent);
        });
    }

    /**
     * Quita la cuenta de Google. Quien llama debe haber confirmado antes la
     * contraseña de la cuenta, que es el acceso que le queda al cliente.
     */
    public function desvincular(User $usuario, ?string $ip = null, ?string $userAgent = null): void
    {
        DB::transaction(function () use ($usuario, $ip, $userAgent): void {
            $cuenta = User::query()->whereKey($usuario->getKey())->lockForUpdate()->firstOrFail();

            if ($cuenta->google_id === null) {
                return;
            }

            $cuenta->forceFill([
                'google_id' => null,
                'avatar_url' => null,
                'remember_token' => Str::random(60),
            ])->save();

            $this->auditoriaService->registrar(
                'cuenta_google_desvinculada',
                'usuario',
                $cuenta->id,
                ['google_asociado' => true],
                ['google_asociado' => false],
                $cuenta->id,
                $ip,
                $userAgent,
            );
        }, attempts: 3);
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
        IdentidadGoogle $identidad,
        ?string $ip,
        ?string $userAgent,
    ): User {
        $porGoogle = User::query()
            ->where('users.google_id', $identidad->googleId)
            ->lockForUpdate()
            ->first();

        if ($porGoogle !== null) {
            if (! $this->esCuentaPropietarioActiva($porGoogle)) {
                $this->rechazar(self::MENSAJE_GENERICO);
            }

            return $this->actualizarAvatar($porGoogle, $identidad->avatar);
        }

        if ($this->esCorreoDelPersonal($identidad->correo)) {
            $this->rechazar(self::MENSAJE_CUENTA_PERSONAL);
        }

        $porCorreo = $this->bloquearPorCorreo($identidad->correo);

        if ($porCorreo !== null) {
            return $this->asociarCuentaExistente($porCorreo, $identidad, $ip, $userAgent);
        }

        return $this->crearCuenta($identidad, $ip, $userAgent);
    }

    private function esCorreoDelPersonal(string $correo): bool
    {
        return User::query()->personal()->whereRaw('LOWER(users.email) = ?', [$correo])->exists();
    }

    /**
     * Localiza la cuenta por correo sin bloquear y después bloquea solo esa
     * fila por clave primaria.
     */
    private function bloquearPorCorreo(string $correo): ?User
    {
        $id = User::query()
            ->whereRaw('LOWER(users.email) = ?', [$correo])
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : User::query()->whereKey($id)->lockForUpdate()->first();
    }

    /**
     * Asocia la cuenta de Google a una cuenta de Propietario existente, con el
     * correo verificado y sin `google_id`.
     *
     * Solo se asocia si Google es autoridad del correo: de lo contrario,
     * alguien podría crear una cuenta de Google con un correo ajeno (Google la
     * marca como verificada tras confirmar el buzón una vez, aunque luego el
     * correo cambie de dueño) y tomar la cuenta existente. En ese caso se
     * rechaza con el mensaje genérico; el cliente puede entrar con su
     * contraseña y vincular Google desde «Mi cuenta».
     *
     * @throws ValidationException
     * @throws CorreoSinVerificarException
     */
    private function asociarCuentaExistente(User $cuenta, IdentidadGoogle $identidad, ?string $ip, ?string $userAgent): User
    {
        if (User::query()->personal()->whereKey($cuenta->getKey())->exists()) {
            $this->rechazar(self::MENSAJE_CUENTA_PERSONAL);
        }

        if (! $this->esCuentaPropietarioActiva($cuenta)) {
            $this->rechazar(self::MENSAJE_GENERICO);
        }

        if ($cuenta->email_verified_at === null) {
            throw new CorreoSinVerificarException($identidad);
        }

        if ($cuenta->google_id !== null) {
            $this->rechazar(self::MENSAJE_OTRA_CUENTA_GOOGLE);
        }

        if (! $identidad->esAutoridad) {
            $this->rechazar(self::MENSAJE_GENERICO);
        }

        return $this->asociar($cuenta, $identidad, $ip, $userAgent);
    }

    /**
     * Guarda la cuenta de Google en la cuenta ya bloqueada y lo audita. Marca
     * el correo como verificado solo si Google es autoridad de ese correo.
     */
    private function asociar(User $cuenta, IdentidadGoogle $identidad, ?string $ip, ?string $userAgent): User
    {
        $verifica = $cuenta->email_verified_at === null
            && $identidad->esAutoridad
            && Str::lower((string) $cuenta->email) === $identidad->correo;

        $cuenta->forceFill([
            'google_id' => $identidad->googleId,
            'avatar_url' => $identidad->avatar ?? $cuenta->avatar_url,
            'email_verified_at' => $verifica ? now() : $cuenta->email_verified_at,
        ])->save();

        $this->auditoriaService->registrar(
            'cuenta_google_asociada',
            'usuario',
            $cuenta->id,
            ['google_asociado' => false],
            ['google_asociado' => true, ...($verifica ? ['correo_verificado' => true] : [])],
            $cuenta->id,
            $ip,
            $userAgent,
        );

        return $cuenta;
    }

    /**
     * Rechaza una cuenta de Google que ya entra a otra cuenta, o cuyo correo
     * es el de otra cuenta (de cliente o del personal): vincularla haría
     * ambiguo a qué cuenta pertenece.
     *
     * @throws ValidationException
     */
    private function rechazarSiGoogleEstaEnUso(IdentidadGoogle $identidad, User $cuenta, string $clave = 'email'): void
    {
        $enUso = User::query()
            ->whereKeyNot($cuenta->getKey())
            ->where(fn (Builder $query) => $query
                ->where('users.google_id', $identidad->googleId)
                ->orWhereRaw('LOWER(users.email) = ?', [$identidad->correo]))
            ->exists();

        if ($enUso) {
            $this->rechazar(self::MENSAJE_GOOGLE_EN_USO, $clave);
        }
    }

    /**
     * Desactiva la cuenta sin verificar que ocupaba el correo y le quita todos
     * sus accesos. Cambiar el hash de la contraseña cierra sus sesiones
     * abiertas (`AuthenticateSession`). El correo se sustituye por uno del
     * dominio reservado `.invalid`, que nunca recibe mensajes.
     */
    private function liberarCorreo(User $cuenta, ?string $ip, ?string $userAgent): void
    {
        $cuenta->forceFill([
            'email' => "cuenta-{$cuenta->id}-".Str::lower(Str::random(12)).'@correo-liberado.invalid',
            'estado' => 'inactivo',
            'password' => Str::random(64),
            'remember_token' => Str::random(60),
            'google_id' => null,
            'avatar_url' => null,
        ])->save();

        $this->auditoriaService->registrar(
            'correo_cuenta_liberado',
            'usuario',
            $cuenta->id,
            ['estado' => 'activo'],
            ['estado' => 'inactivo', 'motivo' => 'titular_del_correo_entro_con_google'],
            null,
            $ip,
            $userAgent,
        );
    }

    /**
     * Crea la cuenta de Propietario con una contraseña aleatoria que nadie
     * conoce (el cast `hashed` la cifra), de modo que solo puede entrar con Google.
     *
     * @throws ValidationException
     */
    private function crearCuenta(
        IdentidadGoogle $identidad,
        ?string $ip,
        ?string $userAgent,
    ): User {
        try {
            $rol = $this->roleService->rolPropietario();
        } catch (ValidationException) {
            $this->rechazar(self::MENSAJE_GENERICO);
        }

        $cuenta = new User([
            'name' => $identidad->nombre,
            'email' => $identidad->correo,
            'password' => Str::random(64),
        ]);

        $cuenta->forceFill([
            'role_id' => $rol->id,
            'estado' => 'activo',
            'google_id' => $identidad->googleId,
            'avatar_url' => $identidad->avatar,
            'email_verified_at' => now(),
            'sin_contrasena' => true,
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
     * Ejecuta la operación en una transacción con reintentos. Una carrera
     * contra los índices únicos de `users` se rechaza con el mensaje indicado.
     *
     * @param  Closure(): User  $operacion
     *
     * @throws ValidationException
     */
    private function enTransaccion(Closure $operacion, string $mensaje, string $clave = 'email'): User
    {
        try {
            return DB::transaction($operacion, attempts: 3);
        } catch (UniqueConstraintViolationException|DeadlockException) {
            $this->rechazar($mensaje, $clave);
        }
    }

    /**
     * Lanza el rechazo; la clave por defecto es la que muestra la vista de
     * inicio de sesión.
     *
     * @throws ValidationException
     */
    private function rechazar(string $mensaje, string $clave = 'email'): never
    {
        throw ValidationException::withMessages([$clave => [$mensaje]]);
    }
}
