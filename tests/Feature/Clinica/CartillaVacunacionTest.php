<?php

/**
 * Cartilla de vacunación por mascota (P-20).
 *
 * - El formulario de atención solo ofrece las vacunas de la especie de la
 *   mascota o sin especie, y `store()` rechaza una vacuna de otra especie
 *   aunque la solicitud se manipule.
 * - La vacunación toma la fecha de la atención y calcula la próxima dosis con
 *   `intervalo_refuerzo_dias` (nula sin intervalo).
 * - La ficha de la mascota muestra el historial y las próximas dosis.
 */

use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Vacunacion;
use App\Services\ClinicaService;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:30:00'));
});

/**
 * Crea una vacuna activa del catálogo vinculada a un producto con existencias.
 */
function cartillaVacuna(string $nombre, ?string $especie, ?int $intervalo = null): CatalogoVacuna
{
    $producto = ProductoFactory::new()->conStock(5)->create(['nombre' => 'Producto '.$nombre]);

    return CatalogoVacuna::query()->create([
        'nombre' => $nombre,
        'especie' => $especie,
        'activo' => true,
        'producto_id' => $producto->id,
        'intervalo_refuerzo_dias' => $intervalo,
    ]);
}

/**
 * Cita en curso de una mascota de la especie indicada.
 */
function cartillaCita(string $especie = 'perro'): Cita
{
    $mascota = MascotaFactory::new()->conPropietario()->create(['especie' => $especie]);

    return CitaFactory::new()->enCurso()->create(['mascota_id' => $mascota->id]);
}

/**
 * Envía el registro de la atención de la cita con las vacunas indicadas.
 *
 * @param  list<int>  $vacunas
 */
function cartillaRegistrar(Cita $cita, array $vacunas, string $fecha = '2026-12-01T09:15'): TestResponse
{
    return test()->actingAs($cita->profesional->user)
        ->from(route('portal.atenciones.create', $cita))
        ->post(route('portal.atenciones.store', $cita), [
            'fecha_atencion' => $fecha,
            'diagnostico' => 'Paciente sano.',
            'nota' => 'Aplicación de vacunas.',
            'vacunas_aplicadas' => $vacunas,
        ]);
}

/**
 * Registra una vacunación de la mascota sin pasar por el inventario.
 */
function cartillaAplicar(Mascota $mascota, CatalogoVacuna $vacuna, string $fecha, ?string $proxima): Vacunacion
{
    return Vacunacion::query()->create([
        'mascota_id' => $mascota->id,
        'vacuna_id' => $vacuna->id,
        'fecha_aplicacion' => $fecha,
        'proxima_fecha' => $proxima,
    ]);
}

describe('vacunas por especie', function (): void {
    it('ofrece al gato solo las vacunas felinas y las de todas las especies', function (): void {
        $cita = cartillaCita('gato');
        cartillaVacuna('Rabia canina', 'perro');
        cartillaVacuna('Triple felina', 'Gato ');
        cartillaVacuna('Universal', null);

        $this->actingAs($cita->profesional->user)
            ->get(route('portal.atenciones.create', $cita))
            ->assertOk()
            ->assertSee('Triple felina')
            ->assertSee('Universal')
            ->assertDontSee('Rabia canina');
    });

    it('rechaza aplicar al gato una vacuna canina enviada manipulando el formulario', function (): void {
        $cita = cartillaCita('gato');
        $canina = cartillaVacuna('Rabia canina', 'perro');

        cartillaRegistrar($cita, [$canina->id])
            ->assertRedirect(route('portal.atenciones.create', $cita))
            ->assertSessionHasErrors('vacunas_aplicadas.0');

        $this->assertDatabaseCount('atenciones', 0);
        $this->assertDatabaseCount('vacunaciones', 0);
        expect((float) $canina->producto->lotes()->first()->cantidad_disponible)->toBe(5.0);
    });

    it('permite aplicar a cualquier especie una vacuna sin especie', function (string $especie): void {
        $cita = cartillaCita($especie);
        $universal = cartillaVacuna('Universal', null);

        cartillaRegistrar($cita, [$universal->id])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vacunaciones', ['mascota_id' => $cita->mascota_id, 'vacuna_id' => $universal->id]);
    })->with(['perro', 'gato', 'conejo']);

    it('revalida la especie en el servicio si la vacuna cambió tras la validación', function (): void {
        $cita = cartillaCita('gato');
        $vacuna = cartillaVacuna('Triple felina', 'gato');
        $coleccion = CatalogoVacuna::query()->whereKey($vacuna->id)->get();
        $vacuna->update(['especie' => 'perro']);

        expect(fn () => app(ClinicaService::class)->recordAppointment(
            $cita,
            $cita->profesional,
            $cita->profesional->user,
            ['fecha_atencion' => '2026-12-02T10:00', 'diagnostico' => 'Sano', 'nota' => 'Nota', 'vacunas_aplicadas' => [$vacuna->id]],
            $coleccion,
            app(InventarioService::class),
        ))->toThrow(ValidationException::class, 'especie de la mascota');

        $this->assertDatabaseCount('atenciones', 0);
        $this->assertDatabaseCount('vacunaciones', 0);
    });
});

