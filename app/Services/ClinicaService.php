<?php

namespace App\Services;

use App\Models\Atencion;
use App\Models\AtencionDiagnostico;
use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Models\Diagnostico;
use App\Models\NotaClinica;
use App\Models\Profesional;
use App\Models\SignosVitales;
use App\Models\User;
use App\Models\Vacunacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClinicaService
{
    /**
     * Rechazo de una cita ya atendida o ajena al profesional. También se usa
     * cuando el índice único `atenciones.cita_id` detecta una segunda atención
     * de la misma cita escrita sin el candado de la cita.
     */
    private const MENSAJE_CITA_NO_ATENDIBLE = 'Esta cita ya fue atendida o no está asignada a tu perfil.';

    /**
     * El valor por defecto conserva la construcción directa (`new ClinicaService`)
     * que usan pruebas heredadas; el contenedor inyecta la instancia registrada.
     */
    public function __construct(
        private AuditoriaService $auditoriaService = new AuditoriaService,
    ) {}

    /**
     * Crea una atención directamente con los datos recibidos.
     *
     * @deprecated No aplica las reglas de agenda/clínicas; usar `schedule()`/`cancel()`/`recordAppointment()`. Se conserva por compatibilidad con pruebas existentes.
     *
     * @param  array<string, mixed>  $data
     */
    public function createAtencion(array $data): Atencion
    {
        return Atencion::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addNota(array $data): NotaClinica
    {
        return NotaClinica::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createDiagnostico(array $data): Diagnostico
    {
        return Diagnostico::query()->create($data);
    }

    /**
     * @return Collection<int, Atencion>
     */
    public function listAtencionesOpen(): Collection
    {
        return Atencion::query()->where('estado', 'abierta')->get();
    }

    /**
     * Registra la atención de una cita y aplica las vacunas indicadas.
     *
     * La relación `producto` de las vacunas se recarga con `load` dentro de la
     * transacción, para validar el estado actual del producto (no uno leído
     * antes de iniciarla), con una sola consulta para todas las vacunas.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, CatalogoVacuna>  $vacunas
     */
    public function recordAppointment(
        Cita $cita,
        Profesional $profesional,
        User $user,
        array $data,
        Collection $vacunas,
        InventarioService $inventarioService,
    ): Atencion {
        return DB::transaction(function () use ($cita, $profesional, $user, $data, $vacunas, $inventarioService): Atencion {
            $cita = Cita::query()->whereKey($cita->id)->lockForUpdate()->firstOrFail();

            if (
                $cita->profesional_id !== $profesional->id
                || ! in_array($cita->estado, ['pendiente', 'confirmada'], true)
                || $cita->atenciones()->exists()
            ) {
                throw ValidationException::withMessages([
                    'cita' => self::MENSAJE_CITA_NO_ATENDIBLE,
                ]);
            }

            if (! $cita->puedeAtenderse()) {
                throw ValidationException::withMessages([
                    'cita' => 'La cita podrá atenderse a partir del '.$cita->atendibleDesde()->format('d/m/Y H:i').'.',
                ]);
            }

            if ($vacunas->count() !== count($data['vacunas_aplicadas'] ?? [])) {
                throw ValidationException::withMessages([
                    'vacunas_aplicadas' => 'Una o más vacunas seleccionadas ya no están disponibles.',
                ]);
            }

            try {
                $atencion = Atencion::query()->create([
                    'folio' => 'ATN-'.Str::upper((string) Str::ulid()),
                    'cita_id' => $cita->id,
                    'mascota_id' => $cita->mascota_id,
                    'propietario_id' => $cita->propietario_id,
                    'profesional_id' => $profesional->id,
                    'creado_por' => $user->id,
                    'fecha_atencion' => CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['fecha_atencion']),
                    'estado' => 'abierta',
                    'motivo' => $data['motivo'] ?? $cita->motivo,
                    'hospitalizacion_recomendada' => (bool) ($data['hospitalizacion_recomendada'] ?? false),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'cita' => self::MENSAJE_CITA_NO_ATENDIBLE,
                ]);
            }

            AtencionDiagnostico::query()->create([
                'atencion_id' => $atencion->id,
                'diagnostico_personalizado' => $data['diagnostico'],
            ]);

            NotaClinica::query()->create([
                'atencion_id' => $atencion->id,
                'profesional_id' => $profesional->id,
                'autor_id' => $user->id,
                'contenido' => $data['nota'],
                'version' => 1,
            ]);

            $vitales = Arr::only($data, [
                'peso_kg',
                'temperatura_c',
                'frecuencia_cardiaca',
                'frecuencia_respiratoria',
                'presion_arterial',
                'condicion_corporal',
                'observaciones_vitales',
            ]);
            $vitales = array_filter($vitales, fn (mixed $value): bool => $value !== null);

            if ($vitales !== []) {
                $vitales['atencion_id'] = $atencion->id;
                $vitales['observaciones'] = $vitales['observaciones_vitales'] ?? null;
                unset($vitales['observaciones_vitales']);
                SignosVitales::query()->create($vitales);
            }

            $vacunas->load('producto');

            foreach ($vacunas as $vacuna) {
                if (! $vacuna->producto || $vacuna->producto->estado !== 'activo') {
                    throw ValidationException::withMessages([
                        'vacunas_aplicadas' => "La vacuna {$vacuna->nombre} no tiene un producto activo vinculado al inventario.",
                    ]);
                }

                $movimientos = $inventarioService->consume(
                    $vacuna->producto,
                    1,
                    $user,
                    'Vacuna aplicada durante la atención '.$atencion->folio,
                    Atencion::class,
                    $atencion->id,
                );

                Vacunacion::query()->create([
                    'mascota_id' => $cita->mascota_id,
                    'vacuna_id' => $vacuna->id,
                    'atencion_id' => $atencion->id,
                    'fecha_aplicacion' => CarbonImmutable::today(),
                    'lote' => $movimientos->first()?->lote?->numero_lote,
                    'aplicada_por' => $user->id,
                ]);
            }

            $cita->update(['estado' => 'completada']);

            return $atencion;
        }, attempts: 3);
    }

    /**
     * Agrega una nueva versión de la nota clínica a una atención abierta.
     *
     * La atención se bloquea y debe seguir abierta dentro de la transacción; si se
     * cerró entretanto se lanza ModelNotFoundException (404). La recomendación de
     * hospitalización solo cambia cuando la solicitud la envía con un valor explícito.
     *
     * @param  array{contenido: string, hospitalizacion_recomendada?: bool|int|string|null}  $data
     */
    public function appendNote(Atencion $atencion, Profesional $profesional, User $user, array $data): NotaClinica
    {
        return DB::transaction(function () use ($atencion, $profesional, $user, $data): NotaClinica {
            $atencion = Atencion::query()
                ->whereKey($atencion->id)
                ->where('estado', 'abierta')
                ->lockForUpdate()
                ->firstOrFail();
            $notaAnterior = $atencion->notas()->orderByDesc('version')->firstOrFail();

            if (isset($data['hospitalizacion_recomendada'])) {
                $atencion->update([
                    'hospitalizacion_recomendada' => (bool) $data['hospitalizacion_recomendada'],
                ]);
            }

            return $atencion->notas()->create([
                'profesional_id' => $profesional->id,
                'autor_id' => $user->id,
                'contenido' => $data['contenido'],
                'version' => $notaAnterior->version + 1,
                'nota_anterior_id' => $notaAnterior->id,
            ]);
        }, attempts: 3);
    }

    /**
     * Cierra la atención clínica del veterinario responsable.
     *
     * REGLA PROVISIONAL: la decidió el coordinador del proyecto mientras el
     * usuario no defina otra. Consiste en:
     * - cierre manual, solo por el profesional responsable de la atención;
     * - no se permite con una hospitalización 'internada' ni con una cirugía
     *   'programada' de la atención (hay que dar de alta, completar o cancelar antes);
     * - es irreversible desde el portal (no existe reapertura);
     * - no registra nota de cierre.
     *
     * La atención se bloquea con `lockForUpdate()` y todas las comprobaciones se
     * hacen sobre el estado leído dentro de la transacción, de modo que una
     * instancia obsoleta (p. ej. internada después de cargar la página) no evita
     * el rechazo. Si el profesional no es el responsable se lanza
     * ModelNotFoundException (404) como defensa adicional al controlador.
     *
     * Regla «bloquear antes de leer»: el `lockForUpdate()` de la atención es
     * la primera sentencia de la transacción; las lecturas de
     * hospitalizaciones y cirugías van después, de modo que ven lo que
     * confirmaron `HospitalizacionService::admit()` o `scheduleSurgery()`
     * (que bloquean primero la misma atención) aunque la conexión usara
     * REPEATABLE READ.
     *
     * Registra el evento `atencion_cerrada` en la auditoría con el folio.
     *
     * @throws ValidationException Si la atención ya está cerrada o tiene una hospitalización o cirugía pendiente.
     */
    public function closeAttention(
        Atencion $atencion,
        Profesional $profesional,
        User $user,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Atencion {
        return DB::transaction(function () use ($atencion, $profesional, $user, $ip, $userAgent): Atencion {
            $atencion = Atencion::query()
                ->whereKey($atencion->id)
                ->where('profesional_id', $profesional->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($atencion->estado !== 'abierta') {
                throw ValidationException::withMessages([
                    'atencion' => 'La atención ya está cerrada.',
                ]);
            }

            if ($atencion->hospitalizaciones()->where('estado', 'internada')->exists()) {
                throw ValidationException::withMessages([
                    'atencion' => 'Da de alta la hospitalización antes de cerrar la atención.',
                ]);
            }

            if ($atencion->cirugias()->where('estado', 'programada')->exists()) {
                throw ValidationException::withMessages([
                    'atencion' => 'Completa o cancela la cirugía programada antes de cerrar la atención.',
                ]);
            }

            $atencion->update([
                'estado' => 'cerrada',
                'cerrada_at' => now(),
                'cerrada_por' => $user->id,
            ]);

            $this->auditoriaService->registrar(
                'atencion_cerrada',
                'atencion',
                $atencion->id,
                null,
                ['folio' => $atencion->folio],
                $user->id,
                $ip,
                $userAgent,
            );

            return $atencion;
        }, attempts: 3);
    }
}
