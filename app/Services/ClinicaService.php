<?php

namespace App\Services;

use App\Models\Alergia;
use App\Models\Atencion;
use App\Models\AtencionDiagnostico;
use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Models\Diagnostico;
use App\Models\Mascota;
use App\Models\NotaClinica;
use App\Models\Profesional;
use App\Models\SignosVitales;
use App\Models\User;
use App\Models\Vacunacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClinicaService
{
    /**
     * Máximo de registros que devuelven los listados auxiliares sin
     * paginación, para que no carguen tablas completas en memoria.
     */
    public const LIMITE_LISTADO = 500;

    /**
     * Rechazo de una cita ya atendida o ajena al profesional. También se usa
     * cuando el índice único `atenciones.cita_id` detecta una segunda atención
     * de la misma cita escrita sin el candado de la cita.
     */
    private const MENSAJE_CITA_NO_ATENDIBLE = 'Esta cita ya fue atendida o no está asignada a tu perfil.';

    /**
     * Bolsa de errores del formulario de alergias del expediente.
     */
    public const BOLSA_ALERGIA = 'alergia';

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
        return Atencion::query()->where('estado', 'abierta')->orderByDesc('fecha_atencion')->limit(self::LIMITE_LISTADO)->get();
    }

    /**
     * Registra la atención de una cita y aplica las vacunas indicadas.
     *
     * Las vacunas se vuelven a leer dentro de la transacción (tras bloquear la
     * cita), con su producto en una sola consulta, para validar su estado
     * actual y no uno leído antes de iniciarla: deben seguir activas y ser
     * aplicables a la especie de la mascota (`CatalogoVacuna::paraEspecie()`),
     * aunque la solicitud se haya manipulado o el catálogo cambiado entretanto.
     *
     * Orden de bloqueo: cita → productos de todas las vacunas en una sola
     * consulta y en orden ascendente de `id`
     * (`InventarioService::bloquearProductos()`) → lotes (dentro de
     * `consume()`), el mismo orden de productos que ventas y cirugías. Cada
     * vacuna usa su producto bloqueado (estado releído con el candado).
     *
     * Cada vacunación toma como `fecha_aplicacion` la fecha de la atención (no
     * la del día del registro) y, si la vacuna define `intervalo_refuerzo_dias`,
     * su `proxima_fecha` es esa fecha más el intervalo; si no, queda nula.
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

            $vacunas = $this->vacunasAplicables($vacunas, $cita);

            if ($vacunas->count() !== count($data['vacunas_aplicadas'] ?? [])) {
                throw ValidationException::withMessages([
                    'vacunas_aplicadas' => 'Una o más vacunas seleccionadas ya no están disponibles para la especie de la mascota.',
                ]);
            }

            $productos = $inventarioService->bloquearProductos($vacunas->pluck('producto_id')->all());
            $vacunas->each(fn (CatalogoVacuna $vacuna) => $vacuna->setRelation('producto', $productos->get((int) $vacuna->producto_id)));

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

            $fechaAplicacion = $atencion->fecha_atencion->toImmutable()->startOfDay();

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
                    'fecha_aplicacion' => $fechaAplicacion->toDateString(),
                    'proxima_fecha' => $vacuna->intervalo_refuerzo_dias
                        ? $fechaAplicacion->addDays($vacuna->intervalo_refuerzo_dias)->toDateString()
                        : null,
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

    /**
     * Registra una alergia de la mascota durante una atención abierta del
     * veterinario responsable.
     *
     * Bloquea primero la atención (404 si es ajena, rechazo si está cerrada) y
     * después la mascota, para serializar los registros concurrentes de la
     * misma mascota y rechazar una segunda alergia activa a la misma sustancia
     * (sin distinguir mayúsculas). La atención y el usuario se toman del
     * contexto, nunca de la solicitud.
     *
     * La auditoría `alergia_registrada` guarda el folio de la atención y los
     * nombres de los campos informados, nunca su texto clínico.
     *
     * @param  array{sustancia: string, reaccion?: ?string, severidad?: ?string, observaciones?: ?string}  $data
     *
     * @throws ValidationException Si la atención está cerrada o la alergia ya está registrada.
     */
    public function registrarAlergia(
        Atencion $atencion,
        Profesional $profesional,
        User $user,
        array $data,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Alergia {
        return DB::transaction(function () use ($atencion, $profesional, $user, $data, $ip, $userAgent): Alergia {
            $atencion = $this->bloquearAtencionAbiertaPropia($atencion, $profesional);
            $mascota = Mascota::withTrashed()->whereKey($atencion->mascota_id)->lockForUpdate()->firstOrFail();

            $datos = [
                'sustancia' => trim($data['sustancia']),
                'reaccion' => $data['reaccion'] ?? null,
                'severidad' => $data['severidad'] ?? null,
                'observaciones' => $data['observaciones'] ?? null,
            ];

            $duplicada = $mascota->alergias()
                ->where('activa', true)
                ->whereRaw('LOWER(sustancia) = ?', [mb_strtolower($datos['sustancia'])])
                ->exists();

            if ($duplicada) {
                throw ValidationException::withMessages([
                    'sustancia' => 'La mascota ya tiene registrada una alergia activa a esta sustancia.',
                ])->errorBag(self::BOLSA_ALERGIA);
            }

            $alergia = new Alergia([...$datos, 'mascota_id' => $mascota->id, 'activa' => true]);
            $alergia->atencion_id = $atencion->id;
            $alergia->registrada_por = $user->id;
            $alergia->save();

            $this->auditoriaService->registrar(
                'alergia_registrada',
                'alergia',
                $alergia->id,
                null,
                [
                    'folio_atencion' => $atencion->folio,
                    'campos' => array_keys(array_filter(
                        $datos,
                        fn (mixed $valor): bool => $valor !== null && $valor !== '',
                    )),
                ],
                $user->id,
                $ip,
                $userAgent,
            );

            return $alergia;
        }, attempts: 3);
    }

    /**
     * Desactiva una alergia de la mascota desde una atención abierta del
     * veterinario responsable (la alergia se conserva como historial).
     *
     * Bloquea primero la atención y después la alergia, que debe pertenecer a
     * la mascota de la atención (404 si no). La auditoría
     * `alergia_desactivada` guarda solo el folio y el nombre del campo cambiado.
     *
     * @throws ValidationException Si la atención está cerrada o la alergia ya estaba inactiva.
     */
    public function desactivarAlergia(
        Atencion $atencion,
        Alergia $alergia,
        Profesional $profesional,
        User $user,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Alergia {
        return DB::transaction(function () use ($atencion, $alergia, $profesional, $user, $ip, $userAgent): Alergia {
            $atencion = $this->bloquearAtencionAbiertaPropia($atencion, $profesional);
            $alergia = Alergia::query()
                ->whereKey($alergia->id)
                ->where('mascota_id', $atencion->mascota_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $alergia->activa) {
                throw ValidationException::withMessages([
                    'alergia' => 'La alergia ya estaba desactivada.',
                ])->errorBag(self::BOLSA_ALERGIA);
            }

            $alergia->update(['activa' => false]);

            $this->auditoriaService->registrarEdicion(
                'alergia_desactivada',
                'alergia',
                $alergia,
                $user->id,
                $ip,
                $userAgent,
                null,
                ['folio_atencion' => $atencion->folio],
            );

            return $alergia;
        }, attempts: 3);
    }

    /**
     * Bloquea (`lockForUpdate()`) la atención del profesional y exige que siga
     * abierta. Es la primera lectura de la transacción que la invoca.
     *
     * @throws ModelNotFoundException Si la atención no es del profesional (404).
     * @throws ValidationException Si la atención está cerrada.
     */
    private function bloquearAtencionAbiertaPropia(Atencion $atencion, Profesional $profesional): Atencion
    {
        $atencion = Atencion::query()
            ->whereKey($atencion->id)
            ->where('profesional_id', $profesional->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($atencion->estado !== 'abierta') {
            throw ValidationException::withMessages([
                'atencion' => 'La atención está cerrada y no admite nuevos registros.',
            ])->errorBag(self::BOLSA_ALERGIA);
        }

        return $atencion;
    }

    /**
     * Vuelve a leer las vacunas recibidas que siguen activas y son aplicables
     * a la especie de la mascota de la cita, con su producto, conservando el
     * orden recibido. Las que ya no cumplen quedan fuera de la colección.
     *
     * @param  Collection<int, CatalogoVacuna>  $vacunas
     * @return Collection<int, CatalogoVacuna>
     */
    private function vacunasAplicables(Collection $vacunas, Cita $cita): Collection
    {
        if ($vacunas->isEmpty()) {
            return new Collection;
        }

        $ids = $vacunas->modelKeys();
        $especie = Mascota::withTrashed()->whereKey($cita->mascota_id)->value('especie');

        return CatalogoVacuna::query()
            ->whereKey($ids)
            ->where('activo', true)
            ->paraEspecie($especie)
            ->with('producto')
            ->get()
            ->sortBy(fn (CatalogoVacuna $vacuna): int|false => array_search($vacuna->id, $ids, true))
            ->values();
    }
}
