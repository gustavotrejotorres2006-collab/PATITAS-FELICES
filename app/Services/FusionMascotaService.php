<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fusiona una mascota duplicada (M2) en la mascota que se conserva (M1).
 *
 * La fusión es irreversible y no borra nada: M2 queda `inactivo`, con
 * `fusionado_en_id` = M1, `fusionado_at` y `fusionado_por`, y su historial
 * pasa a M1:
 *
 * - `mascota_id` de `citas`, `atenciones`, `vacunaciones`, `desparasitaciones`,
 *   `alergias`, `antecedentes_clinicos` y `seguimientos`: se mueve. Las
 *   hospitalizaciones, cirugías, notas clínicas y signos vitales cuelgan de la
 *   atención y la acompañan (solo se cuentan).
 * - `mascota_propietario.mascota_id`: fila a fila. Con choque (el mismo
 *   propietario en ambas) la fila de M2 queda inactiva, no principal y con
 *   `fecha_fin` de hoy, y la de M1 la absorbe (activa si alguna lo era, la
 *   `fecha_inicio` menor, principal si la de M2 lo era y M1 no tiene principal
 *   activo). Sin choque se mueve; si era principal activa y M1 ya tiene
 *   principal activo, antes deja de ser principal.
 * - `permisos_mascota.mascota_id`: se mueve si M1 no tiene ya el mismo permiso
 *   para el mismo propietario; si lo tiene, el de M2 se queda en M2.
 * - `mascotas.fusionado_en_id`: las fusionadas antes en M2 pasan a apuntar a M1.
 *
 * No se completan datos vacíos de M1 con los de M2. Tampoco cambian
 * `origen`, `validado_por` ni `validado_at` de M1: si M1 es de la clínica y
 * M2 la registró el cliente desde el portal, M1 sigue sin requerir
 * validación; si M1 es del portal y está pendiente, sigue pendiente hasta que
 * el personal la valide. M2 conserva sus valores como trazabilidad.
 *
 * Si algún propietario con vínculo activo de M1 o de M2 tiene una cuenta de
 * cliente (`user_id`), la fusión le daría acceso al historial de la otra
 * mascota; por eso solo puede realizarla un Administrador. Si esa cuenta no
 * tiene la identidad verificada (`VinculacionPropietarioService::cuentaSinVerificar()`)
 * y la otra mascota tiene registros clínicos o propietarios de la clínica,
 * nadie puede fusionarlas hasta verificar la cuenta.
 */
class FusionMascotaService
{
    /**
     * Tablas cuyo `mascota_id` pasa del duplicado al conservado, con la clave
     * de su conteo en la vista previa.
     *
     * @var array<string, string>
     */
    private const TABLAS_CLINICAS = [
        'vacunaciones' => 'vacunaciones',
        'desparasitaciones' => 'desparasitaciones',
        'alergias' => 'alergias',
        'antecedentes_clinicos' => 'antecedentes',
        'seguimientos' => 'seguimientos',
        'citas' => 'citas',
        'atenciones' => 'atenciones',
    ];

    public function __construct(
        private VinculacionPropietarioService $vinculacionService,
        private AuditoriaService $auditoriaService = new AuditoriaService,
    ) {}

    /**
     * Número máximo de mascotas candidatas que se ofrecen para fusionar.
     */
    public const LIMITE_CANDIDATAS = 50;

    /**
     * Otras mascotas activas y no fusionadas con vínculo activo con alguno de
     * los propietarios que tienen vínculo activo con `$mascota`; primero las
     * de la misma especie y después por nombre.
     *
     * @return EloquentCollection<int, Mascota>
     */
    public function candidatas(Mascota $mascota): EloquentCollection
    {
        $propietarioIds = DB::table('mascota_propietario')
            ->where('mascota_id', $mascota->id)
            ->where('estado', 'activo')
            ->pluck('propietario_id')
            ->all();

        if ($propietarioIds === []) {
            return new EloquentCollection;
        }

        return Mascota::query()
            ->sinFusionar()
            ->where('mascotas.estado', 'activo')
            ->whereKeyNot($mascota->getKey())
            ->whereHas('propietarios', function (Builder $query) use ($propietarioIds): void {
                $query->whereIn('propietarios.id', $propietarioIds)
                    ->where('mascota_propietario.estado', 'activo');
            })
            ->orderByRaw('CASE WHEN mascotas.especie = ? THEN 0 ELSE 1 END', [$mascota->especie])
            ->orderBy('mascotas.nombre')
            ->orderBy('mascotas.id')
            ->limit(self::LIMITE_CANDIDATAS)
            ->get(['mascotas.id', 'mascotas.codigo', 'mascotas.nombre', 'mascotas.especie', 'mascotas.raza', 'mascotas.sexo', 'mascotas.fecha_nacimiento']);
    }

