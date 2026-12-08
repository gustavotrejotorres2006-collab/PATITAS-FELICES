<?php

/**
 * Indicador del estado de agenda de los profesionales:
 * `Profesional::estadoAgenda()` / `etiquetaEstadoAgenda()` y su presentación en
 * `portal.profesionales.index`, `show` y `edit` (parcial `estado-agenda`).
 *
 * - `inactivo`: «Inactivo · No disponible».
 * - `con_horario`: activo con al menos un horario activo, «Activo · Con horario».
 * - `libre`: activo sin horarios activos, «Activo · Agenda libre (sin horarios)».
 */

use App\Models\Profesional;
use Database\Factories\HorarioProfesionalFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const INDICADOR_ETIQUETA_INACTIVO = 'Inactivo · No disponible';
const INDICADOR_ETIQUETA_CON_HORARIO = 'Activo · Con horario';
const INDICADOR_ETIQUETA_LIBRE = 'Activo · Agenda libre (sin horarios)';
const INDICADOR_AVISO_LIBRE = 'Sin horarios configurados: se puede agendar a cualquier hora.';
const INDICADOR_AVISO_INACTIVO = 'Profesional inactivo: no está disponible para agendar.';
const INDICADOR_AYUDA_LIBRE = 'Si no marcas ningún día, el profesional queda con agenda libre. Para que no reciba citas, cambia su estado a Inactivo.';
const INDICADOR_AYUDA_24_HORAS = 'La clínica opera 24 horas: un horario que termina a las 23:59 se considera abierto hasta medianoche y puede continuar con el horario del día siguiente.';

/**
 * Vuelve a obtener el profesional por la vía indicada: `conteo` (withCount de
 * horarios activos), `relacion` (horarios cargados) o `consulta` (sin nada precargado).
 */
function indicadorObtener(Profesional $profesional, string $via): Profesional
{
    $consulta = match ($via) {
        'conteo' => Profesional::query()->withCount([
            'horarios as horarios_activos_count' => fn (Builder $query) => $query->where('activo', true),
        ]),
        'relacion' => Profesional::query()->with('horarios'),
        'consulta' => Profesional::query(),
    };

    return $consulta->findOrFail($profesional->id);
}

/**
 * Crea un profesional activo cuyo único horario está inactivo.
 */
function indicadorConHorarioInactivo(): Profesional
{
    $profesional = ProfesionalFactory::new()->create();
    HorarioProfesionalFactory::new()->inactivo()->dia(2)->entre('09:00', '13:00')
        ->create(['profesional_id' => $profesional->id]);

    return $profesional;
}

/**
 * Cuenta las consultas que ejecuta la acción.
 */
function indicadorContarConsultas(Closure $accion): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $accion();

    $total = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $total;
}

describe('Profesional::estadoAgenda()', function (): void {
    dataset('estados de agenda', [
        'inactivo con horarios' => [fn (): Profesional => ProfesionalFactory::new()->inactivo()->conHorario([2])->create(), 'inactivo', INDICADOR_ETIQUETA_INACTIVO],
        'inactivo sin horarios' => [fn (): Profesional => ProfesionalFactory::new()->inactivo()->create(), 'inactivo', INDICADOR_ETIQUETA_INACTIVO],
        'activo con horario' => [fn (): Profesional => ProfesionalFactory::new()->conHorario([2])->create(), 'con_horario', INDICADOR_ETIQUETA_CON_HORARIO],
        'activo sin horarios' => [fn (): Profesional => ProfesionalFactory::new()->create(), 'libre', INDICADOR_ETIQUETA_LIBRE],
        'activo con solo un horario inactivo' => [fn (): Profesional => indicadorConHorarioInactivo(), 'libre', INDICADOR_ETIQUETA_LIBRE],
    ]);

    it('resuelve el estado y la etiqueta por cada vía de carga', function (string $via, Closure $crear, string $estado, string $etiqueta): void {
        $profesional = indicadorObtener($crear(), $via);

        expect($profesional->estadoAgenda())->toBe($estado)
            ->and($profesional->etiquetaEstadoAgenda())->toBe($etiqueta);
    })->with(['conteo', 'relacion', 'consulta'])->with('estados de agenda');

    it('cuenta como activo un horario activo aunque existan horarios inactivos', function (string $via): void {
        $profesional = indicadorConHorarioInactivo();
        HorarioProfesionalFactory::new()->dia(3)->entre('09:00', '13:00')
            ->create(['profesional_id' => $profesional->id]);

        expect(indicadorObtener($profesional, $via)->estadoAgenda())->toBe('con_horario');
    })->with(['conteo', 'relacion', 'consulta']);

    it('solo consulta la base de datos cuando no hay conteo ni relación precargados', function (string $via, int $consultasEsperadas): void {
        $profesional = indicadorObtener(ProfesionalFactory::new()->conHorario([2])->create(), $via);

        expect(indicadorContarConsultas(fn () => $profesional->estadoAgenda()))->toBe($consultasEsperadas);
    })->with([
        'con conteo' => ['conteo', 0],
        'con relación cargada' => ['relacion', 0],
        'sin nada precargado' => ['consulta', 1],
    ]);
});

