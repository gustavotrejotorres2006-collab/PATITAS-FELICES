<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\Desparasitacion;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
use App\Models\Vacunacion;
use App\Models\VinculacionPropietario;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * Consultas de solo lectura del portal de clientes, acotadas siempre a la cuenta.
 *
 * Toda consulta nace filtrada por las fichas propias de la cuenta: fichas con
 * `propietarios.user_id` = cuenta, activas, sin fusionar y con una vinculación
 * `activa` de esa misma cuenta. Un id ajeno nunca se carga para luego
 * autorizarlo: simplemente no existe en la consulta y responde 404 (sin
 * revelar si el registro existe).
 *
 * Solo expone datos que el cliente puede ver: nunca notas clínicas,
 * diagnósticos, signos vitales, atenciones, observaciones ni motivos de cita.
 */
class PortalClienteService
{
    /**
     * Próximas citas que muestra el inicio del portal.
     */
    public const LIMITE_PROXIMAS_INICIO = 5;

    /**
     * Próximas citas que muestra el listado de citas.
     */
    public const LIMITE_PROXIMAS_LISTADO = 50;

    /**
     * Citas del historial por página.
     */
    public const CITAS_POR_PAGINA = 15;

    /**
     * Estados que se muestran en las próximas citas del cliente.
     *
     * @var list<string>
     */
    private const ESTADOS_ABIERTOS_PORTAL = ['pendiente', 'confirmada', 'pendiente_pago'];

    /**
     * Columnas de la ficha visibles para su titular.
     *
     * @var list<string>
     */
    private const COLUMNAS_FICHA = [
        'propietarios.id', 'propietarios.codigo', 'propietarios.nombre', 'propietarios.apellido',
        'propietarios.telefono', 'propietarios.email', 'propietarios.direccion', 'propietarios.origen',
    ];

    /**
     * Columnas de la mascota visibles para el cliente (sin observaciones).
     *
     * @var list<string>
     */
    private const COLUMNAS_MASCOTA = [
        'mascotas.id', 'mascotas.codigo', 'mascotas.nombre', 'mascotas.especie', 'mascotas.raza',
        'mascotas.sexo', 'mascotas.fecha_nacimiento', 'mascotas.color', 'mascotas.esterilizado',
        'mascotas.validado_at', 'mascotas.origen',
    ];

    /**
     * Columnas de la cita visibles para el cliente (sin motivo ni observaciones).
     *
     * @var list<string>
     */
    private const COLUMNAS_CITA = [
        'citas.id', 'citas.folio', 'citas.mascota_id', 'citas.profesional_id',
        'citas.inicio', 'citas.fin', 'citas.retenida_hasta', 'citas.estado',
    ];

    public function __construct(
        private AccesoGoogleService $accesoGoogleService,
        private VinculacionPropietarioService $vinculacionService,
    ) {}

    /**
     * Fichas de propietario de la cuenta, ordenadas por id.
     *
     * @return Collection<int, Propietario>
     */
    public function fichas(User $cuenta): Collection
    {
        return $this->consultaFichas($cuenta)
            ->orderBy('propietarios.id')
            ->get(self::COLUMNAS_FICHA);
    }

    /**
     * Ficha propia por id, o NULL si no es de la cuenta.
     */
    public function ficha(User $cuenta, int $propietarioId): ?Propietario
    {
        return $this->consultaFichas($cuenta)
            ->whereKey($propietarioId)
            ->first(self::COLUMNAS_FICHA);
    }

    /**
     * Mascotas activas y sin fusionar con vínculo activo con alguna ficha
     * propia, ordenadas por nombre.
     *
     * @return Collection<int, Mascota>
     */
    public function mascotas(User $cuenta): Collection
    {
        return $this->consultaMascotas($cuenta)
            ->orderBy('mascotas.nombre')
            ->orderBy('mascotas.id')
            ->get(self::COLUMNAS_MASCOTA);
    }

    /**
     * Mascota propia por id.
     *
     * @throws ModelNotFoundException Si no es de la cuenta (404).
     */
    public function mascota(User $cuenta, int $mascotaId): Mascota
    {
        return $this->consultaMascotas($cuenta)
            ->whereKey($mascotaId)
            ->firstOrFail(self::COLUMNAS_MASCOTA);
    }

    /**
     * Ficha propia con vínculo activo a la mascota solicitada.
     *
     * @throws ModelNotFoundException Si la mascota no pertenece a la cuenta.
     */
    public function propietarioDeMascota(User $cuenta, int $mascotaId): Propietario
    {
        $this->mascota($cuenta, $mascotaId);

        return $this->consultaFichas($cuenta)
            ->whereHas('mascotas', fn (Builder $query) => $query
                ->whereKey($mascotaId)
                ->where('mascota_propietario.estado', 'activo'))
            ->orderBy('propietarios.id')
            ->firstOrFail(self::COLUMNAS_FICHA);
    }

