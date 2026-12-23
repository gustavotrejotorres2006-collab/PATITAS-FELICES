<?php

/**
 * Avisos flotantes (<x-avisos>): confirman cada acción con el nombre de lo
 * guardado, se cierran solos (los errores no) y están en todos los layouts.
 */

use App\Models\Cita;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

it('confirma con su nombre lo que se registra en el portal', function (array $datos, string $mensaje): void {
    [$ruta, $campos] = $datos;

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->followingRedirects()
        ->post($ruta, $campos)
        ->assertOk()
        ->assertSeeInOrder(['data-aviso="exito"', 'data-duracion="', 'role="status"', $mensaje, 'Cerrar aviso'], false);
})->with([
    'usuario' => [fn (): array => [route('portal.usuarios.store'), [
        'name' => 'Ana Ruiz', 'email' => 'ana@example.com', 'rol' => 'Recepcionista',
        'password' => 'Clave-Segura-2026', 'password_confirmation' => 'Clave-Segura-2026',
    ]], 'Usuario Ana Ruiz registrado.'],
    'propietario' => [fn (): array => [route('portal.propietarios.store'), [
        'nombre' => 'Rosa', 'apellido' => 'Vega', 'telefono' => '5512345678',
    ]], 'Propietario Rosa Vega registrado.'],
    'mascota' => [fn (): array => [route('portal.propietarios.mascotas.store', PropietarioFactory::new()->create()), [
        'nombre' => 'Luna', 'especie' => 'perro',
    ]], 'Mascota Luna registrada.'],
    'proveedor' => [fn (): array => [route('portal.inventario.proveedores.store'), [
        'nombre' => 'Distribuidora Norte',
    ]], 'Proveedor Distribuidora Norte registrado.'],
    'producto' => [fn (): array => [route('portal.inventario.productos.store'), [
        'codigo' => 'PRD-00001', 'nombre' => 'Croqueta premium', 'unidad_base' => 'pieza', 'costo_referencia' => '50', 'precio_venta' => '80',
        'stock_minimo' => '1', 'venta_publico' => '1', 'uso_interno' => '0', 'maneja_lote' => '0', 'maneja_caducidad' => '0',
    ]], 'Producto Croqueta premium registrado en el inventario.'],
    'salida de inventario' => [fn (): array => [route('portal.inventario.consumos.store'), [
        'producto_id' => ProductoFactory::new()->conStock(5)->create(['nombre' => 'Gasas'])->id, 'cantidad' => '2', 'motivo' => 'Consulta',
    ]], 'Salida de 2 de Gasas registrada.'],
    'cita' => [fn (): array => [route('portal.citas.store'), [
        'propietario_modo' => 'nuevo', 'mascota_modo' => 'nueva',
        'propietario_nuevo' => ['nombre' => 'Rosa', 'apellido' => 'Vega', 'telefono' => '5512345678'],
        'mascota_nueva' => ['nombre' => 'Luna', 'especie' => 'perro'],
        'profesional_id' => ProfesionalFactory::new()->create()->id,
        'servicios' => [ServicioFactory::new()->duracion(30)->create()->id],
        'inicio' => '2026-12-01T10:00',
    ]], 'Cita de Luna, 01/12/2026 10:00, agendada.'],
]);

it('confirma un cambio de estado', function (): void {
    $cita = CitaFactory::new()->create(['estado' => 'pendiente', 'inicio' => now()->addDays(3), 'fin' => now()->addDays(3)->addMinutes(30)]);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->followingRedirects()
        ->patch(route('portal.citas.confirmar', $cita))
        ->assertOk()
        ->assertSee('Cita de '.$cita->mascota->nombre.', '.$cita->inicio->format('d/m/Y H:i').', confirmada.');

    expect(Cita::query()->sole()->estado)->toBe('confirmada');
});

it('confirma en la cuenta de clientes al agregar al carrito', function (): void {
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true, 'nombre' => 'Croquetas']);

    $this->actingAs(UserFactory::new()->propietario()->create())
        ->followingRedirects()
        ->post(route('cliente.carrito.store'), ['producto_id' => $producto->id, 'cantidad' => '1'])
        ->assertOk()
        ->assertSeeInOrder(['data-aviso="exito"', 'Croquetas se agregó al carrito.'], false);
});

it('muestra también en Mi cuenta las indicaciones de acceso y no las cierra solas', function (): void {
    $this->actingAs(UserFactory::new()->propietario()->create())
        ->withSession(['status' => 'Tu correo quedó verificado.'])
        ->get(route('cliente.inicio'))
        ->assertOk()
        ->assertSee('Tu correo quedó verificado.')
        ->assertDontSee('data-duracion', false);
});

it('mantiene visibles los errores hasta que se cierran a mano', function (): void {
    $this->actingAs(UserFactory::new()->administrador()->create())
        ->from(route('portal.propietarios.create'))
        ->followingRedirects()
        ->post(route('portal.propietarios.store'), [])
        ->assertOk()
        ->assertSeeInOrder(['data-aviso="error"', 'role="alert"', 'datos por revisar en la página'], false)
        ->assertDontSee('data-duracion', false);
});

it('escapa los nombres y no muestra nada sin avisos', function (): void {
    $this->actingAs(UserFactory::new()->administrador()->create());

    $this->withSession(['success' => 'Mascota <script>alert(1)</script> registrada.'])
        ->get(route('portal.usuarios.index'))
        ->assertSee('Mascota &lt;script&gt;alert(1)&lt;/script&gt; registrada.', false)
        ->assertDontSee('<script>alert(1)</script>', false);

    session()->forget('success');

    $this->get(route('portal.usuarios.index'))->assertDontSee('data-aviso', false);
});

it('pide confirmación antes de cancelar una cita desde Mi cuenta', function (): void {
    $vista = file_get_contents(resource_path('views/cliente/citas/show.blade.php'));

    expect($vista)->toContain('data-confirmacion="')
        ->and(file_get_contents(resource_path('views/layouts/cliente.blade.php')))->toContain("@include('portal.partials.confirmacion')");
});

it('toda acción que guarda datos deja un aviso', function (): void {
    // Acceso y salida, avisos de Mercado Pago y pasos que continúan en Mercado Pago o Google.
    $sinAviso = ['login.store', 'logout', 'webhooks.mercado-pago', 'cliente.pedidos.store', 'cliente.pedidos.pagar', 'cliente.acceso.google.vincular'];

    $faltantes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (Ruta $ruta): bool => array_intersect($ruta->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []
            && str_starts_with($ruta->getActionName(), 'App\\')
            && ! in_array($ruta->getName(), $sinAviso, true))
        ->reject(function (Ruta $ruta): bool {
            $metodo = new ReflectionMethod($ruta->getControllerClass(), $ruta->getActionMethod());
            $codigo = implode('', array_slice(file($metodo->getFileName()), $metodo->getStartLine() - 1, $metodo->getEndLine() - $metodo->getStartLine() + 1));

            return preg_match("/with\\('(success|status)'|volverAlPedido\\(/", $codigo) === 1;
        })
        ->map(fn (Ruta $ruta): ?string => $ruta->getName())
        ->values()
        ->all();

    expect($faltantes)->toBe([]);
});
