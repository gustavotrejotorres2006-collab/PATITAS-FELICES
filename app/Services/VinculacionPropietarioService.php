<?php

namespace App\Services;

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Propietario;
use App\Models\User;
use App\Models\Venta;
use App\Models\VinculacionPropietario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Vincula una ficha de propietario con una cuenta de cliente y revierte esa vinculación.
 *
 * Vincular solo asigna `propietarios.user_id`; revertir lo vuelve a NULL. Ningún
 * registro (citas, atenciones, cirugías, ventas, pagos, notas, etc.) se mueve,
 * copia ni elimina: todos siguen colgando de `propietario_id`/`mascota_id`.
 * Una cuenta puede agrupar varias fichas. Nunca se vincula por coincidencia de nombre.
 */
class VinculacionPropietarioService
{
    /**
     * Métodos de verificación de identidad admitidos.
     *
     * @var list<string>
     */
    public const METODOS = [
        VinculacionPropietario::METODO_CORREO_COINCIDENTE,
        VinculacionPropietario::METODO_PRESENCIAL,
    ];

    /**
     * Longitud máxima de la evidencia resumida de la verificación presencial.
     */
    public const MAXIMO_EVIDENCIA = 255;

    /**
     * Longitud máxima del motivo opcional con que se rechaza una solicitud.
     */
    public const MAXIMO_MOTIVO_RECHAZO = 255;

    /**
     * Solicitudes pendientes por página en la pantalla del Administrador.
     */
    public const SOLICITUDES_POR_PAGINA = 20;

    /**
     * Patrón que detecta un número de documento completo (5 o más dígitos
     * seguidos). La evidencia y el motivo de reversión solo admiten el tipo de
     * documento y, como máximo, sus últimos 4 dígitos.
     */
    public const PATRON_NUMERO_DOCUMENTO = '/\d{5,}/';

    /**
     * Resultado de la fusión para la cuenta: el duplicado no tiene cuenta.
     */
    public const FUSION_CUENTA_NINGUNA = 'ninguna';

    /**
     * Resultado de la fusión para la cuenta: ambos propietarios tienen la misma cuenta.
     */
    public const FUSION_CUENTA_MISMA = 'misma';

    /**
     * Resultado de la fusión para la cuenta: la cuenta del duplicado pasa al conservado.
     */
    public const FUSION_CUENTA_TRANSFERIR = 'transferir';

    /**
     * Resultado de la fusión para la cuenta: cada propietario tiene una cuenta distinta.
     */
    public const FUSION_CUENTA_CONFLICTO = 'conflicto';

    /**
     * Resultado de la fusión para la cuenta: hay una vinculación pendiente que impide fusionar.
     */
    public const FUSION_CUENTA_PENDIENTE = 'pendiente';

    /**
     * Resultado de la fusión para la cuenta: solo el conservado tiene cuenta y
     * pasa a ver también las mascotas y el historial del duplicado.
     */
    public const FUSION_CUENTA_AMPLIAR = 'ampliar';

    /**
     * Resultado de la fusión para la cuenta: la cuenta implicada se vinculó a
     * una ficha creada por el propio cliente en el portal (sin verificar su
     * identidad) y la otra ficha es de la clínica o tiene historial clínico.
     * Se bloquea siempre, también al Administrador: fusionar daría a esa
     * cuenta acceso a datos ajenos sin verificación.
     */
    public const FUSION_CUENTA_VERIFICAR = 'verificar';

    /**
     * Mensaje que bloquea la fusión `verificar`.
     */
    public const MENSAJE_FUSION_CUENTA_SIN_VERIFICAR = 'La ficha del portal está vinculada a una cuenta cuya identidad no se ha verificado. Deshaz esa vinculación y vincula la cuenta con verificación presencial antes de fusionar.';

    /**
     * Mensaje que bloquea la fusión de mascotas cuando una de ellas pertenece
     * a una ficha cuya cuenta no está verificada y la otra tiene datos o
     * propietarios de la clínica.
     */
    public const MENSAJE_FUSION_MASCOTA_CUENTA_SIN_VERIFICAR = 'Una de las mascotas pertenece a una ficha del portal vinculada a una cuenta cuya identidad no se ha verificado. Vincula esa cuenta con verificación presencial antes de fusionar las mascotas.';

    /**
     * Mensaje cuando se intenta vincular por correo coincidente una ficha
     * registrada por el propio cliente en el portal: ese correo lo fijó el
     * cliente, por lo que no prueba su identidad.
     */
    public const MENSAJE_FICHA_PORTAL_SOLO_PRESENCIAL = 'Las fichas registradas por el cliente en el portal solo se vinculan con verificación presencial.';

    /**
     * Tablas con `mascota_id` cuyos registros solo crea el personal de la
     * clínica. Las hospitalizaciones y cirugías cuelgan de `atenciones`.
     *
     * @var list<string>
     */
    private const TABLAS_CLINICAS_POR_MASCOTA = [
        'citas',
        'atenciones',
        'vacunaciones',
        'desparasitaciones',
        'alergias',
        'antecedentes_clinicos',
        'seguimientos',
    ];

    /**
     * Días durante los que una cuenta no puede volver a solicitar la misma
     * ficha después de que el Administrador rechazó su solicitud.
     */
    public const DIAS_ESPERA_TRAS_RECHAZO = 30;

    /**
     * Mensaje cuando la cuenta intenta solicitar una ficha cuya solicitud
     * anterior fue rechazada hace menos de `DIAS_ESPERA_TRAS_RECHAZO` días.
     */
    public const MENSAJE_SOLICITUD_RECHAZADA_RECIENTE = 'Tu solicitud anterior fue rechazada. Comunícate con la clínica para vincular tu ficha.';