    /**
     * Cartilla de una mascota propia: vacunaciones (con el nombre de la
     * vacuna) y desparasitaciones, de la más reciente a la más antigua, con
     * sus próximas fechas. Hasta `Mascota::LIMITE_CARTILLA` de cada una. No
     * incluye lote, dosis, observaciones, quién aplicó ni la atención.
     *
     * @return array{mascota: Mascota, vacunaciones: Collection<int, Vacunacion>, desparasitaciones: Collection<int, Desparasitacion>}
     *
     * @throws ModelNotFoundException Si la mascota no es de la cuenta (404).
     */
    public function cartilla(User $cuenta, int $mascotaId): array
    {
        $mascota = $this->mascota($cuenta, $mascotaId);

        $mascota->load([
            'vacunaciones' => fn (HasMany $query) => $query
                ->select(['id', 'mascota_id', 'vacuna_id', 'fecha_aplicacion', 'proxima_fecha'])
                ->with('vacuna:id,nombre')
                ->orderByDesc('fecha_aplicacion')
                ->orderByDesc('id')
                ->limit(Mascota::LIMITE_CARTILLA),
            'desparasitaciones' => fn (HasMany $query) => $query
                ->select(['id', 'mascota_id', 'producto', 'fecha', 'proxima_fecha'])
                ->orderByDesc('fecha')
                ->orderByDesc('id')
                ->limit(Mascota::LIMITE_CARTILLA),
        ]);

        return [
            'mascota' => $mascota,
            'vacunaciones' => $mascota->vacunaciones,
            'desparasitaciones' => $mascota->desparasitaciones,
        ];
    }

    /**
     * Próximas citas abiertas (pendientes, pendientes de pago o confirmadas
     * desde ahora) de las fichas propias, de la más cercana a la más lejana.
     *
     * @return Collection<int, Cita>
     */
    public function proximasCitas(User $cuenta, int $limite = self::LIMITE_PROXIMAS_LISTADO): Collection
    {
        return $this->consultaCitas($cuenta)
            ->where('citas.inicio', '>=', now())
            ->whereIn('citas.estado', self::ESTADOS_ABIERTOS_PORTAL)
            ->orderBy('citas.inicio')
            ->orderBy('citas.id')
            ->limit($limite)
            ->get();
    }

    /**
     * Historial de citas de las fichas propias (ya pasadas o cerradas), de la
     * más reciente a la más antigua.
     *
     * @return LengthAwarePaginator<int, Cita>
     */
    public function historialCitas(User $cuenta, int $porPagina = self::CITAS_POR_PAGINA, ?string $estado = null): LengthAwarePaginator
    {
        return $this->filtrarHistorial($this->consultaCitas($cuenta))
            ->when($estado !== null, fn (Builder $query) => $query->where('citas.estado', $estado))
            ->orderByDesc('citas.inicio')
            ->orderByDesc('citas.id')
            ->paginate($porPagina)
            ->withQueryString();
    }

