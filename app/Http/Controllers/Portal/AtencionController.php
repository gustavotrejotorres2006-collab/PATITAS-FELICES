<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\AlergiaRequest;
use App\Http\Requests\Portal\BuscarExpedientesRequest;
use App\Http\Requests\Portal\BuscarTextoRequest;
use App\Models\Alergia;
use App\Models\Atencion;
use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Services\BusquedaTexto;
use App\Services\ClinicaService;
use App\Services\InventarioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AtencionController extends Controller
{
    /**
     * Máximo de atenciones anteriores que muestra el historial del expediente.
     */
    public const LIMITE_HISTORIAL = 50;

    public function index(BuscarTextoRequest $request): View
    {
        $profesional = $this->authenticatedProfessional($request);
        $termino = $request->termino();
        $fecha = $request->fecha();
        $consulta = Cita::query();
        BusquedaTexto::aplicar($consulta, [
            'mascota' => ['nombre'],
            'propietario' => ['nombre', 'apellido'],
        ], $termino);
        $citas = $consulta
            ->when($fecha !== null, fn (Builder $query) => $query->whereDate('inicio', $fecha))
            ->where('profesional_id', $profesional->id)
            ->whereIn('estado', ['pendiente', 'confirmada'])
            ->whereDoesntHave('atenciones')
            ->with(['mascota:id,nombre,especie', 'propietario:id,nombre', 'servicios:id,nombre'])
            ->orderBy('inicio')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('portal.atenciones.index', compact('citas', 'termino', 'fecha'));
    }

    /**
     * Listado paginado de los expedientes (atenciones) del veterinario
     * autenticado, con la misma regla de propiedad que `show()`.
     *
     * Los textos se buscan de forma literal (`%` y `_` escapados): `mascota`
     * por nombre o código y `propietario` por nombre o apellido. El rango de
     * fechas es semiabierto sobre `fecha_atencion` [desde 00:00, hasta + 1 día
     * 00:00) para aprovechar los índices sin funciones sobre la columna.
     *
     * La mascota y el propietario se buscan y cargan aunque estén eliminados
     * lógicamente (`withTrashed()`): el expediente clínico se conserva.
     */
    public function expedientes(BuscarExpedientesRequest $request): View
    {
        $profesional = $this->authenticatedProfessional($request);
        $filtros = $request->filtros();

        $atenciones = Atencion::query()
            ->where('profesional_id', $profesional->id)
            ->when($filtros['mascota'] !== '', function (Builder $query) use ($filtros): void {
                $patron = '%'.Propietario::escaparLike($filtros['mascota']).'%';

                $query->whereHas('mascota', fn (Builder $query) => $query
                    ->withTrashed()
                    ->where(fn (Builder $query) => $query
                        ->whereRaw('mascotas.nombre LIKE ? ESCAPE ?', [$patron, '\\'])
                        ->orWhereRaw('mascotas.codigo LIKE ? ESCAPE ?', [$patron, '\\'])));
            })
            ->when($filtros['propietario'] !== '', function (Builder $query) use ($filtros): void {
                $patron = '%'.Propietario::escaparLike($filtros['propietario']).'%';

                $query->whereHas('propietario', fn (Builder $query) => $query
                    ->withTrashed()
                    ->where(fn (Builder $query) => $query
                        ->whereRaw('propietarios.nombre LIKE ? ESCAPE ?', [$patron, '\\'])
                        ->orWhereRaw('propietarios.apellido LIKE ? ESCAPE ?', [$patron, '\\'])));
            })
            ->when($filtros['desde'] !== null, fn (Builder $query) => $query
                ->where('fecha_atencion', '>=', $filtros['desde']))
            ->when($filtros['hasta'] !== null, fn (Builder $query) => $query
                ->where('fecha_atencion', '<', $filtros['hasta']->addDay()))
            ->when($filtros['estado'] !== 'todas', fn (Builder $query) => $query
                ->where('estado', $filtros['estado']))
            ->with([
                'mascota' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'nombre', 'especie', 'codigo']),
                'propietario' => fn (BelongsTo $query) => $query->withTrashed()->select(['id', 'nombre', 'apellido']),
                'cita:id,folio',
            ])
            ->orderByDesc('fecha_atencion')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('portal.atenciones.expedientes', compact('atenciones', 'filtros'));
    }

    /**
     * Formulario de registro de la atención de una cita propia. Solo ofrece
     * las vacunas aplicables a la especie de la mascota con existencias
     * vigentes y muestra las alergias activas de la mascota.
     */
    public function create(Request $request, Cita $cita): View|RedirectResponse
    {
        $profesional = $this->authenticatedProfessional($request);
        $this->ensureCitaCanBeAttended($cita, $profesional);

        if (! $cita->puedeAtenderse()) {
            return redirect()
                ->route('portal.atenciones.index')
                ->withErrors([
                    'cita' => 'La cita podrá atenderse a partir del '.$cita->atendibleDesde()->format('d/m/Y H:i').'.',
                ]);
        }

        $cita->load([
            'mascota:id,nombre,especie',
            'mascota.alergiasActivas',
            'propietario:id,nombre',
            'servicios:id,nombre',
        ]);
        $vacunas = CatalogoVacuna::query()
            ->where('activo', true)
            ->paraEspecie($cita->mascota->especie)
            ->whereHas('producto', fn (Builder $query) => $query
                ->where('estado', 'activo')
                ->whereHas('lotes', fn (Builder $query) => $query
                    ->vigente()
                    ->where('cantidad_disponible', '>', 0)))
            ->with('producto')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'especie', 'producto_id', 'intervalo_refuerzo_dias']);

        return view('portal.atenciones.create', compact('cita', 'vacunas'));
    }

    /**
     * Registra la atención. La validación rechaza (`Rule::exists`) las vacunas
     * inactivas, sin producto o de otra especie que la de la mascota, aunque
     * la solicitud se haya manipulado; el servicio lo vuelve a comprobar
     * dentro de su transacción.
     */
    public function store(
        Request $request,
        Cita $cita,
        ClinicaService $clinicaService,
        InventarioService $inventarioService,
    ): RedirectResponse {
        $profesional = $this->authenticatedProfessional($request);
        $this->ensureCitaCanBeAttended($cita, $profesional);
        $especie = $cita->mascota()->withTrashed()->value('especie');

        $data = $request->validate([
            'fecha_atencion' => ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'],
            'motivo' => ['nullable', 'string', 'max:2000'],
            'diagnostico' => ['required', 'string', 'max:1000'],
            'nota' => ['required', 'string', 'max:10000'],
            'peso_kg' => ['nullable', 'numeric', 'between:0.01,1000'],
            'temperatura_c' => ['nullable', 'numeric', 'between:20,50'],
            'frecuencia_cardiaca' => ['nullable', 'integer', 'between:1,500'],
            'frecuencia_respiratoria' => ['nullable', 'integer', 'between:1,300'],
            'presion_arterial' => ['nullable', 'string', 'max:50'],
            'condicion_corporal' => ['nullable', 'numeric', 'between:1,9'],
            'observaciones_vitales' => ['nullable', 'string', 'max:2000'],
            'hospitalizacion_recomendada' => ['nullable', 'boolean'],
            'vacunas_aplicadas' => ['nullable', 'array'],
            'vacunas_aplicadas.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('catalogo_vacunas', 'id')
                    ->where('activo', true)
                    ->whereNotNull('producto_id')
                    ->where(fn (QueryBuilder $query) => CatalogoVacuna::restringirAEspecie($query, $especie)),
            ],
        ], [
            'diagnostico.required' => 'Registra al menos un diagnóstico antes de guardar la atención.',
            'nota.required' => 'La nota clínica es obligatoria.',
            'fecha_atencion.before_or_equal' => 'La fecha de atención no puede ser futura.',
            'vacunas_aplicadas.*.exists' => 'Una o más vacunas seleccionadas no están disponibles para la especie de la mascota.',
        ]);

        $vacunas = CatalogoVacuna::query()
            ->whereIn('id', $data['vacunas_aplicadas'] ?? [])
            ->where('activo', true)
            ->get();

        $atencion = $clinicaService->recordAppointment(
            $cita,
            $profesional,
            $request->user(),
            $data,
            $vacunas,
            $inventarioService,
        );

        return redirect()
            ->route('portal.atenciones.show', $atencion)
            ->with('success', 'Atención '.$atencion->folio.' registrada con su expediente clínico.');
    }

    /**
     * Expediente de una atención propia: la mascota y el propietario se
     * cargan aunque estén eliminados lógicamente, y el historial muestra las
     * `LIMITE_HISTORIAL` atenciones anteriores más recientes de la mascota
     * (`$hayMasHistorial` indica si hay más). Incluye la cartilla de la
     * mascota (`Mascota::cargarCartilla()`) y las severidades del formulario
     * de alergias.
     */
    public function show(Request $request, Atencion $atencion): View
    {
        $profesional = $this->authenticatedProfessional($request);
        abort_unless($atencion->profesional_id === $profesional->id, 404);

        $atencion->load([
            'mascota' => fn (BelongsTo $query) => $query->withTrashed(),
            'propietario' => fn (BelongsTo $query) => $query->withTrashed(),
            'cita',
            'cerradaPor:id,name',
            'signosVitales',
            'notas' => fn (HasMany $query) => $query
                ->with('autor:id,name')
                ->orderBy('version'),
            'diagnosticos.diagnostico',
            'vacunaciones.vacuna',
        ]);
        $atencion->loadExists([
            'hospitalizaciones as tiene_hospitalizacion_internada' => fn (Builder $query) => $query
                ->where('estado', 'internada'),
            'cirugias as tiene_cirugia_programada' => fn (Builder $query) => $query
                ->where('estado', 'programada'),
        ]);

        $historial = $atencion->mascota->atenciones()
            ->whereKeyNot($atencion->id)
            ->with([
                'profesional:id,nombre,apellido',
                'notas' => fn (HasMany $query) => $query->orderByDesc('version')->limit(1),
            ])
            ->orderByDesc('fecha_atencion')
            ->orderByDesc('id')
            ->limit(self::LIMITE_HISTORIAL + 1)
            ->get();

        $hayMasHistorial = $historial->count() > self::LIMITE_HISTORIAL;
        $historial = $historial->take(self::LIMITE_HISTORIAL);
        $atencion->mascota->cargarCartilla();
        $severidades = Alergia::SEVERIDADES;

        return view('portal.atenciones.show', compact('atencion', 'historial', 'hayMasHistorial', 'severidades'));
    }

    public function storeNote(Request $request, Atencion $atencion, ClinicaService $clinicaService): RedirectResponse
    {
        $profesional = $this->authenticatedProfessional($request);
        abort_unless(
            $atencion->profesional_id === $profesional->id && $atencion->estado === 'abierta',
            404,
        );

        $data = $request->validate([
            'contenido' => ['required', 'string', 'max:10000'],
            'hospitalizacion_recomendada' => ['nullable', 'boolean'],
        ], [
            'contenido.required' => 'La nota clínica es obligatoria.',
        ]);

        $clinicaService->appendNote($atencion, $profesional, $request->user(), $data);

        return redirect()
            ->route('portal.atenciones.show', $atencion)
            ->with('success', 'Nota clínica agregada a la atención '.$atencion->folio.'.');
    }

    /**
     * Cierra la atención propia del veterinario autenticado (regla provisional
     * documentada en `ClinicaService::closeAttention()`).
     */
    public function close(Request $request, Atencion $atencion, ClinicaService $clinicaService): RedirectResponse
    {
        $profesional = $this->authenticatedProfessional($request);
        abort_unless($atencion->profesional_id === $profesional->id, 404);

        $clinicaService->closeAttention(
            $atencion,
            $profesional,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.atenciones.show', $atencion)
            ->with('success', 'Atención '.$atencion->folio.' cerrada; el expediente ya no admite nuevos registros.');
    }

    /**
     * Registra una alergia de la mascota desde la atención abierta propia;
     * `AlergiaRequest` autoriza (403/404) y valida antes de llegar aquí.
     */
    public function storeAllergy(AlergiaRequest $request, Atencion $atencion, ClinicaService $clinicaService): RedirectResponse
    {
        $alergia = $clinicaService->registrarAlergia(
            $atencion,
            $this->authenticatedProfessional($request),
            $request->user(),
            $request->datosAlergia(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.atenciones.show', $atencion)
            ->with('success', 'Alergia a '.$alergia->sustancia.' registrada en la cartilla de la mascota.');
    }

    /**
     * Desactiva una alergia de la mascota desde la atención abierta propia.
     * La alergia de otra mascota se trata como inexistente (404).
     */
    public function deactivateAllergy(
        Request $request,
        Atencion $atencion,
        Alergia $alergia,
        ClinicaService $clinicaService,
    ): RedirectResponse {
        $profesional = $this->authenticatedProfessional($request);
        abort_unless(
            $atencion->profesional_id === $profesional->id && $alergia->mascota_id === $atencion->mascota_id,
            404,
        );

        $clinicaService->desactivarAlergia(
            $atencion,
            $alergia,
            $profesional,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.atenciones.show', $atencion)
            ->with('success', 'Alergia a '.$alergia->sustancia.' desactivada; se conserva en el historial.');
    }

    private function authenticatedProfessional(Request $request): Profesional
    {
        $profesional = $request->user()->profesional;

        abort_unless($profesional instanceof Profesional && $profesional->estado === 'activo', 403, Profesional::MENSAJE_SIN_FICHA_ACTIVA);

        return $profesional;
    }

    private function ensureCitaCanBeAttended(Cita $cita, Profesional $profesional): void
    {
        abort_unless(
            $cita->profesional_id === $profesional->id
                && in_array($cita->estado, ['pendiente', 'confirmada'], true)
                && ! $cita->atenciones()->exists(),
            404,
        );
    }
}