    /**
     * Mensaje cuando una fusión (de propietarios o de mascotas) afecta a una
     * cuenta de cliente vinculada y el actor no es Administrador.
     */
    public const MENSAJE_FUSION_REQUIERE_ADMINISTRADOR = 'Esta fusión afecta a una cuenta de cliente vinculada; debe realizarla un Administrador';

    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * Cuentas de cliente activas cuyo correo verificado coincide (sin
     * distinguir mayúsculas) con el de la ficha. Vacío si la ficha no tiene correo.
     *
     * @return Collection<int, User>
     */
    public function candidatosPorCorreo(Propietario $propietario): Collection
    {
        $correo = $this->normalizarCorreo($propietario->email);

        if ($correo === '') {
            return new Collection;
        }

        return User::query()
            ->cuentaPropietarioActiva()
            ->whereNotNull('users.email_verified_at')
            ->whereRaw('LOWER(users.email) = ?', [$correo])
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.email']);
    }

    /**
     * Cuenta de cliente activa y con correo verificado que tiene el correo
     * indicado (sin distinguir mayúsculas), para la verificación presencial.
     */
    public function buscarCuenta(string $correo): ?User
    {
        $correo = $this->normalizarCorreo($correo);

        if ($correo === '') {
            return null;
        }

        return User::query()
            ->cuentaPropietarioActiva()
            ->whereNotNull('users.email_verified_at')
            ->whereRaw('LOWER(users.email) = ?', [$correo])
            ->first(['users.id', 'users.name', 'users.email']);
    }

    /**
     * Vincula la ficha con la cuenta y deja constancia en la bitácora y en la auditoría.
     *
     * Bloquea en orden fijo propietario → cuenta para serializar vinculaciones
     * concurrentes de la misma ficha.
     *
     * @throws ValidationException Si alguna invariante no se cumple.
     */
    public function vincular(
        Propietario $propietario,
        User $cuenta,
        string $metodo,
        ?string $evidencia,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): VinculacionPropietario {
        $this->exigirAdministrador($actor);

        return DB::transaction(function () use ($propietario, $cuenta, $metodo, $evidencia, $actor, $ip, $userAgent): VinculacionPropietario {
            $propietarioBloqueado = $this->bloquearPropietario($propietario->getKey());
            $this->validarFichaVinculable($propietarioBloqueado);
            $cuentaBloqueada = $this->bloquearCuentaCliente($cuenta->getKey());

            $evidenciaGuardada = $this->validarMetodo($metodo, $evidencia, $propietarioBloqueado, $cuentaBloqueada);

            return $this->activarVinculacion(
                $propietarioBloqueado,
                $cuentaBloqueada,
                $metodo,
                $evidenciaGuardada,
                $actor,
                $actor,
                $ip,
                $userAgent,
            );
        }, attempts: 3);
    }

    /**
     * El cliente solicita vincular su cuenta con una ficha cuyo correo
     * coincide con el de la cuenta. Crea una vinculación `pendiente` que un
     * Administrador debe confirmar o rechazar; nunca vincula automáticamente.
     *
     * Requisitos: cuenta de Propietario activa con el correo verificado; ficha
     * activa, sin cuenta, sin fusionar y sin vinculación activa o pendiente;
     * correo de la ficha igual al de la cuenta (sin distinguir mayúsculas), y
     * la cuenta sin otra solicitud pendiente. Bloquea en orden propietario →
     * cuenta, igual que `vincular()`; el bloqueo de la cuenta serializa las
     * solicitudes simultáneas de una misma cuenta.
     *
     * @throws ValidationException Si alguna invariante no se cumple.
     */
    public function solicitar(User $cuenta, Propietario $propietario, ?string $ip, ?string $userAgent): VinculacionPropietario
    {
        return DB::transaction(function () use ($cuenta, $propietario, $ip, $userAgent): VinculacionPropietario {
            $propietarioBloqueado = $this->bloquearPropietario($propietario->getKey());
            $this->validarFichaVinculable($propietarioBloqueado);
            $cuentaBloqueada = $this->bloquearCuentaCliente($cuenta->getKey());

            if ($this->tieneRechazoReciente($cuentaBloqueada, $propietarioBloqueado)) {
                throw ValidationException::withMessages([
                    'vinculacion' => [self::MENSAJE_SOLICITUD_RECHAZADA_RECIENTE],
                ]);
            }

            if ($this->solicitudPendienteDe($cuentaBloqueada) !== null) {
                throw ValidationException::withMessages([
                    'vinculacion' => ['Ya tienes una solicitud de vinculación en revisión. Espera a que la clínica la confirme.'],
                ]);
            }

            $this->validarMetodo(
                VinculacionPropietario::METODO_CORREO_COINCIDENTE,
                null,
                $propietarioBloqueado,
                $cuentaBloqueada,
            );

            $vinculacion = VinculacionPropietario::query()->create([
                'propietario_id' => $propietarioBloqueado->id,
                'user_id' => $cuentaBloqueada->id,
                'estado' => VinculacionPropietario::ESTADO_PENDIENTE,
                'metodo_verificacion' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
                'evidencia' => null,
                'solicitada_por' => $cuentaBloqueada->id,
                'verificada_por' => null,
            ]);

            $this->auditoriaService->registrar(
                'vinculacion_solicitada',
                'propietario',
                $propietarioBloqueado->id,
                null,
                [
                    'user_id' => $cuentaBloqueada->id,
                    'vinculacion_id' => $vinculacion->id,
                    'estado' => VinculacionPropietario::ESTADO_PENDIENTE,
                ],
                $cuentaBloqueada->id,
                $ip,
                $userAgent,
            );

            return $vinculacion;
        }, attempts: 3);
    }

