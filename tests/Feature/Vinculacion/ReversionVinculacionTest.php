<?php

/**
 * Reversión auditada de la vinculación entre una ficha de propietario y una
 * cuenta de cliente (`portal.vinculaciones.revertir`), la pantalla de
 * vinculación con una vinculación activa y la conservación del historial
 * clínico y administrativo al vincular y al revertir.
 */

use App\Models\Atencion;
use App\Models\Auditoria;
use App\Models\Cirugia;
use App\Models\Hospitalizacion;
use App\Models\NotaClinica;
use App\Models\Propietario;
use App\Models\User;
use App\Models\VinculacionPropietario;
use App\Services\VinculacionPropietarioService;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Tablas cuyo contenido no debe cambiar al vincular ni al revertir.
 *
 * @var list<string>
 */
const REVERSION_TABLAS_HISTORIAL = [
    'mascotas',
    'mascota_propietario',
    'citas',
    'atenciones',
    'notas_clinicas',
    'atencion_diagnosticos',
    'vacunaciones',
    'cirugias',
    'hospitalizaciones',
    'monitoreos_hospitalarios',
    'cajas',
    'ventas',
    'pagos',
];

beforeEach(function (): void {
    $this->administrador = UserFactory::new()->administrador()->create();
    $this->cuenta = UserFactory::new()->conRol('Propietario')->create(['email' => 'cliente@example.com']);
    $this->propietario = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);
});

/**
 * Vincula la ficha con la cuenta por correo coincidente mediante el servicio.
 */
function reversionVincular(Propietario $propietario, User $cuenta, User $administrador): VinculacionPropietario
{
    return app(VinculacionPropietarioService::class)->vincular(
        $propietario,
        $cuenta,
        VinculacionPropietario::METODO_CORREO_COINCIDENTE,
        null,
        $administrador,
        null,
        null,
    );
}

/**
 * Datos válidos para deshacer una vinculación.
 *
 * @return array{motivo_reversion: string, confirmacion: string}
 */
function reversionDatos(string $motivo = 'Se vinculó la cuenta de otra persona.'): array
{
    return ['motivo_reversion' => $motivo, 'confirmacion' => '1'];
}

/**
 * Fotografía completa (todas las columnas, incluidas autorías y fechas) de las
 * tablas del historial, ordenada por id.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function reversionFotografiaHistorial(): array
{
    return collect(REVERSION_TABLAS_HISTORIAL)
        ->mapWithKeys(fn (string $tabla): array => [
            $tabla => DB::table($tabla)->orderBy('id')->get()->map(fn (object $fila): array => (array) $fila)->all(),
        ])
        ->all();
}

/**
 * Crea para la ficha una mascota con historial completo: cita, atención con
 * nota clínica y su versión, diagnóstico, vacunación, cirugía,
 * hospitalización con monitoreo y venta con pago.
 */
