<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\AbrirCajaRequest;
use App\Http\Requests\Portal\CerrarCajaRequest;
use App\Http\Requests\Portal\FiltrarCajasRequest;
use App\Http\Requests\Portal\MovimientoCajaRequest;
use App\Models\Caja;
use App\Models\User;
use App\Services\CajaService;
use App\Services\FormatoNumero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Turnos de caja (Administrador y Recepcionista): «Mi caja» (apertura,
 * movimientos, arqueo en curso y cierre) e historial de cajas.
 *
 * Una caja ajena responde 404 a quien no es Administrador, para no revelar su
 * existencia: en las consultas lo comprueba este controlador y en las
 * escrituras sobre una caja, `MovimientoCajaRequest` y `CerrarCajaRequest`
 * antes de validar. Las reglas de negocio las aplica `CajaService`.
 */
class CajaController extends Controller
{
    public function __construct(private CajaService $cajaService) {}

    /**
     * «Mi caja»: formulario de apertura si el usuario no tiene turno abierto,
     * o el resumen del turno con su arqueo en curso.
     */
    public function index(Request $request): View
    {
        $caja = $this->cajaService->cajaAbiertaDe($request->user());

        return view('portal.caja.index', [
            'caja' => $caja === null ? null : $this->cajaService->detalle($caja),
            'arqueo' => $caja === null ? null : $this->cajaService->calcularArqueo($caja),
            'puedeRetirar' => $request->user()->esAdministrador(),
        ]);
    }

    /**
     * Abre el turno y vuelve a la venta si se abrió desde ella.
     */
    public function abrir(AbrirCajaRequest $request): RedirectResponse
    {
        $caja = $this->cajaService->abrir(
            $request->user(),
            (string) $request->validated('monto_inicial'),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route($request->validated('destino') === 'venta' ? 'portal.ventas.create' : 'portal.caja.index')
            ->with('success', 'Caja #'.$caja->id.' abierta con '.FormatoNumero::moneda($caja->monto_inicial).'.');
    }

    /**
     * Registra un ingreso o un retiro. Los errores del servicio (caja cerrada,
     * retiro mayor al efectivo) se devuelven en la bolsa del formulario.
     */
    public function storeMovimiento(MovimientoCajaRequest $request, Caja $caja): RedirectResponse
    {
        try {
            $movimiento = $this->cajaService->registrarMovimiento(
                $caja,
                (string) $request->validated('tipo'),
                (string) $request->validated('monto'),
                (string) $request->validated('concepto'),
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            throw $exception->errorBag('movimiento');
        }

        return $this->redirigirACaja($request->user(), $caja)
            ->with('success', $movimiento->tipo === CajaService::MOVIMIENTO_RETIRO
                ? 'Retiro de '.FormatoNumero::moneda($movimiento->monto).' registrado en la caja.'
                : 'Ingreso de '.FormatoNumero::moneda($movimiento->monto).' registrado en la caja.');
    }

    /**
     * Formulario de cierre con el arqueo en curso. Si la caja ya está cerrada
     * se muestra su detalle.
     */
    public function cierre(Request $request, Caja $caja): View|RedirectResponse
    {
        $this->asegurarAcceso($request->user(), $caja);

        if ($caja->estado !== CajaService::ESTADO_ABIERTA) {
            return redirect()
                ->route('portal.cajas.show', $caja)
                ->withErrors(['caja' => CajaService::MENSAJE_CAJA_CERRADA]);
        }

        return view('portal.caja.cierre', [
            'caja' => $caja->load('usuario:id,name'),
            'arqueo' => $this->cajaService->calcularArqueo($caja),
        ]);
    }

    public function cerrar(CerrarCajaRequest $request, Caja $caja): RedirectResponse
    {
        $this->cajaService->cerrar(
            $caja,
            (string) $request->validated('monto_contado'),
            $request->validated('observaciones'),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.cajas.show', $caja)
            ->with('success', 'Caja #'.$caja->id.' cerrada; el arqueo quedó registrado.');
    }

    /**
     * Historial de cajas: todas para el Administrador (con filtro por usuario),
     * solo las propias para los demás.
     */
    public function historial(FiltrarCajasRequest $request): View
    {
        $filtros = $request->filtros();
        $esAdministrador = $request->user()->esAdministrador();

        return view('portal.cajas.index', [
            'cajas' => $this->cajaService->historial($request->user(), $filtros),
            'esAdministrador' => $esAdministrador,
            'usuarios' => $esAdministrador
                ? User::query()->whereIn('id', Caja::query()->select('usuario_id'))->orderBy('name')->get(['id', 'name'])
                : collect(),
            'usuarioId' => $esAdministrador ? $filtros['usuario_id'] : null,
            'desde' => $filtros['desde']?->toDateString(),
            'hasta' => $filtros['hasta']?->toDateString(),
            'estado' => $filtros['estado'],
            'diferencia' => $filtros['diferencia'],
        ]);
    }

    public function show(Request $request, Caja $caja): View
    {
        $this->asegurarAcceso($request->user(), $caja);

        return view('portal.cajas.show', [
            'caja' => $this->cajaService->detalle($caja),
            'arqueo' => $this->cajaService->calcularArqueo($caja),
            'puedeRetirar' => $request->user()->esAdministrador(),
        ]);
    }

    /**
     * Responde 404 si el usuario no puede ver ni operar la caja.
     */
    private function asegurarAcceso(User $user, Caja $caja): void
    {
        abort_unless($this->cajaService->puedeAcceder($user, $caja), 404);
    }

    /**
     * Vuelve a «Mi caja» si la caja es del usuario, o a su detalle si no.
     */
    private function redirigirACaja(User $user, Caja $caja): RedirectResponse
    {
        return $caja->usuario_id === $user->id
            ? redirect()->route('portal.caja.index')
            : redirect()->route('portal.cajas.show', $caja);
    }
}
