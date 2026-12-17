<?php

namespace App\Services;

use App\Models\Profesional;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas de usuario y gestión de las cuentas del personal desde el portal.
 *
 * Las operaciones de gestión se ejecutan en una transacción que bloquea
 * (`lockForUpdate`, en orden de id para evitar interbloqueos) al actor, a la
 * cuenta afectada y a los Administradores activos. Así:
 *
 * - el actor debe seguir siendo Administrador activo con rol activo en el
 *   momento de escribir (si lo desactivaron mientras tanto, 403);
 * - dos cambios simultáneos no pueden dejar el portal sin Administrador activo.
 *
 * `role_id` y `estado` no son asignables en masa (`User::$fillable`): este
 * servicio los asigna explícitamente.
 */
class UserService
{
    /**
     * Máximo de registros que devuelven los listados auxiliares sin
     * paginación, para que no carguen tablas completas en memoria.
     */
    public const LIMITE_LISTADO = 500;

    public const MENSAJE_ULTIMO_ADMINISTRADOR = 'No se puede dejar el portal sin ningún Administrador activo. Activa o asigna otro Administrador antes de hacer este cambio.';

    public const MENSAJE_ROL_PROPIO = 'No puedes cambiar tu propio rol.';

    public const MENSAJE_DESACTIVACION_PROPIA = 'No puedes desactivar tu propia cuenta.';

    public const MENSAJE_CUENTA_PROFESIONAL = 'La cuenta está vinculada a un profesional: su nombre, correo y rol se administran desde la ficha del profesional.';

    public const MENSAJE_CORREO_DUPLICADO = 'Ya existe una cuenta con ese correo electrónico.';

    public const MENSAJE_ROL_VETERINARIO_INACTIVO = 'El rol Veterinario está inactivo. Actívalo antes de crear cuentas clínicas.';

    public const MENSAJE_ACTOR_NO_AUTORIZADO = 'No tienes permisos para gestionar las cuentas del personal.';

    public const MENSAJE_CUENTA_NO_GESTIONABLE = 'Solo el Superadministrador puede gestionar las cuentas de Administrador, y su propia cuenta solo la gestiona él.';

    public const MENSAJE_ROL_NO_ASIGNABLE = 'No tienes permisos para asignar ese rol.';

    /**
     * Campos que no se pueden modificar desde la gestión de usuarios en una
     * cuenta vinculada a un profesional.
     */
    private const CAMPOS_DE_PROFESIONAL = ['name', 'email', 'rol'];

    public function __construct(
        private AuditoriaService $auditoriaService = new AuditoriaService,
        private RoleService $roleService = new RoleService,
    ) {}

    /**
     * Crea una cuenta con la contraseña cifrada. `role_id` y `estado` se
     * asignan explícitamente porque no son asignables en masa.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        if (isset($data['password'])) {
            $data['password'] = Hash::make((string) $data['password']);
        }

        $usuario = new User(array_diff_key($data, array_flip(['role_id', 'estado'])));
        $usuario->forceFill(array_intersect_key($data, array_flip(['role_id', 'estado'])));
        $usuario->save();

        return $usuario;
    }

    public function findById(int $id): ?User
    {
        return User::query()->find($id);
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', $email)->first();
    }

    /**
     * @return Collection<int, User>
     */
    public function listActive(): Collection
    {
        return User::query()->where('estado', 'activo')->orderBy('name')->limit(self::LIMITE_LISTADO)->get();
    }

    /**
     * Registra una cuenta activa del personal con el rol indicado y deja
     * constancia de `usuario_registrado` (nombres de campos y rol, nunca la contraseña).
     *
     * @param  array{name: string, email: string, rol: string, password: string}  $datos
     *
     * @throws AuthorizationException si el actor ya no es Administrador activo.
     * @throws ValidationException
     */
    public function registrarPersonal(array $datos, int $actorId, ?string $ip, ?string $userAgent): User
    {
        return DB::transaction(function () use ($datos, $actorId, $ip, $userAgent): User {
            [, $bloqueados] = $this->bloquearCuentas(null, $actorId);
            $this->asegurarRolAsignable($bloqueados->firstWhere('id', $actorId), $datos['rol']);
            $rol = $this->roleService->rolPersonal($datos['rol']);

            return $this->crearCuentaActiva($datos['name'], $datos['email'], $datos['password'], $rol, $actorId, $ip, $userAgent);
        }, attempts: 3);
    }

