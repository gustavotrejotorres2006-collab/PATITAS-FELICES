<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CambiarEstadoCuentaClienteRequest;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;

/**
 * Gestión de las cuentas de cliente (rol Propietario) desde el portal del
 * personal (solo Administrador, incluido el Superadministrador).
 */
class CuentaClienteController extends Controller
{
    public function __construct(private UserService $userService) {}

    /**
     * Activa o desactiva la cuenta de cliente. Una cuenta que no es de
     * Propietario responde 404.
     */
    public function cambiarEstado(CambiarEstadoCuentaClienteRequest $request, User $cuenta): RedirectResponse
    {
        $estado = $request->estado();

        $this->userService->cambiarEstadoCuentaCliente(
            $cuenta,
            $estado,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return back(fallback: route('portal.propietarios.index'))
            ->with('success', $estado === 'inactivo'
                ? 'Cuenta de cliente de '.$cuenta->name.' desactivada; se cerraron sus sesiones.'
                : 'Cuenta de cliente de '.$cuenta->name.' reactivada.');
    }
}
