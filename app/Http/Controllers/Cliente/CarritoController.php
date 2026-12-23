<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\StoreCarritoRequest;
use App\Http\Requests\Cliente\UpdateCarritoRequest;
use App\Models\Producto;
use App\Services\Dinero;
use App\Services\Pagos\MercadoPagoClient;
use App\Services\PedidoService;
use App\Services\TiendaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;

class CarritoController extends Controller
{
    public function index(Request $request, TiendaService $tiendaService): View
    {
        $carrito = $this->carritoDeSesion($request);
        $productoIds = array_map(fn (int|string $id): int => (int) $id, array_keys($carrito));
        $productos = $tiendaService->productosDelCarrito($productoIds)->keyBy('id');
        $existencias = $tiendaService->existenciasDelCarrito($productos->modelKeys());
        $lineas = [];
        $totalCentavos = 0;

        foreach ($carrito as $productoId => $cantidad) {
            $producto = $productos->get((int) $productoId);
            $milesimas = $this->milesimas((string) $cantidad);
            $totalLinea = $producto === null
                ? 0
                : intdiv(Dinero::aCentavos((string) $producto->getRawOriginal('precio_venta')) * $milesimas + 500, 1000);
            $totalCentavos += $totalLinea;
            $lineas[] = [
                'producto_id' => (int) $productoId,
                'producto' => $producto,
                'cantidad' => (string) $cantidad,
                'existencia' => $existencias[(int) $productoId] ?? 0,
                'total' => Dinero::deCentavos($totalLinea),
                'disponible' => $producto !== null && ($existencias[(int) $productoId] ?? 0) >= $milesimas,
            ];
        }

        return view('cliente.carrito.index', [
            'lineas' => $lineas,
            'total' => Dinero::deCentavos($totalCentavos),
            'carritoVacio' => $carrito === [],
            'pagosDisponibles' => MercadoPagoClient::habilitado(),
        ]);
    }

    public function store(StoreCarritoRequest $request, TiendaService $tiendaService): RedirectResponse
    {
        $datos = $request->validated();
        $producto = Producto::query()->findOrFail((int) $datos['producto_id']);
        $tiendaService->productoPublicado($producto);
        $carrito = $this->carritoDeSesion($request);
        $id = (int) $producto->getKey();
        $cantidad = $this->milesimas((string) $datos['cantidad']);
        $cantidad += isset($carrito[$id]) ? $this->milesimas((string) $carrito[$id]) : 0;

        if ($cantidad > 9_999_999) {
            throw ValidationException::withMessages([
                'cantidad' => 'La cantidad total del producto no puede superar '.PedidoService::CANTIDAD_MAXIMA.'.',
            ]);
        }

        if (! isset($carrito[$id]) && count($carrito) >= PedidoService::MAX_LINEAS) {
            throw ValidationException::withMessages([
                'carrito' => 'Tu carrito ya tiene '.PedidoService::MAX_LINEAS.' productos distintos, el máximo por pedido. Quita uno o termina esta compra y haz otro pedido.',
            ]);
        }

        $carrito[$id] = number_format($cantidad / 1000, 3, '.', '');
        $request->session()->put('carrito', $carrito);

        return redirect()->route('cliente.carrito.index')->with('success', $producto->nombre.' se agregó al carrito.');
    }

    public function update(UpdateCarritoRequest $request, int $producto): RedirectResponse
    {
        $carrito = $this->carritoDeSesion($request);

        if (! array_key_exists($producto, $carrito)) {
            abort(404);
        }

        $carrito[$producto] = number_format($this->milesimas((string) $request->validated('cantidad')) / 1000, 3, '.', '');
        $request->session()->put('carrito', $carrito);

        return redirect()->route('cliente.carrito.index')->with('success', 'Cantidad actualizada en el carrito.');
    }

    public function destroy(Request $request, int $producto): RedirectResponse
    {
        $carrito = $this->carritoDeSesion($request);

        if (! array_key_exists($producto, $carrito)) {
            abort(404);
        }

        unset($carrito[$producto]);

        if ($carrito === []) {
            $request->session()->forget('carrito');
        } else {
            $request->session()->put('carrito', $carrito);
        }

        return redirect()->route('cliente.carrito.index')->with('success', 'El producto se quitó del carrito.');
    }

    /**
     * @return array<int|string, int|string>
     */
    private function carritoDeSesion(Request $request): array
    {
        $carrito = $request->session()->get('carrito', []);

        if (! is_array($carrito)) {
            throw new LogicException('El carrito de la sesión no tiene un formato válido.');
        }

        foreach ($carrito as $productoId => $cantidad) {
            if (
                (! is_int($productoId) && (! is_string($productoId) || ! ctype_digit($productoId)))
                || (! is_string($cantidad) && ! is_int($cantidad))
            ) {
                throw new LogicException('El carrito de la sesión contiene datos no válidos.');
            }
        }

        return $carrito;
    }

    private function milesimas(string $cantidad): int
    {
        if (preg_match('/^\d{1,4}(?:\.\d{1,3})?$/', trim($cantidad)) !== 1) {
            throw new LogicException('El carrito de la sesión contiene una cantidad no válida.');
        }

        [$enteros, $decimales] = array_pad(explode('.', trim($cantidad)), 2, '');
        $milesimas = (int) $enteros * 1000 + (int) str_pad($decimales, 3, '0');

        if ($milesimas <= 0) {
            throw new LogicException('El carrito de la sesión contiene una cantidad no válida.');
        }

        return $milesimas;
    }
}
