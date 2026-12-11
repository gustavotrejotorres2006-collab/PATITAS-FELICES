<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\StoreCitaOnlineRequest;
use App\Models\AnticipoCita;
use App\Models\PagoEnLinea;
use App\Models\Pedido;
use App\Services\AnticipoCitaService;
use App\Services\CitaService;
use App\Services\Pagos\MercadoPagoClient;
use App\Services\Pagos\PagoEnLineaService;
use App\Services\PedidoService;
use App\Services\PortalClienteService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use LogicException;

/**
 * Citas y pagos en línea del cliente.
 */
class CitaController extends Controller
{
    public function __construct(
        private PortalClienteService $portalCliente,
        private AnticipoCitaService $anticipoCitaService,
    ) {}

    /**
     * Próximas citas e historial paginado de las fichas propias.
     */
    public function index(Request $request, CitaService $citaService): View
    {
        $usuario = $request->user();
        $citaService->liberarRetencionesVencidas();

        return view('cliente.citas.index', [
            'proximasCitas' => $this->portalCliente->proximasCitas($usuario),
            'historial' => $this->portalCliente->historialCitas($usuario),
        ]);
    }

    /**
     * Muestra el formulario para consultar horarios y agendar una cita.
     */
    public function create(Request $request, CitaService $citaService): View
    {
        $citaService->liberarRetencionesVencidas();

        $filtros = $request->validate([
            'mascota_id' => ['nullable', 'integer', 'min:1'],
            'profesional_id' => ['nullable', 'integer', 'min:1'],
            'servicios' => ['sometimes', 'array', 'min:1'],
            'servicios.*' => ['required', 'integer', 'distinct', 'min:1'],
            'fecha' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $mascotaId = old('mascota_id', $filtros['mascota_id'] ?? null);
        $profesionalId = old('profesional_id', $filtros['profesional_id'] ?? null);
        $servicioIds = old('servicios', $filtros['servicios'] ?? []);
        $fecha = old('fecha', $filtros['fecha'] ?? null);
        $disponibilidad = null;

        if ($mascotaId !== null && $profesionalId !== null && $servicioIds !== [] && $fecha !== null) {
            $disponibilidad = $this->anticipoCitaService->horariosDisponibles(
                $request->user(),
                (int) $mascotaId,
                (int) $profesionalId,
                $servicioIds,
                CarbonImmutable::parse($fecha),
            );
        }

        return view('cliente.citas.create', [
            'mascotas' => $this->portalCliente->mascotas($request->user()),
            'profesionales' => $this->anticipoCitaService->profesionalesActivos(),
            'servicios' => $this->anticipoCitaService->serviciosAgendables(),
            'pagosDisponibles' => MercadoPagoClient::habilitado(),
            'mascotaSeleccionada' => $mascotaId,
            'profesionalSeleccionado' => $profesionalId,
            'serviciosSeleccionados' => $servicioIds,
            'fechaSeleccionada' => $fecha,
            'disponibilidad' => $disponibilidad,
        ]);
    }

    /**
     * Devuelve horarios disponibles para una mascota propia.
     */
    public function horarios(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'mascota_id' => ['required', 'integer', 'min:1'],
            'profesional_id' => ['required', 'integer', 'min:1'],
            'servicios' => ['required', 'array', 'min:1'],
            'servicios.*' => ['required', 'integer', 'distinct', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $disponibilidad = $this->anticipoCitaService->horariosDisponibles(
            $request->user(),
            (int) $datos['mascota_id'],
            (int) $datos['profesional_id'],
            $datos['servicios'],
            CarbonImmutable::parse($datos['fecha']),
        );

        return response()->json($disponibilidad);
    }

    /**
     * Retiene el horario y redirige al Checkout Pro.
     */
    public function store(StoreCitaOnlineRequest $request): RedirectResponse
    {
        $datos = $request->datosCita();
        $cita = $this->anticipoCitaService->agendar(
            $request->user(),
            $datos['mascota_id'],
            $datos['profesional_id'],
            $datos['servicios'],
            $datos['inicio'],
        );

        return $this->redirigirACheckout(
            $this->anticipoCitaService->crearPreferencia($request->user(), $cita->id),
        );
    }

    /**
     * Reintenta iniciar el pago de una retención propia.
     */
    public function pagar(Request $request, int $cita): RedirectResponse
    {
        return $this->redirigirACheckout(
            $this->anticipoCitaService->crearPreferencia($request->user(), $cita),
        );
    }

    /**
     * Cancela una cita propia y muestra el estado actualizado.
     */
    public function cancelar(Request $request, int $cita): RedirectResponse
    {
        $this->anticipoCitaService->cancelarPorCliente(
            $request->user(),
            $cita,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('cliente.citas.show', $cita)
            ->with('success', 'La cita se canceló.');
    }

    /**
     * Consulta el pago en Mercado Pago; nunca confía en el estado de la URL.
     */
    public function retorno(
        Request $request,
        PagoEnLineaService $pagoEnLineaService,
        PedidoService $pedidoService,
    ): RedirectResponse {
        $datos = $request->validate([
            'external_reference' => ['required', 'string', 'regex:/^[0-9A-HJKMNP-TV-Z]{26}$/i'],
            'payment_id' => ['nullable', 'string', 'regex:/^[0-9]{1,30}$/'],
        ]);
        try {
            $pago = $this->anticipoCitaService->pagoPorReferencia(
                $request->user(),
                $datos['external_reference'],
            );
        } catch (ModelNotFoundException) {
            $pago = $pedidoService->pagoPorReferencia(
                $request->user(),
                $datos['external_reference'],
            );
        }

        if (isset($datos['payment_id'])) {
            $pagoEnLineaService->procesarNotificacion(
                $datos['payment_id'],
                $datos['external_reference'],
            );
        }

        $pagable = $pago->pagable;

        if ($pagable instanceof Pedido) {
            $pedidoService->pedidoDelCliente($request->user(), (int) $pagable->getKey());

            return redirect()->route('cliente.pedidos.show', $pagable->getKey())->with('pago_retorno', true);
        }

        if (! $pagable instanceof AnticipoCita) {
            throw new LogicException('La referencia de pago no corresponde a un anticipo ni a un pedido.');
        }

        return redirect()->route('cliente.citas.show', $pagable->cita_id)->with('pago_retorno', true);
    }

    /**
     * Detalle de una cita propia, en modo de solo lectura.
     */
    public function show(Request $request, int $cita, CitaService $citaService): View
    {
        $citaService->liberarRetencionesVencidas();
        $citaPropia = $this->portalCliente->cita($request->user(), $cita);

        return view('cliente.citas.show', [
            'cita' => $citaPropia,
            'anticipo' => $this->anticipoCitaService->anticipoDeCliente($request->user(), $cita),
            'pagosDisponibles' => MercadoPagoClient::habilitado(),
        ]);
    }

    private function redirigirACheckout(PagoEnLinea $pago): RedirectResponse
    {
        $initPoint = $pago->payload_resumen['init_point'] ?? null;

        if (! is_string($initPoint)) {
            throw new LogicException('El pago no tiene una URL de Checkout válida.');
        }

        return redirect()->away($initPoint);
    }
}