    /**
     * Actualiza nombre, correo, rol y, si se informa, la contraseña de una
     * cuenta del personal, y registra `usuario_actualizado` con los nombres
     * de los campos modificados.
     *
     * - No se puede degradar al último Administrador activo.
     * - El actor no puede cambiar su propio rol.
     * - En una cuenta vinculada a un profesional solo se admite la contraseña.
     * - Cambiar el rol o la contraseña invalida el token «recordarme» y las
     *   sesiones de la cuenta, salvo la sesión actual del actor.
     *
     * @param  array{name?: string, email?: string, rol?: string, password?: ?string}  $datos
     *
     * @throws AuthorizationException si el actor ya no es Administrador activo.
     * @throws ValidationException
     */
    public function actualizarPersonal(
        User $usuario,
        array $datos,
        int $actorId,
        ?string $sesionActual,
        ?string $ip,
        ?string $userAgent,
    ): User {
        return DB::transaction(function () use ($usuario, $datos, $actorId, $sesionActual, $ip, $userAgent): User {
            [$objetivo, $bloqueados] = $this->bloquearCuentas($usuario, $actorId);
            $actor = $bloqueados->firstWhere('id', $actorId);
            $this->asegurarPuedeGestionar($actor, $objetivo);
            $esActor = $objetivo->id === $actorId;

            if ($objetivo->profesional !== null) {
                foreach (self::CAMPOS_DE_PROFESIONAL as $campo) {
                    if (array_key_exists($campo, $datos)) {
                        throw ValidationException::withMessages([$campo => self::MENSAJE_CUENTA_PROFESIONAL]);
                    }
                }
            }

            $rolNuevo = null;

            if (isset($datos['rol']) && strtolower($datos['rol']) !== strtolower($objetivo->role?->nombre ?? '')) {
                if (strtolower($datos['rol']) !== 'administrador') {
                    $this->asegurarOtroAdministradorActivo($objetivo, $bloqueados, 'rol');
                }

                if ($esActor) {
                    throw ValidationException::withMessages(['rol' => self::MENSAJE_ROL_PROPIO]);
                }

                $this->asegurarRolAsignable($actor, $datos['rol']);
                $rolNuevo = $this->roleService->rolPersonal($datos['rol']);
            }

            $this->aplicarCambios(
                $objetivo,
                $datos['name'] ?? null,
                $datos['email'] ?? null,
                $datos['password'] ?? null,
                $rolNuevo,
                $esActor ? $sesionActual : null,
                'email',
            );

            $this->auditoriaService->registrarEdicion('usuario_actualizado', 'usuario', $objetivo, $actorId, $ip, $userAgent);

            return $objetivo;
        }, attempts: 3);
    }

    /**
     * Crea o actualiza la cuenta Veterinario vinculada a un profesional desde
     * su ficha, con las mismas garantías que la gestión de usuarios: correo
     * normalizado, bloqueo, rotación del token, cierre de sesiones al cambiar
     * la contraseña y auditoría (`usuario_registrado` / `usuario_actualizado`).
     *
     * - El nombre de la cuenta se sincroniza con el nombre del profesional.
     * - Si el profesional no tiene cuenta, se crea con el rol Veterinario
     *   (creándolo activo si no existe) y se vincula al profesional.
     *
     * @throws AuthorizationException si el actor ya no es Administrador activo.
     * @throws ValidationException
     */
    public function sincronizarCuentaProfesional(
        Profesional $profesional,
        string $email,
        ?string $password,
        int $actorId,
        ?string $sesionActual,
        ?string $ip,
        ?string $userAgent,
    ): User {
        return DB::transaction(function () use ($profesional, $email, $password, $actorId, $sesionActual, $ip, $userAgent): User {
            $nombre = trim($profesional->nombre.' '.$profesional->apellido);
            $email = mb_strtolower(trim($email));

            if ($profesional->user_id !== null) {
                [$objetivo] = $this->bloquearCuentas(User::query()->findOrFail($profesional->user_id), $actorId);

                $this->aplicarCambios(
                    $objetivo,
                    $nombre,
                    $email,
                    $password,
                    null,
                    $objetivo->id === $actorId ? $sesionActual : null,
                    'usuario_email',
                );

                $this->auditoriaService->registrarEdicion('usuario_actualizado', 'usuario', $objetivo, $actorId, $ip, $userAgent);

                return $objetivo;
            }

            $this->bloquearCuentas(null, $actorId);

            try {
                $rol = $this->roleService->rolPersonal('Veterinario');
            } catch (ValidationException) {
                throw ValidationException::withMessages(['usuario_email' => self::MENSAJE_ROL_VETERINARIO_INACTIVO]);
            }

            $usuario = $this->crearCuentaActiva($nombre, $email, (string) $password, $rol, $actorId, $ip, $userAgent, 'usuario_email');

            $profesional->user()->associate($usuario);
            $profesional->save();

            return $usuario;
        }, attempts: 3);
    }

