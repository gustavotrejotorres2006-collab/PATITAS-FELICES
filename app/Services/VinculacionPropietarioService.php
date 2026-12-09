<?php

namespace App\Services;

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Propietario;
use App\Models\User;
use App\Models\Venta;
use App\Models\VinculacionPropietario;
use Illuminate\Database\Eloquent\Collection;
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
            $propietarioBloqueado = Propietario::query()
                ->whereKey($propietario->getKey())
                ->lockForUpdate()
                ->first();

            if ($propietarioBloqueado === null || $propietarioBloqueado->estado !== 'activo') {
                throw ValidationException::withMessages([
                    'propietario' => ['Solo se pueden vincular propietarios activos.'],
                ]);
            }

            if ($propietarioBloqueado->user_id !== null) {
                throw ValidationException::withMessages([
                    'propietario' => ['La ficha ya está vinculada a una cuenta. Deshaz la vinculación actual antes de crear otra.'],
                ]);
            }

            $vinculacionAbierta = VinculacionPropietario::query()
                ->where('propietario_id', $propietarioBloqueado->id)
                ->whereIn('estado', [VinculacionPropietario::ESTADO_ACTIVA, VinculacionPropietario::ESTADO_PENDIENTE])
                ->exists();

            if ($vinculacionAbierta) {
                throw ValidationException::withMessages([
                    'propietario' => ['La ficha ya tiene una vinculación activa o pendiente.'],
                ]);
            }

            $cuentaBloqueada = User::query()
                ->cuentaPropietarioActiva()
                ->whereKey($cuenta->getKey())
                ->lockForUpdate()
                ->first(['users.id', 'users.email', 'users.email_verified_at']);

            if ($cuentaBloqueada === null) {
                throw ValidationException::withMessages([
                    'user_id' => ['La cuenta debe estar activa y tener el rol de cliente «Propietario».'],
                ]);
            }

            $evidenciaGuardada = $this->validarMetodo($metodo, $evidencia, $propietarioBloqueado, $cuentaBloqueada);

            $vinculacion = VinculacionPropietario::query()->create([
                'propietario_id' => $propietarioBloqueado->id,
                'user_id' => $cuentaBloqueada->id,
                'estado' => VinculacionPropietario::ESTADO_ACTIVA,
                'metodo_verificacion' => $metodo,
                'evidencia' => $evidenciaGuardada,
                'solicitada_por' => $actor->id,
                'verificada_por' => $actor->id,
                'vinculada_at' => now(),
                'snapshot' => $this->snapshot($propietarioBloqueado),
            ]);

            $propietarioBloqueado->forceFill(['user_id' => $cuentaBloqueada->id])->save();

            $this->auditoriaService->registrar(
                'propietario_vinculado',
                'propietario',
                $propietarioBloqueado->id,
                ['user_id' => null],
                [
                    'user_id' => $cuentaBloqueada->id,
                    'vinculacion_id' => $vinculacion->id,
                    'metodo' => $metodo,
                ],
                $actor->id,
                $ip,
                $userAgent,
            );

            return $vinculacion;
        }, attempts: 3);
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
     */
    public function accionCuentaPorFusion(Propietario $conservado, Propietario $duplicado): string
    {
        if ($this->tieneVinculacionPendiente($duplicado)) {
            return self::FUSION_CUENTA_PENDIENTE;
        }

        if ($duplicado->user_id === null) {
            return $conservado->user_id === null
                ? self::FUSION_CUENTA_NINGUNA
                : self::FUSION_CUENTA_AMPLIAR;
        }

        if ($conservado->user_id === null) {
            return $this->tieneVinculacionPendiente($conservado)
                ? self::FUSION_CUENTA_PENDIENTE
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
     * requisito no se evalúa.
     */
    public function bloqueoCuentaPorFusion(string $accion, ?User $actor): ?string
    {
        return match ($accion) {
            self::FUSION_CUENTA_CONFLICTO => 'Los dos propietarios están vinculados a cuentas de usuario distintas; deshaz una de las vinculaciones antes de fusionarlos.',
            self::FUSION_CUENTA_PENDIENTE => 'Hay una vinculación de cuenta pendiente en uno de los propietarios; resuélvela antes de fusionarlos.',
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
     * @return array{accion: string, user_id?: int, vinculacion_revertida_id?: int|null, vinculacion_id?: int}
     *
     * @throws ValidationException
     */
    public function transferirPorFusion(Propietario $conservado, Propietario $duplicado, User $actor): array
    {
        $accion = $this->accionCuentaPorFusion($conservado, $duplicado);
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
     * Solo el Administrador puede vincular o revertir.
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
