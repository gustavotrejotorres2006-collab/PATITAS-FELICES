<?php

/**
 * Resumen del portal (`portal.dashboard`, solo Administrador): indicadores reales
 * de `ResumenPortalService` y agenda de hoy.
 *
 * - "Hoy" es el rango semiabierto [00:00 de hoy, 00:00 de mañana) en la zona
 *   horaria de la aplicación; las citas canceladas no cuentan ni se listan, las
 *   inasistencias sí (con la etiqueta «No asistió»).
 * - Pacientes activos: mascotas con `estado = activo` no eliminadas.
 * - Hospitalizados: hospitalizaciones con `estado = internada` (el alta deja `alta`).
 * - La agenda respeta el límite, precarga sus relaciones (sin N+1) y escapa los nombres.
 * - El resumen y la portada ya no muestran textos de plantilla ni el indicador «—».
 */

use App\Models\Hospitalizacion;
use App\Models\User;
use App\Services\ResumenPortalService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    $this->travelTo(CarbonImmutable::parse('2026-11-26 09:00:00'));
});

/**
 * Registra una hospitalización con el estado indicado sobre una cama ocupada.
 */
function resumenHospitalizacion(string $estado): Hospitalizacion
{
    $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->create();

    return Hospitalizacion::query()->create([
        'folio' => 'HOS-'.Str::upper((string) Str::ulid()),
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now()->subDay(),
        'ingresada_por' => $atencion->creado_por,
        'estado' => $estado,
        'alta_at' => $estado === 'alta' ? now() : null,
        'dada_por' => $estado === 'alta' ? $atencion->creado_por : null,
    ]);
}

/**
 * Número de consultas SQL que ejecuta una petición GET autenticada al resumen.
 *
 * Se autentica una instancia recién leída del usuario para que cada petición
 * cargue su rol y las mediciones sean comparables.
 */
function resumenConsultasDelDashboard(TestCase $test, User $usuario): int
{
    $usuarioFresco = $usuario->fresh();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $test->actingAs($usuarioFresco)->get(route('portal.dashboard'))->assertOk();
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $consultas;
}

it('cuenta solo las mascotas activas no eliminadas', function (): void {
    MascotaFactory::new()->count(2)->create();
    MascotaFactory::new()->inactivo()->create();
    MascotaFactory::new()->create()->delete();

    expect(app(ResumenPortalService::class)->pacientesActivos())->toBe(2);
});

it('cuenta las citas no canceladas que inician dentro del día de hoy', function (): void {
    CitaFactory::new()->programadaPara(today()->setTime(0, 0))->create();
    CitaFactory::new()->programadaPara(today()->setTime(23, 59), 1)->create();
    CitaFactory::new()->confirmada()->programadaPara(today()->setTime(12, 0))->create();
    CitaFactory::new()->cancelada()->programadaPara(today()->setTime(11, 0))->create();
    CitaFactory::new()->programadaPara(today()->addDay()->setTime(0, 0))->create();
    CitaFactory::new()->programadaPara(today()->subDay()->setTime(23, 59), 1)->create();

    expect(app(ResumenPortalService::class)->citasDeHoy())->toBe(3);
});

it('excluye de las citas de hoy las expiradas y las retenciones de pago vencidas', function (): void {
    CitaFactory::new()->programadaPara(today()->setTime(9, 0))->create();
    CitaFactory::new()->noAsistio()->programadaPara(today()->setTime(9, 30))->create();
    CitaFactory::new()->programadaPara(today()->setTime(10, 0))->create([
        'estado' => 'pendiente_pago',
        'retenida_hasta' => now()->addMinutes(15),
    ]);
    CitaFactory::new()->programadaPara(today()->setTime(11, 0))->create([
        'estado' => 'pendiente_pago',
        'retenida_hasta' => now()->subMinute(),
    ]);
    CitaFactory::new()->programadaPara(today()->setTime(12, 0))->create(['estado' => 'expirada']);

    $servicio = app(ResumenPortalService::class);

    expect($servicio->citasDeHoy())->toBe(3)
        ->and($servicio->agendaDeHoy()->map(fn ($cita): string => $cita->inicio->format('H:i'))->all())
        ->toBe(['09:00', '09:30', '10:00']);
});

it('cuenta solo las hospitalizaciones internadas, no las dadas de alta', function (): void {
    resumenHospitalizacion('internada');
    resumenHospitalizacion('alta');

    expect(app(ResumenPortalService::class)->hospitalizados())->toBe(1);
});

it('lista la agenda de hoy en orden cronológico, sin canceladas y acotada al límite', function (): void {
    foreach ([16, 9, 13] as $hora) {
        CitaFactory::new()->programadaPara(today()->setTime($hora, 0))->create();
    }
    CitaFactory::new()->cancelada()->programadaPara(today()->setTime(10, 0))->create();
    CitaFactory::new()->programadaPara(today()->addDay()->setTime(0, 0))->create();

    $servicio = app(ResumenPortalService::class);

    expect($servicio->agendaDeHoy()->map(fn ($cita): string => $cita->inicio->format('H:i'))->all())
        ->toBe(['09:00', '13:00', '16:00'])
        ->and($servicio->agendaDeHoy(2))->toHaveCount(2);
});