    /**
     * El Administrador confirma una solicitud pendiente: se revalidan todas las
     * invariantes con las filas bloqueadas (propietario → vinculación →
     * cuenta) y la vinculación pasa a `activa` exactamente como en `vincular()`.
     *
     * @throws ValidationException Si la solicitud no está pendiente o alguna invariante ya no se cumple.
     */
    public function confirmarSolicitud(
        VinculacionPropietario $vinculacion,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): VinculacionPropietario {
        $this->exigirAdministrador($actor);

        return DB::transaction(function () use ($vinculacion, $actor, $ip, $userAgent): VinculacionPropietario {
            $propietarioBloqueado = Propietario::withTrashed()
                ->whereKey($vinculacion->propietario_id)
                ->lockForUpdate()
                ->first();

            $solicitud = $this->bloquearSolicitudPendiente($vinculacion);

            if ($propietarioBloqueado === null || $propietarioBloqueado->trashed()) {
                throw ValidationException::withMessages([
                    'propietario' => ['Solo se pueden vincular propietarios activos.'],
                ]);
            }

            $this->validarFichaVinculable($propietarioBloqueado, $solicitud->id);
            $cuentaBloqueada = $this->bloquearCuentaCliente($solicitud->user_id);

            $evidenciaGuardada = $this->validarMetodo(
                $solicitud->metodo_verificacion,
                $solicitud->evidencia,
                $propietarioBloqueado,
                $cuentaBloqueada,
            );

            return $this->activarVinculacion(
                $propietarioBloqueado,
                $cuentaBloqueada,
                $solicitud->metodo_verificacion,
                $evidenciaGuardada,
                $actor,
                $actor,
                $ip,
                $userAgent,
                $solicitud,
            );
        }, attempts: 3);
    }

    /**
     * El Administrador rechaza una solicitud pendiente: pasa a `rechazada` sin
     * tocar la ficha. Como la tabla no tiene columnas propias para el cierre
     * de una solicitud, se reutilizan las de cierre de la bitácora:
     * `revertida_por`/`revertida_at` guardan quién y cuándo la rechazó y
     * `motivo_reversion` el motivo opcional; `verificada_por` sigue en NULL
     * porque la identidad nunca se verificó. La auditoría no copia el motivo.
     *
     * @throws ValidationException Si la solicitud no está pendiente o el motivo no es válido.
     */
    public function rechazarSolicitud(
        VinculacionPropietario $vinculacion,
        User $actor,
        ?string $motivo,
        ?string $ip,
        ?string $userAgent,
    ): VinculacionPropietario {
        $this->exigirAdministrador($actor);

        $motivo = $this->normalizarTexto($motivo);

        if (mb_strlen($motivo) > self::MAXIMO_MOTIVO_RECHAZO) {
            throw ValidationException::withMessages([
                'motivo' => ['El motivo no puede superar '.self::MAXIMO_MOTIVO_RECHAZO.' caracteres.'],
            ]);
        }

        if ($this->contieneNumeroDocumento($motivo)) {
            throw ValidationException::withMessages([
                'motivo' => ['No escribas el número completo de ningún documento en el motivo: indica solo el tipo y los últimos 4 dígitos.'],
            ]);
        }

        return DB::transaction(function () use ($vinculacion, $actor, $motivo, $ip, $userAgent): VinculacionPropietario {
            Propietario::withTrashed()
                ->whereKey($vinculacion->propietario_id)
                ->lockForUpdate()
                ->first(['id']);

            $solicitud = $this->bloquearSolicitudPendiente($vinculacion);

            $solicitud->forceFill([
                'estado' => VinculacionPropietario::ESTADO_RECHAZADA,
                'revertida_por' => $actor->id,
                'revertida_at' => now(),
                'motivo_reversion' => $motivo === '' ? null : $motivo,
            ])->save();

            $this->auditoriaService->registrar(
                'vinculacion_rechazada',
                'propietario',
                $solicitud->propietario_id,
                [
                    'vinculacion_id' => $solicitud->id,
                    'estado' => VinculacionPropietario::ESTADO_PENDIENTE,
                ],
                [
                    'vinculacion_id' => $solicitud->id,
                    'user_id' => $solicitud->user_id,
                    'estado' => VinculacionPropietario::ESTADO_RECHAZADA,
                ],
                $actor->id,
                $ip,
                $userAgent,
            );

            return $solicitud;
        }, attempts: 3);
    }

    /**
     * Vincula una ficha recién creada por el cliente desde el portal con la
     * cuenta que la registró (método `alta_portal`; la cuenta figura como
     * solicitante y verificadora). Solo debe invocarlo
     * `AltaPropietarioPortalService` dentro de su transacción.
     *
     * Solo admite fichas con origen `portal` sin ninguna vinculación previa,
     * de modo que no sirve para apropiarse de una ficha de la clínica.
     *
     * @throws ValidationException Si alguna invariante no se cumple.
     */
    public function vincularAltaPortal(Propietario $propietario, User $cuenta, ?string $ip, ?string $userAgent): VinculacionPropietario
    {
        return DB::transaction(function () use ($propietario, $cuenta, $ip, $userAgent): VinculacionPropietario {
            $propietarioBloqueado = $this->bloquearPropietario($propietario->getKey());

            $tieneHistorialDeVinculacion = VinculacionPropietario::query()
                ->where('propietario_id', $propietarioBloqueado->id)
                ->exists();

            if ($propietarioBloqueado->origen !== Propietario::ORIGEN_PORTAL || $tieneHistorialDeVinculacion) {
                throw ValidationException::withMessages([
                    'propietario' => ['Solo una ficha nueva creada desde el portal puede vincularse a la cuenta que la registró.'],
                ]);
            }

            $this->validarFichaVinculable($propietarioBloqueado);
            $cuentaBloqueada = $this->bloquearCuentaCliente($cuenta->getKey());

            return $this->activarVinculacion(
                $propietarioBloqueado,
                $cuentaBloqueada,
                VinculacionPropietario::METODO_ALTA_PORTAL,
                null,
                $cuentaBloqueada,
                $cuentaBloqueada,
                $ip,
                $userAgent,
            );
        }, attempts: 3);
    }

