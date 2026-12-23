<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarInventarioRequest;
use App\Http\Requests\Portal\ProductoRequest;
use App\Http\Requests\Portal\ProveedorRequest;
use App\Models\Auditoria;
use App\Models\CatalogoVacuna;
use App\Models\CategoriaProducto;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Services\FormatoNumero;
use App\Services\InventarioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class InventarioController extends Controller
{
    /**
     * Muestra el panel de inventario.
     *
     * La tabla de productos se pagina, mientras que el selector de
     * «Registrar consumo» recibe una colección aparte con todos los productos
     * activos, que son los únicos que acepta la validación. Las compras se
     * reciben desde `CompraController::create()`.
     */
    public function index(FiltrarInventarioRequest $request, InventarioService $inventarioService): View
    {
        $productos = $inventarioService->listarProductos($request->filtros());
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

        return view('portal.inventario.index', [
            ...$request->contextoVista(),
            'existenciasDisponibles' => FiltrarInventarioRequest::EXISTENCIAS,
            'filtroCategorias' => CategoriaProducto::query()->orderBy('nombre')->pluck('nombre', 'id')->all(),
            ...$inventarioService->opcionesFormularioProducto(),
            ...compact(
                'productos',
                'productosSeleccionables',
                'productosCriticos',
                'categorias',
                'vacunas',
            ),
        ]);
    }

    public function storeProduct(ProductoRequest $request): RedirectResponse
    {
        $data = $request->datosProducto();
        $vacunaId = $request->vacunaId();
        $especieIds = $request->especieIds();
        $data['estado'] = 'activo';

        if ($request->hasFile('foto')) {
            $fotoPath = $request->file('foto')->storePublicly('productos', 'public');

            if (! is_string($fotoPath)) {
                throw new RuntimeException('No se pudo guardar la fotografía del producto.');
            }

            $data['foto_path'] = $fotoPath;
        }

        DB::transaction(function () use ($data, $vacunaId, $especieIds): void {
            $producto = Producto::query()->create($data);

            if ($especieIds !== null) {
                $producto->especies()->sync($especieIds);
            }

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
            ->with('success', 'Producto '.$data['nombre'].' registrado en el inventario.');
    }

    public function storeProvider(ProveedorRequest $request): RedirectResponse
    {
        $proveedor = Proveedor::query()->create($request->datosProveedor() + ['estado' => 'activo']);

        return redirect()
            ->route('portal.inventario.index')
            ->with('success', 'Proveedor '.$proveedor->nombre.' registrado.');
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
            ->with('success', 'Salida de '.FormatoNumero::cantidad($data['cantidad']).' de '.$producto->nombre.' registrada.');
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
