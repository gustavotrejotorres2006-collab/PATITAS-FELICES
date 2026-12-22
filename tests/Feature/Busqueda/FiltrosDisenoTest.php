<?php

/**
 * Búsquedas, filtros y ayudas de captura añadidos tras la auditoría de diseño.
 */

use App\Models\Caja;
use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Models\Profesional;
use App\Services\ServicioService;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\PedidoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('filtra el catálogo de vacunas por nombre sin distinguir acentos', function (): void {
    CatalogoVacuna::query()->create(['nombre' => 'Antirrábica', 'activo' => true]);
    CatalogoVacuna::query()->create(['nombre' => 'Parvovirus', 'activo' => true]);

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.vacunas.index', ['buscar' => 'antirrabica']))
        ->assertOk()
        ->assertSee('Antirrábica')
        ->assertDontSee('Parvovirus');
});

it('busca solicitudes de vinculación por el nombre de la ficha', function (): void {
    VinculacionPropietarioFactory::new()->create(['propietario_id' => PropietarioFactory::new()->state(['nombre' => 'Zacarias'])]);
    VinculacionPropietarioFactory::new()->create(['propietario_id' => PropietarioFactory::new()->state(['nombre' => 'Bernarda'])]);

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.vinculaciones.solicitudes', ['buscar' => 'zacarias']))
        ->assertOk()
        ->assertSee('Zacarias')
        ->assertDontSee('Bernarda');
});

it('busca entre las citas pendientes del veterinario', function (): void {
    $usuario = UserFactory::new()->veterinario()->create();
    $profesional = ProfesionalFactory::new()->create(['user_id' => $usuario->id]);

    foreach (['Pelusa', 'Rocko'] as $nombre) {
        CitaFactory::new()->create([
            'profesional_id' => $profesional->id,
            'mascota_id' => MascotaFactory::new()->conPropietario()->state(['nombre' => $nombre]),
        ]);
    }

    $this->actingAs($usuario)
        ->get(route('portal.atenciones.index', ['buscar' => 'pelusa']))
        ->assertOk()
        ->assertSee('Pelusa')
        ->assertDontSee('Rocko');
});

it('explica a un veterinario sin ficha activa por qué no puede entrar', function (string $metodo, string $ruta, ?string $factory): void {
    $parametros = $factory === null ? [] : [$factory::new()->create()];

    $this->actingAs(UserFactory::new()->veterinario()->create())
        ->{$metodo}(route($ruta, $parametros))
        ->assertForbidden()
        ->assertSee(Profesional::MENSAJE_SIN_FICHA_ACTIVA);
})->with([
    'atenciones' => ['get', 'portal.atenciones.index', null],
    'expedientes' => ['get', 'portal.atenciones.expedientes', null],
    'hospitalizaciones' => ['get', 'portal.hospitalizaciones.index', null],
    'registrar alergia' => ['post', 'portal.atenciones.alergias.store', AtencionFactory::class],
    'cancelar cirugía' => ['post', 'portal.cirugias.cancelar', CirugiaFactory::class],
    'reprogramar cirugía' => ['post', 'portal.cirugias.reprogramar.update', CirugiaFactory::class],
]);

it('filtra los pedidos del cliente por estado', function (): void {
    $cliente = UserFactory::new()->propietario()->create();
    $pendiente = PedidoFactory::new()->create(['user_id' => $cliente->id]);
    $entregado = PedidoFactory::new()->create(['user_id' => $cliente->id, 'estado' => 'entregado']);

    $this->actingAs($cliente)
        ->get(route('cliente.pedidos.index', ['estado' => 'entregado']))
        ->assertOk()
        ->assertViewHas('pedidos', fn ($pedidos): bool => $pedidos->pluck('id')->all() === [$entregado->id])
        ->assertViewHas('conteoEstados', ['entregado' => 1, $pendiente->estado => 1]);
});

it('filtra el historial de cajas por estado y arqueo', function (): void {
    $usuario = UserFactory::new()->administrador()->create();
    $crear = function (string $estado, ?string $diferencia) use ($usuario): int {
        $caja = Caja::query()->create(['usuario_id' => $usuario->id, 'abierta_at' => now(), 'monto_inicial' => '100.00']);
        $caja->forceFill(['estado' => $estado, 'diferencia' => $diferencia])->save();

        return $caja->id;
    };
    $crear('cerrada', '0.00');
    $descuadrada = $crear('cerrada', '-5.00');

    $this->actingAs($usuario)
        ->get(route('portal.cajas.index', ['estado' => 'cerrada', 'diferencia' => 'con']))
        ->assertOk()
        ->assertViewHas('cajas', fn ($cajas): bool => $cajas->pluck('id')->all() === [$descuadrada]);
});

it('rechaza un tipo de movimiento desconocido en el kardex', function (): void {
    $producto = ProductoFactory::new()->create();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.inventario.productos.kardex', ['producto' => $producto, 'tipo' => 'otro']))
        ->assertSessionHasErrors('tipo');
});

it('ordena los servicios más pedidos para el selector', function (): void {
    [$poco, $mucho] = ServicioFactory::new()->count(2)->create()->all();
    CitaFactory::new()->conServicio($poco)->create();
    CitaFactory::new()->conServicio($mucho)->create();
    CitaFactory::new()->conServicio($mucho)->create(['inicio' => today()->addDays(2)->setTime(10, 0)]);

    expect(app(ServicioService::class)->masFrecuentes())->toBe([$mucho->id, $poco->id])
        ->and(Cita::query()->count())->toBe(3);
});