    /**
     * Activa o desactiva una cuenta del personal y registra
     * `usuario_activado` o `usuario_desactivado`. Si el estado no cambia, no
     * hace nada.
     *
     * Al desactivar invalida el token «recordarme» y elimina las sesiones
     * guardadas de la cuenta; `RoleMiddleware` rechaza además con 403 la
     * siguiente petición de cualquier sesión que siga abierta. Desactivar a un
     * Veterinario no desactiva su profesional, que sigue en la agenda.
     *
     * @param  'activo'|'inactivo'  $estado
     *
     * @throws AuthorizationException si el actor ya no es Administrador activo.
     * @throws ValidationException
     */
    public function cambiarEstado(
        User $usuario,
        string $estado,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
    ): User {
        return DB::transaction(function () use ($usuario, $estado, $actorId, $ip, $userAgent): User {
            [$objetivo, $bloqueados] = $this->bloquearCuentas($usuario, $actorId);
            $this->asegurarPuedeGestionar($bloqueados->firstWhere('id', $actorId), $objetivo);
            $estadoAnterior = $objetivo->estado;

            if ($estadoAnterior === $estado) {
                return $objetivo;
            }

            if ($estado === 'inactivo') {
                $this->asegurarOtroAdministradorActivo($objetivo, $bloqueados, 'estado');

                if ($objetivo->id === $actorId) {
                    throw ValidationException::withMessages(['estado' => self::MENSAJE_DESACTIVACION_PROPIA]);
                }

                $objetivo->setRememberToken(Str::random(60));
            }

            $objetivo->forceFill(['estado' => $estado])->save();

            if ($estado === 'inactivo') {
                $this->eliminarSesionesGuardadas($objetivo, null);
            }

            $this->auditoriaService->registrar(
                $estado === 'inactivo' ? 'usuario_desactivado' : 'usuario_activado',
                'usuario',
                $objetivo->id,
                ['estado' => $estadoAnterior],
                ['estado' => $estado],
                $actorId,
                $ip,
                $userAgent,
            );

            return $objetivo;
        }, attempts: 3);
    }

