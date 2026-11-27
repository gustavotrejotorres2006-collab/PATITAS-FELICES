<?php

namespace App\Services;

use App\Models\BloqueoAgenda;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Alta, edición y eliminación de bloqueos de agenda (`bloqueos_agenda`) desde
 * el portal, con registro en la auditoría.
 *
 * Un bloqueo con `profesional_id` impide agendar a ese profesional en el
 * intervalo; uno con `profesional_id` nulo es un cierre de toda la clínica.
 * La regla la aplica `DisponibilidadAgendaService::ensureAvailable()` al
 * agendar o reprogramar citas y cirugías.
 *
 * Decisiones provisionales:
 *
 * - Los bloqueos se eliminan físicamente (no tienen estado activo); la
 *   auditoría conserva el intervalo eliminado.
 * - Se permiten bloqueos que se solapen entre sí: el efecto en la agenda es
 *   el mismo que el de su unión.
 * - Registrar un bloqueo no cancela ni mueve citas o cirugías existentes:
 *   `afectaciones()` solo las lista para que el personal las reprograme.
 *
 * Concurrencia: un bloqueo de profesional toma el mismo candado que
 * `CitaService::schedule()` y la programación de cirugías (la fila del
 * profesional con `lockForUpdate()`), de modo que una cita o cirugía que se
 * agenda a la vez queda serializada con el bloqueo y nunca se crea dentro de
 * él sin aparecer en `afectaciones()`. Un cierre de clínica (`profesional_id`
 * nulo) bloquea en una sola sentencia todas las filas de `profesionales`, en
 * orden de id, con la misma garantía para cualquier profesional.
 *
 * Regla «bloquear antes de leer»: en cada transacción los candados (fila del
 * bloqueo → profesionales) son las primeras sentencias, antes de cualquier
 * lectura sin bloqueo.
 */
class BloqueoAgendaService
{
    /**
     * Máximo de citas y de cirugías afectadas que se cargan para mostrarlas;
     * el total real se informa aparte.
     */
    public const LIMITE_AFECTACIONES = 100;

    /**
     * Duración máxima de una cirugía (igual que en `HospitalizacionService`):
     * acota la búsqueda de cirugías que iniciaron antes del bloqueo y aún lo cruzan.
     */
    private const DURACION_MAXIMA_CIRUGIA_MINUTOS = 720;

    public function __construct(private AuditoriaService $auditoriaService) {}

    /**
     * Registra el bloqueo y deja constancia de `bloqueo_agenda_registrado`.
     *
     * @param  array{profesional_id: ?int, inicio: CarbonImmutable, fin: CarbonImmutable, motivo: ?string}  $datos
     */
    public function registrar(array $datos, int $userId, ?string $ip, ?string $userAgent): BloqueoAgenda
    {
        return DB::transaction(function () use ($datos, $userId, $ip, $userAgent): BloqueoAgenda {
            $this->bloquearProfesionales([$datos['profesional_id']]);

            $bloqueo = BloqueoAgenda::query()->create([
                ...$datos,
                'creado_por' => $userId,
            ]);

            $this->auditoriaService->registrar(
                'bloqueo_agenda_registrado',
                'bloqueo_agenda',
                (int) $bloqueo->id,
                null,
                $this->resumen($bloqueo),
                $userId,
                $ip,
                $userAgent,
            );

            return $bloqueo;
        }, attempts: 3);
    }

