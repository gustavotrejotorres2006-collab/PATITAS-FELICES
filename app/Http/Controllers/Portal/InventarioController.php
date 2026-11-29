<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ProductoRequest;
use App\Http\Requests\Portal\ProveedorRequest;
use App\Models\Auditoria;
use App\Models\CatalogoVacuna;
use App\Models\CategoriaProducto;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\InventarioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventarioController extends Controller
{
    /**
     * Muestra el panel de inventario.
     *
     * La tabla de productos se pagina, mientras que los selectores de
     * «Recibir compra» y «Registrar consumo» reciben una colección aparte con
     * todos los productos activos, que son los únicos que acepta la validación.
     */
    public function index(InventarioService $inventarioService): View
    {
        $productos = Producto::query()
            ->with(['categoria:id,nombre', 'vacuna:id,nombre'])
            ->withSum([
                'lotes as stock_actual' => fn (Builder $query) => $query
                    ->vigente(),
            ], 'cantidad_disponible')
            ->orderBy('nombre')
            ->paginate(15);
        $productosSeleccionables = Producto::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre', 'unidad_base']);
        $productosCriticos = $inventarioService->criticalVaccineProducts();
        $categorias = CategoriaProducto::query()->where('activo', true)->orderBy('nombre')->get();
        $vacunas = CatalogoVacuna::query()
            ->where('activo', true)
            ->whereNull('producto_id')
            ->orderBy('nombre')
            ->get();
        $proveedores = Proveedor::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->get();

        return view('portal.inventario.index', compact(
            'productos',
            'productosSeleccionables',
            'productosCriticos',
            'categorias',
            'vacunas',
            'proveedores',
        ));
    }

    public function storeProduct(ProductoRequest $request): RedirectResponse
    {
        $data = $request->datosProducto();
        $vacunaId = $request->vacunaId();
        $data['estado'] = 'activo';

        DB::transaction(function () use ($data, $vacunaId): void {
            $producto = Producto::query()->create($data);

            if ($vacunaId !== null) {
                $linked = CatalogoVacuna::query()
                    ->whereKey($vacunaId)
                    ->whereNull('producto_id')
                    ->update(['producto_id' => $producto->id]);

                if ($linked !== 1) {
                    abort(409, 'La vacuna ya fue vinculada a otro producto.');
                }
            }
        });

        return redirect()
            ->route('portal.inventario.index')
            ->with('success', 'El producto se registró correctamente.');
    }

    public function storeProvider(ProveedorRequest $request): RedirectResponse
    {
        Proveedor::query()->create($request->datosProveedor() + ['estado' => 'activo']);

        return redirect()
            ->route('portal.inventario.index')
            ->with('success', 'El proveedor se registró correctamente.');
    }

    public function storePurchase(Request $request, InventarioService $inventarioService): RedirectResponse
    {
        $data = $request->validate([
            'proveedor_id' => [
                'nullable',
                'integer',
                Rule::exists('proveedores', 'id')->where('estado', 'activo'),
            ],
            'folio_proveedor' => ['nullable', 'string', 'max:100'],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'detalles' => ['required', 'array', 'min:1', 'max:25'],
            'detalles.*.producto_id' => [
                'required',
                'integer',
                Rule::exists('productos', 'id')->where('estado', 'activo'),
            ],
            'detalles.*.cantidad' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'detalles.*.costo_unitario' => ['required', 'numeric', 'min:0', 'decimal:0,4'],
            'detalles.*.numero_lote' => ['nullable', 'string', 'max:255'],
            'detalles.*.fecha_caducidad' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $inventarioService->receivePurchase($data, $data['detalles'], $request->user());

        return redirect()
            ->route('portal.inventario.index')
            ->with('success', 'La compra se recibió y las existencias quedaron actualizadas.');
    }

    public function storeConsumption(Request $request, InventarioService $inventarioService): RedirectResponse
    {
        $data = $request->validate([
            'producto_id' => [
                'required',
                'integer',
                Rule::exists('productos', 'id')->where('estado', 'activo'),
            ],
            'cantidad' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'motivo' => ['required', 'string', 'max:500'],
        ]);

        $producto = Producto::query()->findOrFail($data['producto_id']);
        $inventarioService->consume(
            $producto,
            (float) $data['cantidad'],
            $request->user(),
            $data['motivo'],
        );

        return redirect()
            ->route('portal.inventario.index')
            ->with('success', 'La salida de inventario se registró correctamente.');
    }

    public function report(Request $request, InventarioService $inventarioService): View
    {
        $productos = Producto::query()
            ->with(['categoria:id,nombre', 'vacuna:id,nombre'])
            ->withSum([
                'lotes as stock_actual' => fn (Builder $query) => $query
                    ->vigente(),
            ], 'cantidad_disponible')
            ->orderBy('nombre')
            ->get();
        $productosCriticos = $inventarioService->criticalVaccineProducts();

        Auditoria::query()->create([
            'user_id' => $request->user()->id,
            'accion' => 'reporte_inventario_consultado',
            'entidad' => 'reporte_inventario',
            'datos_nuevos' => [
                'productos' => $productos->count(),
                'vacunas_en_nivel_critico' => $productosCriticos->count(),
                'generado_at' => now()->toIso8601String(),
            ],
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return view('portal.inventario.reportes', compact('productos', 'productosCriticos'));
    }
}
