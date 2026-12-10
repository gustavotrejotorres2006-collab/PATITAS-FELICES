<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StoreDevolucionRequest;
use App\Models\Venta;
use App\Services\AutorizacionAdministradorService;
use App\Services\CajaService;
use App\Services\DevolucionService;
use App\Services\Dinero;
use App\Services\VentaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Devoluciones de ventas (Administrador y Recepcionista).
 *
 * Una venta ajena responde 404 a quien no es Administrador (la misma regla
 * que el detalle de la venta). La Recepcionista necesita la autorización de
 * un Administrador con su contraseña.
 */
class DevolucionController extends Controller
{
    public function __construct(
        private VentaService $ventaService,
        private DevolucionService $devolucionService,
        private CajaService $cajaService,
        private AutorizacionAdministradorService $autorizacionService,
    ) {}

    /**
     * Formulario de devolución con lo que aún se puede devolver de cada línea.
     */
    public function create(Request $request, Venta $venta): View
    {
        abort_unless($this->ventaService->puedeVer($request->user(), $venta), 404);

        $esAdministrador = $request->user()->esAdministrador();

        return view('portal.ventas.devolucion', [
            'venta' => $venta->load('pagos'),
            'lineas' => $this->devolucionService->lineas($venta),
            'admite' => $this->devolucionService->admiteDevolucion($venta),
            'fechaLimite' => $this->devolucionService->fechaLimite($venta),
            'plazoDias' => $this->devolucionService->plazoDias(),
            'caja' => $this->cajaService->cajaAbiertaDe($request->user()),
            'requiereAutorizacion' => ! $esAdministrador,
            'autorizadores' => $esAdministrador ? collect() : $this->autorizacionService->autorizadores(),
        ]);
    }

    /**
     * Registra la devolución. La autorización se comprueba antes de abrir la
     * transacción; un error vuelve al formulario sin las contraseñas.
     */
    public function store(StoreDevolucionRequest $request, Venta $venta): RedirectResponse
    {
        abort_unless($this->ventaService->puedeVer($request->user(), $venta), 404);

        try {
            $autorizador = $this->autorizacionService->autorizar(
                $request->user(),
                $request->filled('autorizador_id') ? (int) $request->validated('autorizador_id') : null,
                $request->validated('autorizador_password'),
                DevolucionService::ACCION_AUTORIZADA,
                $request->ip(),
                $request->userAgent(),
            );

            $devolucion = $this->devolucionService->registrar(
                $venta,
                $request->datosDevolucion(),
                $request->user(),
                $autorizador,
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            return back()
                ->withErrors($exception->errors())
                ->withInput($request->except(['_token', 'autorizador_password']));
        }

        return redirect()
            ->route('portal.ventas.show', $venta)
            ->with('success', 'La devolución '.$devolucion->folio.' se registró por '.Dinero::formatear(Dinero::aCentavos((string) $devolucion->total)).'.');
    }
}
