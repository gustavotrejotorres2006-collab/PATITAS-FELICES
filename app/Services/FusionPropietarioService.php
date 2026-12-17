<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\Propietario;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fusiona un propietario duplicado (P2) en el propietario que se conserva (P1).
 *
 * La fusión es irreversible y no borra nada: P2 queda `inactivo`, con
 * `fusionado_en_id` = P1, `fusionado_at` y `fusionado_por`, y todo su historial
 * pasa a P1:
 *
 * - `mascota_propietario.propietario_id`: fila a fila. Sin choque se mueve; si
 *   la misma mascota ya está vinculada a P1, la fila de P1 absorbe a la de P2
 *   (activa si alguna lo era, la `fecha_inicio` menor, principal si alguna lo
 *   era) y la de P2 queda inactiva, no principal y con `fecha_fin` de hoy.
 * - `permisos_mascota.propietario_id`: se mueve si P1 no tiene ya el mismo
 *   permiso para la misma mascota; si lo tiene, el de P2 se queda en P2.
 * - `citas`, `atenciones`, `cirugias` y `ventas` (`propietario_id`): se mueven.
 *   Pagos, devoluciones y reembolsos cuelgan de la venta y solo se cuentan.
 * - `propietarios.fusionado_en_id`: los fusionados antes en P2 pasan a apuntar
 *   a P1 (se aplana la cadena).
 * - La cuenta de usuario la resuelve `VinculacionPropietarioService::transferirPorFusion()`
 *   con la acción calculada una sola vez, con las filas bloqueadas y antes de
 *   mover nada (la misma que respalda la huella de la vista previa).
 *   Si cualquiera de los dos propietarios tiene cuenta (`misma`, `transferir`
 *   o `ampliar`), solo puede fusionar un Administrador. Si la cuenta proviene
 *   de una ficha del portal sin identidad verificada y la otra es de la
 *   clínica (`verificar`), nadie puede fusionar hasta verificarla.
 *
 * No se mueven la bitácora de vinculaciones ni la auditoría, y no se completan
 * datos vacíos de P1 con los de P2.
 */
class FusionPropietarioService
{
    /**
     * Mensaje cuando la huella de la vista previa ya no coincide.
     */
    public const MENSAJE_HUELLA_OBSOLETA = 'Los datos cambiaron desde la vista previa; revísala de nuevo.';

    public function __construct(
        private VinculacionPropietarioService $vinculacionService,
        private AuditoriaService $auditoriaService = new AuditoriaService,
    ) {}

    /**
     * Número máximo de resultados de la búsqueda de duplicados.
     */
    public const LIMITE_BUSQUEDA = 10;

    /**
     * Propietarios no fusionados (activos o inactivos) que coinciden con el
     * término por código, nombre, apellido, teléfono o correo, excluyendo al
     * propio propietario. Para elegir manualmente el duplicado.
     *
     * @return EloquentCollection<int, Propietario>
     */
    public function buscarCandidatos(Propietario $propietario, string $termino): EloquentCollection
    {
        return Propietario::query()
            ->sinFusionar()
            ->whereKeyNot($propietario->getKey())
            ->buscar($termino)
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->limit(self::LIMITE_BUSQUEDA)
            ->get(['id', 'codigo', 'nombre', 'apellido', 'telefono', 'email', 'estado']);
    }

    /**
     * Resumen de lo que haría la fusión, sin modificar nada.
     *
     * Solo devuelve números, nunca contenido clínico. Con `$actor` también se
     * evalúa si ese usuario puede transferir la cuenta de usuario.
     *
     * @return array{conteos: array<string, int>, cuenta: string, bloqueos: list<string>, huella: string}
     */
    public function vistaPrevia(Propietario $conservado, Propietario $duplicado, ?User $actor = null): array
    {
        $conteos = $this->conteos($conservado, $duplicado);
        $cuenta = $this->vinculacionService->accionCuentaPorFusion($conservado, $duplicado);

        return [
            'conteos' => $conteos,
            'cuenta' => $cuenta,
            'bloqueos' => $this->bloqueos($conservado, $duplicado, $cuenta, $actor),
            'huella' => $this->huella($conservado, $duplicado, $conteos, $cuenta),
        ];
    }

