<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarVentasRequest;
use App\Http\Requests\Portal\StoreVentaRequest;
use App\Models\Producto;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Venta;
use App\Services\CajaService;
use App\Services\DevolucionService;
use App\Services\Dinero;
use App\Services\VentaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Ventas de mostrador (Administrador y Recepcionista): listado, registro,
 * detalle y referencias (citas y atenciones) de un propietario.
 *
 * Una venta ajena responde 404 a quien no es Administrador.
 */
class VentaController extends Controller
{
    public function __construct(
        private VentaService $ventaService,
        private CajaService $cajaService,
        private DevolucionService $devolucionService,
    ) {}

    public function index(FiltrarVentasRequest $request): View
    {
        $filtros = $request->filtros();
        $esAdministrador = $request->user()->esAdministrador();

        return view('portal.ventas.index', [
            ...$request->contextoVista(),
            'estados' => FiltrarVentasRequest::ESTADOS,
            'canales' => FiltrarVentasRequest::CANALES,
            'ventas' => $this->ventaService->listar($filtros, $request->user()),
            'esAdministrador' => $esAdministrador,
            'usuarios' => $esAdministrador
                ? User::query()->whereIn('id', Venta::query()->select('usuario_id'))->orderBy('name')->get(['id', 'name'])
                : collect(),
            'usuarioId' => $esAdministrador ? $filtros['usuario_id'] : null,
            'desde' => $filtros['desde']?->toDateString(),
            'hasta' => $filtros['hasta']?->toDateString(),
        ]);
    }

    /**
     * Formulario de venta. Sin caja abierta se muestra el aviso para abrirla.
     * Los precios de los selectores son informativos: el total lo calcula
     * `VentaService` con los precios de la base de datos.
     */
    public function create(Request $request): View
    {
        $propietarioId = (int) $request->old('propietario_id');
        $propietario = $propietarioId > 0
            ? Propietario::query()->where('estado', 'activo')->find($propietarioId, ['id', 'codigo', 'nombre', 'apellido'])
            : null;

        return view('portal.ventas.create', [
            'caja' => $this->cajaService->cajaAbiertaDe($request->user()),
            'productos' => Producto::query()
                ->where('estado', 'activo')
                ->where('venta_publico', true)
                ->withSum(['lotes as existencia' => fn (Builder $query) => $query->vigente()], 'cantidad_disponible')
                ->orderBy('nombre')
                ->get(['id', 'codigo', 'nombre', 'unidad_base', 'precio_venta']),
            'servicios' => Servicio::query()
                ->where('activo', true)
                ->orderBy('nombre')
                ->get(['id', 'codigo', 'nombre', 'precio']),
            'propietario' => $propietario,
            'referencias' => $propietario === null ? null : $this->ventaService->referenciasDe($propietario),
            'maxLineas' => VentaService::MAX_LINEAS,
            'metodos' => VentaService::METODOS_PAGO,
        ]);
    }

    /**
     * Registra la venta. Si el servicio la rechaza, se vuelve al formulario
     * con los datos (sin el token) para que `old()` repueble las filas.
     */
    public function store(StoreVentaRequest $request): RedirectResponse
    {
        try {
            $venta = $this->ventaService->registrar(
                $request->datosVenta(),
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            return back()
                ->withErrors($exception->errors())
                ->withInput($request->except('_token'));
        }

        return redirect()
            ->route('portal.ventas.show', $venta)
            ->with('success', 'La venta '.$venta->folio.' se registró por '.Dinero::formatear(Dinero::aCentavos((string) $venta->total)).'.');
    }

    public function show(Request $request, Venta $venta): View
    {
        abort_unless($this->ventaService->puedeVer($request->user(), $venta), 404);

        return view('portal.ventas.show', [
            'venta' => $this->ventaService->detalle($venta),
            'admiteDevolucion' => $this->devolucionService->admiteDevolucion($venta),
        ]);
    }

    /**
     * Citas y atenciones recientes de un propietario activo (404 si no lo
     * está), con los precios guardados de los servicios de cada cita.
     *
     * Respuesta: `{"data": {"citas": [{"id", "folio", "inicio", "servicios": {servicio_id: centavos}}], "atenciones": [{"id", "folio", "fecha", "cita_id"}]}}`.
     */
    public function referencias(Propietario $propietario): JsonResponse
    {
        abort_unless($propietario->estado === 'activo', 404);

        return response()->json(['data' => $this->ventaService->referenciasDe($propietario)]);
    }
}