    /**
     * Indica si el Administrador rechazó una solicitud de la cuenta sobre la
     * ficha hace menos de `DIAS_ESPERA_TRAS_RECHAZO` días (el rechazo se
     * fecha en `revertida_at`, ver `rechazarSolicitud()`).
     */
    public function tieneRechazoReciente(User $cuenta, Propietario $propietario): bool
    {
        return VinculacionPropietario::query()
            ->where('propietario_id', $propietario->getKey())
            ->where('user_id', $cuenta->getKey())
            ->where('estado', VinculacionPropietario::ESTADO_RECHAZADA)
            ->where('revertida_at', '>=', now()->subDays(self::DIAS_ESPERA_TRAS_RECHAZO))
            ->exists();
    }

    /**
     * Solicitud de vinculación pendiente de la cuenta (la más reciente), o NULL.
     */
    public function solicitudPendienteDe(User $cuenta): ?VinculacionPropietario
    {
        return VinculacionPropietario::query()
            ->pendiente()
            ->where('vinculaciones_propietario.user_id', $cuenta->getKey())
            ->latest('id')
            ->first(['id', 'propietario_id', 'user_id', 'estado', 'created_at']);
    }

    /**
     * Solicitudes pendientes para la pantalla del Administrador, de la más
     * antigua a la más reciente, con la ficha (aunque esté dada de baja) y la cuenta.
     *
     * @return LengthAwarePaginator<int, VinculacionPropietario>
     */
    public function solicitudesPendientes(int $porPagina = self::SOLICITUDES_POR_PAGINA, ?string $termino = null): LengthAwarePaginator
    {
        $consulta = VinculacionPropietario::query()->pendiente();

        BusquedaTexto::aplicar($consulta, [
            'propietario' => ['__restriccion' => fn (Builder $query) => $query->withTrashed(), 'nombre', 'apellido', 'email'],
            'cuenta' => ['name', 'email'],
        ], $termino);

        return $consulta
            ->with([
                'propietario' => fn (BelongsTo $query) => $query
                    ->withTrashed()
                    ->select(['id', 'codigo', 'nombre', 'apellido', 'email', 'estado', 'origen', 'user_id', 'fusionado_en_id', 'deleted_at']),
                'cuenta:id,name,email,email_verified_at,estado',
            ])
            ->orderBy('vinculaciones_propietario.created_at')
            ->orderBy('vinculaciones_propietario.id')
            ->paginate($porPagina, ['id', 'propietario_id', 'user_id', 'estado', 'metodo_verificacion', 'created_at'])
            ->withQueryString();
    }

    /**
     * Deshace una vinculación activa: `propietarios.user_id` vuelve a NULL y la
     * bitácora queda como `revertida`. Ningún otro registro cambia.
     *
     * Bloquea en orden fijo propietario → vinculación. La ficha se busca
     * incluyendo las eliminadas lógicamente para poder deshacer también la
     * vinculación de una ficha dada de baja.
     *
     * @throws ValidationException Si alguna invariante no se cumple.
     */
    public function revertir(
        VinculacionPropietario $vinculacion,
        string $motivo,
        User $actor,
        ?string $ip,
        ?string $userAgent,
    ): VinculacionPropietario {
        $this->exigirAdministrador($actor);

        $motivo = trim($motivo);

        if ($motivo === '') {
            throw ValidationException::withMessages([
                'motivo_reversion' => ['Indica el motivo para deshacer la vinculación.'],
            ]);
        }

        if ($this->contieneNumeroDocumento($motivo)) {
            throw ValidationException::withMessages([
                'motivo_reversion' => ['No escribas el número completo de ningún documento en el motivo: indica solo el tipo y los últimos 4 dígitos.'],
            ]);
        }

        return DB::transaction(function () use ($vinculacion, $motivo, $actor, $ip, $userAgent): VinculacionPropietario {
            $propietarioBloqueado = Propietario::withTrashed()
                ->whereKey($vinculacion->propietario_id)
                ->lockForUpdate()
                ->first();

            $vinculacionBloqueada = VinculacionPropietario::query()
                ->whereKey($vinculacion->getKey())
                ->lockForUpdate()
                ->first();

            if ($vinculacionBloqueada === null || $vinculacionBloqueada->estado !== VinculacionPropietario::ESTADO_ACTIVA) {
                throw ValidationException::withMessages([
                    'vinculacion' => ['Solo se puede deshacer una vinculación activa.'],
                ]);
            }

            if ($propietarioBloqueado === null
                || $propietarioBloqueado->user_id === null
                || (int) $propietarioBloqueado->user_id !== (int) $vinculacionBloqueada->user_id) {
                throw ValidationException::withMessages([
                    'vinculacion' => ['La ficha no está vinculada a la cuenta de esta vinculación; no se realizó ningún cambio.'],
                ]);
            }

            $propietarioBloqueado->forceFill(['user_id' => null])->save();

            $vinculacionBloqueada->forceFill([
                'estado' => VinculacionPropietario::ESTADO_REVERTIDA,
                'revertida_por' => $actor->id,
                'revertida_at' => now(),
                'motivo_reversion' => $motivo,
            ])->save();

            $this->auditoriaService->registrar(
                'propietario_desvinculado',
                'propietario',
                $propietarioBloqueado->id,
                [
                    'user_id' => $vinculacionBloqueada->user_id,
                    'vinculacion_id' => $vinculacionBloqueada->id,
                ],
                [
                    'user_id' => null,
                    'vinculacion_id' => $vinculacionBloqueada->id,
                ],
                $actor->id,
                $ip,
                $userAgent,
            );

            return $vinculacionBloqueada;
        }, attempts: 3);
    }

