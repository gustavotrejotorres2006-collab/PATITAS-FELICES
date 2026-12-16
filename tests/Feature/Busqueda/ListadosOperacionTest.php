<?php

use App\Models\Compra;
use App\Models\Pedido;
use App\Models\Proveedor;
use App\Models\Role;
use App\Models\User;
use App\Models\Venta;
use Database\Factories\CitaFactory;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\PedidoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Vite::useHotFile(storage_path('framework/testing-vite.hot'));
    $this->admin = User::factory()->create([
        'role_id' => Role::query()->create(['nombre' => 'Administrador'])->id,
        'estado' => 'activo',
    ]);
});

function usuarioConRol(string $rol): User
{
    return User::factory()->create([
        'role_id' => Role::query()->firstOrCreate(['nombre' => $rol])->id,
        'estado' => 'activo',
    ]);
}

function crearVenta(User $vendedor, array $atributos = []): Venta
{
    return Venta::query()->create([
        'folio' => 'V-'.fake()->unique()->numerify('######'),
        'usuario_id' => $vendedor->id,
        'fecha' => now(),
        'subtotal' => '100.00',
        'descuento' => '0.00',
        'total' => '100.00',
        'estado' => 'pagada',
        'canal' => 'mostrador',
        ...$atributos,
    ]);
}

/**
 * @return list<mixed>
 */
function columnaDelListado($respuesta, string $variable, string $columna): array
{
    return collect($respuesta->viewData($variable)->items())->pluck($columna)->all();
}

test('ventas: la Recepcionista solo ve sus ventas aunque filtre por otro usuario o busque su folio', function () {
    $recepcionista = usuarioConRol('Recepcionista');
    $otra = usuarioConRol('Recepcionista');
    crearVenta($recepcionista, ['folio' => 'V-PROPIA']);
    crearVenta($otra, ['folio' => 'V-AJENA']);

    $this->actingAs($recepcionista);

    expect(columnaDelListado($this->get(route('portal.ventas.index', ['usuario_id' => $otra->id])), 'ventas', 'folio'))->toBe(['V-PROPIA'])
        ->and(columnaDelListado($this->get(route('portal.ventas.index', ['buscar' => 'V-AJENA'])), 'ventas', 'folio'))->toBe([]);
});

test('ventas: el Administrador busca por cliente sin acentos y filtra por estado y canal', function () {
    $cliente = PropietarioFactory::new()->create(['nombre' => 'Begoña', 'apellido' => 'Ruíz']);
    crearVenta($this->admin, ['folio' => 'V-1', 'propietario_id' => $cliente->id, 'estado' => 'devuelta', 'canal' => 'en_linea']);
    crearVenta($this->admin, ['folio' => 'V-2', 'total' => '500.00']);

    $this->actingAs($this->admin);

    expect(columnaDelListado($this->get(route('portal.ventas.index', ['buscar' => 'begona ruiz'])), 'ventas', 'folio'))->toBe(['V-1'])
        ->and(columnaDelListado($this->get(route('portal.ventas.index', ['estado' => 'devuelta'])), 'ventas', 'folio'))->toBe(['V-1'])
        ->and(columnaDelListado($this->get(route('portal.ventas.index', ['canal' => 'mostrador'])), 'ventas', 'folio'))->toBe(['V-2'])
        ->and(columnaDelListado($this->get(route('portal.ventas.index', ['orden' => 'total_desc'])), 'ventas', 'folio'))->toBe(['V-2', 'V-1']);

    $this->get(route('portal.ventas.index', ['estado' => 'regalada']))->assertSessionHasErrors('estado');
});

test('pedidos: filtra por estado, busca por cliente y por fechas', function () {
    $cliente = PropietarioFactory::new()->create(['nombre' => 'Zoé']);
    PedidoFactory::new()->create(['folio' => 'PED-A', 'propietario_id' => $cliente->id, 'estado' => Pedido::ESTADO_PAGADO]);
    PedidoFactory::new()->create(['folio' => 'PED-B', 'estado' => Pedido::ESTADO_ENTREGADO, 'created_at' => now()->subDays(10)]);

    $this->actingAs(usuarioConRol('Recepcionista'));

    expect(columnaDelListado($this->get(route('portal.pedidos.index', ['estado' => 'entregado'])), 'pedidos', 'folio'))->toBe(['PED-B'])
        ->and(columnaDelListado($this->get(route('portal.pedidos.index', ['buscar' => 'zoe'])), 'pedidos', 'folio'))->toBe(['PED-A'])
        ->and(columnaDelListado($this->get(route('portal.pedidos.index', ['desde' => today()->toDateString()])), 'pedidos', 'folio'))->toBe(['PED-A']);
});