describe('fechas de la vacunación', function (): void {
    it('usa la fecha de la atención y calcula la próxima dosis con el intervalo', function (): void {
        $cita = cartillaCita();
        $rabia = cartillaVacuna('Rabia', 'perro', 365);
        $moquillo = cartillaVacuna('Moquillo', 'perro');

        cartillaRegistrar($cita, [$rabia->id, $moquillo->id], '2026-11-30T18:45')->assertSessionHasNoErrors();

        $conIntervalo = Vacunacion::query()->where('vacuna_id', $rabia->id)->sole();
        $sinIntervalo = Vacunacion::query()->where('vacuna_id', $moquillo->id)->sole();

        expect($conIntervalo->fecha_aplicacion->toDateString())->toBe('2026-11-30')
            ->and($conIntervalo->proxima_fecha->toDateString())->toBe('2027-11-30')
            ->and($sinIntervalo->fecha_aplicacion->toDateString())->toBe('2026-11-30')
            ->and($sinIntervalo->proxima_fecha)->toBeNull();
    });

    it('clasifica el refuerzo como vencido, próximo, vigente o sin fecha', function (?string $proxima, ?string $estado): void {
        $vacunacion = new Vacunacion(['proxima_fecha' => $proxima]);

        expect($vacunacion->estadoRefuerzo(CarbonImmutable::parse('2026-12-02')))->toBe($estado);
    })->with([
        'ayer' => ['2026-12-01', 'vencido'],
        'hoy' => ['2026-12-02', 'proximo'],
        'en 30 días' => ['2027-01-01', 'proximo'],
        'en 31 días' => ['2027-01-02', 'vigente'],
        'sin próxima fecha' => [null, null],
    ]);
});

describe('cartilla en la ficha de la mascota', function (): void {
    it('muestra el historial, las próximas dosis y las alergias activas', function (string $rol): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();
        $rabia = CatalogoVacuna::query()->create(['nombre' => 'Rabia', 'especie' => 'perro']);
        $parvo = CatalogoVacuna::query()->create(['nombre' => 'Parvovirus', 'especie' => 'perro']);
        cartillaAplicar($mascota, $rabia, '2025-11-01', '2026-11-01');
        cartillaAplicar($mascota, $parvo, '2026-11-20', '2026-12-10');
        $mascota->alergias()->create(['sustancia' => 'Penicilina', 'activa' => true]);
        $mascota->alergias()->create(['sustancia' => 'Polen inactivo', 'activa' => false]);

        $this->actingAs(UserFactory::new()->{$rol}()->create())
            ->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertSeeInOrder(['Cartilla de', 'Alergias activas', 'Penicilina', 'Próximas dosis', 'Rabia', 'Vencida', 'Parvovirus', 'Próxima', 'Historial de vacunación'])
            ->assertSee('Aplicada el 01/11/2025')
            ->assertSee('Aplicada el 20/11/2026')
            ->assertDontSee('Polen inactivo')
            ->assertDontSee('/desactivar"', false);
    })->with(['administrador', 'recepcionista']);

    it('toma como próxima dosis la aplicación más reciente de cada vacuna', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();
        $rabia = CatalogoVacuna::query()->create(['nombre' => 'Rabia', 'especie' => 'perro']);
        cartillaAplicar($mascota, $rabia, '2025-11-01', '2026-11-01');
        cartillaAplicar($mascota, $rabia, '2026-11-01', '2027-11-01');

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertSee('Refuerzo el 01/11/2027')
            ->assertDontSee('Refuerzo el 01/11/2026')
            ->assertDontSee('Vencida');
    });

    it('escapa el texto de vacunas y alergias', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();
        $vacuna = CatalogoVacuna::query()->create(['nombre' => '<script>alert("v")</script>']);
        cartillaAplicar($mascota, $vacuna, '2026-11-01', null);
        $mascota->alergias()->create([
            'sustancia' => '<img src=x onerror=alert(1)>',
            'reaccion' => '<b>roncha</b>',
            'activa' => true,
        ]);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertDontSee('<script>alert("v")</script>', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false)
            ->assertDontSee('<b>roncha</b>', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false);
    });

    it('muestra la cartilla en el expediente de la atención', function (): void {
        $atencion = AtencionFactory::new()->conNotaClinica()->conDiagnostico()->create();
        $vacuna = CatalogoVacuna::query()->create(['nombre' => 'Leptospirosis']);
        cartillaAplicar($atencion->mascota, $vacuna, '2026-10-01', '2026-12-20');

        $this->actingAs($atencion->profesional->user)
            ->get(route('portal.atenciones.show', $atencion))
            ->assertOk()
            ->assertSeeInOrder(['Cartilla de', 'Próximas dosis', 'Leptospirosis', 'Próxima', 'Historial de vacunación']);
    });
});

