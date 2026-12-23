<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\BuscarTextoRequest;
use App\Models\CatalogoVacuna;
use App\Services\AuditoriaService;
use App\Services\BusquedaTexto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Catálogo de vacunas (solo Administrador): consulta y edición del
 * intervalo de refuerzo (`intervalo_refuerzo_dias`), con el que la cartilla
 * calcula la próxima aplicación. Vacío = sin refuerzo programado.
 */
class CatalogoVacunaController extends Controller
{
    /**
     * Intervalo máximo admitido (10 años); cabe en `unsignedSmallInteger`.
     */
    public const INTERVALO_MAXIMO = 3650;

    public function __construct(private AuditoriaService $auditoriaService) {}

    public function index(BuscarTextoRequest $request): View
    {
        $vacunas = CatalogoVacuna::query();
        BusquedaTexto::aplicar($vacunas, ['nombre'], $request->termino());

        return view('portal.vacunas.index', [
            'vacunas' => $vacunas
                ->with('producto:id,codigo,nombre')
                ->orderByDesc('activo')
                ->orderBy('nombre')
                ->paginate(25)
                ->withQueryString(),
            'termino' => $request->termino(),
            'intervaloMaximo' => self::INTERVALO_MAXIMO,
        ]);
    }

    public function update(Request $request, CatalogoVacuna $vacuna): RedirectResponse
    {
        $datos = $request->validateWithBag('vacuna'.$vacuna->id, [
            'intervalo_refuerzo_dias' => ['nullable', 'integer', 'min:1', 'max:'.self::INTERVALO_MAXIMO],
        ], [
            'intervalo_refuerzo_dias.integer' => 'El intervalo debe ser un número entero de días.',
            'intervalo_refuerzo_dias.min' => 'El intervalo debe ser de al menos 1 día.',
            'intervalo_refuerzo_dias.max' => 'El intervalo admite como máximo '.self::INTERVALO_MAXIMO.' días.',
        ]);

        $vacuna->update(['intervalo_refuerzo_dias' => $datos['intervalo_refuerzo_dias'] ?? null]);

        $this->auditoriaService->registrarEdicion(
            'vacuna_actualizada',
            'catalogo_vacuna',
            $vacuna,
            $request->user()?->id,
            $request->ip(),
            $request->userAgent(),
            resumenNuevo: ['intervalo_refuerzo_dias' => $vacuna->intervalo_refuerzo_dias],
        );

        return redirect()
            ->route('portal.vacunas.index', ['page' => $request->integer('page') ?: null])
            ->with('success', 'Intervalo de refuerzo de la vacuna '.$vacuna->nombre.' actualizado.');
    }
}