    /**
     * Determina qué ocurre con la cuenta de usuario al fusionar `$duplicado`
     * en `$conservado` (solo lectura; una de las constantes `FUSION_CUENTA_*`):
     *
     * - `ninguna`: ninguno de los dos tiene cuenta.
     * - `ampliar`: solo el conservado tiene cuenta; esa cuenta pasa a ver las
     *   mascotas y el historial del duplicado.
     * - `misma`: ambos tienen la misma cuenta; el duplicado la pierde.
     * - `transferir`: solo el duplicado tiene cuenta; pasa al conservado.
     * - `conflicto`: cada uno tiene una cuenta distinta.
     * - `pendiente`: el duplicado tiene una vinculación pendiente, o el
     *   conservado la tiene y habría que transferirle una cuenta.
     * - `verificar`: sería `ampliar` o `transferir`, pero la cuenta proviene
     *   de una ficha registrada por el cliente en el portal sin verificación
     *   de identidad y la otra ficha es de la clínica o tiene historial
     *   clínico. Si ambas son del portal y sin historial, se mantiene la
     *   acción normal.
     */
    public function accionCuentaPorFusion(Propietario $conservado, Propietario $duplicado): string
    {
        if ($this->tieneVinculacionPendiente($duplicado)) {
            return self::FUSION_CUENTA_PENDIENTE;
        }

        if ($duplicado->user_id === null) {
            if ($conservado->user_id === null) {
                return self::FUSION_CUENTA_NINGUNA;
            }

            return $this->exigeVerificacionPorFusion($conservado, $duplicado)
                ? self::FUSION_CUENTA_VERIFICAR
                : self::FUSION_CUENTA_AMPLIAR;
        }

        if ($conservado->user_id === null) {
            if ($this->tieneVinculacionPendiente($conservado)) {
                return self::FUSION_CUENTA_PENDIENTE;
            }

            return $this->exigeVerificacionPorFusion($duplicado, $conservado)
                ? self::FUSION_CUENTA_VERIFICAR
                : self::FUSION_CUENTA_TRANSFERIR;
        }

        return (int) $conservado->user_id === (int) $duplicado->user_id
            ? self::FUSION_CUENTA_MISMA
            : self::FUSION_CUENTA_CONFLICTO;
    }

    /**
     * Motivo por el que la cuenta impide la fusión, o NULL si puede hacerse.
     *
     * Toda fusión que afecta a una cuenta de cliente (`misma`, `transferir` o
     * `ampliar`) exige que el actor sea Administrador, igual que vincular o
     * revertir una vinculación; sin actor (vista previa genérica) ese
     * requisito no se evalúa. `verificar` bloquea siempre, sea cual sea el actor.
     */
    public function bloqueoCuentaPorFusion(string $accion, ?User $actor): ?string
    {
        return match ($accion) {
            self::FUSION_CUENTA_CONFLICTO => 'Los dos propietarios están vinculados a cuentas de usuario distintas; deshaz una de las vinculaciones antes de fusionarlos.',
            self::FUSION_CUENTA_PENDIENTE => 'Hay una vinculación de cuenta pendiente en uno de los propietarios; resuélvela antes de fusionarlos.',
            self::FUSION_CUENTA_VERIFICAR => self::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR,
            self::FUSION_CUENTA_MISMA,
            self::FUSION_CUENTA_TRANSFERIR,
            self::FUSION_CUENTA_AMPLIAR => $actor !== null && ! $actor->esAdministrador()
                ? self::MENSAJE_FUSION_REQUIERE_ADMINISTRADOR
                : null,
            default => null,
        };
    }

