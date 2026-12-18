<?php

use App\Models\Alergia;
use App\Models\Atencion;
use App\Models\Auditoria;
use App\Models\BloqueoAgenda;
use App\Models\Caja;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Compra;
use App\Models\Desparasitacion;
use App\Models\Devolucion;
use App\Models\Hospitalizacion;
use App\Models\LoteInventario;
use App\Models\MovimientoCaja;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Reembolso;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vacunacion;
use App\Models\Venta;
use App\Services\CajaService;
use App\Services\CatalogoInicialService;
use App\Services\CitaService;
use App\Services\DatosDemostracionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Fija el reloj en un martes y carga el catálogo inicial, que es requisito
 * de la demostración.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Mail::fake();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 11:00:00'));
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-15 11:00:00'));
    app(CatalogoInicialService::class)->cargar();
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
});

it('carga una demostración completa con los services y sin crear usuarios', function (): void {
    User::factory()->administrador()->create();
    $recepcionista = User::factory()->recepcionista()->create();
    $veterinario = User::factory()->veterinario()->create(['name' => 'Daniela Fuentes']);
    $usuariosAntes = User::query()->count();

    $this->artisan('datos-demostracion:cargar')->assertSuccessful();

    expect(User::query()->count())->toBe($usuariosAntes);
    expect(Profesional::query()->where('user_id', $veterinario->id)->sole()->horarios()->count())->toBe(6);
    expect(Propietario::query()->whereNull('user_id')->count())->toBe(12);
    expect(Cita::query()->where('inicio', '<', now())->whereIn('estado', ['completada'])->count())->toBeGreaterThan(15);
    expect(Cita::query()->where('inicio', '>', now())->whereIn('estado', ['pendiente', 'confirmada'])->count())->toBeGreaterThan(8);
    expect(Cita::query()->where('estado', 'cancelada')->exists())->toBeTrue();
    expect(Cita::query()->where('estado', 'no_asistio')->exists())->toBeTrue();
    expect(Atencion::query()->where('estado', 'cerrada')->count())->toBeGreaterThan(15);
    expect(Vacunacion::query()->count())->toBeGreaterThan(5);
    expect(Cirugia::query()->where('estado', 'completada')->count())->toBe(1);
    expect(Cirugia::query()->where('estado', 'programada')->where('programada_at', '>', now())->count())->toBe(1);
    expect(Hospitalizacion::query()->where('estado', 'alta')->count())->toBe(1);
    expect(Hospitalizacion::query()->where('estado', 'internada')->count())->toBe(1);
    expect(Compra::query()->count())->toBe(3);

    expect(Caja::query()->where('estado', 'abierta')->exists())->toBeFalse();
    expect(Caja::query()->where('usuario_id', $recepcionista->id)->count())->toBeGreaterThan(10);
    Caja::query()->each(function (Caja $caja): void {
        expect((float) $caja->diferencia)->toBe(0.0);
        expect($caja->cerrada_at->lt(now()))->toBeTrue();
        expect(Venta::query()->where('caja_id', $caja->id)->exists())->toBeTrue();
    });
    expect(Venta::query()->where('fecha', '>', now())->exists())->toBeFalse();
    expect(LoteInventario::query()->where('cantidad_actual', '<', 0)->exists())->toBeFalse();

    expect(Propietario::query()->where('nombre', 'like', 'Ejemplo%')->exists())->toBeFalse();
    expect(Auditoria::query()->where('accion', 'datos_demostracion_cargados')->count())->toBe(1);
    Mail::assertNothingOutgoing();
});

