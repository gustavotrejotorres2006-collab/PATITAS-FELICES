<?php

/**
 * Compras de varias líneas, listado y detalle (Etapa 6, funcionalidad 2).
 *
 * - Solo el Administrador accede a listar, ver, registrar y recibir compras.
 * - Cada línea crea detalle, lote y movimiento; el total lo calcula el servidor.
 * - Una línea inválida revierte toda la compra y el error conserva su índice.
 * - Proveedor o producto inactivo, más de 25 líneas: rechazados.
 * - Un producto puede repetirse en varias líneas (lotes distintos).
 * - Las filas vacías se descartan y `old()` repuebla todas las líneas.
 * - Auditoría `compra_recibida` con folio, total y líneas, sin datos del proveedor.
 */

use App\Models\Auditoria;
use App\Models\Compra;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-28 10:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

function compraGestionAdministrador(): User
{
    return UserFactory::new()->administrador()->create();
}

/**
 * @param  array<string, mixed>  $atributos
 */
function compraGestionProveedor(array $atributos = []): Proveedor
{
    return Proveedor::query()->create([
        'nombre' => 'Distribuidora Central',
        'telefono' => '5550001111',
        'email' => 'contacto@central.test',
        'estado' => 'activo',
        ...$atributos,
    ]);
}

/**
 * Línea válida de compra para el producto indicado.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function compraGestionLinea(Producto $producto, array $cambios = []): array
{
    return [
        'producto_id' => $producto->id,
        'cantidad' => '2',
        'costo_unitario' => '10',
        'numero_lote' => null,
        'fecha_caducidad' => null,
        ...$cambios,
    ];
}

/**
 * Compra recibida directamente con el servicio en la fecha indicada.
 */
function compraGestionRecibida(User $usuario, string $fecha, ?Proveedor $proveedor = null, ?Producto $producto = null): Compra
{
    return app(InventarioService::class)->receivePurchase(
        ['fecha' => $fecha, 'proveedor_id' => $proveedor?->id],
        [compraGestionLinea($producto ?? ProductoFactory::new()->create())],
        $usuario,
    );
}

it('rechaza a Recepcionista y Veterinario en las rutas de compras', function (string $rol, string $metodo, string $ruta): void {
    $administrador = compraGestionAdministrador();
    $producto = ProductoFactory::new()->create();
    $compra = compraGestionRecibida($administrador, '2026-11-20', producto: $producto);
    $url = $ruta === 'portal.inventario.compras.show' ? route($ruta, $compra) : route($ruta);

    $this->actingAs(UserFactory::new()->conRol($rol)->create())
        ->{$metodo}($url, $metodo === 'get' ? [] : [
            'fecha' => '2026-11-28',
            'detalles' => [compraGestionLinea($producto)],
        ])
        ->assertForbidden();

    expect(Compra::query()->count())->toBe(1)
        ->and(LoteInventario::query()->count())->toBe(1);
})->with(['Recepcionista', 'Veterinario'])->with([
    'index' => ['get', 'portal.inventario.compras.index'],
    'create' => ['get', 'portal.inventario.compras.create'],
    'store' => ['post', 'portal.inventario.compras.store'],
    'show' => ['get', 'portal.inventario.compras.show'],
]);

