<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Services\PortalClienteService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Citas del cliente (solo lectura).
 */
class CitaController extends Controller
{
    public function __construct(private PortalClienteService $portalCliente) {}

    /**
     * Próximas citas e historial paginado de las fichas propias.
     */
    public function index(Request $request): View
    {
        $usuario = $request->user();

        return view('cliente.citas.index', [
            'proximasCitas' => $this->portalCliente->proximasCitas($usuario),
            'historial' => $this->portalCliente->historialCitas($usuario),
        ]);
    }

    /**
     * Detalle de una cita propia, en modo de solo lectura.
     */
    public function show(Request $request, int $cita): View
    {
        return view('cliente.citas.show', [
            'cita' => $this->portalCliente->cita($request->user(), $cita),
        ]);
    }
}