it('es idempotente y no modifica registros existentes', function (): void {
    User::factory()->administrador()->create();
    User::factory()->veterinario()->create();
    User::factory()->veterinario()->create();
    $propietarioPrevio = Propietario::query()->create(['codigo' => 'P-PREVIO', 'nombre' => 'Previo', 'apellido' => 'Real', 'estado' => 'activo']);
    $actualizadoAntes = $propietarioPrevio->fresh()->updated_at;

    $this->artisan('datos-demostracion:cargar')->assertSuccessful();
    $citas = Cita::query()->count();
    $ventas = Venta::query()->count();

    $this->artisan('datos-demostracion:cargar')
        ->expectsOutputToContain('ya estaban cargados')
        ->assertSuccessful();

    expect(Cita::query()->count())->toBe($citas);
    expect(Venta::query()->count())->toBe($ventas);
    expect($propietarioPrevio->fresh()->updated_at->equalTo($actualizadoAntes))->toBeTrue();
    expect(now()->equalTo(CarbonImmutable::parse('2026-12-15 11:00:00')))->toBeTrue();
});

it('no usa la cuenta que ya tiene una caja abierta ni la cierra', function (): void {
    $administrador = User::factory()->administrador()->create();
    User::factory()->veterinario()->create();
    User::factory()->veterinario()->create();
    $cajaAbierta = app(CajaService::class)->abrir($administrador, '500.00');

    $this->artisan('datos-demostracion:cargar')
        ->expectsOutputToContain('caja abierta')
        ->assertFailed();

    expect($cajaAbierta->fresh()->estado)->toBe('abierta');
    expect(Cita::query()->exists())->toBeFalse();
    expect(Auditoria::query()->where('accion', 'datos_demostracion_cargados')->exists())->toBeFalse();
});

it('falla sin cambios si falta el catálogo inicial', function (): void {
    User::factory()->administrador()->create();
    Servicio::query()->where('codigo', 'SRV-HOS-001')->delete();

    $this->artisan('datos-demostracion:cargar')
        ->expectsOutputToContain('catalogo-inicial:cargar')
        ->assertFailed();

    expect(Propietario::query()->exists())->toBeFalse();
});

it('exige --force en producción', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('datos-demostracion:cargar')
        ->expectsOutputToContain('--force')
        ->assertFailed();

    expect(Propietario::query()->exists())->toBeFalse();
});

/**
 * Escenario del inventario de producción del 2026-12-17: un Veterinario con
 * ficha y sin horarios, una Recepcionista con caja abierta, cuentas de
 * cliente y una cita expirada. La carga debe funcionar a cualquier hora.
 */
it('funciona con los datos de producción a cualquier día y hora de ejecución', function (string $momento): void {
    $ahora = CarbonImmutable::parse($momento);
    CarbonImmutable::setTestNow($ahora);
    Carbon::setTestNow($ahora);

    User::factory()->superadministrador()->create();
    $administrador = User::factory()->administrador()->create();
    $recepcionista = User::factory()->recepcionista()->create();
    $veterinario = User::factory()->veterinario()->create(['name' => 'Daniela Fuentes']);
    User::factory()->propietario()->count(3)->create();
    $fichaPrevia = Profesional::query()->create(['user_id' => $veterinario->id, 'nombre' => 'Daniela', 'apellido' => 'Fuentes', 'estado' => 'activo']);
    $cajaPrevia = app(CajaService::class)->abrir($recepcionista, '500.00');

    $this->artisan('datos-demostracion:cargar')->assertSuccessful();

    expect(CarbonImmutable::now()->equalTo($ahora))->toBeTrue();
    expect($cajaPrevia->fresh()->estado)->toBe('abierta');
    expect(Caja::query()->where('estado', 'abierta')->pluck('id')->all())->toBe([$cajaPrevia->id]);
    expect(Caja::query()->whereKeyNot($cajaPrevia->id)->where('usuario_id', $administrador->id)->count())->toBeGreaterThan(10);
    expect(Profesional::query()->where('user_id', $veterinario->id)->sole()->id)->toBe($fichaPrevia->id);
    expect($fichaPrevia->horarios()->count())->toBe(6);
    expect(Cirugia::query()->where('estado', 'completada')->where('completada_at', '<', $ahora)->count())->toBe(1);
    expect(Cirugia::query()->where('estado', 'programada')->where('programada_at', '>', $ahora)->count())->toBe(1);
    expect(Hospitalizacion::query()->where('estado', 'internada')->where('ingresada_at', '<', $ahora)->count())->toBe(1);
    expect(Atencion::query()->where('fecha_atencion', '>', $ahora)->exists())->toBeFalse();
    expect(Venta::query()->where('fecha', '>', $ahora)->exists())->toBeFalse();
    expect(Cita::query()->where('inicio', '>', $ahora)->whereIn('estado', ['pendiente', 'confirmada'])->count())->toBeGreaterThanOrEqual(10);
    expect(Cita::query()->where('inicio', '>', $ahora)->whereNotIn('estado', ['pendiente', 'confirmada'])->exists())->toBeFalse();
})->with([
    'jueves 17 de diciembre de madrugada' => '2026-12-17 05:54:00',
    'jueves 17 de diciembre a mediodía' => '2026-12-17 12:30:00',
    'lunes temprano' => '2026-12-21 07:00:00',
    'sábado por la tarde' => '2027-01-02 15:45:00',
    'domingo por la noche' => '2027-01-10 23:30:00',
    'miércoles al cierre' => '2027-03-03 19:59:00',
]);