    /**
     * Activa o desactiva una cuenta de cliente (rol Propietario) desde el
     * portal del personal. Solo la ejecuta un Administrador activo
     * (incluido el Superadministrador).
     *
     * Bloquea en orden de id al actor y a la cuenta. Al desactivar renueva el
     * `remember_token` y elimina las sesiones guardadas; `RoleMiddleware`
     * rechaza además cualquier petición de una cuenta inactiva. La auditoría
     * solo guarda el id de la cuenta y el estado. Si el estado no cambia,
     * no escribe nada.
     *
     * @param  'activo'|'inactivo'  $estado
     *
     * @throws AuthorizationException si el actor ya no es Administrador activo.
     * @throws ModelNotFoundException si la cuenta no existe o no es de un Propietario.
     * @throws ValidationException si el estado no es válido.
     */
    public function cambiarEstadoCuentaCliente(
        User $cuenta,
        string $estado,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): User {
        if (! in_array($estado, ['activo', 'inactivo'], true)) {
            throw ValidationException::withMessages(['estado' => 'El estado de la cuenta debe ser activo o inactivo.']);
        }

        return DB::transaction(function () use ($cuenta, $estado, $actor, $ip, $userAgent): User {
            $bloqueados = User::query()
                ->whereKey([$cuenta->getKey(), $actor->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->with('role')
                ->get();

            $actorBloqueado = $bloqueados->firstWhere('id', $actor->getKey());

            if (! $actorBloqueado instanceof User || ! $this->esAdministradorActivo($actorBloqueado)) {
                throw new AuthorizationException(self::MENSAJE_ACTOR_NO_AUTORIZADO);
            }

            $objetivo = $bloqueados->firstWhere('id', $cuenta->getKey());

            if (! $objetivo instanceof User || ! $objetivo->esPropietario()) {
                throw (new ModelNotFoundException)->setModel(User::class, [$cuenta->getKey()]);
            }

            $estadoAnterior = $objetivo->estado;

            if ($estadoAnterior === $estado) {
                return $objetivo;
            }

            if ($estado === 'inactivo') {
                $objetivo->setRememberToken(Str::random(60));
            }

            $objetivo->forceFill(['estado' => $estado])->save();

            if ($estado === 'inactivo') {
                $this->eliminarSesionesGuardadas($objetivo, null);
            }

            $this->auditoriaService->registrar(
                $estado === 'inactivo' ? 'cuenta_cliente_desactivada' : 'cuenta_cliente_activada',
                'usuario',
                $objetivo->id,
                ['estado' => $estadoAnterior],
                ['estado' => $estado],
                (int) $actorBloqueado->getKey(),
                $ip,
                $userAgent,
            );

            return $objetivo;
        }, attempts: 3);
    }

    /**
     * Crea una cuenta activa con el rol indicado y registra `usuario_registrado`.
     *
     * @throws ValidationException
     */
    private function crearCuentaActiva(
        string $nombre,
        string $email,
        string $password,
        Role $rol,
        int $actorId,
        ?string $ip,
        ?string $userAgent,
        string $campoCorreo = 'email',
    ): User {
        $usuario = new User(['name' => $nombre, 'email' => $email, 'password' => $password]);
        $usuario->forceFill(['role_id' => $rol->id, 'estado' => 'activo']);
        $this->guardarSinDuplicarCorreo(fn (): bool => $usuario->save(), $campoCorreo);

        $this->auditoriaService->registrar(
            'usuario_registrado',
            'usuario',
            $usuario->id,
            null,
            [
                ...$this->auditoriaService->resumenAlta(null, ['name' => $nombre, 'email' => $email, 'rol' => $rol->nombre]),
                'rol' => $rol->nombre,
            ],
            $actorId,
            $ip,
            $userAgent,
        );

        return $usuario;
    }

    /**
     * Aplica a la cuenta bloqueada los cambios informados (los `null` se
     * conservan) y la guarda. Cambiar el rol o la contraseña rota el token
     * «recordarme» y elimina las sesiones guardadas de la cuenta, salvo
     * `$sesionConservada`.
     *
     * Si la cuenta es la del usuario autenticado y cambia su contraseña, al
     * confirmarse la transacción se actualiza el usuario del guard: así
     * `AuthenticateSession` guarda el hash nuevo y la sesión actual sigue
     * válida, mientras que las de otros dispositivos quedan invalidadas.
     *
     * @throws ValidationException
     */
    private function aplicarCambios(
        User $objetivo,
        ?string $nombre,
        ?string $email,
        ?string $password,
        ?Role $rolNuevo,
        ?string $sesionConservada,
        string $campoCorreo,
    ): void {
        $invalidarSesiones = false;

        if ($rolNuevo !== null) {
            $objetivo->forceFill(['role_id' => $rolNuevo->id]);
            $invalidarSesiones = true;
        }

        if ($nombre !== null) {
            $objetivo->name = $nombre;
        }

        if ($email !== null) {
            $objetivo->email = $email;
        }

        if ($password !== null && $password !== '') {
            $objetivo->password = $password;
            $invalidarSesiones = true;
        }

        if ($invalidarSesiones) {
            $objetivo->setRememberToken(Str::random(60));
        }

        $this->guardarSinDuplicarCorreo(fn (): bool => $objetivo->save(), $campoCorreo);

        if (! $invalidarSesiones) {
            return;
        }

        $this->eliminarSesionesGuardadas($objetivo, $sesionConservada);

        if ($objetivo->wasChanged('password')) {
            DB::afterCommit(function () use ($objetivo): void {
                if (Auth::id() === $objetivo->id) {
                    Auth::setUser($objetivo);
                }
            });
        }
    }

    /**
     * Bloquea, en orden de id, al actor, a la cuenta indicada (si la hay) y a
     * los Administradores activos, y devuelve la cuenta releída junto con
     * todas las bloqueadas.
     *
     * Las comprobaciones posteriores usan solo las filas bloqueadas: una
     * consulta sin bloqueo podría leer una instantánea anterior al bloqueo.
     * Un Administrador activado entre la lectura de ids y el bloqueo no se
     * cuenta, lo que solo puede rechazar de más, nunca de menos.
     *
     * @return array{0: ($usuario is null ? null : User), 1: Collection<int, User>}
     *
     * @throws AuthorizationException si el actor no es Administrador activo con rol activo.
     * @throws ModelNotFoundException si la cuenta no existe o es de un Propietario.
     */
    private function bloquearCuentas(?User $usuario, int $actorId): array
    {
        $ids = $this->administradoresActivos()
            ->pluck('users.id')
            ->push($actorId)
            ->when($usuario !== null, fn ($ids) => $ids->push($usuario->getKey()))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $bloqueados = User::query()
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->with(['role', 'profesional:id,user_id,estado'])
            ->get();

        $actor = $bloqueados->firstWhere('id', $actorId);

        if (! $actor instanceof User || ! $this->esAdministradorActivo($actor)) {
            throw new AuthorizationException(self::MENSAJE_ACTOR_NO_AUTORIZADO);
        }

        if ($usuario === null) {
            return [null, $bloqueados];
        }

        $objetivo = $bloqueados->firstWhere('id', $usuario->getKey());

        if (! $objetivo instanceof User || $objetivo->esPropietario()) {
            throw (new ModelNotFoundException)->setModel(User::class, [$usuario->getKey()]);
        }

        return [$objetivo, $bloqueados];
    }

    /**
     * Cuentas activas con permisos de Administrador (Administrador o
     * Superadministrador) y rol activo.
     *
     * @return Builder<User>
     */
    private function administradoresActivos(): Builder
    {
        return User::query()
            ->where('users.estado', 'activo')
            ->whereHas('role', fn (Builder $role) => $role
                ->whereRaw('LOWER(roles.nombre) IN (?, ?)', ['administrador', 'superadministrador'])
                ->where('roles.activo', true));
    }

    /**
     * Rechaza con 403 la gestión de una cuenta que el actor no puede
     * gestionar (véase `User::puedeGestionarCuenta()`).
     *
     * @throws AuthorizationException
     */
    private function asegurarPuedeGestionar(?User $actor, User $objetivo): void
    {
        if (! $actor instanceof User || ! $actor->puedeGestionarCuenta($objetivo)) {
            throw new AuthorizationException(self::MENSAJE_CUENTA_NO_GESTIONABLE);
        }
    }

    /**
     * Rechaza con 403 asignar un rol que el actor no puede asignar (por
     * ejemplo, un Administrador que intenta crear otro Administrador). El
     * rol Superadministrador nunca es asignable.
     *
     * @throws AuthorizationException
     */
    private function asegurarRolAsignable(?User $actor, string $rol): void
    {
        $asignables = array_map('strtolower', $actor?->rolesAsignables() ?? []);

        if (! in_array(strtolower(trim($rol)), $asignables, true)) {
            throw new AuthorizationException(self::MENSAJE_ROL_NO_ASIGNABLE);
        }
    }

    /**
     * Rechaza el cambio si la cuenta es el único Administrador activo entre
     * las filas bloqueadas.
     *
     * @param  Collection<int, User>  $bloqueados
     *
     * @throws ValidationException
     */
    private function asegurarOtroAdministradorActivo(User $objetivo, Collection $bloqueados, string $campo): void
    {
        if (! $this->esAdministradorActivo($objetivo)) {
            return;
        }

        $hayOtro = $bloqueados->contains(
            fn (User $usuario): bool => $usuario->id !== $objetivo->id && $this->esAdministradorActivo($usuario),
        );

        if (! $hayOtro) {
            throw ValidationException::withMessages([$campo => self::MENSAJE_ULTIMO_ADMINISTRADOR]);
        }
    }

    private function esAdministradorActivo(User $usuario): bool
    {
        return $usuario->estado === 'activo'
            && $usuario->esAdministrador()
            && (bool) $usuario->role?->activo;
    }

    /**
     * Elimina las sesiones guardadas de la cuenta cuando las sesiones se
     * almacenan en base de datos, conservando opcionalmente la indicada. Es
     * un refuerzo: con cualquier driver, `AuthenticateSession` invalida las
     * sesiones cuyo hash de contraseña ya no coincide.
     */
    private function eliminarSesionesGuardadas(User $usuario, ?string $sesionConservada): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table((string) config('session.table'))
            ->where('user_id', $usuario->getKey())
            ->when($sesionConservada !== null, fn ($query) => $query->where('id', '!=', $sesionConservada))
            ->delete();
    }

    /**
     * Ejecuta la escritura y traduce la violación del índice único del correo
     * (alta simultánea con el mismo correo) en un error de validación.
     *
     * @template TResultado
     *
     * @param  callable(): TResultado  $escritura
     * @return TResultado
     *
     * @throws ValidationException
     */
    private function guardarSinDuplicarCorreo(callable $escritura, string $campo = 'email'): mixed
    {
        try {
            return $escritura();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$campo => self::MENSAJE_CORREO_DUPLICADO]);
        }
    }
}