it('muestra los indicadores reales y la agenda de hoy al Administrador', function (): void {
    $propietario = PropietarioFactory::new()->create(['nombre' => '<b>Ana</b>', 'apellido' => 'Ruiz']);
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create(['nombre' => 'Firulais']);
    $cita = CitaFactory::new()->programadaPara(today()->setTime(10, 30))->create(['mascota_id' => $mascota->id]);
    $cita->load('profesional');
    CitaFactory::new()->programadaPara(today()->setTime(12, 0))->create();
    resumenHospitalizacion('internada');

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.dashboard'))
        ->assertOk()
        ->assertViewHas('pacientesActivos', 3)
        ->assertViewHas('citasDeHoy', 2)
        ->assertViewHas('hospitalizados', 1)
        ->assertSeeInOrder(['Pacientes activos', 'Citas de hoy', 'Pacientes hospitalizados', 'Alertas de inventario'])
        ->assertSeeInOrder(['10:30', 'Firulais', '&lt;b&gt;Ana&lt;/b&gt; Ruiz', e($cita->profesional->nombre)], false)
        ->assertDontSee('<b>Ana</b>', false)
        ->assertDontSee('No hay citas para hoy');
});

it('cuenta y lista las inasistencias de hoy con su etiqueta legible', function (): void {
    CitaFactory::new()->noAsistio()->programadaPara(today()->setTime(8, 0))->create();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.dashboard'))
        ->assertOk()
        ->assertViewHas('citasDeHoy', 1)
        ->assertSee('No asistió')
        ->assertDontSee('No_asistio');
});

it('muestra el estado vacío con enlace a la agenda del día cuando no hay citas hoy', function (): void {
    CitaFactory::new()->programadaPara(today()->addDay()->setTime(0, 0))->create();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.dashboard'))
        ->assertOk()
        ->assertViewHas('citasDeHoy', 0)
        ->assertSee('No hay citas para hoy')
        ->assertSee(route('portal.citas.index', ['fecha' => '2026-11-26']), false);
});

it('carga la agenda sin consultas adicionales por cita', function (): void {
    $administrador = UserFactory::new()->administrador()->create();
    CitaFactory::new()->count(2)->sequence(fn ($sequence): array => [
        'inicio' => today()->setTime(9 + $sequence->index, 0),
        'fin' => today()->setTime(9 + $sequence->index, 30),
    ])->create();

    $consultasConDosCitas = resumenConsultasDelDashboard($this, $administrador);

    CitaFactory::new()->count(4)->sequence(fn ($sequence): array => [
        'inicio' => today()->setTime(13 + $sequence->index, 0),
        'fin' => today()->setTime(13 + $sequence->index, 30),
    ])->create();

    expect(resumenConsultasDelDashboard($this, $administrador))->toBe($consultasConDosCitas);
});

it('niega el resumen a Recepcionista y Veterinario', function (string $rol): void {
    $this->actingAs(UserFactory::new()->conRol($rol)->create())
        ->get(route('portal.dashboard'))
        ->assertForbidden();
})->with(['Recepcionista', 'Veterinario']);

it('ya no muestra textos de plantilla ni el indicador vacío en el resumen ni en la portada', function (): void {
    $resumen = $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.dashboard'))
        ->assertOk();

    auth()->logout();
    $portada = $this->get(route('home'))->assertOk();

    foreach ([$resumen, $portada] as $respuesta) {
        $respuesta->assertDontSee('Conecta')
            ->assertDontSee('plantilla')
            ->assertDontSee('Personaliza')
            ->assertDontSee('—');
    }
});

it('pinta los valores finales de los contadores y el preloader sin depender del JavaScript', function (): void {
    MascotaFactory::new()->count(2)->create();

    $respuesta = $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.dashboard'))
        ->assertOk()
        ->assertSee('data-preloader-portal', false)
        ->assertSee('x-cascada', false)
        ->assertSee('x-contador data-contador="2"', false);

    // El script del <head> que decide el preloader lleva el nonce de la CSP (sin depender
    // de la sangría ni de los saltos de línea del layout).
    preg_match("/'nonce-([A-Za-z0-9]+)'/", $respuesta->headers->get('Content-Security-Policy'), $nonce);
    preg_match('/<script\b([^>]*)>(?:(?!<\/script>).)*?portal-preloader/s', $respuesta->getContent(), $scriptDelPreloader);

    expect($respuesta->getContent())->toMatch('/<p\s[^>]*data-contador="2"[^>]*>\s*2\s*<\/p>/')
        ->and($scriptDelPreloader)->not->toBeEmpty()
        ->and($scriptDelPreloader[1])->toContain('nonce="'.$nonce[1].'"');
});