describe('portal.profesionales.index', function (): void {
    it('muestra la etiqueta de agenda de cada profesional', function (): void {
        ProfesionalFactory::new()->inactivo()->create(['nombre' => 'Ana']);
        ProfesionalFactory::new()->conHorario([2])->create(['nombre' => 'Berta']);
        ProfesionalFactory::new()->create(['nombre' => 'Carla']);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.profesionales.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'Ana', INDICADOR_ETIQUETA_INACTIVO,
                'Berta', INDICADOR_ETIQUETA_CON_HORARIO,
                'Carla', INDICADOR_ETIQUETA_LIBRE,
            ]);
    });

    it('no aumenta el número de consultas con más profesionales', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $crearProfesionales = fn (int $cantidad) => ProfesionalFactory::new()->count($cantidad)
            ->conHorario([2])
            ->conEspecialidad('Medicina interna')
            ->create();
        $consultasDelListado = fn (): int => indicadorContarConsultas(
            fn () => $this->actingAs($administrador)->get(route('portal.profesionales.index'))->assertOk(),
        );

        $crearProfesionales(1);
        // La primera petición carga datos del usuario autenticado que las siguientes reutilizan.
        $consultasDelListado();
        $consultasConUno = $consultasDelListado();

        $crearProfesionales(4);
        $consultasConCinco = $consultasDelListado();

        expect($consultasConCinco)->toBe($consultasConUno);
    });

    it('escapa el nombre del profesional', function (): void {
        ProfesionalFactory::new()->create(['nombre' => '<script>alert(1)</script>']);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.profesionales.index'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    });
});

describe('portal.profesionales.show', function (): void {
    it('muestra el aviso de agenda libre en lugar de la tabla para un profesional activo sin horarios', function (Closure $crear): void {
        $profesional = $crear();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.profesionales.show', $profesional))
            ->assertOk()
            ->assertSee(INDICADOR_ETIQUETA_LIBRE)
            ->assertSeeInOrder(['role="note"', INDICADOR_AVISO_LIBRE], false)
            ->assertDontSee('Sin atención')
            ->assertDontSee(INDICADOR_AVISO_INACTIVO);
    })->with([
        'sin horarios' => [fn (): Profesional => ProfesionalFactory::new()->create()],
        'con solo un horario inactivo' => [fn (): Profesional => indicadorConHorarioInactivo()],
    ]);

    it('muestra el aviso de profesional inactivo cuando no tiene horarios', function (): void {
        $profesional = ProfesionalFactory::new()->inactivo()->create();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.profesionales.show', $profesional))
            ->assertOk()
            ->assertSee(INDICADOR_ETIQUETA_INACTIVO)
            ->assertSeeInOrder(['role="note"', INDICADOR_AVISO_INACTIVO], false)
            ->assertDontSee('Sin atención')
            ->assertDontSee(INDICADOR_AVISO_LIBRE);
    });

    it('muestra la tabla semanal cuando el profesional tiene horarios activos', function (): void {
        $profesional = ProfesionalFactory::new()->conHorario([2], '09:00', '13:00')->create();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.profesionales.show', $profesional))
            ->assertOk()
            ->assertSee(INDICADOR_ETIQUETA_CON_HORARIO)
            ->assertSeeInOrder(['Martes', '09:00 – 13:00'])
            ->assertSee('Sin atención')
            ->assertDontSee('role="note"', false)
            ->assertDontSee(INDICADOR_AVISO_LIBRE)
            ->assertDontSee(INDICADOR_AVISO_INACTIVO);
    });
});

describe('portal.profesionales.edit', function (): void {
    it('muestra la ayuda de agenda libre y el texto de 24 horas solo con el modo activo', function (bool $opera24Horas): void {
        config(['clinica.opera_24_horas' => $opera24Horas]);
        $profesional = ProfesionalFactory::new()->create();

        $respuesta = $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.profesionales.edit', $profesional))
            ->assertOk()
            ->assertSee(INDICADOR_ETIQUETA_LIBRE)
            ->assertSee(INDICADOR_AYUDA_LIBRE);

        $opera24Horas
            ? $respuesta->assertSee(INDICADOR_AYUDA_24_HORAS)
            : $respuesta->assertDontSee(INDICADOR_AYUDA_24_HORAS);
    })->with([
        'modo 24 horas activo' => [true],
        'modo 24 horas apagado' => [false],
    ]);
});
