<?php

/**
 * HTML renderizado (sin ejecutar JS) de las mejoras progresivas del portal:
 *
 * - Bloque `#consulta-horarios` de `portal.citas.create`: oculto con `hidden`,
 *   con la URL de `portal.citas.horarios-disponibles` en `data-url-horarios`,
 *   el botón de consulta, la región `aria-live` y el día auxiliar
 *   `#fecha_horarios` precargado con la fecha de `old('inicio')`.
 * - Confirmaciones `data-confirmacion` al cancelar citas y al vincular o
 *   deshacer una vinculación, con los datos del usuario escapados.
 * - El script de `portal.partials.confirmacion` se incluye una sola vez.
 */

use App\Models\Propietario;
use App\Models\User;
use App\Models\VinculacionPropietario;
use App\Services\VinculacionPropietarioService;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Nombre con marcado que debe llegar escapado a los atributos `data-confirmacion`.
 */
const INTERFAZ_NOMBRE_MALICIOSO = '<script>alert("x")</script>';

/**
 * Texto que solo aparece en el script de `portal.partials.confirmacion`.
 */
const INTERFAZ_MARCA_SCRIPT = "formulario.hasAttribute('data-confirmacion')";

beforeEach(function (): void {
    /*
     * Un `public/hot` del servidor de desarrollo de Vite inyecta sus propios
     * `<script>`: se fuerza el manifest de `public/build` para que el HTML no
     * dependa del entorno.
     */
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

/**
 * Ficha con nombre malicioso y una cuenta de cliente con su mismo correo verificado.
 *
 * @return array{0: Propietario, 1: User}
 */
function interfazFichaYCuenta(string $correo = 'cliente@example.com'): array
{
    return [
        PropietarioFactory::new()->create([
            'nombre' => INTERFAZ_NOMBRE_MALICIOSO,
            'apellido' => 'Pérez',
            'email' => $correo,
        ]),
        UserFactory::new()->conRol('Propietario')->create(['email' => $correo]),
    ];
}

describe('formulario de nueva cita', function (): void {
    it('incluye la consulta de horarios oculta hasta que la active el script', function (): void {
        $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.citas.create'))
            ->assertOk()
            ->assertSee('data-url-horarios="'.route('portal.citas.horarios-disponibles').'"', false)
            ->assertSee('Consultar horarios disponibles')
            ->assertSee('<p id="estado-horarios" aria-live="polite"', false)
            ->assertSee('<input id="fecha_horarios" type="date" value=""', false);

        expect($respuesta->getContent())->toMatch('/<div id="consulta-horarios"[^>]*\shidden[\s>]/');
    });

    it('conserva en el día consultado la fecha de inicio enviada tras un error de validación', function (): void {
        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->from(route('portal.citas.create'))
            ->followingRedirects()
            ->post(route('portal.citas.store'), ['inicio' => '2026-11-27T10:30'])
            ->assertOk()
            ->assertSee('<input id="fecha_horarios" type="date" value="2026-11-27"', false)
            ->assertSee('name="inicio" type="datetime-local" value="2026-11-27T10:30"', false);
    });
});

describe('confirmación al cancelar citas', function (): void {
    it('pide confirmación con el folio solo en las citas que aún se pueden cancelar', function (): void {
        $pendiente = CitaFactory::new()->create();
        $confirmada = CitaFactory::new()->confirmada()->create();
        $cancelada = CitaFactory::new()->cancelada()->create();

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.citas.index'))
            ->assertOk()
            ->assertSee($cancelada->mascota->nombre)
            ->assertSee('data-confirmacion="¿Cancelar la cita '.$pendiente->folio.'? Esta acción no se puede deshacer."', false)
            ->assertSee('data-confirmacion="¿Cancelar la cita '.$confirmada->folio.'? Esta acción no se puede deshacer."', false)
            ->assertDontSee('¿Cancelar la cita '.$cancelada->folio, false)
            ->assertDontSee(route('portal.citas.cancelar', $cancelada), false);
    });
});

describe('confirmación al vincular y deshacer una vinculación', function (): void {
    it('pide confirmación al vincular por correo coincidente con el nombre escapado', function (): void {
        [$propietario, $cuenta] = interfazFichaYCuenta();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.propietarios.vinculacion.create', $propietario))
            ->assertOk()
            ->assertSee(
                'data-confirmacion="¿Vincular la ficha '.$propietario->codigo.' ('.e(INTERFAZ_NOMBRE_MALICIOSO).' Pérez) con la cuenta '.$cuenta->email.'? La operación queda registrada en el historial."',
                false,
            )
            ->assertDontSee(INTERFAZ_NOMBRE_MALICIOSO, false);
    });

    it('pide confirmación al vincular tras la verificación presencial con el nombre escapado', function (): void {
        [$propietario] = interfazFichaYCuenta('ficha@example.com');
        $cuenta = UserFactory::new()->conRol('Propietario')->create(['email' => 'presencial@example.com']);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.propietarios.vinculacion.create', ['propietario' => $propietario, 'correo_cuenta' => $cuenta->email]))
            ->assertOk()
            ->assertSee(
                'data-confirmacion="¿Vincular la ficha '.$propietario->codigo.' ('.e(INTERFAZ_NOMBRE_MALICIOSO).' Pérez) con la cuenta '.$cuenta->email.' tras la verificación presencial?',
                false,
            )
            ->assertDontSee(INTERFAZ_NOMBRE_MALICIOSO, false);
    });

    it('pide confirmación al deshacer la vinculación con el correo de la cuenta escapado', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $propietario = PropietarioFactory::new()->create(['nombre' => INTERFAZ_NOMBRE_MALICIOSO, 'email' => 'ficha@example.com']);
        $cuenta = UserFactory::new()->conRol('Propietario')->create(['email' => '"><script>x</script>@example.com']);
        app(VinculacionPropietarioService::class)->vincular(
            $propietario,
            $cuenta,
            VinculacionPropietario::METODO_PRESENCIAL,
            'INE terminación 1234',
            $administrador,
            null,
            null,
        );

        $this->actingAs($administrador)
            ->get(route('portal.propietarios.vinculacion.create', $propietario))
            ->assertOk()
            ->assertSee(
                'data-confirmacion="¿Deshacer la vinculación de la ficha '.$propietario->codigo.' con la cuenta '.e($cuenta->email).'? La ficha quedará sin cuenta; no se elimina ningún registro."',
                false,
            )
            ->assertDontSee('<script>x</script>', false)
            ->assertDontSee(INTERFAZ_NOMBRE_MALICIOSO, false);
    });
});

describe('script de confirmación', function (): void {
    it('se incluye una sola vez en las páginas del portal', function (string $rol, Closure $url): void {
        $contenido = $this->actingAs(UserFactory::new()->conRol($rol)->create())
            ->get($url())
            ->assertOk()
            ->getContent();

        expect(substr_count($contenido, INTERFAZ_MARCA_SCRIPT))->toBe(1);
    })->with([
        'agenda de citas' => ['Recepcionista', fn (): string => route('portal.citas.index')],
        'nueva cita' => ['Recepcionista', fn (): string => route('portal.citas.create')],
        'vinculación' => ['Administrador', fn (): string => route('portal.propietarios.vinculacion.create', PropietarioFactory::new()->create())],
        'dashboard' => ['Administrador', fn (): string => route('portal.dashboard')],
    ]);
});