    /**
     * Fusiona `$duplicado` en `$conservado` y devuelve el conservado actualizado.
     *
     * Transacción con `attempts: 3`. Orden de bloqueo: los dos propietarios
     * (incluidos los eliminados lógicamente) por id ascendente; después las
     * mascotas vinculadas a cualquiera de ellos por id ascendente y sus filas
     * de `mascota_propietario`; luego las citas y atenciones del duplicado,
     * todo antes de calcular conteos y bloqueos; por último la cuenta y la
     * vinculación, si aplica.
     *
     * La lectura de los ids de las mascotas se hace sin bloqueo (con los
     * propietarios ya bloqueados) y depende del aislamiento READ COMMITTED de
     * la conexión (`config/database.php`); tras bloquear `mascota_propietario`
     * se vuelve a leer y, si apareció una mascota que no quedó bloqueada, la
     * fusión se rechaza como vista previa obsoleta.
     *
     * `VentaService` bloquea cita, atención y después propietario antes de
     * insertar una venta, por lo que ninguna venta nueva queda sobre P2. Como
     * aquí el orden es el inverso, la concurrencia se resuelve por espera o,
     * en el peor caso, por interbloqueo con reintento de la transacción.
     *
     * @throws ValidationException Si la fusión no está permitida o la huella no coincide.
     */
    public function fusionar(
        Propietario $conservado,
        Propietario $duplicado,
        User $actor,
        string $huella,
        ?string $ip,
        ?string $userAgent,
    ): Propietario {
        if ((int) $conservado->getKey() === (int) $duplicado->getKey()) {
            throw ValidationException::withMessages(['duplicado' => ['No puedes fusionar un propietario consigo mismo.']]);
        }

        return DB::transaction(function () use ($conservado, $duplicado, $actor, $huella, $ip, $userAgent): Propietario {
            $bloqueados = Propietario::withTrashed()
                ->whereKey([$conservado->getKey(), $duplicado->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $p1 = $bloqueados->get($conservado->getKey());
            $p2 = $bloqueados->get($duplicado->getKey());

            if ($p1 === null || $p2 === null || $p1->trashed() || $p2->trashed()) {
                throw ValidationException::withMessages(['duplicado' => ['Uno de los propietarios ya no existe o fue eliminado.']]);
            }

            $this->bloquearMascotas($p1, $p2);
            $this->bloquearAgendaYExpediente($p2);

            $conteos = $this->conteos($p1, $p2);
            $cuenta = $this->vinculacionService->accionCuentaPorFusion($p1, $p2);
            $bloqueos = $this->bloqueos($p1, $p2, $cuenta, $actor);

            if ($bloqueos !== []) {
                throw ValidationException::withMessages(['duplicado' => $bloqueos]);
            }

            if (! hash_equals($this->huella($p1, $p2, $conteos, $cuenta), $huella)) {
                throw ValidationException::withMessages(['huella' => [self::MENSAJE_HUELLA_OBSOLETA]]);
            }

            $this->reasignarVinculos($p1, $p2);
            $this->reasignarPermisos($p1, $p2);

            foreach (['citas', 'atenciones', 'cirugias', 'ventas'] as $tabla) {
                DB::table($tabla)
                    ->where('propietario_id', $p2->id)
                    ->update(['propietario_id' => $p1->id, 'updated_at' => now()]);
            }

            Propietario::withTrashed()
                ->where('fusionado_en_id', $p2->id)
                ->update(['fusionado_en_id' => $p1->id]);

            $p2->forceFill([
                'estado' => 'inactivo',
                'fusionado_en_id' => $p1->id,
                'fusionado_at' => now(),
                'fusionado_por' => $actor->id,
            ])->save();

            $resultadoCuenta = $this->vinculacionService->transferirPorFusion($p1, $p2, $actor, $cuenta);

            $this->auditoriaService->registrar(
                'propietario_fusionado',
                'propietario',
                $p1->id,
                ['duplicado_id' => $p2->id, 'duplicado_codigo' => $p2->codigo],
                ['movidos' => $conteos, 'cuenta' => $resultadoCuenta],
                $actor->id,
                $ip,
                $userAgent,
            );

            $this->auditoriaService->registrar(
                'propietario_absorbido',
                'propietario',
                $p2->id,
                null,
                ['fusionado_en_id' => $p1->id],
                $actor->id,
                $ip,
                $userAgent,
            );

            return $p1->fresh();
        }, attempts: 3);
    }

    /**
     * Motivos que impiden la fusión (lista vacía si puede hacerse).
     *
     * @return list<string>
     */
    private function bloqueos(Propietario $conservado, Propietario $duplicado, string $cuenta, ?User $actor): array
    {
        if ((int) $conservado->getKey() === (int) $duplicado->getKey()) {
            return ['No puedes fusionar un propietario consigo mismo.'];
        }

        $bloqueos = [];

        if ($conservado->trashed() || $duplicado->trashed()) {
            $bloqueos[] = 'Uno de los propietarios ya no existe o fue eliminado.';
        }

        if ($duplicado->estaFusionado()) {
            $bloqueos[] = "El propietario {$duplicado->codigo} ya fue fusionado en otro.";
        }

        if ($conservado->estaFusionado()) {
            $bloqueos[] = "El propietario {$conservado->codigo} ya fue fusionado en otro; no puede conservarse.";
        } elseif ($conservado->estado !== 'activo') {
            $bloqueos[] = "El propietario que se conserva ({$conservado->codigo}) debe estar activo.";
        }

        $bloqueoCuenta = $this->vinculacionService->bloqueoCuentaPorFusion($cuenta, $actor);

        if ($bloqueoCuenta !== null) {
            $bloqueos[] = $bloqueoCuenta;
        }

        return $bloqueos;
    }

    /**
     * Conteos de lo que se moverá o combinará (solo números).
     *
     * @return array<string, int>
     */
    private function conteos(Propietario $conservado, Propietario $duplicado): array
    {
        $mascotasConservado = DB::table('mascota_propietario')
            ->where('propietario_id', $conservado->id)
            ->pluck('mascota_id');
        $vinculosDuplicado = DB::table('mascota_propietario')
            ->where('propietario_id', $duplicado->id)
            ->pluck('mascota_id');
        $mascotasCombinar = $vinculosDuplicado->intersect($mascotasConservado)->count();

        [$permisosMover, $permisosConservados] = $this->conteoPermisos($conservado, $duplicado);

        return [
            'mascotas_mover' => $vinculosDuplicado->count() - $mascotasCombinar,
            'mascotas_combinar' => $mascotasCombinar,
            'citas' => DB::table('citas')->where('propietario_id', $duplicado->id)->count(),
            'citas_abiertas' => DB::table('citas')
                ->where('propietario_id', $duplicado->id)
                ->whereIn('estado', Cita::ESTADOS_ABIERTOS)
                ->count(),
            'atenciones' => DB::table('atenciones')->where('propietario_id', $duplicado->id)->count(),
            'cirugias' => DB::table('cirugias')->where('propietario_id', $duplicado->id)->count(),
            'ventas' => DB::table('ventas')->where('propietario_id', $duplicado->id)->count(),
            'pagos' => DB::table('pagos')
                ->join('ventas', 'ventas.id', '=', 'pagos.venta_id')
                ->where('ventas.propietario_id', $duplicado->id)
                ->count(),
            'devoluciones' => DB::table('devoluciones')
                ->join('ventas', 'ventas.id', '=', 'devoluciones.venta_id')
                ->where('ventas.propietario_id', $duplicado->id)
                ->count(),
            'permisos_mover' => $permisosMover,
            'permisos_conservados' => $permisosConservados,
        ];
    }

    /**
     * Permisos del duplicado que se moverán y los que se quedan en él porque
     * el conservado ya tiene el mismo permiso para la misma mascota.
     *
     * @return array{0: int, 1: int}
     */
    private function conteoPermisos(Propietario $conservado, Propietario $duplicado): array
    {
        $total = DB::table('permisos_mascota')->where('propietario_id', $duplicado->id)->count();
        $conservados = $this->permisosConChoque($conservado, $duplicado)->count();

        return [$total - $conservados, $conservados];
    }

    /**
     * Ids de los permisos del duplicado que chocan con uno del conservado
     * (misma mascota y mismo permiso).
     *
     * @return Collection<int, int>
     */
    private function permisosConChoque(Propietario $conservado, Propietario $duplicado): Collection
    {
        return DB::table('permisos_mascota as duplicado')
            ->join('permisos_mascota as conservado', function (JoinClause $join) use ($conservado): void {
                $join->on('conservado.mascota_id', '=', 'duplicado.mascota_id')
                    ->on('conservado.permiso', '=', 'duplicado.permiso')
                    ->where('conservado.propietario_id', '=', $conservado->id);
            })
            ->where('duplicado.propietario_id', $duplicado->id)
            ->pluck('duplicado.id')
            ->map(fn (mixed $id): int => (int) $id);
    }

    /**
     * Huella de la vista previa: sha1 de los ids, los `updated_at`, los
     * conteos y la acción sobre la cuenta. Si algo cambia entre la vista
     * previa y la confirmación, la huella deja de coincidir.
     *
     * @param  array<string, int>  $conteos
     */
    private function huella(Propietario $conservado, Propietario $duplicado, array $conteos, string $cuenta): string
    {
        return sha1((string) json_encode([
            'conservado' => [(int) $conservado->id, $conservado->updated_at?->toDateTimeString()],
            'duplicado' => [(int) $duplicado->id, $duplicado->updated_at?->toDateTimeString()],
            'conteos' => $conteos,
            'cuenta' => $cuenta,
        ]));
    }

    /**
     * Bloquea, por id ascendente, las mascotas vinculadas a cualquiera de los
     * dos propietarios (incluidas las eliminadas lógicamente) y después sus
     * filas de `mascota_propietario`. Si al bloquear esas filas aparece una
     * mascota que no se bloqueó (vínculo creado entre ambas lecturas), rechaza
     * la fusión como vista previa obsoleta.
     *
     * @throws ValidationException
     */
    private function bloquearMascotas(Propietario $conservado, Propietario $duplicado): void
    {
        $propietarios = [$conservado->id, $duplicado->id];

        $mascotaIds = DB::table('mascota_propietario')
            ->whereIn('propietario_id', $propietarios)
            ->distinct()
            ->orderBy('mascota_id')
            ->pluck('mascota_id')
            ->all();

        if ($mascotaIds !== []) {
            DB::table('mascotas')->whereIn('id', $mascotaIds)->orderBy('id')->lockForUpdate()->get(['id']);
        }

        $mascotasSinBloquear = DB::table('mascota_propietario')
            ->whereIn('propietario_id', $propietarios)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'mascota_id'])
            ->pluck('mascota_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->diff(array_map('intval', $mascotaIds));

        if ($mascotasSinBloquear->isNotEmpty()) {
            throw ValidationException::withMessages(['huella' => [self::MENSAJE_HUELLA_OBSOLETA]]);
        }
    }

    /**
     * Bloquea, por id ascendente, las citas y las atenciones del duplicado
     * antes de calcular conteos, para acortar la ventana con las ventas
     * concurrentes que las referencian.
     */
    private function bloquearAgendaYExpediente(Propietario $duplicado): void
    {
        foreach (['citas', 'atenciones'] as $tabla) {
            DB::table($tabla)->where('propietario_id', $duplicado->id)->orderBy('id')->lockForUpdate()->get(['id']);
        }
    }

    /**
     * Reasigna los vínculos `mascota_propietario` del duplicado al conservado.
     *
     * Con choque (la misma mascota en ambos) primero se desactiva la fila del
     * duplicado y después se actualiza la del conservado, para respetar el
     * índice único de principal activo por mascota.
     */
    private function reasignarVinculos(Propietario $conservado, Propietario $duplicado): void
    {
        $hoy = today()->toDateString();
        $filasConservado = DB::table('mascota_propietario')
            ->where('propietario_id', $conservado->id)
            ->get()
            ->keyBy('mascota_id');
        $filasDuplicado = DB::table('mascota_propietario')
            ->where('propietario_id', $duplicado->id)
            ->orderBy('id')
            ->get();

        foreach ($filasDuplicado as $filaDuplicado) {
            $filaConservado = $filasConservado->get($filaDuplicado->mascota_id);

            if ($filaConservado === null) {
                DB::table('mascota_propietario')
                    ->where('id', $filaDuplicado->id)
                    ->update(['propietario_id' => $conservado->id, 'updated_at' => now()]);

                continue;
            }

            DB::table('mascota_propietario')
                ->where('id', $filaDuplicado->id)
                ->update([
                    'estado' => 'inactivo',
                    'es_principal' => false,
                    'fecha_fin' => $hoy,
                    'updated_at' => now(),
                ]);

            DB::table('mascota_propietario')
                ->where('id', $filaConservado->id)
                ->update($this->vinculoCombinado($filaConservado, $filaDuplicado));
        }
    }

    /**
     * Valores de la fila del conservado al absorber la del duplicado: activa
     * si alguna lo era, la `fecha_inicio` menor, `fecha_fin` NULL si queda
     * activa y principal si alguna era la principal activa (o si ya lo era y
     * ningún otro vínculo activo de la mascota es principal).
     *
     * @return array<string, mixed>
     */
    private function vinculoCombinado(object $filaConservado, object $filaDuplicado): array
    {
        $activa = $filaConservado->estado === 'activo' || $filaDuplicado->estado === 'activo';
        $principalActivo = fn (object $fila): bool => (bool) $fila->es_principal && $fila->estado === 'activo';

        $principal = $principalActivo($filaConservado) || $principalActivo($filaDuplicado);

        if (! $principal && (bool) $filaConservado->es_principal && $activa) {
            $principal = ! DB::table('mascota_propietario')
                ->where('mascota_id', $filaConservado->mascota_id)
                ->where('id', '!=', $filaConservado->id)
                ->where('estado', 'activo')
                ->where('es_principal', true)
                ->exists();
        }

        $fechasInicio = array_filter([$filaConservado->fecha_inicio, $filaDuplicado->fecha_inicio]);
        $fechasFin = array_filter([$filaConservado->fecha_fin, $filaDuplicado->fecha_fin]);

        return [
            'estado' => $activa ? 'activo' : 'inactivo',
            'es_principal' => $principal,
            'fecha_inicio' => $fechasInicio === [] ? null : min($fechasInicio),
            'fecha_fin' => $activa || $fechasFin === [] ? null : max($fechasFin),
            'updated_at' => now(),
        ];
    }

    /**
     * Mueve al conservado los permisos del duplicado que no chocan con uno
     * existente; los que chocan se quedan en el duplicado.
     */
    private function reasignarPermisos(Propietario $conservado, Propietario $duplicado): void
    {
        DB::table('permisos_mascota')
            ->where('propietario_id', $duplicado->id)
            ->whereNotIn('id', $this->permisosConChoque($conservado, $duplicado)->all())
            ->update(['propietario_id' => $conservado->id, 'updated_at' => now()]);
    }
}