    /**
     * Número de citas del historial por estado.
     *
     * @return array<string, int>
     */
    public function conteoEstadosHistorial(User $cuenta): array
    {
        return $this->filtrarHistorial(Cita::query()->whereIn('citas.propietario_id', $this->consultaFichas($cuenta)->select('propietarios.id')))
            ->toBase()
            ->selectRaw('citas.estado, count(*) as total')
            ->groupBy('citas.estado')
            ->pluck('total', 'estado')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * Citas pasadas o cerradas.
     *
     * @param  Builder<Cita>  $consulta
     * @return Builder<Cita>
     */
    private function filtrarHistorial(Builder $consulta): Builder
    {
        return $consulta->where(function (Builder $query): void {
            $query->where('citas.inicio', '<', now())
                ->orWhereNotIn('citas.estado', self::ESTADOS_ABIERTOS_PORTAL);
        });
    }

    /**
     * Cita propia por id. Una cita de otra cuenta se comporta como inexistente.
     *
     * @throws ModelNotFoundException Si la cita no pertenece a la cuenta (404).
     */
    public function cita(User $cuenta, int $citaId): Cita
    {
        return $this->consultaCitas($cuenta)
            ->whereKey($citaId)
            ->firstOrFail();
    }

    /**
     * Ficha que el cliente puede solicitar vincular: la sugerida por correo
     * (`AccesoGoogleService::fichaSugerida()`) solo si la cuenta tiene el
     * correo verificado, aún no tiene fichas ni una solicitud pendiente, la
     * ficha no tiene una vinculación pendiente (de ninguna cuenta) y la
     * clínica no rechazó una solicitud de esta cuenta sobre ella en los
     * últimos `VinculacionPropietarioService::DIAS_ESPERA_TRAS_RECHAZO` días.
     * La usan el inicio y la solicitud de vinculación, que nunca recibe el id
     * de la ficha desde el formulario.
     */
    public function fichaSugerida(User $cuenta): ?Propietario
    {
        $candidata = $this->fichaCandidata($cuenta);

        if ($candidata === null || $this->vinculacionService->tieneRechazoReciente($cuenta, $candidata)) {
            return null;
        }

        return $candidata;
    }

    /**
     * Indica si la ficha que se sugeriría a la cuenta no se sugiere porque la
     * clínica rechazó hace poco su solicitud sobre ella (el inicio muestra
     * entonces un aviso en lugar de la sugerencia).
     */
    public function solicitudRechazadaReciente(User $cuenta): bool
    {
        $candidata = $this->fichaCandidata($cuenta);

        return $candidata !== null && $this->vinculacionService->tieneRechazoReciente($cuenta, $candidata);
    }

    /**
     * Ficha de la clínica (nunca una del portal) sugerida por correo antes de
     * descartar los rechazos recientes, o NULL si la cuenta no tiene el correo verificado, ya tiene fichas, tiene
     * una solicitud pendiente o la ficha tiene una vinculación pendiente.
     */
    private function fichaCandidata(User $cuenta): ?Propietario
    {
        if ($cuenta->email_verified_at === null) {
            return null;
        }

        if ($this->consultaFichas($cuenta)->exists()) {
            return null;
        }

        if ($this->vinculacionService->solicitudPendienteDe($cuenta) !== null) {
            return null;
        }

        $ficha = $this->accesoGoogleService->fichaSugerida($cuenta);

        if ($ficha === null || $ficha->origen !== Propietario::ORIGEN_CLINICA) {
            return null;
        }

        $tieneVinculacionPendiente = VinculacionPropietario::query()
            ->pendiente()
            ->where('vinculaciones_propietario.propietario_id', $ficha->getKey())
            ->exists();

        return $tieneVinculacionPendiente ? null : $ficha;
    }

    /**
     * Nombre de pila de una ficha (primera palabra del nombre), el único dato
     * de una ficha sugerida que puede mostrarse antes de vincularla.
     */
    public function nombreDePila(Propietario $propietario): string
    {
        return Str::before(trim((string) $propietario->nombre).' ', ' ');
    }

    /**
     * Fichas propias: `user_id` = cuenta, activas, sin fusionar ni eliminar y
     * con una vinculación activa de la misma cuenta.
     *
     * @return Builder<Propietario>
     */
    private function consultaFichas(User $cuenta): Builder
    {
        return Propietario::query()
            ->where('propietarios.user_id', $cuenta->getKey())
            ->activo()
            ->sinFusionar()
            ->whereIn('propietarios.id', VinculacionPropietario::query()
                ->select('vinculaciones_propietario.propietario_id')
                ->activa()
                ->where('vinculaciones_propietario.user_id', $cuenta->getKey()));
    }

    /**
     * Mascotas activas, sin fusionar ni eliminar, con vínculo activo con una ficha propia.
     *
     * @return Builder<Mascota>
     */
    private function consultaMascotas(User $cuenta): Builder
    {
        $fichaIds = $this->consultaFichas($cuenta)->select('propietarios.id');

        return Mascota::query()
            ->where('mascotas.estado', 'activo')
            ->sinFusionar()
            ->whereIn('mascotas.id', fn (QueryBuilder $query) => $query
                ->select('mascota_propietario.mascota_id')
                ->from('mascota_propietario')
                ->where('mascota_propietario.estado', 'activo')
                ->whereIn('mascota_propietario.propietario_id', $fichaIds));
    }

    /**
     * Citas registradas a nombre de las fichas propias, con las columnas y
     * relaciones visibles para el cliente (mascota, profesional y nombres de
     * los servicios) cargadas sin N+1.
     *
     * @return Builder<Cita>
     */
    private function consultaCitas(User $cuenta): Builder
    {
        return Cita::query()
            ->select(self::COLUMNAS_CITA)
            ->whereIn('citas.propietario_id', $this->consultaFichas($cuenta)->select('propietarios.id'))
            ->with([
                'mascota' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'nombre', 'especie']),
                'profesional:id,nombre,apellido',
                'servicios' => fn (BelongsToMany $query) => $query->withTrashed()->select(['servicios.id', 'servicios.nombre']),
            ]);
    }
}