/**
 * Escenario de producción tras la primera carga: la caja 13 abierta es del
 * Superadministrador y el complemento se ejecuta días después de la carga.
 */
it('complementa la demostración sin tocar lo que no es de demostración', function (string $momentoCarga, string $momentoComplemento): void {
    $viajar = function (CarbonImmutable $momento): void {
        CarbonImmutable::setTestNow($momento);
        Carbon::setTestNow($momento);
    };
    $viajar(CarbonImmutable::parse($momentoCarga));

    $superadministrador = User::factory()->superadministrador()->create();
    User::factory()->administrador()->create();
    $recepcionista = User::factory()->recepcionista()->create();
    $veterinario = User::factory()->veterinario()->create(['name' => 'Daniela Fuentes']);
    Profesional::query()->create(['user_id' => $veterinario->id, 'nombre' => 'Daniela', 'apellido' => 'Fuentes', 'estado' => 'activo']);
    $cajaSuperadministrador = app(CajaService::class)->abrir($superadministrador, '300.00');
    $propietarioReal = Propietario::query()->create(['codigo' => 'P-REAL', 'nombre' => 'Cliente', 'apellido' => 'Real', 'telefono' => '5559990000', 'estado' => 'activo']);

    app(DatosDemostracionService::class)->cargar();
    $ventasAntes = Venta::query()->count();
    $cajasAntes = Caja::query()->pluck('id')->all();
    $actualizadoReal = $propietarioReal->fresh()->updated_at;

    $ahora = CarbonImmutable::parse($momentoComplemento);
    $viajar($ahora);

    $this->artisan('datos-demostracion:cargar')
        ->expectsOutputToContain('Complemento')
        ->assertSuccessful();

    expect(CarbonImmutable::now()->equalTo($ahora))->toBeTrue();
    expect(Alergia::query()->where('activa', true)->count())->toBe(2);
    expect(Desparasitacion::query()->count())->toBeGreaterThanOrEqual(3);
    expect(Desparasitacion::query()->whereNull('atencion_id')->exists())->toBeFalse();

    $movimientos = MovimientoCaja::query()->get();
    expect($movimientos->pluck('tipo')->sort()->values()->all())->toBe(['ingreso', 'retiro']);
    $cajaDelDia = Caja::query()->whereKey($movimientos->first()->caja_id)->sole();
    expect($cajaDelDia->usuario_id)->toBe($recepcionista->id);
    expect($cajaDelDia->estado)->toBe('cerrada');
    expect((float) $cajaDelDia->diferencia)->toBe(0.0);
    expect($cajaDelDia->cerrada_at->lt($ahora->startOfDay()))->toBeTrue();
    expect($cajasAntes)->not->toContain($cajaDelDia->id);

    $devolucion = Devolucion::query()->sole();
    expect($devolucion->fecha->lt($ahora))->toBeTrue();
    expect(Reembolso::query()->where('devolucion_id', $devolucion->id)->exists())->toBeTrue();
    expect(Venta::query()->whereKey($devolucion->venta_id)->value('estado'))->toBe('devuelta_parcial');
    expect(Venta::query()->count())->toBeGreaterThan($ventasAntes);

    $bloqueos = BloqueoAgenda::query()->get();
    expect($bloqueos)->toHaveCount(2);
    expect($bloqueos->filter(fn (BloqueoAgenda $bloqueo): bool => $bloqueo->fin->lt($ahora)))->toHaveCount(1);
    $futuro = $bloqueos->first(fn (BloqueoAgenda $bloqueo): bool => $bloqueo->inicio->gt($ahora));
    expect($futuro)->not->toBeNull();
    expect(Cita::query()->where('profesional_id', $futuro->profesional_id)->whereNotIn('estado', ['cancelada', 'no_asistio', 'expirada'])->where('inicio', '<', $futuro->fin)->where('fin', '>', $futuro->inicio)->exists())->toBeFalse();
    $huecos = app(CitaService::class)->horariosDisponibles(
        Profesional::query()->findOrFail($futuro->profesional_id),
        Servicio::query()->with('categoria')->where('codigo', 'SRV-CON-001')->get(),
        CarbonImmutable::instance($futuro->inicio)->startOfDay(),
    );
    expect($huecos['horarios'])->not->toBeEmpty();

    expect(Atencion::query()->where('fecha_atencion', '>', $ahora)->exists())->toBeFalse();
    expect(Venta::query()->where('fecha', '>', $ahora)->exists())->toBeFalse();
    expect($cajaSuperadministrador->fresh()->estado)->toBe('abierta');
    expect(Caja::query()->where('estado', 'abierta')->pluck('id')->all())->toBe([$cajaSuperadministrador->id]);
    expect($propietarioReal->fresh()->updated_at->equalTo($actualizadoReal))->toBeTrue();
    expect(Auditoria::query()->where('accion', 'datos_demostracion_complemento_cargado')->count())->toBe(1);

    $alergias = Alergia::query()->count();
    $this->artisan('datos-demostracion:cargar')
        ->expectsOutputToContain('ya estaban cargados')
        ->assertSuccessful();
    expect(Alergia::query()->count())->toBe($alergias);
})->with([
    'carga del 17 de diciembre y complemento el mismo día' => ['2026-12-17 06:10:00', '2026-12-17 13:00:00'],
    'complemento al día siguiente de madrugada' => ['2026-12-17 06:10:00', '2026-12-18 05:30:00'],
    'complemento en lunes temprano' => ['2026-12-17 06:10:00', '2026-12-21 07:15:00'],
    'complemento en domingo por la noche' => ['2027-01-05 10:00:00', '2027-01-10 23:30:00'],
    'complemento en sábado al mediodía' => ['2027-02-24 18:00:00', '2027-02-27 12:00:00'],
]);

it('carga la demostración y el complemento en una sola ejecución', function (): void {
    User::factory()->administrador()->create();
    User::factory()->veterinario()->create();
    User::factory()->veterinario()->create();

    $this->artisan('datos-demostracion:cargar')
        ->expectsOutputToContain('Carga de demostración')
        ->expectsOutputToContain('Complemento')
        ->assertSuccessful();

    expect(Auditoria::query()->whereIn('accion', ['datos_demostracion_cargados', 'datos_demostracion_complemento_cargado'])->count())->toBe(2);
    expect(Caja::query()->where('estado', 'abierta')->exists())->toBeFalse();
});