/**
 * Mascota con una alergia y una vacunación con textos únicos de detalle clínico.
 */
function cartillaConDetalle(): Mascota
{
    $mascota = MascotaFactory::new()->conPropietario()->create();
    $vacuna = CatalogoVacuna::query()->create(['nombre' => 'Rabia', 'especie' => 'perro']);
    Vacunacion::query()->create([
        'mascota_id' => $mascota->id,
        'vacuna_id' => $vacuna->id,
        'fecha_aplicacion' => '2026-11-20',
        'proxima_fecha' => '2026-12-10',
        'lote' => 'LOTE-UNICO-7781',
    ]);
    $mascota->alergias()->create([
        'sustancia' => 'Penicilina',
        'severidad' => 'grave',
        'reaccion' => 'Edema facial unico',
        'observaciones' => 'Observacion clinica unica',
        'activa' => true,
    ]);

    return $mascota;
}

describe('detalle clínico de la cartilla por rol', function (): void {
    it('oculta a la Recepcionista la reacción, las observaciones y el lote', function (): void {
        $mascota = cartillaConDetalle();

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertSee('Penicilina')
            ->assertSee('Grave')
            ->assertSeeInOrder(['Próximas dosis', 'Rabia', 'Refuerzo el 10/12/2026', 'Próxima'])
            ->assertSee('Aplicada el 20/11/2026')
            ->assertDontSee('Edema facial unico')
            ->assertDontSee('Observacion clinica unica')
            ->assertDontSee('LOTE-UNICO-7781');
    });

    it('muestra al Administrador la reacción, las observaciones y el lote', function (): void {
        $mascota = cartillaConDetalle();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertSee('Penicilina')
            ->assertSee('Edema facial unico')
            ->assertSee('Observacion clinica unica')
            ->assertSee('LOTE-UNICO-7781');
    });

    it('muestra al Veterinario el detalle completo en el expediente', function (): void {
        $atencion = AtencionFactory::new()->conNotaClinica()->conDiagnostico()->create();
        $atencion->mascota->alergias()->create([
            'sustancia' => 'Sulfas',
            'reaccion' => 'Edema facial unico',
            'activa' => true,
        ]);
        Vacunacion::query()->create([
            'mascota_id' => $atencion->mascota_id,
            'vacuna_id' => CatalogoVacuna::query()->create(['nombre' => 'Parvovirus'])->id,
            'fecha_aplicacion' => '2026-11-20',
            'lote' => 'LOTE-UNICO-7781',
        ]);

        $this->actingAs($atencion->profesional->user)
            ->get(route('portal.atenciones.show', $atencion))
            ->assertOk()
            ->assertSee('Edema facial unico')
            ->assertSee('LOTE-UNICO-7781');
    });
});