test('inventario: filtra por estado de existencias y ordena por existencias', function () {
    $sinExistencias = ProductoFactory::new()->create(['nombre' => 'Sin stock', 'stock_minimo' => 5]);
    $bajo = ProductoFactory::new()->create(['nombre' => 'Bajo mínimo', 'stock_minimo' => 5]);
    $disponible = ProductoFactory::new()->create(['nombre' => 'Suficiente', 'stock_minimo' => 5]);
    LoteInventarioFactory::new()->create(['producto_id' => $bajo->id, 'cantidad_disponible' => 3]);
    LoteInventarioFactory::new()->create(['producto_id' => $disponible->id, 'cantidad_disponible' => 20]);
    LoteInventarioFactory::new()->create(['producto_id' => $sinExistencias->id, 'cantidad_disponible' => 50, 'fecha_caducidad' => today()->subDay()->toDateString()]);

    $this->actingAs($this->admin);
    $ruta = fn (array $parametros) => $this->get(route('portal.inventario.index', $parametros));

    expect(columnaDelListado($ruta(['existencias' => 'sin_existencias']), 'productos', 'nombre'))->toBe(['Sin stock'])
        ->and(columnaDelListado($ruta(['existencias' => 'bajo_minimo']), 'productos', 'nombre'))->toBe(['Bajo mínimo'])
        ->and(columnaDelListado($ruta(['existencias' => 'disponible']), 'productos', 'nombre'))->toEqualCanonicalizing(['Bajo mínimo', 'Suficiente'])
        ->and(columnaDelListado($ruta(['orden' => 'existencias_desc']), 'productos', 'nombre'))->toBe(['Suficiente', 'Bajo mínimo', 'Sin stock'])
        ->and(columnaDelListado($ruta(['buscar' => 'minimo']), 'productos', 'nombre'))->toBe(['Bajo mínimo']);
});

test('compras: busca por nombre del proveedor', function () {
    $norte = Proveedor::query()->create(['nombre' => 'Distribuidora Peñón', 'estado' => 'activo']);
    $sur = Proveedor::query()->create(['nombre' => 'Farmacia Sur', 'estado' => 'activo']);
    Compra::query()->create(['folio' => 'C-1', 'proveedor_id' => $norte->id, 'fecha' => today(), 'estado' => 'recibida', 'subtotal' => 0, 'total' => 0]);
    Compra::query()->create(['folio' => 'C-2', 'proveedor_id' => $sur->id, 'fecha' => today(), 'estado' => 'recibida', 'subtotal' => 0, 'total' => 0]);

    expect(columnaDelListado($this->actingAs($this->admin)->get(route('portal.inventario.compras.index', ['buscar' => 'penon'])), 'compras', 'folio'))->toBe(['C-1']);
});

test('citas: busca por mascota y filtra por estado y profesional', function () {
    $profesional = ProfesionalFactory::new()->veterinario()->create();
    CitaFactory::new()->create(['folio' => 'CIT-1', 'mascota_id' => MascotaFactory::new()->conPropietario()->create(['nombre' => 'Pelusa']), 'profesional_id' => $profesional->id]);
    CitaFactory::new()->create(['folio' => 'CIT-2', 'estado' => 'confirmada', 'inicio' => today()->addDays(2)->setTime(11, 0)]);

    $this->actingAs($this->admin);

    expect(columnaDelListado($this->get(route('portal.citas.index', ['buscar' => 'pelusa'])), 'citas', 'folio'))->toBe(['CIT-1'])
        ->and(columnaDelListado($this->get(route('portal.citas.index', ['estado' => 'confirmada'])), 'citas', 'folio'))->toBe(['CIT-2'])
        ->and(columnaDelListado($this->get(route('portal.citas.index', ['profesional_id' => $profesional->id])), 'citas', 'folio'))->toBe(['CIT-1']);
});