describe('recepción', function (): void {
    it('recibe tres líneas creando tres lotes y tres movimientos con el total calculado en el servidor', function (): void {
        $administrador = compraGestionAdministrador();
        $proveedor = compraGestionProveedor();
        [$a, $b, $c] = [ProductoFactory::new()->create(), ProductoFactory::new()->manejaLote()->create(), ProductoFactory::new()->manejaCaducidad()->create()];

        $respuesta = $this->actingAs($administrador)
            ->post(route('portal.inventario.compras.store'), [
                'proveedor_id' => $proveedor->id,
                'folio_proveedor' => 'FAC-778',
                'fecha' => '2026-11-28',
                'subtotal' => '1',
                'total' => '1',
                'detalles' => [
                    compraGestionLinea($a, ['cantidad' => '3', 'costo_unitario' => '1.5']),
                    compraGestionLinea($b, ['cantidad' => '2.5', 'costo_unitario' => '4.33333', 'numero_lote' => 'L-B']),
                    compraGestionLinea($c, ['cantidad' => '1', 'costo_unitario' => '100', 'fecha_caducidad' => '2027-05-01']),
                ],
            ])
            ->assertSessionHasErrors('detalles.1.costo_unitario');

        expect(Compra::query()->count())->toBe(0);

        $respuesta = $this->actingAs($administrador)
            ->post(route('portal.inventario.compras.store'), [
                'proveedor_id' => $proveedor->id,
                'folio_proveedor' => 'FAC-778',
                'fecha' => '2026-11-28',
                'total' => '1',
                'detalles' => [
                    compraGestionLinea($a, ['cantidad' => '3', 'costo_unitario' => '1.5']),
                    compraGestionLinea($b, ['cantidad' => '2.5', 'costo_unitario' => '4.3333', 'numero_lote' => 'L-B']),
                    compraGestionLinea($c, ['cantidad' => '1', 'costo_unitario' => '100', 'fecha_caducidad' => '2027-05-01']),
                ],
            ])
            ->assertSessionHasNoErrors();

        $compra = Compra::query()->with('detalles')->sole();
        $respuesta->assertRedirect(route('portal.inventario.compras.show', $compra));

        expect($compra->total)->toBe('115.33')
            ->and($compra->subtotal)->toBe('115.33')
            ->and($compra->proveedor_id)->toBe($proveedor->id)
            ->and($compra->detalles->pluck('producto_id')->all())->toBe([$a->id, $b->id, $c->id])
            ->and($compra->detalles->pluck('subtotal')->all())->toBe(['4.50', '10.83', '100.00'])
            ->and(LoteInventario::query()->count())->toBe(3)
            ->and(MovimientoInventario::query()->where('tipo', 'entrada')->where('referencia_id', $compra->id)->where('referencia_tipo', Compra::class)->count())->toBe(3)
            ->and(LoteInventario::query()->where('producto_id', $b->id)->value('numero_lote'))->toBe('L-B');
    });

    it('revierte toda la compra si falla la tercera línea y conserva su índice en el error', function (): void {
        $administrador = compraGestionAdministrador();
        $conLote = ProductoFactory::new()->manejaLote()->create();
        [$a, $b] = [ProductoFactory::new()->create(), ProductoFactory::new()->create()];

        $this->actingAs($administrador)
            ->from(route('portal.inventario.compras.create'))
            ->post(route('portal.inventario.compras.store'), [
                'fecha' => '2026-11-28',
                'detalles' => [
                    compraGestionLinea($a),
                    compraGestionLinea($b),
                    compraGestionLinea($conLote),
                ],
            ])
            ->assertRedirect(route('portal.inventario.compras.create'))
            ->assertSessionHasErrors(['detalles.2.numero_lote' => 'El número de lote es obligatorio para este producto.']);

        expect(Compra::query()->count())->toBe(0)
            ->and(LoteInventario::query()->count())->toBe(0)
            ->and(MovimientoInventario::query()->count())->toBe(0)
            ->and(Auditoria::query()->where('accion', 'compra_recibida')->count())->toBe(0);
    });

    it('conserva el índice original del error aunque los productos se bloqueen en otro orden', function (): void {
        $usuario = compraGestionAdministrador();
        $conCaducidad = ProductoFactory::new()->manejaCaducidad()->create();
        $otro = ProductoFactory::new()->create();

        expect($conCaducidad->id)->toBeLessThan($otro->id);

        try {
            app(InventarioService::class)->receivePurchase(['fecha' => '2026-11-28'], [
                compraGestionLinea($otro),
                compraGestionLinea($conCaducidad),
            ], $usuario);
            $this->fail('Se esperaba una ValidationException.');
        } catch (ValidationException $exception) {
            expect(array_keys($exception->errors()))->toBe(['detalles.1.fecha_caducidad']);
        }

        expect(Compra::query()->count())->toBe(0);
    });

    it('rechaza un proveedor o un producto inactivo', function (Closure $datos, string $campo): void {
        $this->actingAs(compraGestionAdministrador())
            ->post(route('portal.inventario.compras.store'), ['fecha' => '2026-11-28', ...$datos()])
            ->assertSessionHasErrors($campo);

        expect(Compra::query()->count())->toBe(0)
            ->and(LoteInventario::query()->count())->toBe(0);
    })->with([
        'proveedor inactivo' => [fn (): array => [
            'proveedor_id' => compraGestionProveedor(['estado' => 'inactivo'])->id,
            'detalles' => [compraGestionLinea(ProductoFactory::new()->create())],
        ], 'proveedor_id'],
        'producto inactivo en la segunda línea' => [fn (): array => [
            'detalles' => [
                compraGestionLinea(ProductoFactory::new()->create()),
                compraGestionLinea(ProductoFactory::new()->inactivo()->create()),
            ],
        ], 'detalles.1.producto_id'],
    ]);

    it('acepta 100 líneas y rechaza 101 en la petición y en el servicio', function (): void {
        $administrador = compraGestionAdministrador();
        $producto = ProductoFactory::new()->create();
        $lineas = array_fill(0, 101, compraGestionLinea($producto));

        $this->actingAs($administrador)
            ->post(route('portal.inventario.compras.store'), ['fecha' => '2026-11-28', 'detalles' => $lineas])
            ->assertSessionHasErrors(['detalles' => 'Una compra admite como máximo 100 líneas.']);

        expect(fn () => app(InventarioService::class)->receivePurchase(['fecha' => '2026-11-28'], $lineas, $administrador))
            ->toThrow(ValidationException::class);

        expect(Compra::query()->count())->toBe(0);

        $this->actingAs($administrador)
            ->post(route('portal.inventario.compras.store'), ['fecha' => '2026-11-28', 'detalles' => array_slice($lineas, 0, 100)])
            ->assertSessionHasNoErrors();

        expect(Compra::query()->sole()->detalles()->count())->toBe(100)
            ->and(LoteInventario::query()->count())->toBe(100);
    });

    it('permite repetir un producto en varias líneas creando un lote por línea', function (): void {
        $producto = ProductoFactory::new()->manejaLote()->manejaCaducidad()->create();

        $this->actingAs(compraGestionAdministrador())
            ->post(route('portal.inventario.compras.store'), [
                'fecha' => '2026-11-28',
                'detalles' => [
                    compraGestionLinea($producto, ['numero_lote' => 'L-1', 'fecha_caducidad' => '2027-01-01']),
                    compraGestionLinea($producto, ['numero_lote' => 'L-2', 'fecha_caducidad' => '2027-06-01', 'cantidad' => '5']),
                ],
            ])
            ->assertSessionHasNoErrors();

        expect(LoteInventario::query()->where('producto_id', $producto->id)->orderBy('id')->pluck('numero_lote')->all())->toBe(['L-1', 'L-2'])
            ->and((float) $producto->lotes()->sum('cantidad_disponible'))->toBe(7.0)
            ->and(Compra::query()->sole()->total)->toBe('70.00');
    });

    it('descarta las filas vacías y renumera las líneas', function (): void {
        $producto = ProductoFactory::new()->create();

        $this->actingAs(compraGestionAdministrador())
            ->post(route('portal.inventario.compras.store'), [
                'fecha' => '2026-11-28',
                'detalles' => [
                    ['producto_id' => '', 'cantidad' => '', 'costo_unitario' => '', 'numero_lote' => '', 'fecha_caducidad' => ''],
                    compraGestionLinea($producto),
                    ['producto_id' => '', 'cantidad' => '', 'costo_unitario' => ''],
                ],
            ])
            ->assertSessionHasNoErrors();

        expect(Compra::query()->withCount('detalles')->sole()->detalles_count)->toBe(1);
    });

    it('exige al menos una línea con datos', function (): void {
        $this->actingAs(compraGestionAdministrador())
            ->post(route('portal.inventario.compras.store'), [
                'fecha' => '2026-11-28',
                'detalles' => [['producto_id' => '', 'cantidad' => '']],
            ])
            ->assertSessionHasErrors(['detalles' => 'Agrega al menos una línea a la compra.']);
    });

    it('repuebla todas las líneas tras un error de validación', function (): void {
        [$a, $b] = [ProductoFactory::new()->create(), ProductoFactory::new()->create()];

        $this->actingAs(compraGestionAdministrador())
            ->from(route('portal.inventario.compras.create'))
            ->followingRedirects()
            ->post(route('portal.inventario.compras.store'), [
                'fecha' => '2026-11-28',
                'detalles' => [
                    compraGestionLinea($a, ['cantidad' => '7.5', 'numero_lote' => 'PRIMERA']),
                    compraGestionLinea($b, ['cantidad' => '0', 'numero_lote' => 'SEGUNDA']),
                ],
            ])
            ->assertOk()
            ->assertSee('name="detalles[0][numero_lote]" value="PRIMERA"', false)
            ->assertSee('name="detalles[1][numero_lote]" value="SEGUNDA"', false)
            ->assertSee('value="7.5"', false)
            ->assertSee('La cantidad de la línea 2 debe ser mayor que cero.');
    });

    it('audita la compra con folio, total y número de líneas sin datos del proveedor', function (): void {
        $administrador = compraGestionAdministrador();
        $proveedor = compraGestionProveedor();
        [$a, $b] = [ProductoFactory::new()->create(), ProductoFactory::new()->create()];

        $this->actingAs($administrador)
            ->post(route('portal.inventario.compras.store'), [
                'proveedor_id' => $proveedor->id,
                'fecha' => '2026-11-28',
                'observaciones' => 'Entrega parcial confidencial',
                'detalles' => [compraGestionLinea($a), compraGestionLinea($b, ['costo_unitario' => '2.255'])],
            ])
            ->assertSessionHasNoErrors();

        $compra = Compra::query()->sole();
        $auditoria = Auditoria::query()->where('accion', 'compra_recibida')->sole();

        expect($auditoria->only(['entidad', 'entidad_id', 'user_id', 'datos_anteriores', 'datos_nuevos']))->toBe([
            'entidad' => 'compra',
            'entidad_id' => $compra->id,
            'user_id' => $administrador->id,
            'datos_anteriores' => null,
            'datos_nuevos' => ['folio' => $compra->folio, 'total' => '24.51', 'lineas' => 2],
        ])
            ->and($auditoria->ip)->not->toBeNull()
            ->and(json_encode($auditoria->datos_nuevos))
            ->not->toContain('Distribuidora')
            ->not->toContain('contacto@central.test')
            ->not->toContain('5550001111')
            ->not->toContain('confidencial');
    });
});

