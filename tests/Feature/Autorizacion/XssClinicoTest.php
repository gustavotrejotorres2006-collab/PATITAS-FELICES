<?php

/**
 * XSS almacenado en datos clínicos: el texto libre que capturan veterinarios y
 * recepción (notas clínicas, notas de progreso de monitoreos y motivo de la cita)
 * debe mostrarse escapado en las vistas del portal veterinario.
 */

use App\Models\Atencion;
use App\Models\Hospitalizacion;
use App\Models\Profesional;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProfesionalFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Crea un profesional activo con usuario Veterinario.
 */
function xssVeterinario(): Profesional
{
    return ProfesionalFactory::new()->veterinario()->create();
}

/**
 * Crea una atención abierta del profesional con la nota clínica v1 indicada.
 */
function xssAtencionDe(Profesional $profesional, string $nota, ?AtencionFactory $factory = null): Atencion
{
    $cita = CitaFactory::new()->completada()->create(['profesional_id' => $profesional->id]);

    return ($factory ?? AtencionFactory::new())->conNotaClinica($nota)->create(['cita_id' => $cita->id]);
}

dataset('cargas xss', [
    'etiqueta script' => ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'],
    'ruptura de atributo' => ['"><img src=x onerror=alert(1)>', '&quot;&gt;&lt;img src=x onerror=alert(1)&gt;'],
]);

it('escapa la nota clínica en el expediente', function (string $carga, string $escapada): void {
    $profesional = xssVeterinario();
    $atencion = xssAtencionDe($profesional, $carga);

    $this->actingAs($profesional->user)
        ->get(route('portal.atenciones.show', $atencion))
        ->assertOk()
        ->assertDontSee($carga, false)
        ->assertSee($escapada, false);
})->with('cargas xss');

it('escapa la nota de progreso del monitoreo en el tablero hospitalario', function (string $carga, string $escapada): void {
    $profesional = xssVeterinario();
    $atencion = xssAtencionDe($profesional, 'Nota inicial.', AtencionFactory::new()->hospitalizacionRecomendada());
    $hospitalizacion = Hospitalizacion::query()->create([
        'folio' => 'HOS-XSS-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now()->subHours(5),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);
    $hospitalizacion->monitoreos()->create([
        'registrada_por' => $atencion->creado_por,
        'registrada_at' => now()->subHour(),
        'temperatura_c' => 38.5,
        'tratamiento' => 'Fluidoterapia.',
        'nota_progreso' => $carga,
    ]);

    $this->actingAs($profesional->user)
        ->get(route('portal.hospitalizaciones.index'))
        ->assertOk()
        ->assertDontSee($carga, false)
        ->assertSee($escapada, false);
})->with('cargas xss');

it('escapa el motivo de la cita en el formulario de atención', function (string $carga, string $escapada): void {
    $profesional = xssVeterinario();
    $cita = CitaFactory::new()->enCurso()->create(['profesional_id' => $profesional->id, 'motivo' => $carga]);

    $this->actingAs($profesional->user)
        ->get(route('portal.atenciones.create', $cita))
        ->assertOk()
        ->assertDontSee($carga, false)
        ->assertSee($escapada, false);
})->with('cargas xss');