function reversionCrearHistorialCompleto(Propietario $propietario): void
{
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create();
    $cita = CitaFactory::new()->completada()->create([
        'mascota_id' => $mascota->id,
        'creado_por' => $recepcionista->id,
        'confirmado_por' => $recepcionista->id,
    ]);
    $atencion = AtencionFactory::new()->conNotaClinica()->conDiagnostico()->hospitalizacionRecomendada()->create(['cita_id' => $cita->id]);
    $marcaTiempo = ['created_at' => now(), 'updated_at' => now()];

    DB::table('notas_clinicas')->insert([
        'atencion_id' => $atencion->id,
        'profesional_id' => $atencion->profesional_id,
        'autor_id' => $atencion->creado_por,
        'contenido' => 'Corrección de la exploración física.',
        'version' => 2,
        'nota_anterior_id' => NotaClinica::query()->where('atencion_id', $atencion->id)->value('id'),
        ...$marcaTiempo,
    ]);

    $vacunaId = DB::table('catalogo_vacunas')->insertGetId(['nombre' => 'Antirrábica', 'especie' => 'perro', 'activo' => true, ...$marcaTiempo]);
    DB::table('vacunaciones')->insert([
        'mascota_id' => $mascota->id,
        'vacuna_id' => $vacunaId,
        'atencion_id' => $atencion->id,
        'fecha_aplicacion' => today()->toDateString(),
        'aplicada_por' => $atencion->creado_por,
        ...$marcaTiempo,
    ]);

    Cirugia::query()->create([
        'folio' => 'CIR-VINC-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'propietario_id' => $propietario->id,
        'programada_at' => now()->addDay(),
        'duracion_minutos' => 60,
        'estado' => 'programada',
        'consentimiento_firmado_at' => now(),
        'consentimiento_verificado_por' => $atencion->creado_por,
    ]);

    $hospitalizacion = Hospitalizacion::query()->create([
        'folio' => 'HOS-VINC-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now(),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);
    DB::table('monitoreos_hospitalarios')->insert([
        'hospitalizacion_id' => $hospitalizacion->id,
        'registrada_por' => $atencion->creado_por,
        'registrada_at' => now(),
        'tratamiento' => 'Fluidoterapia.',
        'nota_progreso' => 'Evolución favorable.',
        ...$marcaTiempo,
    ]);

    $cajaId = DB::table('cajas')->insertGetId([
        'usuario_id' => $recepcionista->id,
        'abierta_at' => now(),
        'monto_inicial' => 500,
        'estado' => 'abierta',
        ...$marcaTiempo,
    ]);
    $ventaId = DB::table('ventas')->insertGetId([
        'folio' => 'VEN-VINC-'.$atencion->id,
        'propietario_id' => $propietario->id,
        'caja_id' => $cajaId,
        'usuario_id' => $recepcionista->id,
        'fecha' => now(),
        'subtotal' => 350,
        'total' => 350,
        'estado' => 'pagada',
        ...$marcaTiempo,
    ]);
    DB::table('pagos')->insert(['venta_id' => $ventaId, 'metodo' => 'efectivo', 'monto' => 350, ...$marcaTiempo]);
}

it('deshace la vinculación, registra quién y cuándo y deja la auditoría', function (): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);
    $this->travel(1)->days();
    $this->freezeSecond();

    $this->actingAs($this->administrador)
        ->post(route('portal.vinculaciones.revertir', $vinculacion), reversionDatos())
        ->assertRedirect(route('portal.propietarios.show', $this->propietario))
        ->assertSessionHas('success');

    $vinculacion->refresh();
    $auditoria = Auditoria::query()->where('accion', 'propietario_desvinculado')->sole();

    expect($this->propietario->fresh()->user_id)->toBeNull()
        ->and($vinculacion->estado)->toBe(VinculacionPropietario::ESTADO_REVERTIDA)
        ->and($vinculacion->revertida_por)->toBe($this->administrador->id)
        ->and($vinculacion->revertida_at->equalTo(now()))->toBeTrue()
        ->and($vinculacion->motivo_reversion)->toBe('Se vinculó la cuenta de otra persona.')
        ->and($auditoria->user_id)->toBe($this->administrador->id)
        ->and($auditoria->entidad)->toBe('propietario')
        ->and($auditoria->entidad_id)->toBe($this->propietario->id)
        ->and($auditoria->created_at->equalTo(now()))->toBeTrue()
        ->and($auditoria->datos_anteriores)->toBe(['user_id' => $this->cuenta->id, 'vinculacion_id' => $vinculacion->id])
        ->and($auditoria->datos_nuevos)->toBe(['user_id' => null, 'vinculacion_id' => $vinculacion->id]);
});

it('exige motivo válido y confirmación para deshacer la vinculación', function (array $datos, string $campo): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);

    $this->actingAs($this->administrador)
        ->post(route('portal.vinculaciones.revertir', $vinculacion), $datos)
        ->assertSessionHasErrors($campo);

    expect($this->propietario->fresh()->user_id)->toBe($this->cuenta->id)
        ->and($vinculacion->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA)
        ->and(Auditoria::query()->where('accion', 'propietario_desvinculado')->exists())->toBeFalse();
})->with([
    'sin motivo' => [['confirmacion' => '1'], 'motivo_reversion'],
    'motivo solo con espacios' => [['motivo_reversion' => '   ', 'confirmacion' => '1'], 'motivo_reversion'],
    'motivo de 1001 caracteres' => [['motivo_reversion' => str_repeat('a', 1001), 'confirmacion' => '1'], 'motivo_reversion'],
    'motivo con un número de documento' => [['motivo_reversion' => 'INE 12345678 de otra persona', 'confirmacion' => '1'], 'motivo_reversion'],
    'sin confirmación' => [['motivo_reversion' => 'Error de captura'], 'confirmacion'],
]);

it('no permite deshacer dos veces la misma vinculación', function (): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);
    $this->actingAs($this->administrador)
        ->post(route('portal.vinculaciones.revertir', $vinculacion), reversionDatos('Primera reversión'))
        ->assertSessionHasNoErrors();
    $revertidaAt = $vinculacion->fresh()->revertida_at;
    $this->travel(1)->hours();

    $this->post(route('portal.vinculaciones.revertir', $vinculacion), reversionDatos('Segunda reversión'))
        ->assertSessionHasErrors(['vinculacion' => 'Solo se puede deshacer una vinculación activa.']);

    $vinculacion->refresh();

    expect($vinculacion->motivo_reversion)->toBe('Primera reversión')
        ->and($vinculacion->revertida_at->equalTo($revertidaAt))->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'propietario_desvinculado')->count())->toBe(1);
});

it('no cambia nada si la ficha ya no está vinculada a la cuenta de la vinculación', function (): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);
    $otraCuenta = UserFactory::new()->conRol('Propietario')->create();
    $this->propietario->forceFill(['user_id' => $otraCuenta->id])->save();

    $this->actingAs($this->administrador)
        ->post(route('portal.vinculaciones.revertir', $vinculacion), reversionDatos())
        ->assertSessionHasErrors(['vinculacion' => 'La ficha no está vinculada a la cuenta de esta vinculación; no se realizó ningún cambio.']);

    expect($this->propietario->fresh()->user_id)->toBe($otraCuenta->id)
        ->and($vinculacion->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA)
        ->and(Auditoria::query()->where('accion', 'propietario_desvinculado')->exists())->toBeFalse();
});

