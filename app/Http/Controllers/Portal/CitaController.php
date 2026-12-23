<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarCitasRequest;
use App\Http\Requests\Portal\ReprogramarCitaRequest;
use App\Http\Requests\Portal\StoreCitaRequest;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Services\AnticipoCitaService;
use App\Services\BusquedaTexto;
use App\Services\CitaService;
use App\Services\MascotaService;
use App\Services\PropietarioService;
use App\Services\RegistroCitaService;
use App\Services\ServicioService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CitaController extends Controller
{
    /**
     * Muestra la agenda de citas paginada.
     *
     * - Con `fecha`: solo las citas de ese día, en orden cronológico.
     * - Con `periodo=anteriores` (y sin `fecha`): las citas anteriores a hoy,
     *   de la más reciente a la más antigua.
     * - Con `periodo=sin_resolver` (y sin `fecha`): las citas pendientes o
     *   confirmadas cuyo horario ya terminó (deben atenderse, reprogramarse o
     *   marcarse como inasistencia), de la más antigua a la más reciente.
     * - Sin filtros: las citas desde hoy en adelante, en orden cronológico.
     *
     * Si llegan `fecha` y `periodo` a la vez, prevalece `fecha`.
     */
    public function index(FiltrarCitasRequest $request, CitaService $citaService): View
    {
        $citaService->liberarRetencionesVencidas();

        $filters = $request->filtros();

        $fecha = $filters['fecha'] ?? null;
        $periodo = $fecha === null ? ($filters['periodo'] ?? null) : null;
        $startOfToday = today()->startOfDay();
        $now = now();

        $citas = Cita::query()
            ->with([
                'mascota:id,nombre',
                'propietario:id,nombre',
                'profesional:id,nombre,apellido',
                'servicios:id,nombre',
            ])
            ->withExists('atenciones')
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, [
                'citas.folio',
                'mascota' => ['mascotas.nombre', 'mascotas.codigo'],
                'propietario' => ['propietarios.nombre', 'propietarios.apellido', 'propietarios.codigo'],
            ], $filters['buscar']))
            ->when($filters['estado'], fn (Builder $query, string $estado) => $query->where('citas.estado', $estado))
            ->when($filters['profesional_id'], fn (Builder $query, int $profesionalId) => $query->where('citas.profesional_id', $profesionalId))
            ->when(
                $fecha !== null,
                fn (Builder $query) => $this->whereStartsOnDate($query, $fecha),
                fn (Builder $query) => match ($periodo) {
                    'anteriores' => $query->where('inicio', '<', $startOfToday),
                    'sin_resolver' => $query
                        ->whereIn('estado', Cita::ESTADOS_ABIERTOS)
                        ->where('fin', '<', $now),
                    default => $query->where('inicio', '>=', $startOfToday),
                },
            )
            ->orderBy('inicio', $periodo === 'anteriores' ? 'desc' : 'asc')
            ->orderByDesc('urgente')
            ->orderBy('id')
            ->paginate($filters['por_pagina'])
            ->withQueryString();

        return view('portal.citas.index', [
            ...$request->contextoVista(),
            'estados' => FiltrarCitasRequest::ESTADOS,
            'profesionales' => Profesional::query()->orderBy('nombre')->orderBy('apellido')->get(['id', 'nombre', 'apellido']),
            'citas' => $citas,
            'fecha' => $fecha ?? '',
            'periodo' => $periodo,
            'ahora' => $now,
        ]);
    }

    /**
     * Muestra el formulario guiado de nueva cita (propietario → mascota).
     *
     * No carga todas las mascotas ni todos los propietarios: solo el
     * propietario seleccionado (por `old()` o por la query `propietario_id`),
     * sus mascotas activas y, si se envió `buscar_propietario` con al menos
     * dos caracteres, las coincidencias de la búsqueda.
     *
     * Si el formulario vuelve con errores en modo «propietario nuevo»
     * (`old('propietario_modo') === 'nuevo'`), no se preselecciona ningún
     * propietario existente. Pasa `especies` y `sexos` al parcial de mascota.
     */
    public function create(
        Request $request,
        PropietarioService $propietarioService,
        MascotaService $mascotaService,
    ): View {
        $request->validate([
            'propietario_id' => ['nullable', 'integer'],
            'buscar_propietario' => ['nullable', 'string', 'max:100'],
        ]);

        $propietarioEsNuevo = old('propietario_modo') === 'nuevo';
        $propietarioId = $propietarioEsNuevo
            ? null
            : (old('propietario_id') ?? $request->integer('propietario_id') ?: null);
        $busquedaPropietario = trim((string) $request->query('buscar_propietario'));

        $propietarioSeleccionado = filter_var($propietarioId, FILTER_VALIDATE_INT) !== false
            ? Propietario::query()
                ->activo()
                ->sinFusionar()
                ->whereKey((int) $propietarioId)
                ->first(['id', 'codigo', 'nombre', 'apellido', 'telefono'])
            : null;

        $mascotasDelPropietario = $propietarioSeleccionado !== null
            ? $mascotaService->activasDePropietario($propietarioSeleccionado)
            : new Collection;

        $coincidenciasPropietario = mb_strlen($busquedaPropietario) >= 2
            ? $propietarioService->buscar($busquedaPropietario)
            : new Collection;

        $profesionales = Profesional::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get(['id', 'nombre', 'apellido']);

        $servicios = Servicio::query()
            ->where('activo', true)
            ->with('categoria:id,nombre')
            ->orderBy('nombre')
            ->get()
            ->reject(fn (Servicio $servicio): bool => $servicio->esQuirurgico())
            ->sortBy(fn (Servicio $servicio): string => sprintf(
                '%d-%s',
                $this->servicePriority($servicio),
                Str::lower($servicio->nombre),
            ))
            ->values();

        return view('portal.citas.create', compact(
            'propietarioSeleccionado',
            'mascotasDelPropietario',
            'busquedaPropietario',
            'coincidenciasPropietario',
            'profesionales',
            'servicios',
        ) + [
            'especies' => Mascota::ESPECIES,
            'sexos' => Mascota::SEXOS,
            'especiesCatalogo' => $mascotaService->especiesCatalogo(),
            'serviciosFrecuentes' => app(ServicioService::class)->masFrecuentes(),
        ]);
    }

    /**
     * Registra la cita validada y la agrega a la agenda. En modo «propietario
     * nuevo», si el teléfono o el correo coinciden con otro propietario y no
     * se confirmó que es otra persona, vuelve al formulario con las
     * coincidencias sin crear nada.
     */
    public function store(
        StoreCitaRequest $request,
        RegistroCitaService $registroCitaService,
        PropietarioService $propietarioService,
    ): RedirectResponse {
        $datos = $request->datosCita();

        if ($datos['propietario_nuevo'] !== null && ! $request->boolean('confirmar_posible_duplicado')) {
            $duplicados = $propietarioService->posiblesDuplicados(
                $datos['propietario_nuevo']['telefono'] ?? null,
                $datos['propietario_nuevo']['email'] ?? null,
            );

            if ($duplicados->isNotEmpty()) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'posible_duplicado' => PropietarioService::MENSAJE_POSIBLE_DUPLICADO,
                    ])
                    ->with('posiblesDuplicados', $propietarioService->resumenDuplicados($duplicados, $datos['propietario_nuevo']));
            }
        }

        $cita = $registroCitaService->registrar(
            $datos,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.citas.index')
            ->with('success', 'Cita de '.$this->referencia($cita).' agendada.');
    }

    /**
     * Cancela una cita abierta y aplica la regla de reembolso del anticipo.
     */
    public function cancel(Request $request, Cita $cita, AnticipoCitaService $anticipoCitaService): RedirectResponse
    {
        $anticipoCitaService->cancelarPorClinica(
            $cita,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.citas.index')
            ->with('success', 'Cita de '.$this->referencia($cita).' cancelada; el horario quedó disponible.');
    }

    /**
     * Confirma una cita pendiente futura (`CitaService::confirm()`).
     */
    public function confirm(Request $request, Cita $cita, CitaService $citaService): RedirectResponse
    {
        $citaService->confirm(
            $cita,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.citas.index')
            ->with('success', 'Cita de '.$this->referencia($cita).' confirmada.');
    }

    /**
     * Muestra el formulario para reprogramar una cita abierta sin atención.
     * Si la cita ya no puede reprogramarse, vuelve a la agenda con el motivo.
     */
    public function editSchedule(Cita $cita): View|RedirectResponse
    {
        if (! $cita->estaAbierta() || $cita->atenciones()->exists()) {
            return redirect()
                ->route('portal.citas.index')
                ->withErrors(['cita' => 'Solo se pueden reprogramar citas pendientes o confirmadas sin atención registrada.']);
        }

        $cita->load([
            'mascota:id,nombre',
            'propietario:id,nombre,apellido',
            'profesional:id,nombre,apellido',
            'servicios' => fn (BelongsToMany $query) => $query->withTrashed(),
        ]);

        $profesionales = Profesional::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get(['id', 'nombre', 'apellido']);

        return view('portal.citas.reprogramar', [
            'cita' => $cita,
            'profesionales' => $profesionales,
            'serviciosNoDisponibles' => $cita->servicios->contains(
                fn (Servicio $servicio): bool => $servicio->trashed() || ! $servicio->activo,
            ),
        ]);
    }

    /**
     * Reprograma la cita al nuevo horario y profesional
     * (`CitaService::reschedule()`) y muestra la agenda del nuevo día.
     */
    public function reschedule(ReprogramarCitaRequest $request, Cita $cita, CitaService $citaService): RedirectResponse
    {
        $datos = $request->datosReprogramacion();

        $citaReprogramada = $citaService->reschedule(
            $cita,
            Profesional::query()->findOrFail($datos['profesional_id']),
            $datos['inicio'],
            (int) $request->user()->getKey(),
            $datos['motivo'],
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.citas.index', ['fecha' => $citaReprogramada->inicio->format('Y-m-d')])
            ->with('success', 'Cita de '.$this->referencia($citaReprogramada).' reprogramada. Confírmala de nuevo con el cliente.');
    }

    /**
     * Marca la inasistencia y retiene el anticipo pagado como cargo.
     */
    public function markNoShow(Request $request, Cita $cita, AnticipoCitaService $anticipoCitaService): RedirectResponse
    {
        $anticipoCitaService->marcarNoAsistio(
            $cita,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.citas.index')
            ->with('success', 'Cita de '.$this->referencia($cita).' marcada como inasistencia; el resto del horario quedó disponible.');
    }

    /**
     * Filtra las citas cuyo inicio cae en el día indicado mediante un rango
     * semiabierto [00:00:00 del día, 00:00:00 del día siguiente), equivalente a
     * `whereDate` pero sin envolver la columna en una función, de modo que el
     * índice sobre `inicio` pueda aprovecharse.
     */
    private function whereStartsOnDate(Builder $query, string $fecha): Builder
    {
        $startOfDay = CarbonImmutable::createFromFormat('!Y-m-d', $fecha);

        return $query
            ->where('inicio', '>=', $startOfDay)
            ->where('inicio', '<', $startOfDay->addDay());
    }

    private function servicePriority(Servicio $servicio): int
    {
        $categoria = Str::ascii(Str::lower($servicio->categoria?->nombre ?? ''));

        return match (true) {
            $servicio->esQuirurgico() => 1,
            Str::contains($categoria, 'revision') => 2,
            Str::contains($categoria, 'limpieza dental') => 3,
            Str::contains($categoria, ['corte', 'bano']) => 4,
            default => 5,
        };
    }

    /**
     * Mascota y horario de la cita para los avisos: «Luna, 24/12/2026 10:00».
     */
    private function referencia(Cita $cita): string
    {
        return ($cita->mascota?->nombre ?? 'la mascota').', '.$cita->inicio->format('d/m/Y H:i').',';
    }
}
