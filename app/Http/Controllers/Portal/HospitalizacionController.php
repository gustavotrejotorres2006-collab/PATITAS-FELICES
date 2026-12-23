<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CancelarCirugiaRequest;
use App\Http\Requests\Portal\ProgramacionCirugiaRequest;
use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\EspacioClinico;
use App\Models\Hospitalizacion;
use App\Models\Producto;
use App\Models\Profesional;
use App\Models\User;
use App\Services\HospitalizacionService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tablero hospitalario organizado en pestañas (cirugías, hospitalización y
 * espacios clínicos).
 *
 * Cada acción vuelve a la pestaña donde está su formulario, también cuando
 * falla la validación. Los errores de validación de cada formulario usan su
 * propia bolsa (`programarCirugia`, `cancelarCirugia`, `completarCirugia`,
 * `ingreso`, `monitoreo` y `espacio`); las reglas de negocio que rechaza
 * `HospitalizacionService` permanecen en la bolsa `default` y se muestran como
 * alerta general.
 */
class HospitalizacionController extends Controller
{
    /**
     * Pestañas del tablero, en el orden en que se muestran. El parámetro de
     * consulta `pestana` solo acepta estos valores.
     *
     * @var list<string>
     */
    public const array PESTANAS = ['cirugias', 'hospitalizacion', 'espacios'];

    /**
     * Pestaña que se muestra cuando la consulta no indica una válida.
     */
    public const string PESTANA_POR_DEFECTO = 'hospitalizacion';

    /**
     * Máximo de atenciones abiertas (las más recientes) ofrecidas para
     * internar o programar una cirugía, y de cirugías programadas mostradas
     * (las más próximas). Acota el tablero si se acumulan registros sin cerrar.
     */
    public const int LIMITE_LISTADOS = 200;

