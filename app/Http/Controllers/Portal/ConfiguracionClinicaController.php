<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ConfiguracionClinicaRequest;
use App\Services\ConfiguracionClinicaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Datos públicos de contacto de la clínica (Administrador y
 * Superadministrador). Se muestran en el pie del sitio público.
 */
class ConfiguracionClinicaController extends Controller
{
    public function __construct(private ConfiguracionClinicaService $configuracionClinicaService) {}

    public function edit(): View
    {
        return view('portal.configuracion.edit', [
            'contacto' => $this->configuracionClinicaService->contacto(),
        ]);
    }

    public function update(ConfiguracionClinicaRequest $request): RedirectResponse
    {
        $this->configuracionClinicaService->actualizar(
            $request->datosContacto(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.configuracion.edit')
            ->with('success', 'Los datos de contacto se guardaron correctamente.');
    }
}