    /**
     * Ajusta la cuenta de usuario al fusionar `$duplicado` en `$conservado`.
     *
     * Debe invocarse dentro de la transacción de `FusionPropietarioService`,
     * con ambos propietarios ya bloqueados (`lockForUpdate`). Bloquea después
     * la cuenta y las vinculaciones activas implicadas, respetando el orden
     * propietarios → mascotas → cuenta/vinculación de la fusión.
     *
     * - Sin cuenta en ninguno: no hace nada.
     * - Cuenta solo en el conservado (solo Administrador): no cambia ninguna
     *   vinculación; la cuenta pasa a ver lo que se movió del duplicado.
     * - Misma cuenta (solo Administrador): el duplicado queda sin cuenta y su vinculación activa
     *   pasa a `revertida` con el motivo «Fusionada en {código}».
     * - Transferencia (solo Administrador): se revierte la vinculación del
     *   duplicado, la cuenta pasa al conservado y se crea en él una vinculación
     *   activa con el método `fusion` y la fotografía (`snapshot`) del conservado.
     * - Cuentas distintas o vinculación pendiente: se rechaza.
     *
     * No registra auditoría propia: el resultado se incluye en la auditoría de
     * la fusión.
     *
     * `$accion` es la que `accionCuentaPorFusion()` calculó con las filas ya
     * bloqueadas y antes de mover ningún dato: no se recalcula aquí, porque
     * tras mover citas, mascotas o fichas absorbidas el resultado podría
     * cambiar (por ejemplo, a `verificar`) aunque la vista previa lo permitiera.
     * Se vuelve a evaluar su bloqueo con el actor.
     *
     * @return array{accion: string, user_id?: int, vinculacion_revertida_id?: int|null, vinculacion_id?: int}
     *
     * @throws ValidationException
     */
    public function transferirPorFusion(Propietario $conservado, Propietario $duplicado, User $actor, string $accion): array
    {
        $bloqueo = $this->bloqueoCuentaPorFusion($accion, $actor);

        if ($bloqueo !== null) {
            throw ValidationException::withMessages(['cuenta' => [$bloqueo]]);
        }

        if ($accion === self::FUSION_CUENTA_NINGUNA) {
            return ['accion' => $accion];
        }

        if ($accion === self::FUSION_CUENTA_AMPLIAR) {
            return ['accion' => $accion, 'user_id' => (int) $conservado->user_id];
        }

        $cuentaId = (int) $duplicado->user_id;

        if ($accion === self::FUSION_CUENTA_TRANSFERIR) {
            User::query()->whereKey($cuentaId)->lockForUpdate()->first(['users.id']);
        }

        $vinculacionRevertida = VinculacionPropietario::query()
            ->where('propietario_id', $duplicado->id)
            ->activa()
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        $vinculacionRevertida?->forceFill([
            'estado' => VinculacionPropietario::ESTADO_REVERTIDA,
            'revertida_por' => $actor->id,
            'revertida_at' => now(),
            'motivo_reversion' => 'Fusionada en '.$conservado->codigo,
        ])->save();

        $duplicado->forceFill(['user_id' => null])->save();

        if ($accion === self::FUSION_CUENTA_MISMA) {
            return [
                'accion' => $accion,
                'user_id' => $cuentaId,
                'vinculacion_revertida_id' => $vinculacionRevertida?->id,
            ];
        }

        $conservado->forceFill(['user_id' => $cuentaId])->save();

        $vinculacion = VinculacionPropietario::query()->create([
            'propietario_id' => $conservado->id,
            'user_id' => $cuentaId,
            'estado' => VinculacionPropietario::ESTADO_ACTIVA,
            'metodo_verificacion' => VinculacionPropietario::METODO_FUSION,
            'evidencia' => null,
            'solicitada_por' => $actor->id,
            'verificada_por' => $actor->id,
            'vinculada_at' => now(),
            'snapshot' => $this->snapshot($conservado),
        ]);

        return [
            'accion' => $accion,
            'user_id' => $cuentaId,
            'vinculacion_revertida_id' => $vinculacionRevertida?->id,
            'vinculacion_id' => $vinculacion->id,
        ];
    }

    /**
     * Bloquea la ficha (excluye las eliminadas lógicamente).
     *
     * @throws ValidationException Si la ficha no existe.
     */
    private function bloquearPropietario(int|string $propietarioId): Propietario
    {
        $propietario = Propietario::query()
            ->whereKey($propietarioId)
            ->lockForUpdate()
            ->first();

        if ($propietario === null) {
            throw ValidationException::withMessages([
                'propietario' => ['Solo se pueden vincular propietarios activos.'],
            ]);
        }

        return $propietario;
    }

    /**
     * Invariantes de la ficha ya bloqueada: activa, sin fusionar, sin cuenta y
     * sin otra vinculación activa o pendiente (salvo `$vinculacionPermitidaId`,
     * la solicitud que se está confirmando).
     *
     * @throws ValidationException
     */
    private function validarFichaVinculable(Propietario $propietario, ?int $vinculacionPermitidaId = null): void
    {
        if ($propietario->estado !== 'activo') {
            throw ValidationException::withMessages([
                'propietario' => ['Solo se pueden vincular propietarios activos.'],
            ]);
        }

        if ($propietario->estaFusionado()) {
            throw ValidationException::withMessages([
                'propietario' => ['La ficha se fusionó en otra; no se puede vincular.'],
            ]);
        }

        if ($propietario->user_id !== null) {
            throw ValidationException::withMessages([
                'propietario' => ['La ficha ya está vinculada a una cuenta. Deshaz la vinculación actual antes de crear otra.'],
            ]);
        }

        $vinculacionAbierta = VinculacionPropietario::query()
            ->where('propietario_id', $propietario->id)
            ->whereIn('estado', [VinculacionPropietario::ESTADO_ACTIVA, VinculacionPropietario::ESTADO_PENDIENTE])
            ->when($vinculacionPermitidaId !== null, fn (Builder $query) => $query->whereKeyNot($vinculacionPermitidaId))
            ->exists();

        if ($vinculacionAbierta) {
            throw ValidationException::withMessages([
                'propietario' => ['La ficha ya tiene una vinculación activa o pendiente.'],
            ]);
        }
    }

    /**
     * Bloquea la cuenta de cliente (Propietario activa con rol activo).
     *
     * @throws ValidationException Si la cuenta no es una cuenta de cliente activa.
     */
    private function bloquearCuentaCliente(int|string $cuentaId): User
    {
        $cuenta = User::query()
            ->cuentaPropietarioActiva()
            ->whereKey($cuentaId)
            ->lockForUpdate()
            ->first(['users.id', 'users.email', 'users.email_verified_at']);

        if ($cuenta === null) {
            throw ValidationException::withMessages([
                'user_id' => ['La cuenta debe estar activa y tener el rol de cliente «Propietario».'],
            ]);
        }

        return $cuenta;
    }