    /**
     * Muestra el tablero en la pestaña solicitada. Una pestaña ausente o
     * desconocida se sustituye por la predeterminada sin devolver error.
     */
    public function index(Request $request): View
    {
        $pestana = $this->requestedTab($request);
        $professional = $this->authenticatedProfessional($request);
        $openAttentions = Atencion::query()
            ->where('estado', 'abierta')
            ->whereNotNull('propietario_id')
            ->whereHas('notas')
            ->when(
                $professional,
                fn (Builder $query) => $query->where('profesional_id', $professional->id),
            )
            ->withExists([
                'hospitalizaciones as tiene_hospitalizacion_internada' => fn (Builder $query) => $query->where('estado', 'internada'),
                'cirugias as tiene_cirugia_programada' => fn (Builder $query) => $query->where('estado', 'programada'),
            ])
            ->with(['mascota:id,nombre,especie', 'propietario:id,nombre'])
            ->orderByDesc('fecha_atencion')
            ->limit(self::LIMITE_LISTADOS)
            ->get();
        $admissionAttentions = $openAttentions
            ->filter(fn (Atencion $attention): bool => $attention->hospitalizacion_recomendada === true
                && ! $attention->tiene_hospitalizacion_internada)
            ->values();
        $surgeryAttentions = $openAttentions
            ->filter(fn (Atencion $attention): bool => ! $attention->tiene_cirugia_programada)
            ->values();
        $hospitalizaciones = Hospitalizacion::query()
            ->where('estado', 'internada')
            ->when(
                $professional,
                fn (Builder $query) => $query->whereHas(
                    'atencion',
                    fn (Builder $attentionQuery) => $attentionQuery->where('profesional_id', $professional->id),
                ),
            )
            ->with([
                'atencion.mascota:id,nombre,especie',
                'atencion.propietario:id,nombre',
                'espacio:id,nombre',
                'ultimoMonitoreo',
                'monitoreos' => fn (HasMany $query) => $query
                    ->orderByDesc('registrada_at')
                    ->limit(3),
            ])
            ->orderBy('ingresada_at')
            ->get();
        $cirugias = Cirugia::query()
            ->where('estado', 'programada')
            ->when(
                $professional,
                fn (Builder $query) => $query->where(function (Builder $surgeries) use ($professional): void {
                    $surgeries->whereHas(
                        'atencion',
                        fn (Builder $attentionQuery) => $attentionQuery->where('profesional_id', $professional->id),
                    )
                        ->orWhere('cirujano_id', $professional->id)
                        ->orWhere('anestesiologo_id', $professional->id);
                }),
            )
            ->with([
                'atencion.mascota:id,nombre,especie',
                'espacio:id,nombre',
                'cirujano:id,nombre,apellido',
                'anestesiologo:id,nombre,apellido',
            ])
            ->orderBy('programada_at')
            ->limit(self::LIMITE_LISTADOS)
            ->get();
        $espacios = EspacioClinico::query()
            ->where('activo', true)
            ->orderBy('tipo')
            ->orderBy('nombre')
            ->get();
        $profesionales = Profesional::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get(['id', 'nombre', 'apellido']);
        $productos = $pestana === 'cirugias' && $this->hasSurgeryReadyToComplete($cirugias)
            ? Producto::query()
                ->where('estado', 'activo')
                ->whereHas('lotes', fn (Builder $query) => $query
                    ->vigente()
                    ->where('cantidad_disponible', '>', 0))
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'unidad_base'])
            : new EloquentCollection;
        $espaciosDisponibles = $espacios->where('estado', 'disponible');
        $hospitalizacionesVencidas = $hospitalizaciones
            ->filter(fn (Hospitalizacion $hospitalization): bool => $hospitalization->monitoreoVencido())
            ->values();
        $esAdministrador = $this->isAdministrator($request->user());

        return view('portal.hospitalizaciones.index', compact(
            'admissionAttentions',
            'cirugias',
            'esAdministrador',
            'espacios',
            'espaciosDisponibles',
            'hospitalizaciones',
            'hospitalizacionesVencidas',
            'pestana',
            'productos',
            'profesionales',
            'surgeryAttentions',
        ));
    }

    /**
     * Registra un espacio clínico (solo Administrador). Los errores de
     * validación usan la bolsa `espacio`.
     */
    public function storeSpace(Request $request, HospitalizacionService $service): RedirectResponse
    {
        abort_unless($this->isAdministrator($request->user()), 403);

        return $this->withinTab('espacios', function () use ($request, $service): RedirectResponse {
            $data = $request->validateWithBag('espacio', [
                'nombre' => ['required', 'string', 'max:150', Rule::unique('espacios_clinicos', 'nombre')],
                'tipo' => ['required', Rule::in(['quirofano', 'hospitalizacion'])],
            ]);
            $espacio = $service->createSpace($data, $request->user());

            return $this->redirectToTab('espacios')
                ->with('success', 'Espacio '.$espacio->nombre.' registrado.');
        });
    }

    /**
     * Programa una cirugía. `ProgramacionCirugiaRequest` exige un profesional
     * activo (salvo al Administrador) antes de validar y devuelve sus errores
     * en la bolsa `programarCirugia`; aquí se comprueba que la atención
     * pertenezca al veterinario.
     */
    public function storeSurgery(ProgramacionCirugiaRequest $request, HospitalizacionService $service): RedirectResponse
    {
        $data = $request->validated();
        $attention = Atencion::query()->findOrFail($data['atencion_id']);
        $this->ensureAtencionAccess($request, $attention);

        return $this->withinTab('cirugias', function () use ($data, $request, $service): RedirectResponse {
            $cirugia = $service->scheduleSurgery($data, $request->user());

            return $this->redirectToTab('cirugias')
                ->with('success', 'Cirugía '.$cirugia->folio.' programada; sus horarios quedaron reservados.');
        });
    }

    /**
     * Cancela una cirugía programada con su motivo. El acceso (403/404) lo
     * resuelve `CancelarCirugiaRequest` antes de validar, y sus errores de
     * validación usan la bolsa `cancelarCirugia`.
     */
    public function cancelSurgery(
        CancelarCirugiaRequest $request,
        Cirugia $cirugia,
        HospitalizacionService $service,
    ): RedirectResponse {
        return $this->withinTab('cirugias', function () use ($request, $cirugia, $service): RedirectResponse {
            $service->cancelSurgery(
                $cirugia,
                $request->motivo(),
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );

            return $this->redirectToTab('cirugias')
                ->with('success', 'Cirugía '.$cirugia->folio.' cancelada; sus horarios quedaron disponibles.');
        });
    }

    /**
     * Muestra el formulario para reprogramar una cirugía programada. Si ya no
     * puede reprogramarse, vuelve a la pestaña de cirugías con el motivo.
     */
    public function editSurgerySchedule(Request $request, Cirugia $cirugia): View|RedirectResponse
    {
        $this->ensureSurgeryAccess($request, $cirugia);

        if ($cirugia->estado !== 'programada') {
            return $this->redirectToTab('cirugias')
                ->withErrors(['cirugia' => 'Solo se pueden reprogramar cirugías programadas.']);
        }

        $cirugia->load([
            'atencion.mascota:id,nombre,especie',
            'propietario:id,nombre,apellido',
            'espacio:id,nombre',
            'cirujano:id,nombre,apellido',
            'anestesiologo:id,nombre,apellido',
        ]);

        $quirofanos = EspacioClinico::query()
            ->where('tipo', 'quirofano')
            ->where('activo', true)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'estado']);
        $profesionales = Profesional::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get(['id', 'nombre', 'apellido']);

        return view('portal.hospitalizaciones.reprogramar-cirugia', compact('cirugia', 'profesionales', 'quirofanos'));
    }

    /**
     * Reprograma una cirugía programada. El acceso (403/404) lo resuelve
     * `ProgramacionCirugiaRequest` antes de validar.
     *
     * Los errores (de validación y del servicio) vuelven al formulario de
     * reprogramación en la bolsa `default`, porque es ahí donde se muestran;
     * solo el resultado correcto vuelve a la pestaña de cirugías.
     */
    public function rescheduleSurgery(
        ProgramacionCirugiaRequest $request,
        Cirugia $cirugia,
        HospitalizacionService $service,
    ): RedirectResponse {
        $service->rescheduleSurgery(
            $cirugia,
            $request->validated(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return $this->redirectToTab('cirugias')
            ->with('success', 'Cirugía '.$cirugia->folio.' reprogramada; se reservaron los nuevos horarios.');
    }

    /**
     * Cierra una cirugía y descuenta sus insumos. Los errores de validación de
     * los insumos usan la bolsa `completarCirugia`.
     */
    public function completeSurgery(
        Request $request,
        Cirugia $cirugia,
        HospitalizacionService $service,
    ): RedirectResponse {
        $this->ensureSurgeryAccess($request, $cirugia);

        return $this->withinTab('cirugias', function () use ($request, $cirugia, $service): RedirectResponse {
            $data = $request->validateWithBag('completarCirugia', [
                'insumos' => ['nullable', 'array', 'max:20'],
                'insumos.*.producto_id' => [
                    'nullable',
                    'integer',
                    'distinct',
                    Rule::exists('productos', 'id')->where('estado', 'activo'),
                ],
                'insumos.*.cantidad' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            ]);
            $supplies = [];

            foreach ($data['insumos'] ?? [] as $index => $supply) {
                $hasProduct = isset($supply['producto_id']) && $supply['producto_id'] !== '';
                $hasQuantity = isset($supply['cantidad']) && $supply['cantidad'] !== '';

                if ($hasProduct !== $hasQuantity) {
                    throw ValidationException::withMessages([
                        "insumos.{$index}.".($hasProduct ? 'cantidad' : 'producto_id') => 'Selecciona un producto e indica su cantidad utilizada.',
                    ])->errorBag('completarCirugia');
                }

                if ($hasProduct) {
                    $supplies[] = $supply;
                }
            }

            $service->completeSurgery($cirugia, $supplies, $request->user());

            return $this->redirectToTab('cirugias')
                ->with('success', 'Cirugía '.$cirugia->folio.' cerrada: se descontaron los insumos y el quirófano requiere desinfección.');
        });
    }

    /**
     * Ingresa una mascota a un espacio de hospitalización. Los errores de
     * validación usan la bolsa `ingreso`.
     */
    public function storeHospitalization(Request $request, HospitalizacionService $service): RedirectResponse
    {
        $this->authenticatedProfessional($request);

        return $this->withinTab('hospitalizacion', function () use ($request, $service): RedirectResponse {
            $data = $request->validateWithBag('ingreso', [
                'atencion_id' => ['required', 'integer'],
                'espacio_id' => [
                    'required',
                    'integer',
                    Rule::exists('espacios_clinicos', 'id')
                        ->where('tipo', 'hospitalizacion')
                        ->where('estado', 'disponible')
                        ->where('activo', true),
                ],
            ]);
            $attention = Atencion::query()->findOrFail($data['atencion_id']);
            $this->ensureAtencionAccess($request, $attention);
            $space = EspacioClinico::query()->findOrFail($data['espacio_id']);
            $service->admit($attention, $space, $request->user());

            return $this->redirectToTab('hospitalizacion')
                ->with('success', ($attention->mascota?->nombre ?? 'La mascota').' ingresó a '.$space->nombre.'.');
        });
    }

    /**
     * Registra un monitoreo de la hospitalización. Los errores de validación
     * usan la bolsa `monitoreo`.
     */
    public function storeMonitoring(
        Request $request,
        Hospitalizacion $hospitalizacion,
        HospitalizacionService $service,
    ): RedirectResponse {
        abort_unless($this->authenticatedProfessional($request) instanceof Profesional, 403);
        $this->ensureAtencionAccess($request, $hospitalizacion->atencion);

        return $this->withinTab('hospitalizacion', function () use ($request, $hospitalizacion, $service): RedirectResponse {
            $data = $request->validateWithBag('monitoreo', [
                'temperatura_c' => ['required', 'numeric', 'between:20,50'],
                'frecuencia_cardiaca' => ['nullable', 'integer', 'between:1,500'],
                'frecuencia_respiratoria' => ['nullable', 'integer', 'between:1,300'],
                'tratamiento' => ['required', 'string', 'max:5000'],
                'nota_progreso' => ['required', 'string', 'max:10000'],
            ]);
            $service->recordMonitoring($hospitalizacion, $data, $request->user());

            return $this->redirectToTab('hospitalizacion')
                ->with('success', 'Monitoreo de '.($hospitalizacion->atencion->mascota?->nombre ?? 'la mascota').' registrado en su expediente.');
        });
    }

    /**
     * Registra el alta de una hospitalización.
     */
    public function discharge(
        Request $request,
        Hospitalizacion $hospitalizacion,
        HospitalizacionService $service,
    ): RedirectResponse {
        $this->ensureAtencionAccess($request, $hospitalizacion->atencion);

        return $this->withinTab('hospitalizacion', function () use ($request, $hospitalizacion, $service): RedirectResponse {
            $service->discharge($hospitalizacion, $request->user());

            return $this->redirectToTab('hospitalizacion')
                ->with('success', 'Alta de '.($hospitalizacion->atencion->mascota?->nombre ?? 'la mascota').' registrada; el espacio quedó pendiente de desinfección.');
        });
    }

    /**
     * Registra la desinfección de un espacio clínico.
     */
    public function disinfect(
        Request $request,
        EspacioClinico $espacio,
        HospitalizacionService $service,
    ): RedirectResponse {
        $this->authenticatedProfessional($request);

        return $this->withinTab('espacios', function () use ($request, $espacio, $service): RedirectResponse {
            $service->disinfect($espacio, $request->user());

            return $this->redirectToTab('espacios')
                ->with('success', 'Desinfección registrada: '.$espacio->nombre.' está disponible.');
        });
    }

    /**
     * Pestaña solicitada en la consulta, o la predeterminada si no es válida.
     */
    private function requestedTab(Request $request): string
    {
        $pestana = $request->query('pestana');

        return in_array($pestana, self::PESTANAS, true) ? $pestana : self::PESTANA_POR_DEFECTO;
    }

    /**
     * Redirección al tablero en la pestaña indicada.
     */
    private function redirectToTab(string $pestana): RedirectResponse
    {
        return redirect()->route('portal.hospitalizaciones.index', ['pestana' => $pestana]);
    }

    /**
     * Ejecuta la acción y, si lanza una `ValidationException` (de la
     * validación del controlador o de `HospitalizacionService`), la redirige
     * a la pestaña indicada conservando la bolsa de errores que ya traiga.
     *
     * @param  Closure(): RedirectResponse  $action
     */
    private function withinTab(string $pestana, Closure $action): RedirectResponse
    {
        try {
            return $action();
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('portal.hospitalizaciones.index', ['pestana' => $pestana]));
        }
    }

    /**
     * Indica si alguna cirugía programada ya muestra el formulario de cierre con
     * insumos (la vista lo muestra cuando `now() >= programada_at`).
     *
     * Se añade un margen de un minuto para que el catálogo de productos esté
     * disponible aunque la hora programada se alcance entre la ejecución del
     * controlador y el renderizado de la vista.
     *
     * @param  EloquentCollection<int, Cirugia>  $surgeries
     */
    private function hasSurgeryReadyToComplete(EloquentCollection $surgeries): bool
    {
        $threshold = now()->addMinute();

        return $surgeries->contains(
            fn (Cirugia $surgery): bool => $threshold->greaterThanOrEqualTo($surgery->programada_at),
        );
    }

    private function authenticatedProfessional(Request $request): ?Profesional
    {
        if ($this->isAdministrator($request->user())) {
            return null;
        }

        $professional = $request->user()->profesional;
        abort_unless($professional instanceof Profesional && $professional->estado === 'activo', 403, Profesional::MENSAJE_SIN_FICHA_ACTIVA);

        return $professional;
    }

    private function ensureAtencionAccess(Request $request, Atencion $attention): void
    {
        $professional = $this->authenticatedProfessional($request);

        abort_if(
            $professional && $attention->profesional_id !== $professional->id,
            404,
        );
    }

    private function ensureSurgeryAccess(Request $request, Cirugia $surgery): void
    {
        $professional = $this->authenticatedProfessional($request);

        abort_if($professional && ! $surgery->involucraA($professional), 404);
    }

    private function isAdministrator(User $user): bool
    {
        return $user->esAdministrador();
    }
}
