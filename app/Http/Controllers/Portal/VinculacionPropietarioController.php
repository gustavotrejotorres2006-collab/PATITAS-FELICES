<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\RevertirVinculacionRequest;
use App\Http\Requests\Portal\StoreVinculacionRequest;
use App\Models\Propietario;
use App\Models\User;
use App\Models\VinculacionPropietario;
use App\Services\VinculacionPropietarioService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Vinculación de fichas de propietario con cuentas de cliente (solo Administrador).
 */
class VinculacionPropietarioController extends Controller
{
    public function __construct(private VinculacionPropietarioService $vinculacionService) {}

    /**
     * Pantalla de vinculación: candidatos por correo coincidente, búsqueda de
     * una cuenta por correo (verificación presencial), vinculación activa e historial.
     */
    public function create(Request $request, Propietario $propietario): View
    {
        $filtros = $request->validate([
            'correo_cuenta' => ['nullable', 'string', 'email', 'max:255'],
        ], [
            'correo_cuenta.email' => 'Escribe un correo electrónico válido para buscar la cuenta.',
            'correo_cuenta.max' => 'El correo no puede superar :max caracteres.',
        ]);
        $correoBuscado = trim($filtros['correo_cuenta'] ?? '');

        $propietario->load('user:id,name,email');

        $candidatos = $propietario->user_id === null
            ? $this->vinculacionService->candidatosPorCorreo($propietario)
            : new Collection;
        $cuentaEncontrada = $correoBuscado !== ''
            ? $this->vinculacionService->buscarCuenta($correoBuscado)
            : null;
        $vinculacionActiva = $propietario->vinculaciones()
            ->activa()
            ->with('cuenta:id,name,email')
            ->first();
        $historial = $propietario->vinculaciones()
            ->with(['cuenta:id,name,email', 'verificador:id,name', 'revertidor:id,name'])
            ->get();

        return view('portal.propietarios.vinculacion', compact(
            'propietario',
            'candidatos',
            'correoBuscado',
            'cuentaEncontrada',
            'vinculacionActiva',
            'historial',
        ));
    }

    /**
     * Vincula la ficha con la cuenta indicada. Si una invariante de negocio
     * falla, regresa a la misma URL que la validación del formulario.
     */
    public function store(StoreVinculacionRequest $request, Propietario $propietario): RedirectResponse
    {
        $datos = $request->validated();
        $cuenta = User::query()->findOrFail($datos['user_id']);

        try {
            $this->vinculacionService->vincular(
                $propietario,
                $cuenta,
                $datos['metodo_verificacion'],
                $datos['evidencia'] ?? null,
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($request->urlRegreso());
        }

        return redirect()
            ->route('portal.propietarios.show', $propietario)
            ->with('success', 'Ficha de '.trim($propietario->nombre.' '.$propietario->apellido).' vinculada a la cuenta de '.$cuenta->name.'.');
    }

    /**
     * Deshace una vinculación activa sin modificar los registros del propietario.
     *
     * Si la ficha está eliminada lógicamente, su detalle respondería 404, por lo
     * que se redirige al listado de propietarios con el mismo mensaje.
     */
    public function revert(RevertirVinculacionRequest $request, VinculacionPropietario $vinculacion): RedirectResponse
    {
        $this->vinculacionService->revertir(
            $vinculacion,
            $request->validated('motivo_reversion'),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        $fichaEliminada = Propietario::onlyTrashed()
            ->whereKey($vinculacion->propietario_id)
            ->exists();

        $destino = $fichaEliminada
            ? redirect()->route('portal.propietarios.index')
            : redirect()->route('portal.propietarios.show', $vinculacion->propietario_id);

        return $destino->with('success', 'Vinculación deshecha. Los registros del propietario no cambiaron.');
    }
}
