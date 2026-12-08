<?php

/**
 * Concurrencia real de caja, ventas e inventario contra MariaDB.
 *
 * El resto de la suite usa SQLite en memoria, que serializa las escrituras y
 * no emite `FOR UPDATE`: no puede reproducir una carrera. Estas pruebas
 * lanzan varios procesos PHP independientes (`trabajador.php`), cada uno con
 * su propia conexión, que ejecutan la misma operación en el mismo instante, y
 * comprueban que los candados de los servicios mantienen las reglas:
 *
 * - no se vende más stock del que hay (ni queda stock negativo);
 * - una cita no se cobra dos veces;
 * - un usuario no tiene dos cajas abiertas;
 * - los retiros simultáneos no superan el efectivo de la caja;
 * - ventas cruzadas de los mismos productos no fallan por interbloqueo.
 *
 * Solo se ejecutan si la conexión de pruebas es MariaDB/MySQL; con SQLite se
 * omiten. Para correrlas (base desechable, nunca la de producción):
 *
 *   DB_CONNECTION=mariadb DB_HOST=127.0.0.1 DB_PORT=3307 \
 *   DB_DATABASE=patitas_concurrencia DB_USERNAME=root DB_PASSWORD=... \
 *   php artisan test --group=concurrencia-mariadb
 */

use App\Models\Caja;
use App\Models\LoteInventario;
use App\Models\MovimientoCaja;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalleLote;
use App\Services\CajaService;
use Database\Factories\CitaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

uses(TestCase::class, DatabaseTruncation::class)->group('concurrencia-mariadb');

beforeEach(function (): void {
    if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
        $this->markTestSkipped('Requiere una base MariaDB/MySQL real (véase el encabezado del archivo).');
    }
});

/**
 * Segundos que se dejan para que todos los procesos arranquen Laravel antes
 * del instante común de inicio.
 */
const CONCURRENCIA_MARGEN_ARRANQUE = 4.0;

/**
 * Ejecuta las tareas en procesos simultáneos y devuelve sus resultados en el
 * mismo orden.
 *
 * @param  list<array<string, mixed>>  $tareas
 * @return list<array<string, mixed>>
 */
function concurrenciaEjecutar(array $tareas): array
{
    $conexion = config('database.connections.'.config('database.default'));
    $entorno = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => config('database.default'),
        'DB_HOST' => (string) $conexion['host'],
        'DB_PORT' => (string) $conexion['port'],
        'DB_DATABASE' => (string) $conexion['database'],
        'DB_USERNAME' => (string) $conexion['username'],
        'DB_PASSWORD' => (string) $conexion['password'],
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ];
    $inicio = microtime(true) + CONCURRENCIA_MARGEN_ARRANQUE;
    $trabajador = __DIR__.'/trabajador.php';

    $resultados = Process::pool(function (Pool $pool) use ($tareas, $entorno, $inicio, $trabajador): void {
        foreach ($tareas as $indice => $tarea) {
            $carga = base64_encode(json_encode([...$tarea, 'inicio' => $inicio], JSON_THROW_ON_ERROR));
            $pool->as((string) $indice)->env($entorno)->timeout(120)->command([PHP_BINARY, $trabajador, $carga]);
        }
    })->start()->wait();

    return array_map(function (int $indice) use ($resultados): array {
        $proceso = $resultados[(string) $indice];
        $salida = json_decode(trim($proceso->output()), true);

        expect($salida)->toBeArray("El trabajador {$indice} no devolvió JSON. Salida: {$proceso->output()} Error: {$proceso->errorOutput()}");

        return $salida;
    }, array_keys($tareas));
}

/**
 * Comprueba que ningún trabajador terminó con un error inesperado (todo lo
 * que no sea éxito o un rechazo de validación) y devuelve cuántos tuvieron éxito.
 *
 * @param  list<array<string, mixed>>  $resultados
 */
function concurrenciaExitos(array $resultados): int
{
    foreach ($resultados as $indice => $resultado) {
        expect($resultado['ok'] || ($resultado['tipo'] ?? null) === 'validacion')
            ->toBeTrue("El trabajador {$indice} falló con ".($resultado['tipo'] ?? '?').': '.($resultado['mensaje'] ?? ''));
    }

    return count(array_filter($resultados, fn (array $resultado): bool => $resultado['ok']));
}

/**
 * Recepcionistas, cada una con su caja abierta.
 *
 * @return list<User>
 */
