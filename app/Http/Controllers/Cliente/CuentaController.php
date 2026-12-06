<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\Atencion;
use App\Models\Cita;
use App\Models\Propietario;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CuentaController extends Controller
{
    /**
     * Muestra el perfil del cliente con sus mascotas, historial de revisiones, citas y programa de lealtad.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $propietario = Propietario::query()
            ->where('user_id', $user?->id)
            ->with([
                'mascotas' => fn ($query) => $query
                    ->wherePivot('estado', 'activo')
                    ->orderBy('mascotas.nombre'),
                'mascotas.atenciones' => fn ($query) => $query
                    ->latest('fecha_atencion')
                    ->with([
                        'diagnosticos.diagnostico',
                        'vacunaciones' => fn ($vacunaQuery) => $vacunaQuery
                            ->where('estado', 'aplicada')
                            ->with('vacuna'),
                    ]),
            ])
            ->first();

        $citas = $propietario === null
            ? collect()
            : Cita::query()
                ->where('propietario_id', $propietario->id)
                ->with(['mascota:id,nombre,especie', 'profesional:id,nombre,apellido', 'servicios:id,nombre'])
                ->orderByDesc('urgente')
                ->orderBy('inicio')
                ->limit(10)
                ->get();

        $revisionesRegistradas = $propietario === null
            ? 0
            : Atencion::query()
                ->where('propietario_id', $propietario->id)
                ->count();

        $descuentoActual = match (true) {
            $revisionesRegistradas >= 7 => 20,
            $revisionesRegistradas >= 5 => 15,
            $revisionesRegistradas >= 3 => 10,
            default => 0,
        };

        $proximaMeta = match (true) {
            $revisionesRegistradas < 3 => ['objetivo' => 3, 'descuento' => 10],
            $revisionesRegistradas < 5 => ['objetivo' => 5, 'descuento' => 15],
            $revisionesRegistradas < 7 => ['objetivo' => 7, 'descuento' => 20],
            default => null,
        };

        return view('cliente.dashboard', compact(
            'propietario',
            'citas',
            'revisionesRegistradas',
            'descuentoActual',
            'proximaMeta',
        ));
    }
}