    /**
     * Bloquea la solicitud y comprueba que siga pendiente.
     *
     * @throws ValidationException
     */
    private function bloquearSolicitudPendiente(VinculacionPropietario $vinculacion): VinculacionPropietario
    {
        $solicitud = VinculacionPropietario::query()
            ->whereKey($vinculacion->getKey())
            ->lockForUpdate()
            ->first();

        if ($solicitud === null || $solicitud->estado !== VinculacionPropietario::ESTADO_PENDIENTE) {
            throw ValidationException::withMessages([
                'vinculacion' => ['La solicitud ya no está pendiente; no se realizó ningún cambio.'],
            ]);
        }

        return $solicitud;
    }

    /**
     * Deja activa la vinculación (creándola o activando la solicitud
     * pendiente), asigna `propietarios.user_id` y registra
     * `propietario_vinculado` en la auditoría. Las filas deben estar bloqueadas.
     */
    private function activarVinculacion(
        Propietario $propietario,
        User $cuenta,
        string $metodo,
        ?string $evidencia,
        User $solicitante,
        User $actor,
        ?string $ip,
        ?string $userAgent,
        ?VinculacionPropietario $solicitud = null,
    ): VinculacionPropietario {
        $datos = [
            'estado' => VinculacionPropietario::ESTADO_ACTIVA,
            'metodo_verificacion' => $metodo,
            'evidencia' => $evidencia,
            'verificada_por' => $actor->id,
            'vinculada_at' => now(),
            'snapshot' => $this->snapshot($propietario),
        ];

        if ($solicitud === null) {
            $vinculacion = VinculacionPropietario::query()->create([
                ...$datos,
                'propietario_id' => $propietario->id,
                'user_id' => $cuenta->id,
                'solicitada_por' => $solicitante->id,
            ]);
        } else {
            $solicitud->forceFill($datos)->save();
            $vinculacion = $solicitud;
        }

        $propietario->forceFill(['user_id' => $cuenta->id])->save();

        $this->auditoriaService->registrar(
            'propietario_vinculado',
            'propietario',
            $propietario->id,
            ['user_id' => null],
            [
                'user_id' => $cuenta->id,
                'vinculacion_id' => $vinculacion->id,
                'metodo' => $metodo,
            ],
            $actor->id,
            $ip,
            $userAgent,
        );

        return $vinculacion;
    }

    /**
     * Indica si fusionar daría a la cuenta de `$fichaConCuenta` acceso a
     * `$otraFicha` sin verificación de identidad: la cuenta no está
     * verificada (ver `cuentaSinVerificar()`) y la otra ficha es de la
     * clínica o, aun siendo del portal, ya tiene historial en la clínica.
     */
    private function exigeVerificacionPorFusion(Propietario $fichaConCuenta, Propietario $otraFicha): bool
    {
        if (! $this->cuentaSinVerificar($fichaConCuenta)) {
            return false;
        }

        return $otraFicha->origen !== Propietario::ORIGEN_PORTAL
            || $this->tieneDatosDeLaClinica($otraFicha);
    }

    /**
     * La cuenta vinculada a la ficha no tiene la identidad verificada si su
     * vinculación activa es `alta_portal`, o `fusion` o `correo_coincidente`
     * sobre una ficha del portal (la fusión de dos fichas del portal no
     * verifica nada, y el correo de una ficha del portal lo fijó el propio
     * cliente). Solo `presencial` verifica una ficha del portal. Sin
     * vinculación activa, decide el origen de la ficha.
     */
    public function cuentaSinVerificar(Propietario $propietario): bool
    {
        $metodo = VinculacionPropietario::query()
            ->where('propietario_id', $propietario->id)
            ->activa()
            ->latest('id')
            ->value('metodo_verificacion');

        $esDelPortal = $propietario->origen === Propietario::ORIGEN_PORTAL;

        return match ($metodo) {
            null => $esDelPortal,
            VinculacionPropietario::METODO_ALTA_PORTAL => true,
            VinculacionPropietario::METODO_FUSION,
            VinculacionPropietario::METODO_CORREO_COINCIDENTE => $esDelPortal,
            default => false,
        };
    }

    /**
     * Indica si la ficha tiene datos de la clínica: absorbió otra ficha en una
     * fusión, tiene citas, atenciones, cirugías o ventas a su nombre, o alguna
     * de sus mascotas (con vínculo de cualquier estado) tiene registros
     * clínicos. Cada comprobación es un `exists()` que se detiene en la
     * primera coincidencia; las mascotas se filtran con una subconsulta.
     */
    public function tieneDatosDeLaClinica(Propietario $propietario): bool
    {
        if (Propietario::withTrashed()->where('fusionado_en_id', $propietario->id)->exists()) {
            return true;
        }

        if (Cita::query()->where('propietario_id', $propietario->id)->exists()
            || Atencion::query()->where('propietario_id', $propietario->id)->exists()
            || Cirugia::query()->where('propietario_id', $propietario->id)->exists()
            || Venta::query()->where('propietario_id', $propietario->id)->exists()) {
            return true;
        }

        return $this->mascotasTienenDatosDeLaClinica(
            DB::table('mascota_propietario')
                ->where('propietario_id', $propietario->id)
                ->select('mascota_id'),
        );
    }

