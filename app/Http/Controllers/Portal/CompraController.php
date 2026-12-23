<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarComprasRequest;
use App\Http\Requests\Portal\StoreCompraRequest;
use App\Models\Compra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\CompraService;
use App\Services\InventarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Listado, detalle y recepción de compras de varias líneas (solo Administrador).
 */
class CompraController extends Controller
{
    public function __construct(
        private CompraService $compraService,
        private InventarioService $inventarioService,
    ) {}

    public function index(FiltrarComprasRequest $request): View
    {
        $filtros = $request->filtros();

        return view('portal.inventario.compras.index', [
            ...$request->contextoVista(),
            'compras' => $this->compraService->listar($filtros),
            'proveedores' => Proveedor::withTrashed()->orderBy('nombre')->get(['id', 'nombre', 'estado', 'deleted_at']),
            'proveedorId' => $filtros['proveedor_id'],
            'desde' => $filtros['desde']?->toDateString(),
            'hasta' => $filtros['hasta']?->toDateString(),
        ]);
    }

    public function create(): View
    {
        return view('portal.inventario.compras.create', [
            'proveedores' => Proveedor::query()->where('estado', 'activo')->orderBy('nombre')->get(['id', 'nombre']),
            'productos' => Producto::query()
                ->where('estado', 'activo')
                ->orderBy('nombre')
                ->get(['id', 'codigo', 'nombre', 'unidad_base', 'maneja_lote', 'maneja_caducidad']),
            'maxLineas' => InventarioService::MAX_LINEAS_COMPRA,
        ]);
    }

    /**
     * Recibe la compra. Si el servicio rechaza una línea (por ejemplo, falta el
     * lote obligatorio), se vuelve al formulario con los datos ya renumerados
     * por `StoreCompraRequest`, para que `old()` y los errores `detalles.N.*`
     * apunten a la misma fila.
     */
    public function store(StoreCompraRequest $request): RedirectResponse
    {
        try {
            $compra = $this->inventarioService->receivePurchase(
                $request->datosCompra(),
                $request->lineas(),
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            return back()
                ->withErrors($exception->errors())
                ->withInput($request->except('_token'));
        }

        return redirect()
            ->route('portal.inventario.compras.show', $compra)
            ->with('success', 'Compra '.$compra->folio.' recibida; las existencias quedaron actualizadas.');
    }

    public function show(Compra $compra): View
    {
        return view('portal.inventario.compras.show', [
            'compra' => $this->compraService->detalle($compra),
        ]);
    }
}
