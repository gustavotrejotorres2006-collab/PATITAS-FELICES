<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CambiarEstadoCatalogoRequest;
use App\Http\Requests\Portal\KardexRequest;
use App\Http\Requests\Portal\ProductoRequest;
use App\Models\CategoriaProducto;
use App\Models\Producto;
use App\Services\InventarioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * Edición, activación/desactivación y kardex de productos de inventario
 * (solo Administrador). El alta sigue en `InventarioController::storeProduct()`.
 */
class ProductoController extends Controller
{
    public function __construct(private InventarioService $inventarioService) {}

    public function edit(Producto $producto): View
    {
        $producto->load(['vacuna:id,nombre,producto_id', 'especies:id']);

        return view('portal.inventario.productos.edit', [
            'producto' => $producto,
            'categorias' => CategoriaProducto::query()
                ->where(fn (Builder $query) => $query
                    ->where('activo', true)
                    ->when($producto->categoria_id !== null, fn (Builder $query) => $query->orWhereKey($producto->categoria_id)))
                ->orderBy('nombre')
                ->get(['id', 'nombre', 'activo']),
            'tieneLotes' => $producto->lotes()->exists(),
            'especiesSeleccionadas' => $producto->especies->modelKeys(),
            ...$this->inventarioService->opcionesFormularioProducto($producto),
        ]);
    }

    public function update(ProductoRequest $request, Producto $producto): RedirectResponse
    {
        $datos = $request->datosProducto();
        $fotoAnterior = $producto->foto_path;
        $fotoNueva = null;

        if ($request->hasFile('foto')) {
            $fotoPath = $request->file('foto')->storePublicly('productos', 'public');

            if (! is_string($fotoPath)) {
                throw new RuntimeException('No se pudo guardar la fotografía del producto.');
            }

            $datos['foto_path'] = $fotoPath;
            $fotoNueva = $fotoPath;
        }

        try {
            $this->inventarioService->actualizarProducto(
                $producto,
                $datos,
                (int) $request->user()->getKey(),
                $request->ip(),
                $request->userAgent(),
                $request->especieIds(),
            );
        } catch (Throwable $excepcion) {
            if ($fotoNueva !== null) {
                Storage::disk('public')->delete($fotoNueva);
            }

            throw $excepcion;
        }

        if ($fotoAnterior !== null && isset($datos['foto_path']) && $fotoAnterior !== $datos['foto_path']
            && ! Storage::disk('public')->delete($fotoAnterior)) {
            Log::warning('No se pudo eliminar la fotografía anterior del producto.', [
                'producto_id' => $producto->id,
                'foto_path' => $fotoAnterior,
            ]);
        }

        return redirect()
            ->route('portal.inventario.index')
            ->with('success', 'Producto '.$datos['nombre'].' actualizado.');
    }

    public function cambiarEstado(CambiarEstadoCatalogoRequest $request, Producto $producto): RedirectResponse
    {
        $estado = $request->estado();

        $this->inventarioService->cambiarEstadoProducto(
            $producto,
            $estado,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return back(fallback: route('portal.inventario.index'))
            ->with('success', $estado === 'inactivo'
                ? 'Producto '.$producto->nombre.' desactivado: ya no admite compras ni salidas.'
                : 'Producto '.$producto->nombre.' activado.');
    }

    public function kardex(KardexRequest $request, Producto $producto): View
    {
        $kardex = $this->inventarioService->kardex($producto, $request->desde(), $request->hasta(), $request->tipo());

        return view('portal.inventario.productos.kardex', [
            'producto' => $producto,
            'movimientos' => $kardex['movimientos'],
            'saldoInicial' => $kardex['saldo_inicial'],
            'existenciaActual' => $kardex['existencia_actual'],
            'existenciaVigente' => $kardex['existencia_vigente'],
            'desde' => $request->desde()?->toDateString(),
            'hasta' => $request->hasta()?->toDateString(),
            'tipo' => $request->tipo(),
        ]);
    }
}
