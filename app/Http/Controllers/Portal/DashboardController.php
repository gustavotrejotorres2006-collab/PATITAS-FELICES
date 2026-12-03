<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\InventarioService;
use App\Services\ResumenPortalService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private InventarioService $inventarioService,
        private ResumenPortalService $resumenPortalService,
    ) {}

    /**
     * Muestra el resumen del portal con los indicadores del día, la agenda de
     * hoy y las alertas críticas de inventario.
     */
    public function __invoke(): View
    {
        return view('portal.dashboard', [
            'pacientesActivos' => $this->resumenPortalService->pacientesActivos(),
            'citasDeHoy' => $this->resumenPortalService->citasDeHoy(),
            'hospitalizados' => $this->resumenPortalService->hospitalizados(),
            'agendaDeHoy' => $this->resumenPortalService->agendaDeHoy(),
            'productosCriticos' => $this->inventarioService->criticalVaccineProducts(),
        ]);
    }
}