    /**
     * Actualiza el bloqueo y, si cambió algún campo, registra
     * `bloqueo_agenda_actualizado` con los nombres de los campos cambiados y
     * el `resumen()` (alcance e intervalo, sin motivo) anterior y posterior.
     *
     * Bloquea primero la fila del bloqueo y después las de su profesional
     * anterior y el nuevo, en orden de id (todas si alguno es un cierre de
     * clínica).
     *
     * @param  array{profesional_id: ?int, inicio: CarbonImmutable, fin: CarbonImmutable, motivo: ?string}  $datos
     */
    public function actualizar(
        BloqueoAgenda $bloqueo,
        array $datos,
        int $userId,
        ?string $ip,
        ?string $userAgent,
    ): BloqueoAgenda {
        return DB::transaction(function () use ($bloqueo, $datos, $userId, $ip, $userAgent): BloqueoAgenda {
            $bloqueado = BloqueoAgenda::query()
                ->whereKey($bloqueo->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->bloquearProfesionales([$bloqueado->profesional_id, $datos['profesional_id']]);

            $resumenAnterior = $this->resumen($bloqueado);

            $bloqueado->update($datos);

            $this->auditoriaService->registrarEdicion(
                'bloqueo_agenda_actualizado',
                'bloqueo_agenda',
                $bloqueado,
                $userId,
                $ip,
                $userAgent,
                $resumenAnterior,
                $this->resumen($bloqueado),
            );

            return $bloqueado;
        }, attempts: 3);
    }

    /**
     * Elimina el bloqueo (borrado físico) y registra `bloqueo_agenda_eliminado`
     * con el `resumen()` eliminado y `motivo_registrado` (si tenía motivo) en
     * los datos anteriores; el texto del motivo no se guarda.
     */
    public function eliminar(BloqueoAgenda $bloqueo, int $userId, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($bloqueo, $userId, $ip, $userAgent): void {
            $bloqueado = BloqueoAgenda::query()
                ->whereKey($bloqueo->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->bloquearProfesionales([$bloqueado->profesional_id]);

            $anteriores = [
                ...$this->resumen($bloqueado),
                'motivo_registrado' => trim((string) $bloqueado->motivo) !== '',
            ];

            $bloqueado->delete();

            $this->auditoriaService->registrar(
                'bloqueo_agenda_eliminado',
                'bloqueo_agenda',
                (int) $bloqueado->id,
                $anteriores,
                null,
                $userId,
                $ip,
                $userAgent,
            );
        }, attempts: 3);
    }

    /**
     * Citas y cirugías existentes que se cruzan con el bloqueo. No modifica
     * nada: solo las lista para que el personal decida si reprogramarlas.
     *
     * - Citas que ocupan la agenda (`Cita::ocupaAgenda()`: ni canceladas ni
     *   inasistencias) cuyo intervalo se cruza con el del bloqueo, del
     *   profesional (como responsable o participante) o de cualquiera si es
     *   un cierre de clínica.
     * - Cirugías `programada` cuyo intervalo se cruza con el del bloqueo y en
     *   las que el profesional es cirujano o anestesiólogo (todas si es un
     *   cierre de clínica).
     *
     * Cada lista se limita a `LIMITE_AFECTACIONES` registros, en orden
     * cronológico y con solo las columnas que muestra el portal; `total_*`
     * da el número real.
     *
     * @return array{citas: Collection<int, Cita>, cirugias: Collection<int, Cirugia>, total_citas: int, total_cirugias: int}
     */
    public function afectaciones(BloqueoAgenda $bloqueo): array
    {
        $inicio = CarbonImmutable::instance($bloqueo->inicio);
        $fin = CarbonImmutable::instance($bloqueo->fin);
        $profesionalId = $bloqueo->profesional_id === null ? null : (int) $bloqueo->profesional_id;

        $citasQuery = $this->citasAfectadasQuery($profesionalId, $inicio, $fin);

        [$cirugias, $totalCirugias] = $this->cirugiasAfectadas($profesionalId, $inicio, $fin);

        return [
            'citas' => (clone $citasQuery)
                ->with([
                    'mascota:id,nombre',
                    'propietario:id,nombre,apellido',
                    'profesional:id,nombre,apellido',
                ])
                ->orderBy('inicio')
                ->orderBy('id')
                ->limit(self::LIMITE_AFECTACIONES)
                ->get(['id', 'folio', 'mascota_id', 'propietario_id', 'profesional_id', 'inicio', 'fin', 'estado']),
            'cirugias' => $cirugias,
            'total_citas' => $citasQuery->count(),
            'total_cirugias' => $totalCirugias,
        ];
    }

    /**
     * Consulta de las citas que ocupan la agenda y se cruzan con [inicio, fin).
     *
     * @return Builder<Cita>
     */
    private function citasAfectadasQuery(?int $profesionalId, CarbonImmutable $inicio, CarbonImmutable $fin): Builder
    {
        return Cita::query()
            ->ocupaAgenda()
            ->where('inicio', '<', $fin)
            ->where('fin', '>', $inicio)
            ->when($profesionalId !== null, fn (Builder $query) => $query->where(
                fn (Builder $query) => $query
                    ->where('profesional_id', $profesionalId)
                    ->orWhereHas('profesionales', fn (Builder $participantes) => $participantes
                        ->whereKey($profesionalId)),
            ));
    }

    /**
     * Cirugías programadas que se cruzan con [inicio, fin) y su total.
     *
     * El fin de una cirugía (`programada_at` + `duracion_minutos`) no está
     * en la tabla, así que se separan dos grupos: las que inician dentro del
     * bloqueo (se cruzan siempre; se cuentan y limitan en SQL) y las que
     * iniciaron antes, como máximo `DURACION_MAXIMA_CIRUGIA_MINUTOS` (pocas;
     * su cruce se decide en PHP).
     *
     * @return array{0: Collection<int, Cirugia>, 1: int}
     */
    private function cirugiasAfectadas(?int $profesionalId, CarbonImmutable $inicio, CarbonImmutable $fin): array
    {
        $columnas = ['id', 'folio', 'atencion_id', 'espacio_id', 'cirujano_id', 'anestesiologo_id', 'propietario_id', 'programada_at', 'duracion_minutos', 'estado'];

        $base = fn (): Builder => Cirugia::query()
            ->where('estado', 'programada')
            ->when($profesionalId !== null, fn (Builder $query) => $query->where(
                fn (Builder $query) => $query
                    ->where('cirujano_id', $profesionalId)
                    ->orWhere('anestesiologo_id', $profesionalId),
            ))
            ->with([
                'atencion:id,mascota_id',
                'atencion.mascota:id,nombre',
                'propietario:id,nombre,apellido',
                'cirujano:id,nombre,apellido',
                'anestesiologo:id,nombre,apellido',
                'espacio:id,nombre',
            ])
            ->orderBy('programada_at')
            ->orderBy('id');

        $iniciadasAntes = $base()
            ->where('programada_at', '>=', $inicio->subMinutes(self::DURACION_MAXIMA_CIRUGIA_MINUTOS))
            ->where('programada_at', '<', $inicio)
            ->get($columnas)
            ->filter(fn (Cirugia $cirugia): bool => CarbonImmutable::instance($cirugia->programada_at)
                ->addMinutes($cirugia->duracion_minutos)
                ->gt($inicio))
            ->values();

        $iniciadasDentro = $base()
            ->where('programada_at', '>=', $inicio)
            ->where('programada_at', '<', $fin);

        $totalDentro = (clone $iniciadasDentro)->count();

        $restantes = max(self::LIMITE_AFECTACIONES - $iniciadasAntes->count(), 0);

        $cirugias = $iniciadasAntes
            ->take(self::LIMITE_AFECTACIONES)
            ->concat($restantes > 0 ? $iniciadasDentro->limit($restantes)->get($columnas) : [])
            ->values();

        return [$cirugias, $iniciadasAntes->count() + $totalDentro];
    }

    /**
     * Bloquea con `lockForUpdate()`, en una sola sentencia y en orden de id
     * para evitar interbloqueos, las filas de los profesionales indicados
     * (sin repetidos). Un `null` representa un cierre de clínica: entonces
     * bloquea todas las filas de `profesionales`, porque el cierre afecta a
     * la agenda de cualquiera de ellos.
     *
     * @param  list<int|string|null>  $profesionalIds
     */
    private function bloquearProfesionales(array $profesionalIds): void
    {
        $cierreDeClinica = in_array(null, $profesionalIds, true);

        $ids = array_values(array_unique(array_map(
            'intval',
            array_filter($profesionalIds, fn (int|string|null $id): bool => $id !== null),
        )));

        Profesional::query()
            ->when(! $cierreDeClinica, fn (Builder $query) => $query->whereKey($ids))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }

    /**
     * Resumen del bloqueo para la auditoría: alcance (`profesional_id`, nulo
     * en un cierre de clínica) e intervalo. Nunca incluye el motivo (texto
     * libre) ni datos personales; los eventos que necesitan saber si había
     * motivo usan `motivo_registrado`.
     *
     * @return array{profesional_id: ?int, inicio: string, fin: string}
     */
    private function resumen(BloqueoAgenda $bloqueo): array
    {
        return [
            'profesional_id' => $bloqueo->profesional_id === null ? null : (int) $bloqueo->profesional_id,
            'inicio' => $bloqueo->inicio->format('Y-m-d H:i'),
            'fin' => $bloqueo->fin->format('Y-m-d H:i'),
        ];
    }
}
