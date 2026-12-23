<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\AltaPropietarioRequest;
use App\Services\AltaPropietarioPortalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Alta de la ficha de propietario propia desde el portal de clientes.
 */
class AltaController extends Controller
{
    public function __construct(private AltaPropietarioPortalService $altaService) {}

    /**
     * Formulario de alta; si la cuenta no puede registrar su ficha vuelve al
     * inicio con el motivo (error `alta`).
     */
    public function create(Request $request): View|RedirectResponse
    {
        $usuario = $request->user();
        $motivo = $this->altaService->motivoBloqueoAlta($usuario);

        if ($motivo !== null) {
            return redirect()->route('cliente.inicio')->withErrors(['alta' => $motivo]);
        }

        return view('cliente.alta.create', [
            'correo' => $usuario->email,
            'correoVerificado' => $usuario->email_verified_at !== null,
            'nombre' => $usuario->nombreDePila(),
            'apellidos' => $usuario->apellidos,
            'telefono' => $usuario->telefono,
        ]);
    }

    /**
     * Registra la ficha y la vincula a la cuenta. Si la cuenta ya no puede
     * darse de alta, el error se muestra en el inicio.
     */
    public function store(AltaPropietarioRequest $request): RedirectResponse
    {
        try {
            $this->altaService->registrarFicha(
                $request->user(),
                $request->datosFicha(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('cliente.inicio'));
        }

        return redirect()
            ->route('cliente.inicio')
            ->with('success', 'Tu ficha de propietario quedó registrada. Ya puedes agregar a tus mascotas.');
    }
}