    /**
     * Resumen de lo que haría la fusión, sin modificar nada. Solo devuelve
     * números, nunca contenido clínico. `cuenta` siempre es `ninguna`: las
     * mascotas no tienen cuenta de usuario. Con `$actor` también se evalúa si
     * ese usuario puede realizar una fusión que afecta a una cuenta de cliente.
     *
     * @return array{conteos: array<string, int>, cuenta: string, bloqueos: list<string>, huella: string}
     */
    public function vistaPrevia(Mascota $conservada, Mascota $duplicada, ?User $actor = null): array
    {
        $conteos = $this->conteos($conservada, $duplicada);

        return [
            'conteos' => $conteos,
            'cuenta' => VinculacionPropietarioService::FUSION_CUENTA_NINGUNA,
            'bloqueos' => $this->bloqueos($conservada, $duplicada, $actor),
            'huella' => $this->huella($conservada, $duplicada, $conteos),
        ];
    }

    /**
     * Fusiona `$duplicada` en `$conservada` y devuelve la conservada actualizada.
     *
     * Transacción con `attempts: 3`. Orden de bloqueo: los propietarios
     * vinculados a cualquiera de las dos mascotas (entre ellos el común) por id
     * ascendente; después las dos mascotas (incluidas las eliminadas
     * lógicamente) por id ascendente, sus filas de `mascota_propietario` y sus
     * atenciones, todo antes de calcular conteos y bloqueos.
     *
     * La primera lectura (los ids de los propietarios) se hace sin bloqueo y
     * depende del aislamiento READ COMMITTED de la conexión
     * (`config/database.php`); tras bloquear `mascota_propietario` se vuelve a
     * leer y, si apareció un propietario que no quedó bloqueado, la fusión se
     * rechaza como vista previa obsoleta.
     *
     * Con `VentaService` (que bloquea atención y después propietario) el orden
     * es inverso; la concurrencia se resuelve por espera o, en el peor caso,
     * por interbloqueo con reintento de la transacción.
     *
     * @throws ValidationException Si la fusión no está permitida o la huella no coincide.
     */
    public function fusionar(
        Mascota $conservada,
        Mascota $duplicada,
        User $actor,
        string $huella,
        ?string $ip,
        ?string $userAgent,
    ): Mascota {
        if ((int) $conservada->getKey() === (int) $duplicada->getKey()) {
            throw ValidationException::withMessages(['duplicado' => ['No puedes fusionar una mascota consigo misma.']]);
        }

        return DB::transaction(function () use ($conservada, $duplicada, $actor, $huella, $ip, $userAgent): Mascota {
            $ids = [(int) $conservada->getKey(), (int) $duplicada->getKey()];

            $propietarioIds = DB::table('mascota_propietario')
                ->whereIn('mascota_id', $ids)
                ->distinct()
                ->orderBy('propietario_id')
                ->pluck('propietario_id')
                ->all();

            if ($propietarioIds !== []) {
                DB::table('propietarios')->whereIn('id', $propietarioIds)->orderBy('id')->lockForUpdate()->get(['id']);
            }

            $bloqueadas = Mascota::withTrashed()
                ->whereKey($ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $propietariosSinBloquear = DB::table('mascota_propietario')
                ->whereIn('mascota_id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'propietario_id'])
                ->pluck('propietario_id')
                ->map(fn (mixed $id): int => (int) $id)
                ->unique()
                ->diff(array_map('intval', $propietarioIds));

            if ($propietariosSinBloquear->isNotEmpty()) {
                throw ValidationException::withMessages(['huella' => [FusionPropietarioService::MENSAJE_HUELLA_OBSOLETA]]);
            }

            DB::table('atenciones')->whereIn('mascota_id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);

            $m1 = $bloqueadas->get($conservada->getKey());
            $m2 = $bloqueadas->get($duplicada->getKey());

            if ($m1 === null || $m2 === null || $m1->trashed() || $m2->trashed()) {
                throw ValidationException::withMessages(['duplicado' => ['Una de las mascotas ya no existe o fue eliminada.']]);
            }

            $conteos = $this->conteos($m1, $m2);
            $bloqueos = $this->bloqueos($m1, $m2, $actor);

            if ($bloqueos !== []) {
                throw ValidationException::withMessages(['duplicado' => $bloqueos]);
            }

            if (! hash_equals($this->huella($m1, $m2, $conteos), $huella)) {
                throw ValidationException::withMessages(['huella' => [FusionPropietarioService::MENSAJE_HUELLA_OBSOLETA]]);
            }

            foreach (array_keys(self::TABLAS_CLINICAS) as $tabla) {
                DB::table($tabla)
                    ->where('mascota_id', $m2->id)
                    ->update(['mascota_id' => $m1->id, 'updated_at' => now()]);
            }

            $this->reasignarVinculos($m1, $m2);
            $this->reasignarPermisos($m1, $m2);

            Mascota::withTrashed()
                ->where('fusionado_en_id', $m2->id)
                ->update(['fusionado_en_id' => $m1->id]);

            $m2->forceFill([
                'estado' => 'inactivo',
                'fusionado_en_id' => $m1->id,
                'fusionado_at' => now(),
                'fusionado_por' => $actor->id,
            ])->save();

            $this->auditoriaService->registrar(
                'mascota_fusionada',
                'mascota',
                $m1->id,
                ['duplicado_id' => $m2->id, 'duplicado_codigo' => $m2->codigo],
                ['movidos' => $conteos],
                $actor->id,
                $ip,
                $userAgent,
            );

            $this->auditoriaService->registrar(
                'mascota_absorbida',
                'mascota',
                $m2->id,
                null,
                ['fusionado_en_id' => $m1->id],
                $actor->id,
                $ip,
                $userAgent,
            );

            return $m1->fresh();
        }, attempts: 3);
    }

    /**
     * Motivos que impiden la fusión (lista vacía si puede hacerse).
     *
     * @return list<string>
     */
    private function bloqueos(Mascota $conservada, Mascota $duplicada, ?User $actor): array
    {
        if ((int) $conservada->getKey() === (int) $duplicada->getKey()) {
            return ['No puedes fusionar una mascota consigo misma.'];
        }

        $bloqueos = [];

        if ($conservada->trashed() || $duplicada->trashed()) {
            $bloqueos[] = 'Una de las mascotas ya no existe o fue eliminada.';
        }

        if ($duplicada->estaFusionada()) {
            $bloqueos[] = "La mascota {$duplicada->codigo} ya fue fusionada en otra.";
        }

        if ($conservada->estaFusionada()) {
            $bloqueos[] = "La mascota {$conservada->codigo} ya fue fusionada en otra; no puede conservarse.";
        } elseif ($conservada->estado !== 'activo') {
            $bloqueos[] = "La mascota que se conserva ({$conservada->codigo}) debe estar activa.";
        }

        if (! $this->compartenPropietarioActivo($conservada, $duplicada)) {
            $bloqueos[] = 'Las mascotas deben compartir un propietario con vínculo activo.';
        }

        if ($conservada->especie !== $duplicada->especie) {
            $bloqueos[] = 'Las mascotas deben ser de la misma especie.';
        }

        if ($this->tienenCitasSolapadas($conservada, $duplicada)) {
            $bloqueos[] = 'Las mascotas tienen citas que se cruzan en el mismo horario; cancela o reprograma una antes de fusionarlas.';
        }

        if ($this->tieneHospitalizacionInternada($conservada) && $this->tieneHospitalizacionInternada($duplicada)) {
            $bloqueos[] = 'Las dos mascotas tienen una hospitalización en curso; da de alta una antes de fusionarlas.';
        }

        if ($actor !== null && ! $actor->esAdministrador() && $this->afectaCuentaDeCliente($conservada, $duplicada)) {
            $bloqueos[] = VinculacionPropietarioService::MENSAJE_FUSION_REQUIERE_ADMINISTRADOR;
        }

        if ($this->exponeDatosACuentaSinVerificar($conservada, $duplicada)
            || $this->exponeDatosACuentaSinVerificar($duplicada, $conservada)) {
            $bloqueos[] = VinculacionPropietarioService::MENSAJE_FUSION_MASCOTA_CUENTA_SIN_VERIFICAR;
        }

        return $bloqueos;
    }

    /**
     * Indica si fusionar daría a una cuenta sin identidad verificada, ligada a
     * un propietario con vínculo activo de `$mascota`, acceso a datos de la
     * clínica de `$otra`: registros clínicos de esa mascota o propietarios
     * con vínculo activo registrados en la clínica.
     *
     * Las mascotas tienen pocos propietarios, por lo que se evalúa cada uno
     * con `cuentaSinVerificar()` en lugar de duplicar su regla en SQL.
     */
    private function exponeDatosACuentaSinVerificar(Mascota $mascota, Mascota $otra): bool
    {
        $propietariosConCuenta = Propietario::withTrashed()
            ->join('mascota_propietario', 'mascota_propietario.propietario_id', '=', 'propietarios.id')
            ->where('mascota_propietario.mascota_id', $mascota->id)
            ->where('mascota_propietario.estado', 'activo')
            ->whereNotNull('propietarios.user_id')
            ->get(['propietarios.id', 'propietarios.origen', 'propietarios.user_id']);

        $hayCuentaSinVerificar = $propietariosConCuenta->contains(
            fn (Propietario $propietario): bool => $this->vinculacionService->cuentaSinVerificar($propietario),
        );

        if (! $hayCuentaSinVerificar) {
            return false;
        }

        $otraTienePropietarioDeLaClinica = DB::table('mascota_propietario')
            ->join('propietarios', 'propietarios.id', '=', 'mascota_propietario.propietario_id')
            ->where('mascota_propietario.mascota_id', $otra->id)
            ->where('mascota_propietario.estado', 'activo')
            ->where('propietarios.origen', Propietario::ORIGEN_CLINICA)
            ->exists();

        return $otraTienePropietarioDeLaClinica
            || $this->vinculacionService->mascotasTienenDatosDeLaClinica([(int) $otra->id]);
    }

    /**
     * Indica si algún propietario con vínculo activo de cualquiera de las dos
     * mascotas tiene una cuenta de cliente: tras la fusión vería el historial
     * de la otra mascota.
     */
    private function afectaCuentaDeCliente(Mascota $conservada, Mascota $duplicada): bool
    {
        return DB::table('mascota_propietario')
            ->join('propietarios', 'propietarios.id', '=', 'mascota_propietario.propietario_id')
            ->whereIn('mascota_propietario.mascota_id', [$conservada->id, $duplicada->id])
            ->where('mascota_propietario.estado', 'activo')
            ->whereNotNull('propietarios.user_id')
            ->exists();
    }

    /**
     * Indica si ambas mascotas tienen un vínculo activo con el mismo propietario.
     */
    private function compartenPropietarioActivo(Mascota $conservada, Mascota $duplicada): bool
    {
        return DB::table('mascota_propietario as conservada')
            ->join('mascota_propietario as duplicada', 'duplicada.propietario_id', '=', 'conservada.propietario_id')
            ->where('conservada.mascota_id', $conservada->id)
            ->where('conservada.estado', 'activo')
            ->where('duplicada.mascota_id', $duplicada->id)
            ->where('duplicada.estado', 'activo')
            ->exists();
    }

    /**
     * Indica si alguna cita que ocupa agenda (`Cita::ocupaAgenda()`) de una
     * mascota se cruza con otra de la otra mascota, con la misma condición de
     * solapamiento que `CitaService` (inicio < fin ajeno y fin > inicio ajeno).
     */
    private function tienenCitasSolapadas(Mascota $conservada, Mascota $duplicada): bool
    {
        return Cita::query()
            ->where('citas.mascota_id', $conservada->id)
            ->ocupaAgenda()
            ->whereExists(function (QueryBuilder $query) use ($duplicada): void {
                $query->selectRaw('1')
                    ->from('citas as otra')
                    ->where('otra.mascota_id', $duplicada->id)
                    ->whereNotIn('otra.estado', Cita::ESTADOS_SIN_OCUPACION)
                    ->whereColumn('otra.inicio', '<', 'citas.fin')
                    ->whereColumn('otra.fin', '>', 'citas.inicio');
            })
            ->exists();
    }

    /**
     * Indica si la mascota tiene una hospitalización `internada`.
     */
    private function tieneHospitalizacionInternada(Mascota $mascota): bool
    {
        return DB::table('hospitalizaciones')
            ->join('atenciones', 'atenciones.id', '=', 'hospitalizaciones.atencion_id')
            ->where('atenciones.mascota_id', $mascota->id)
            ->where('hospitalizaciones.estado', 'internada')
            ->exists();
    }

    /**
     * Conteos de lo que se moverá o combinará (solo números).
     *
     * @return array<string, int>
     */
    private function conteos(Mascota $conservada, Mascota $duplicada): array
    {
        $conteos = [];

        foreach (self::TABLAS_CLINICAS as $tabla => $clave) {
            $conteos[$clave] = DB::table($tabla)->where('mascota_id', $duplicada->id)->count();
        }

        $propietariosConservada = DB::table('mascota_propietario')
            ->where('mascota_id', $conservada->id)
            ->pluck('propietario_id');
        $vinculosDuplicada = DB::table('mascota_propietario')
            ->where('mascota_id', $duplicada->id)
            ->pluck('propietario_id');
        $vinculosCombinar = $vinculosDuplicada->intersect($propietariosConservada)->count();
        $permisosTotal = DB::table('permisos_mascota')->where('mascota_id', $duplicada->id)->count();
        $permisosConservados = $this->permisosConChoque($conservada, $duplicada)->count();

        return [
            'vacunaciones' => $conteos['vacunaciones'],
            'desparasitaciones' => $conteos['desparasitaciones'],
            'alergias' => $conteos['alergias'],
            'antecedentes' => $conteos['antecedentes'],
            'seguimientos' => $conteos['seguimientos'],
            'citas' => $conteos['citas'],
            'citas_abiertas' => DB::table('citas')
                ->where('mascota_id', $duplicada->id)
                ->whereIn('estado', Cita::ESTADOS_ABIERTOS)
                ->count(),
            'atenciones' => $conteos['atenciones'],
            'hospitalizaciones' => DB::table('hospitalizaciones')
                ->join('atenciones', 'atenciones.id', '=', 'hospitalizaciones.atencion_id')
                ->where('atenciones.mascota_id', $duplicada->id)
                ->count(),
            'cirugias' => DB::table('cirugias')
                ->join('atenciones', 'atenciones.id', '=', 'cirugias.atencion_id')
                ->where('atenciones.mascota_id', $duplicada->id)
                ->count(),
            'vinculos_mover' => $vinculosDuplicada->count() - $vinculosCombinar,
            'vinculos_combinar' => $vinculosCombinar,
            'permisos_mover' => $permisosTotal - $permisosConservados,
            'permisos_conservados' => $permisosConservados,
        ];
    }

    /**
     * Ids de los permisos de la duplicada que chocan con uno de la conservada
     * (mismo propietario y mismo permiso).
     *
     * @return Collection<int, int>
     */
    private function permisosConChoque(Mascota $conservada, Mascota $duplicada): Collection
    {
        return DB::table('permisos_mascota as duplicada')
            ->join('permisos_mascota as conservada', function (JoinClause $join) use ($conservada): void {
                $join->on('conservada.propietario_id', '=', 'duplicada.propietario_id')
                    ->on('conservada.permiso', '=', 'duplicada.permiso')
                    ->where('conservada.mascota_id', '=', $conservada->id);
            })
            ->where('duplicada.mascota_id', $duplicada->id)
            ->pluck('duplicada.id')
            ->map(fn (mixed $id): int => (int) $id);
    }

    /**
     * Huella de la vista previa: sha1 de los ids, los `updated_at` y los conteos.
     *
     * @param  array<string, int>  $conteos
     */
    private function huella(Mascota $conservada, Mascota $duplicada, array $conteos): string
    {
        return sha1((string) json_encode([
            'conservada' => [(int) $conservada->id, $conservada->updated_at?->toDateTimeString()],
            'duplicada' => [(int) $duplicada->id, $duplicada->updated_at?->toDateTimeString()],
            'conteos' => $conteos,
        ]));
    }

    /**
     * Reasigna los vínculos `mascota_propietario` de la duplicada a la
     * conservada respetando el índice único de principal activo por mascota:
     * siempre se retira primero la condición de principal y después se asigna.
     */
    private function reasignarVinculos(Mascota $conservada, Mascota $duplicada): void
    {
        $hoy = today()->toDateString();
        $filasConservada = DB::table('mascota_propietario')
            ->where('mascota_id', $conservada->id)
            ->get()
            ->keyBy('propietario_id');
        $filasDuplicada = DB::table('mascota_propietario')
            ->where('mascota_id', $duplicada->id)
            ->orderBy('id')
            ->get();

        foreach ($filasDuplicada as $filaDuplicada) {
            $eraPrincipalActiva = (bool) $filaDuplicada->es_principal && $filaDuplicada->estado === 'activo';
            $filaConservada = $filasConservada->get($filaDuplicada->propietario_id);

            if ($filaConservada === null) {
                $cambios = ['mascota_id' => $conservada->id, 'updated_at' => now()];

                if ($eraPrincipalActiva && $this->tienePrincipalActivo($conservada)) {
                    DB::table('mascota_propietario')
                        ->where('id', $filaDuplicada->id)
                        ->update(['es_principal' => false, 'updated_at' => now()]);
                }

                DB::table('mascota_propietario')->where('id', $filaDuplicada->id)->update($cambios);

                continue;
            }

            DB::table('mascota_propietario')
                ->where('id', $filaDuplicada->id)
                ->update([
                    'estado' => 'inactivo',
                    'es_principal' => false,
                    'fecha_fin' => $hoy,
                    'updated_at' => now(),
                ]);

            $activa = $filaConservada->estado === 'activo' || $filaDuplicada->estado === 'activo';
            $conservadaEraPrincipalActiva = (bool) $filaConservada->es_principal && $filaConservada->estado === 'activo';

            if ($conservadaEraPrincipalActiva) {
                $principal = true;
            } elseif ($activa && ($eraPrincipalActiva || (bool) $filaConservada->es_principal)) {
                $principal = ! $this->tienePrincipalActivo($conservada);
            } else {
                $principal = (bool) $filaConservada->es_principal;
            }

            $fechasInicio = array_filter([$filaConservada->fecha_inicio, $filaDuplicada->fecha_inicio]);
            $fechasFin = array_filter([$filaConservada->fecha_fin, $filaDuplicada->fecha_fin]);

            DB::table('mascota_propietario')
                ->where('id', $filaConservada->id)
                ->update([
                    'estado' => $activa ? 'activo' : 'inactivo',
                    'es_principal' => $principal,
                    'fecha_inicio' => $fechasInicio === [] ? null : min($fechasInicio),
                    'fecha_fin' => $activa || $fechasFin === [] ? null : max($fechasFin),
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Indica si la mascota ya tiene un vínculo activo y principal.
     */
    private function tienePrincipalActivo(Mascota $mascota): bool
    {
        return DB::table('mascota_propietario')
            ->where('mascota_id', $mascota->id)
            ->where('estado', 'activo')
            ->where('es_principal', true)
            ->exists();
    }

    /**
     * Mueve a la conservada los permisos de la duplicada que no chocan con uno
     * existente; los que chocan se quedan en la duplicada.
     */
    private function reasignarPermisos(Mascota $conservada, Mascota $duplicada): void
    {
        DB::table('permisos_mascota')
            ->where('mascota_id', $duplicada->id)
            ->whereNotIn('id', $this->permisosConChoque($conservada, $duplicada)->all())
            ->update(['mascota_id' => $conservada->id, 'updated_at' => now()]);
    }
}
