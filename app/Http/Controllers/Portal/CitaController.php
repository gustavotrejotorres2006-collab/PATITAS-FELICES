<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StoreCitaRequest;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Services\CitaService;
use App\Services\MascotaService;
use App\Services\PropietarioService;
use App\Services\RegistroCitaService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CitaController extends Controller
{
    /**
     * Muestra la agenda de citas paginada.
     *
     * - Con `fecha`: solo las citas de ese día, en orden cronológico.
     * - Con `periodo=anteriores` (y sin `fecha`): las citas anteriores a hoy,
     *   de la más reciente a la más antigua.
     * - Sin filtros: las citas desde hoy en adelante, en orden cronológico.
     *
     * Si llegan `fecha` y `periodo` a la vez, prevalece `fecha`.
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'periodo' => ['nullable', Rule::in(['anteriores'])],
        ]);

        $fecha = $filters['fecha'] ?? null;
        $periodo = $fecha === null ? ($filters['periodo'] ?? null) : null;
        $startOfToday = today()->startOfDay();

        $citas = Cita::query()
            ->with([
                'mascota:id,nombre',
                'propietario:id,nombre',
                'profesional:id,nombre,apellido',
                'servicios:id,nombre',
            ])
            ->when(
                $fecha !== null,
                fn (Builder $query) => $this->whereStartsOnDate($query, $fecha),
                fn (Builder $query) => $periodo === 'anteriores'
                    ? $query->where('inicio', '<', $startOfToday)
                    : $query->where('inicio', '>=', $startOfToday),
            )
            ->orderBy('inicio', $periodo === 'anteriores' ? 'desc' : 'asc')
            ->orderByDesc('urgente')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('portal.citas.index', [
            'citas' => $citas,
            'fecha' => $fecha ?? '',
            'periodo' => $periodo,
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
            ->reject(fn (Servicio $servicio): bool => Str::contains(
                Str::ascii(Str::lower($servicio->categoria?->nombre ?? '')),
                'cirug',
            ))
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

        $registroCitaService->registrar(
            $datos,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.citas.index')
            ->with('success', 'La cita se agregó a la agenda.');
    }

    public function cancel(Cita $cita, CitaService $citaService): RedirectResponse
    {
        $citaService->cancel($cita);

        return redirect()
            ->route('portal.citas.index')
            ->with('success', 'La cita se canceló y el horario quedó disponible.');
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
            Str::contains($categoria, 'cirug') => 1,
            Str::contains($categoria, 'revision') => 2,
            Str::contains($categoria, 'limpieza dental') => 3,
            Str::contains($categoria, ['corte', 'bano']) => 4,
            default => 5,
        };
    }
}