it('deshace la vinculación aunque la ficha esté eliminada lógicamente', function (): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);
    $this->propietario->delete();

    $this->actingAs($this->administrador)
        ->post(route('portal.vinculaciones.revertir', $vinculacion), reversionDatos())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(Propietario::withTrashed()->find($this->propietario->id)->user_id)->toBeNull()
        ->and($vinculacion->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_REVERTIDA);
    $this->assertSoftDeleted($this->propietario);
});

it('permite volver a vincular la ficha después de revertir', function (): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);
    app(VinculacionPropietarioService::class)->revertir($vinculacion, 'Error de captura', $this->administrador, null, null);

    reversionVincular($this->propietario, $this->cuenta, $this->administrador);

    expect($this->propietario->fresh()->user_id)->toBe($this->cuenta->id)
        ->and($this->propietario->vinculaciones()->pluck('estado')->all())
        ->toBe([VinculacionPropietario::ESTADO_ACTIVA, VinculacionPropietario::ESTADO_REVERTIDA]);
});

it('impide en el servicio que un actor no administrador revierta o lo haga sin motivo', function (Closure $actor, string $motivo, string $mensaje): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);

    expect(fn () => app(VinculacionPropietarioService::class)->revertir($vinculacion, $motivo, $actor($this->administrador), null, null))
        ->toThrow(ValidationException::class, $mensaje);

    expect($this->propietario->fresh()->user_id)->toBe($this->cuenta->id)
        ->and($vinculacion->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA);
})->with([
    'recepcionista' => [fn (User $administrador): User => UserFactory::new()->recepcionista()->create(), 'Error de captura', 'Solo un Administrador puede vincular o desvincular cuentas de propietario.'],
    'motivo vacío' => [fn (User $administrador): User => $administrador, '   ', 'Indica el motivo para deshacer la vinculación.'],
]);

it('conserva intacto el historial completo de la mascota al vincular y al revertir', function (): void {
    $this->travelTo(now()->subDays(10));
    reversionCrearHistorialCompleto($this->propietario);
    $historialInicial = reversionFotografiaHistorial();
    $this->travelBack();

    expect(collect($historialInicial)->every(fn (array $filas): bool => $filas !== []))->toBeTrue();

    $this->actingAs($this->administrador)
        ->post(route('portal.propietarios.vinculaciones.store', $this->propietario), [
            'user_id' => $this->cuenta->id,
            'metodo_verificacion' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
            'confirmacion' => '1',
        ])
        ->assertSessionHasNoErrors();
    $vinculacion = VinculacionPropietario::query()->sole();

    expect(reversionFotografiaHistorial())->toBe($historialInicial)
        ->and($vinculacion->snapshot['conteos'])->toBe([
            'mascotas' => 1,
            'citas' => 1,
            'atenciones' => 1,
            'cirugias' => 1,
            'ventas' => 1,
        ])
        ->and(Atencion::query()->where('propietario_id', $this->propietario->id)->count())->toBe(1);

    $this->travel(1)->days();
    $this->post(route('portal.vinculaciones.revertir', $vinculacion), reversionDatos())
        ->assertSessionHasNoErrors();

    expect(reversionFotografiaHistorial())->toBe($historialInicial)
        ->and($this->propietario->fresh()->user_id)->toBeNull();
});

it('con una vinculación activa muestra solo el formulario para deshacerla', function (): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);

    $this->actingAs($this->administrador)
        ->get(route('portal.propietarios.vinculacion.create', $this->propietario))
        ->assertOk()
        ->assertSee('Vinculación actual')
        ->assertSee(route('portal.vinculaciones.revertir', $vinculacion))
        ->assertDontSee(route('portal.propietarios.vinculaciones.store', $this->propietario))
        ->assertDontSee('Vincular con esta cuenta')
        ->assertDontSee('Buscar cuenta');

    $this->get(route('portal.propietarios.show', $this->propietario))
        ->assertOk()
        ->assertSee($this->cuenta->email)
        ->assertSee('Gestionar vinculación');
});

it('muestra el historial de vinculaciones con su estado en texto', function (): void {
    $vinculacion = reversionVincular($this->propietario, $this->cuenta, $this->administrador);
    app(VinculacionPropietarioService::class)->revertir($vinculacion, 'Cuenta equivocada', $this->administrador, null, null);
    reversionVincular($this->propietario, $this->cuenta, $this->administrador);

    $this->actingAs($this->administrador)
        ->get(route('portal.propietarios.vinculacion.create', $this->propietario))
        ->assertOk()
        ->assertSee('Historial de vinculaciones')
        ->assertSeeInOrder(['Activa', 'Revertida'])
        ->assertSee('Motivo: Cuenta equivocada')
        ->assertSee('Revirtió: '.$this->administrador->name);
});