function concurrenciaCajeros(int $cantidad): array
{
    return array_map(function (): User {
        $usuario = UserFactory::new()->recepcionista()->create();
        app(CajaService::class)->abrir($usuario, '100.00');

        return $usuario;
    }, range(1, $cantidad));
}

it('no vende más unidades de las que hay en el lote', function (): void {
    $producto = ProductoFactory::new()->conStock(5)->create(['precio_venta' => '80.00']);
    $cajeros = concurrenciaCajeros(8);

    $resultados = concurrenciaEjecutar(array_map(fn (User $cajero): array => [
        'operacion' => 'vender',
        'usuario_id' => $cajero->id,
        'datos' => [
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '80.00']],
        ],
    ], $cajeros));

    $lote = LoteInventario::query()->where('producto_id', $producto->id)->sole();

    expect(concurrenciaExitos($resultados))->toBe(5)
        ->and(Venta::query()->count())->toBe(5)
        ->and((float) $lote->cantidad_disponible)->toBe(0.0)
        ->and((float) VentaDetalleLote::query()->sum('cantidad'))->toBe(5.0);
});

it('cobra una sola vez la misma cita desde cajas distintas', function (): void {
    $servicio = ServicioFactory::new()->create(['precio' => '300.00']);
    $cita = CitaFactory::new()->completada()->create();
    $cita->servicios()->attach($servicio->id, ['precio' => '250.00', 'duracion_minutos' => 30]);
    $cajeros = concurrenciaCajeros(5);

    $resultados = concurrenciaEjecutar(array_map(fn (User $cajero): array => [
        'operacion' => 'vender',
        'usuario_id' => $cajero->id,
        'datos' => [
            'cita_id' => $cita->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'tarjeta', 'monto' => '250.00']],
        ],
    ], $cajeros));

    expect(concurrenciaExitos($resultados))->toBe(1)
        ->and(Venta::query()->where('cita_id', $cita->id)->count())->toBe(1);
});

it('no deja que un usuario abra dos cajas al mismo tiempo', function (): void {
    $usuario = UserFactory::new()->recepcionista()->create();

    $resultados = concurrenciaEjecutar(array_fill(0, 6, [
        'operacion' => 'abrir_caja',
        'usuario_id' => $usuario->id,
        'monto' => '100.00',
    ]));

    expect(concurrenciaExitos($resultados))->toBe(1)
        ->and(Caja::query()->where('usuario_id', $usuario->id)->where('estado', 'abierta')->count())->toBe(1);
});

it('no permite que retiros simultáneos superen el efectivo de la caja', function (): void {
    $administrador = UserFactory::new()->administrador()->create();
    $caja = app(CajaService::class)->abrir($administrador, '100.00');

    $resultados = concurrenciaEjecutar(array_fill(0, 5, [
        'operacion' => 'retirar',
        'usuario_id' => $administrador->id,
        'caja_id' => $caja->id,
        'monto' => '40.00',
    ]));

    expect(concurrenciaExitos($resultados))->toBe(2)
        ->and((float) MovimientoCaja::query()->where('caja_id', $caja->id)->where('tipo', 'retiro')->sum('monto'))->toBe(80.0);
});

it('registra sin interbloqueos ventas cruzadas de los mismos productos', function (): void {
    /** @var list<Producto> $productos */
    $productos = [
        ProductoFactory::new()->conStock(50)->create(['precio_venta' => '10.00']),
        ProductoFactory::new()->conStock(50)->create(['precio_venta' => '10.00']),
    ];
    $cajeros = concurrenciaCajeros(8);

    $resultados = concurrenciaEjecutar(array_map(function (int $indice) use ($cajeros, $productos): array {
        $orden = $indice % 2 === 0 ? $productos : array_reverse($productos);

        return [
            'operacion' => 'vender',
            'usuario_id' => $cajeros[$indice]->id,
            'datos' => [
                'productos' => array_map(fn (Producto $producto): array => ['producto_id' => $producto->id, 'cantidad' => '1'], $orden),
                'pagos' => [['metodo' => 'efectivo', 'monto' => '20.00']],
            ],
        ];
    }, array_keys($cajeros)));

    expect(concurrenciaExitos($resultados))->toBe(8);

    foreach ($productos as $producto) {
        expect((float) LoteInventario::query()->where('producto_id', $producto->id)->sole()->cantidad_disponible)->toBe(42.0);
    }
});