    /**
     * Indica si alguna de las mascotas indicadas tiene registros clínicos
     * (`TABLAS_CLINICAS_POR_MASCOTA`; las hospitalizaciones y cirugías
     * cuelgan de una atención). Una consulta `exists()` por tabla.
     *
     * @param  QueryBuilder|list<int>  $mascotaIds  Ids o subconsulta que selecciona `mascota_id`.
     */
    public function mascotasTienenDatosDeLaClinica(QueryBuilder|array $mascotaIds): bool
    {
        if (is_array($mascotaIds) && $mascotaIds === []) {
            return false;
        }

        foreach (self::TABLAS_CLINICAS_POR_MASCOTA as $tabla) {
            if (DB::table($tabla)->whereIn('mascota_id', $mascotaIds)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indica si el propietario tiene una vinculación pendiente.
     */
    private function tieneVinculacionPendiente(Propietario $propietario): bool
    {
        return VinculacionPropietario::query()
            ->where('propietario_id', $propietario->id)
            ->where('estado', VinculacionPropietario::ESTADO_PENDIENTE)
            ->exists();
    }

    /**
     * Solo el Administrador puede vincular, revertir, confirmar o rechazar.
     *
     * @throws ValidationException
     */
    private function exigirAdministrador(User $actor): void
    {
        if (! $actor->esAdministrador()) {
            throw ValidationException::withMessages([
                'actor' => ['Solo un Administrador puede vincular o desvincular cuentas de propietario.'],
            ]);
        }
    }

    /**
     * Comprueba los requisitos del método de verificación y devuelve la
     * evidencia que debe guardarse (solo en la verificación presencial).
     *
     * @throws ValidationException
     */
    private function validarMetodo(string $metodo, ?string $evidencia, Propietario $propietario, User $cuenta): ?string
    {
        if (! in_array($metodo, self::METODOS, true)) {
            throw ValidationException::withMessages([
                'metodo_verificacion' => ['El método de verificación no es válido.'],
            ]);
        }

        if ($metodo === VinculacionPropietario::METODO_CORREO_COINCIDENTE) {
            if ($propietario->origen === Propietario::ORIGEN_PORTAL) {
                throw ValidationException::withMessages([
                    'metodo_verificacion' => [self::MENSAJE_FICHA_PORTAL_SOLO_PRESENCIAL],
                ]);
            }

            $correoFicha = $this->normalizarCorreo($propietario->email);

            if ($correoFicha === '' || $correoFicha !== $this->normalizarCorreo($cuenta->email)) {
                throw ValidationException::withMessages([
                    'metodo_verificacion' => ['El correo de la cuenta no coincide con el de la ficha del propietario.'],
                ]);
            }

            if ($cuenta->email_verified_at === null) {
                throw ValidationException::withMessages([
                    'metodo_verificacion' => ['La cuenta aún no ha verificado su correo electrónico.'],
                ]);
            }

            return null;
        }

        if ($cuenta->email_verified_at === null) {
            throw ValidationException::withMessages([
                'user_id' => ['La cuenta debe tener el correo verificado para poder vincularla.'],
            ]);
        }

        $evidencia = $this->normalizarTexto($evidencia);

        if ($evidencia === '') {
            throw ValidationException::withMessages([
                'evidencia' => ['Describe brevemente cómo verificaste la identidad del titular.'],
            ]);
        }

        if (mb_strlen($evidencia) > self::MAXIMO_EVIDENCIA) {
            throw ValidationException::withMessages([
                'evidencia' => ['La evidencia no puede superar '.self::MAXIMO_EVIDENCIA.' caracteres.'],
            ]);
        }

        if ($this->contieneNumeroDocumento($evidencia)) {
            throw ValidationException::withMessages([
                'evidencia' => ['No escribas el número completo del documento: indica solo el tipo y los últimos 4 dígitos.'],
            ]);
        }

        return $evidencia;
    }

    /**
     * Indica si el texto contiene un número de documento completo.
     */
    private function contieneNumeroDocumento(string $texto): bool
    {
        return preg_match(self::PATRON_NUMERO_DOCUMENTO, $texto) === 1;
    }

    /**
     * Normaliza un texto libre: recorta los extremos y colapsa los espacios internos.
     */
    private function normalizarTexto(?string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $texto));
    }

    /**
     * Fotografía de lo que la ficha tenía al vincularse, para poder auditar la
     * reversión: mascotas activas con vínculo activo y conteos por `propietario_id`.
     *
     * @return array{mascota_ids: list<int>, conteos: array{mascotas: int, citas: int, atenciones: int, cirugias: int, ventas: int}}
     */
    private function snapshot(Propietario $propietario): array
    {
        $mascotaIds = $propietario->mascotas()
            ->wherePivot('estado', 'activo')
            ->where('mascotas.estado', 'activo')
            ->orderBy('mascotas.id')
            ->pluck('mascotas.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        return [
            'mascota_ids' => $mascotaIds,
            'conteos' => [
                'mascotas' => count($mascotaIds),
                'citas' => Cita::query()->where('propietario_id', $propietario->id)->count(),
                'atenciones' => Atencion::query()->where('propietario_id', $propietario->id)->count(),
                'cirugias' => Cirugia::query()->where('propietario_id', $propietario->id)->count(),
                'ventas' => Venta::query()->where('propietario_id', $propietario->id)->count(),
            ],
        ];
    }

    /**
     * Normaliza un correo para compararlo sin distinguir mayúsculas.
     */
    private function normalizarCorreo(?string $correo): string
    {
        return Str::lower(trim((string) $correo));
    }
}