describe('listado y detalle', function (): void {
    it('lista las compras de la más reciente a la más antigua y pagina de 15 en 15', function (): void {
        $administrador = compraGestionAdministrador();
        $producto = ProductoFactory::new()->create();

        foreach (range(1, 17) as $dia) {
            compraGestionRecibida($administrador, sprintf('2026-11-%02d', $dia), producto: $producto);
        }

        $primera = $this->actingAs($administrador)
            ->get(route('portal.inventario.compras.index'))
            ->assertOk();
        $compras = $primera->viewData('compras');

        expect($compras->total())->toBe(17)
            ->and($compras->count())->toBe(15)
            ->and($compras->first()->fecha->toDateString())->toBe('2026-11-17');

        $segunda = $this->actingAs($administrador)
            ->get(route('portal.inventario.compras.index', ['page' => 2]))
            ->assertOk();

        expect($segunda->viewData('compras')->pluck('fecha')->map->toDateString()->all())->toBe(['2026-11-02', '2026-11-01']);
    });

    it('filtra por proveedor y por un rango de fechas que incluye el día final', function (): void {
        $administrador = compraGestionAdministrador();
        $norte = compraGestionProveedor(['nombre' => 'Proveedor Norte']);
        $sur = compraGestionProveedor(['nombre' => 'Proveedor Sur', 'estado' => 'inactivo']);
        $antes = compraGestionRecibida($administrador, '2026-10-31', $norte);
        $inicio = compraGestionRecibida($administrador, '2026-11-01', $norte);
        $fin = compraGestionRecibida($administrador, '2026-11-05', $norte);
        $despues = compraGestionRecibida($administrador, '2026-11-06', $norte);
        $deSur = compraGestionRecibida($administrador, '2026-11-03');
        $deSur->update(['proveedor_id' => $sur->id]);

        $respuesta = $this->actingAs($administrador)
            ->get(route('portal.inventario.compras.index', ['proveedor_id' => $norte->id, 'desde' => '2026-11-01', 'hasta' => '2026-11-05']))
            ->assertOk()
            ->assertSee($inicio->folio)
            ->assertSee($fin->folio)
            ->assertDontSee($antes->folio)
            ->assertDontSee($despues->folio)
            ->assertDontSee($deSur->folio);

        expect($respuesta->viewData('compras')->pluck('id')->all())->toBe([$fin->id, $inicio->id])
            ->and($respuesta->viewData('compras')->nextPageUrl())->toBeNull();

        $this->actingAs($administrador)
            ->get(route('portal.inventario.compras.index', ['proveedor_id' => $sur->id]))
            ->assertOk()
            ->assertSee($deSur->folio)
            ->assertSee('Proveedor Sur (inactivo)');
    });

    it('valida los filtros del listado', function (array $filtro, string $campo): void {
        $this->actingAs(compraGestionAdministrador())
            ->get(route('portal.inventario.compras.index', $filtro))
            ->assertSessionHasErrors($campo);
    })->with([
        'hasta anterior a desde' => [['desde' => '2026-11-10', 'hasta' => '2026-11-09'], 'hasta'],
        'fecha con otro formato' => [['desde' => '10/11/2026'], 'desde'],
        'proveedor no numérico' => [['proveedor_id' => 'abc'], 'proveedor_id'],
    ]);

    it('muestra el detalle con sus líneas, lotes y totales', function (): void {
        $administrador = compraGestionAdministrador();
        $proveedor = compraGestionProveedor(['nombre' => 'Proveedor Detalle']);
        $producto = ProductoFactory::new()->manejaLote()->create(['nombre' => 'Vacuna múltiple']);
        $otro = ProductoFactory::new()->create(['nombre' => 'Gasas']);
        $compra = app(InventarioService::class)->receivePurchase(['fecha' => '2026-11-27', 'proveedor_id' => $proveedor->id, 'folio_proveedor' => 'F-55'], [
            compraGestionLinea($producto, ['numero_lote' => 'VM-01', 'cantidad' => '4', 'costo_unitario' => '25']),
            compraGestionLinea($otro, ['cantidad' => '10', 'costo_unitario' => '0.5']),
        ], $administrador);

        $this->actingAs($administrador)
            ->get(route('portal.inventario.compras.show', $compra))
            ->assertOk()
            ->assertSee($compra->folio)
            ->assertSee('Proveedor Detalle')
            ->assertSee('F-55')
            ->assertSeeInOrder(['Vacuna múltiple', '4', '$25.00', '$100.00', 'VM-01'])
            ->assertSeeInOrder(['Gasas', '10', '$0.50', '$5.00'])
            ->assertSee('$105.00');
    });

    it('enlaza el registro y el listado de compras desde el panel de inventario', function (): void {
        $this->actingAs(compraGestionAdministrador())
            ->get(route('portal.inventario.index'))
            ->assertOk()
            ->assertSee(route('portal.inventario.compras.create'), false)
            ->assertSee(route('portal.inventario.compras.index'), false);
    });
});
