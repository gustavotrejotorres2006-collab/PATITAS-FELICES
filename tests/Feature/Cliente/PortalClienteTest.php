<?php

/**
 * Portal del propietario en `/mi-cuenta` (fase 3).
 *
 * - Aislamiento: solo se ven mascotas y citas de fichas con `user_id` = cuenta,
 *   activas, sin fusionar y con vinculación activa; cualquier otro id responde 404.
 * - Inicio: la ficha sugerida solo expone el nombre de pila; sin sugerencia si
 *   hay dos fichas con el correo; la solicitud pendiente se muestra.
 * - Alta propia de la ficha y de mascotas, límite `cliente-escritura`,
 *   datos clínicos y comerciales ocultos, consultas acotadas (sin N+1) y la
 *   página 404 con el botón «Ir a mi cuenta».
 *
 * La solicitud, confirmación y rechazo de vinculaciones se prueban en
 * `Vinculacion/SolicitudVinculacionTest`.
 */

use App\Models\Auditoria;
use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Models\Desparasitacion;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\SignosVitales;
use App\Models\User;
use App\Models\Vacunacion;
use App\Models\VinculacionPropietario;
use App\Services\AltaPropietarioPortalService;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Cuenta Propietario con una ficha vinculada (user_id y vinculación activa).
 *
 * @param  array<string, mixed>  $atributosFicha
 * @return array{0: User, 1: Propietario}
 */
function portalClienteCuentaConFicha(array $atributosFicha = []): array
{
    $cuenta = UserFactory::new()->propietario()->create();
    $ficha = PropietarioFactory::new()->create(['user_id' => $cuenta->id, ...$atributosFicha]);

    VinculacionPropietarioFactory::new()->activa()->create([
        'propietario_id' => $ficha->id,
        'user_id' => $cuenta->id,
        'solicitada_por' => $cuenta->id,
    ]);

    return [$cuenta, $ficha];
}

/**
 * Mascota activa con vínculo activo con la ficha.
 *
 * @param  array<string, mixed>  $atributos
 */
function portalClienteMascota(Propietario $ficha, array $atributos = []): Mascota
{
    return MascotaFactory::new()->conPropietario($ficha)->create($atributos);
}

/**
 * Datos válidos del alta de mascota desde el portal.
 *
 * @return array<string, mixed>
 */
function portalClienteDatosMascota(int $propietarioId): array
{
    return [
        'propietario_id' => $propietarioId,
        'nombre' => 'Firulais',
        'especie' => 'perro',
        'raza' => 'Mestizo',
        'sexo' => 'macho',
        'fecha_nacimiento' => '2024-01-15',
        'color' => 'Café',
        'esterilizado' => '0',
    ];
}

/**
 * Número de consultas SQL que ejecuta una petición GET.
 */
function portalClienteConsultas(TestCase $test, User $cuenta, string $url): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    $test->actingAs($cuenta)->get($url)->assertOk();

    $total = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $total;
}

describe('aislamiento entre cuentas (IDOR)', function (): void {
    it('muestra la cartilla de una mascota propia', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        $mascota = portalClienteMascota($ficha, ['nombre' => 'Canela']);

        $this->actingAs($cuenta)
            ->get(route('cliente.mascotas.show', $mascota->id))
            ->assertOk()
            ->assertSee('Canela');
    });

    it('muestra el detalle de una cita propia', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        $mascota = portalClienteMascota($ficha);
        $cita = CitaFactory::new()->create([
            'mascota_id' => $mascota->id,
            'propietario_id' => $ficha->id,
        ]);

        $this->actingAs($cuenta)
            ->get(route('cliente.citas.show', $cita->id))
            ->assertOk()
            ->assertSee($cita->folio)
            ->assertSee('Volver a mis citas');
    });

    it('responde 404 a una mascota que la cuenta no puede ver', function (Closure $preparar): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        $mascota = $preparar($cuenta, $ficha);

        $this->actingAs($cuenta)
            ->get(route('cliente.mascotas.show', $mascota->id))
            ->assertNotFound()
            ->assertDontSee($mascota->nombre);

        $this->actingAs($cuenta)
            ->get(route('cliente.mascotas.index'))
            ->assertOk()
            ->assertDontSee($mascota->codigo);
    })->with([
        'de otra cuenta' => [function (): Mascota {
            [, $fichaAjena] = portalClienteCuentaConFicha();

            return portalClienteMascota($fichaAjena, ['nombre' => 'Ajena']);
        }],
        'de una ficha con la vinculación revertida' => [function (User $cuenta): Mascota {
            $ficha = PropietarioFactory::new()->create(['user_id' => $cuenta->id]);
            VinculacionPropietarioFactory::new()->revertida()->create(['propietario_id' => $ficha->id, 'user_id' => $cuenta->id]);

            return portalClienteMascota($ficha, ['nombre' => 'Revertida']);
        }],
        'de una ficha desvinculada (user_id NULL, vinculación revertida)' => [function (User $cuenta): Mascota {
            $ficha = PropietarioFactory::new()->create(['user_id' => null]);
            VinculacionPropietarioFactory::new()->revertida()->create(['propietario_id' => $ficha->id, 'user_id' => $cuenta->id]);

            return portalClienteMascota($ficha, ['nombre' => 'Desvinculada']);
        }],
        'de una ficha inactiva' => [function (User $cuenta): Mascota {
            $ficha = PropietarioFactory::new()->inactivo()->create(['user_id' => $cuenta->id]);
            VinculacionPropietarioFactory::new()->activa()->create(['propietario_id' => $ficha->id, 'user_id' => $cuenta->id]);

            return portalClienteMascota($ficha, ['nombre' => 'Inactiva']);
        }],
        'de una ficha fusionada aunque siga activa' => [function (User $cuenta, Propietario $propia): Mascota {
            $ficha = PropietarioFactory::new()->create([
                'user_id' => $cuenta->id,
                'fusionado_en_id' => $propia->id,
                'fusionado_at' => now(),
            ]);
            VinculacionPropietarioFactory::new()->activa()->create(['propietario_id' => $ficha->id, 'user_id' => $cuenta->id]);

            return portalClienteMascota($ficha, ['nombre' => 'DeFusionada']);
        }],
        'fusionada en otra mascota' => [function (User $cuenta, Propietario $ficha): Mascota {
            $destino = portalClienteMascota($ficha, ['nombre' => 'Destino']);

            return MascotaFactory::new()->fusionadaEn($destino)->conPropietario($ficha)->create(['nombre' => 'Fusionada']);
        }],
        'inactiva' => [fn (User $cuenta, Propietario $ficha): Mascota => MascotaFactory::new()->inactivo()->conPropietario($ficha)->create(['nombre' => 'Baja'])],
        'con el vínculo con la ficha inactivo' => [fn (User $cuenta, Propietario $ficha): Mascota => MascotaFactory::new()->conVinculoInactivo($ficha)->create(['nombre' => 'Exvinculo'])],
    ]);

    it('rechaza registrar una mascota en una ficha ajena o no vinculada', function (Closure $fichaDestino): void {
        [$cuenta] = portalClienteCuentaConFicha();
        $ficha = $fichaDestino($cuenta);

        $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), portalClienteDatosMascota($ficha->id))
            ->assertSessionHasErrors(['propietario_id' => AltaPropietarioPortalService::MENSAJE_FICHA_AJENA]);

        expect(Mascota::query()->where('nombre', 'Firulais')->exists())->toBeFalse();
    })->with([
        'de otra cuenta' => [fn (): Propietario => portalClienteCuentaConFicha()[1]],
        'propia pero con la vinculación revertida' => [function (User $cuenta): Propietario {
            $ficha = PropietarioFactory::new()->create(['user_id' => $cuenta->id]);
            VinculacionPropietarioFactory::new()->revertida()->create(['propietario_id' => $ficha->id, 'user_id' => $cuenta->id]);

            return $ficha;
        }],
    ]);

    it('no muestra citas de fichas ajenas', function (): void {
        [$cuenta] = portalClienteCuentaConFicha();
        [, $fichaAjena] = portalClienteCuentaConFicha();
        $mascotaAjena = portalClienteMascota($fichaAjena);
        $cita = CitaFactory::new()->create(['mascota_id' => $mascotaAjena->id, 'propietario_id' => $fichaAjena->id]);

        $this->actingAs($cuenta)
            ->get(route('cliente.citas.show', $cita->id))
            ->assertNotFound();

        $this->actingAs($cuenta)
            ->get(route('cliente.citas.index'))
            ->assertOk()
            ->assertDontSee($cita->folio);
    });
});

describe('inicio del portal', function (): void {
    it('muestra solo el nombre de pila de la ficha sugerida, nunca sus datos de contacto', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'maria@example.com']);
        $ficha = PropietarioFactory::new()->create([
            'email' => 'MARIA@example.com',
            'nombre' => 'María José',
            'apellido' => 'Zubiría',
            'telefono' => '5598761234',
            'direccion' => 'Calle Reservada 742',
        ]);

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertSee('María')
            ->assertSee(route('cliente.vinculacion.solicitar'), false)
            ->assertDontSee('José')
            ->assertDontSee('Zubiría')
            ->assertDontSee('5598761234')
            ->assertDontSee('Calle Reservada 742')
            ->assertDontSee($ficha->codigo);
    });

    it('no sugiere ninguna ficha si dos fichas comparten el correo de la cuenta', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'dup@example.com']);
        PropietarioFactory::new()->count(2)->create(['email' => 'dup@example.com']);

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertDontSee(route('cliente.vinculacion.solicitar'), false);
    });

    it('muestra la solicitud pendiente y deja de ofrecer la ficha sugerida', function (): void {
        $this->travelTo(now()->setDate(2026, 12, 5));
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'pend@example.com']);
        $ficha = PropietarioFactory::new()->create(['email' => 'pend@example.com']);
        VinculacionPropietarioFactory::new()->create([
            'propietario_id' => $ficha->id,
            'user_id' => $cuenta->id,
            'solicitada_por' => $cuenta->id,
        ]);

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertSee('Tu solicitud de vinculación está en revisión')
            ->assertSee('05/12/2026')
            ->assertDontSee(route('cliente.vinculacion.solicitar'), false);
    });

    it('muestra las mascotas y próximas citas de la ficha vinculada', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        $mascota = portalClienteMascota($ficha, ['nombre' => 'Pelusa']);
        $cita = CitaFactory::new()->create(['mascota_id' => $mascota->id, 'propietario_id' => $ficha->id]);

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertSee('Pelusa')
            ->assertSee($cita->folio)
            ->assertDontSee(route('cliente.vinculacion.solicitar'), false);
    });

    it('lleva a la verificación de correo a la cuenta sin verificar y no le sugiere la ficha', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create(['email' => 'sinverificar@example.com']);
        PropietarioFactory::new()->create(['email' => 'sinverificar@example.com', 'nombre' => 'Rogelio']);

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($cuenta)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Verifica tu correo')
            ->assertDontSee('Rogelio');
    });
});

describe('alta de la ficha propia', function (): void {
    it('registra la ficha con el correo de la cuenta, origen portal y vinculación alta_portal activa', function (): void {
        $this->freezeSecond();
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'Nuevo.Cliente@Example.com']);

        $this->actingAs($cuenta)
            ->post(route('cliente.alta.store'), [
                'nombre' => 'Rocío',
                'apellido' => 'Luna',
                'telefono' => '5511223344',
                'direccion' => 'Av. Siempre Viva 1',
                'email' => 'otro@example.com',
                'user_id' => 999,
                'origen' => 'clinica',
            ])
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHas('success');

        $ficha = Propietario::query()->sole();
        $vinculacion = VinculacionPropietario::query()->sole();

        expect($ficha->email)->toBe('nuevo.cliente@example.com')
            ->and($ficha->origen)->toBe(Propietario::ORIGEN_PORTAL)
            ->and($ficha->user_id)->toBe($cuenta->id)
            ->and($ficha->nombre)->toBe('Rocío')
            ->and($vinculacion->propietario_id)->toBe($ficha->id)
            ->and($vinculacion->user_id)->toBe($cuenta->id)
            ->and($vinculacion->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA)
            ->and($vinculacion->metodo_verificacion)->toBe(VinculacionPropietario::METODO_ALTA_PORTAL)
            ->and($vinculacion->solicitada_por)->toBe($cuenta->id)
            ->and($vinculacion->verificada_por)->toBe($cuenta->id);

        $auditoria = Auditoria::query()->where('accion', 'propietario_vinculado')->sole();
        expect($auditoria->user_id)->toBe($cuenta->id)
            ->and($auditoria->datos_nuevos)->toBe([
                'user_id' => $cuenta->id,
                'vinculacion_id' => $vinculacion->id,
                'metodo' => VinculacionPropietario::METODO_ALTA_PORTAL,
            ]);
    });

    it('rechaza una segunda alta de la misma cuenta', function (): void {
        $cuenta = UserFactory::new()->propietario()->create();
        $datos = ['nombre' => 'Rocío', 'telefono' => '5511223344'];

        $this->actingAs($cuenta)->post(route('cliente.alta.store'), $datos)->assertSessionHasNoErrors();
        $this->actingAs($cuenta)
            ->post(route('cliente.alta.store'), $datos)
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors(['alta' => AltaPropietarioPortalService::MENSAJE_YA_VINCULADA]);

        $this->actingAs($cuenta)
            ->get(route('cliente.alta.create'))
            ->assertRedirect(route('cliente.inicio'));

        expect(Propietario::query()->count())->toBe(1)
            ->and(VinculacionPropietario::query()->count())->toBe(1);
    });

    it('lleva a la verificación de correo a la cuenta sin verificar que intenta registrar su ficha', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create();

        $this->actingAs($cuenta)
            ->get(route('cliente.alta.create'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($cuenta)
            ->post(route('cliente.alta.store'), ['nombre' => 'Intento', 'telefono' => '5511223344'])
            ->assertRedirect(route('verification.notice'));

        expect(Propietario::query()->where('nombre', 'Intento')->exists())->toBeFalse()
            ->and(VinculacionPropietario::query()->exists())->toBeFalse();
    });

    it('bloquea el alta si la cuenta no puede registrar su ficha', function (Closure $preparar, string $mensaje): void {
        $cuenta = $preparar();
        $fichasAntes = Propietario::query()->count();

        $this->actingAs($cuenta)
            ->get(route('cliente.alta.create'))
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors(['alta' => $mensaje]);

        $this->actingAs($cuenta)
            ->post(route('cliente.alta.store'), ['nombre' => 'Intento', 'telefono' => '5511223344'])
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors(['alta' => $mensaje]);

        expect(Propietario::query()->count())->toBe($fichasAntes)
            ->and(Propietario::query()->where('nombre', 'Intento')->exists())->toBeFalse();
    })->with([
        'existe una ficha de la clínica con el mismo correo' => [function (): User {
            PropietarioFactory::new()->create(['email' => 'Clinica@Example.com']);

            return UserFactory::new()->propietario()->create(['email' => 'clinica@example.com']);
        }, AltaPropietarioPortalService::MENSAJE_FICHA_EXISTENTE],
        'solicitud de vinculación pendiente' => [function (): User {
            $cuenta = UserFactory::new()->propietario()->create();
            VinculacionPropietarioFactory::new()->create(['user_id' => $cuenta->id, 'solicitada_por' => $cuenta->id]);

            return $cuenta;
        }, AltaPropietarioPortalService::MENSAJE_SOLICITUD_PENDIENTE],
    ]);

    it('valida los campos obligatorios del alta', function (): void {
        $cuenta = UserFactory::new()->propietario()->create();

        $this->actingAs($cuenta)
            ->post(route('cliente.alta.store'), ['nombre' => '', 'telefono' => ''])
            ->assertSessionHasErrors(['nombre', 'telefono']);

        expect(Propietario::query()->exists())->toBeFalse();
    });
});

describe('alta de mascotas', function (): void {
    it('registra la mascota sin validar en la ficha propia y redirige a su cartilla', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();

        $respuesta = $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), [
                ...portalClienteDatosMascota($ficha->id),
                'validado_por' => $cuenta->id,
                'validado_at' => now()->toDateTimeString(),
            ]);

        $mascota = Mascota::query()->where('nombre', 'Firulais')->sole();

        $respuesta->assertRedirect(route('cliente.mascotas.show', $mascota->id))
            ->assertSessionHas('success');

        expect($mascota->validado_por)->toBeNull()
            ->and($mascota->validado_at)->toBeNull()
            ->and($mascota->propietarios()->wherePivot('estado', 'activo')->pluck('propietarios.id')->all())->toBe([$ficha->id]);

        $this->actingAs($cuenta)->get(route('cliente.mascotas.show', $mascota->id))->assertOk();
    });

    it('envía al inicio a la cuenta sin fichas que abre el formulario de mascota', function (): void {
        $cuenta = UserFactory::new()->propietario()->create();

        $this->actingAs($cuenta)
            ->get(route('cliente.mascotas.create'))
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors('propietario_id');
    });

    it('valida los datos de la mascota', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();

        $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), [
                ...portalClienteDatosMascota($ficha->id),
                'nombre' => '',
                'especie' => 'dragón',
                'fecha_nacimiento' => now()->addDay()->toDateString(),
            ])
            ->assertSessionHasErrors(['nombre', 'especie', 'fecha_nacimiento']);

        expect(Mascota::query()->exists())->toBeFalse();
    });

    it('descarta las observaciones que envía el cliente', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();

        $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), [
                ...portalClienteDatosMascota($ficha->id),
                'observaciones' => 'Nota escrita por el cliente',
            ])
            ->assertSessionHasNoErrors();

        expect(Mascota::query()->where('nombre', 'Firulais')->sole()->observaciones)->toBeNull();
    });

    it('oculta el campo observaciones al cliente y lo muestra al personal', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();

        $this->actingAs($cuenta)
            ->get(route('cliente.mascotas.create'))
            ->assertOk()
            ->assertSee('name="nombre"', false)
            ->assertDontSee('name="observaciones"', false);

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.propietarios.mascotas.create', $ficha))
            ->assertOk()
            ->assertSee('name="observaciones"', false);
    });

    it('rechaza una mascota más si la ficha ya tiene el máximo de mascotas del portal sin validar', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        MascotaFactory::new()->desdePortal()->count(AltaPropietarioPortalService::MAXIMO_MASCOTAS_SIN_VALIDAR)->conPropietario($ficha)->create();

        $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), portalClienteDatosMascota($ficha->id))
            ->assertSessionHasErrors(['propietario_id' => AltaPropietarioPortalService::MENSAJE_TOPE_MASCOTAS_SIN_VALIDAR]);

        expect(Mascota::query()->where('nombre', 'Firulais')->exists())->toBeFalse();
    });

    it('no cuenta para el máximo las mascotas inactivas, con vínculo inactivo, validadas o de la clínica', function (Closure $crearExcluida): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        MascotaFactory::new()->desdePortal()->count(AltaPropietarioPortalService::MAXIMO_MASCOTAS_SIN_VALIDAR - 1)->conPropietario($ficha)->create();
        $crearExcluida($ficha);

        $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), portalClienteDatosMascota($ficha->id))
            ->assertSessionHasNoErrors();

        expect(Mascota::query()->where('nombre', 'Firulais')->exists())->toBeTrue();
    })->with([
        'mascota del portal inactiva' => [fn (Propietario $ficha): Mascota => MascotaFactory::new()->desdePortal()->inactivo()->conPropietario($ficha)->create()],
        'mascota del portal con vínculo inactivo' => [fn (Propietario $ficha): Mascota => MascotaFactory::new()->desdePortal()->conVinculoInactivo($ficha)->create()],
        'mascota del portal validada' => [fn (Propietario $ficha): Mascota => MascotaFactory::new()->desdePortal()->conPropietario($ficha)->create([
            'validado_por' => UserFactory::new()->recepcionista()->create()->id,
            'validado_at' => now(),
        ])],
        'mascota de la clínica sin validar' => [fn (Propietario $ficha): Mascota => MascotaFactory::new()->conPropietario($ficha)->create()],
    ]);

    it('guarda origen portal en la mascota aunque el formulario envíe otro', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();

        $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), [
                ...portalClienteDatosMascota($ficha->id),
                'origen' => Mascota::ORIGEN_CLINICA,
            ])
            ->assertSessionHasNoErrors();

        expect(Mascota::query()->where('nombre', 'Firulais')->sole())
            ->origen->toBe(Mascota::ORIGEN_PORTAL)
            ->estaPendienteDeValidar()->toBeTrue();
    });

    it('deja de contar para el máximo la mascota que el personal valida', function (): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        $mascotas = MascotaFactory::new()->desdePortal()->count(AltaPropietarioPortalService::MAXIMO_MASCOTAS_SIN_VALIDAR)->conPropietario($ficha)->create();

        $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), portalClienteDatosMascota($ficha->id))
            ->assertSessionHasErrors(['propietario_id' => AltaPropietarioPortalService::MENSAJE_TOPE_MASCOTAS_SIN_VALIDAR]);

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->patch(route('portal.mascotas.validar', $mascotas->first()))
            ->assertSessionHasNoErrors();

        $this->actingAs($cuenta)
            ->post(route('cliente.mascotas.store'), portalClienteDatosMascota($ficha->id))
            ->assertSessionHasNoErrors();

        expect(Mascota::query()->where('nombre', 'Firulais')->exists())->toBeTrue();
    });

    it('no permite asignar validado_por ni validado_at de forma masiva', function (): void {
        $personal = UserFactory::new()->recepcionista()->create();
        $validacion = ['validado_por' => $personal->id, 'validado_at' => now()];

        $creada = Mascota::query()->create([
            'codigo' => 'M-ASIGNACION',
            'nombre' => 'Masiva',
            'especie' => 'perro',
            'sexo' => 'macho',
            ...$validacion,
        ]);
        $existente = MascotaFactory::new()->create();
        $existente->fill($validacion)->save();

        expect($creada->fresh())
            ->validado_por->toBeNull()
            ->validado_at->toBeNull()
            ->and($existente->fresh())
            ->validado_por->toBeNull()
            ->validado_at->toBeNull();
    });
});

describe('datos que el cliente no ve', function (): void {
    it('oculta motivo, observaciones, precios, lote, dosis, notas, diagnósticos y signos', function (): void {
        $this->freezeSecond();
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        $mascota = portalClienteMascota($ficha, ['nombre' => 'Toby', 'observaciones' => 'OBS-MASCOTA-SECRETA']);
        $servicio = ServicioFactory::new()->create(['nombre' => 'Consulta general', 'precio' => '987.65']);

        $citaProxima = CitaFactory::new()->conServicio($servicio)->create([
            'mascota_id' => $mascota->id,
            'propietario_id' => $ficha->id,
            'motivo' => 'MOTIVO-SECRETO-PROXIMA',
            'observaciones' => 'OBS-SECRETA-PROXIMA',
        ]);
        $citaPasada = CitaFactory::new()->completada()->conServicio($servicio)
            ->programadaPara(now()->subDays(10)->setTime(10, 0))
            ->create([
                'mascota_id' => $mascota->id,
                'propietario_id' => $ficha->id,
                'motivo' => 'MOTIVO-SECRETO-PASADA',
                'observaciones' => 'OBS-SECRETA-PASADA',
            ]);

        $atencion = AtencionFactory::new()
            ->cerrada()
            ->conNotaClinica('NOTA-CLINICA-SECRETA')
            ->conDiagnostico('DIAGNOSTICO-SECRETO')
            ->create(['cita_id' => $citaPasada->id, 'motivo' => 'MOTIVO-ATENCION-SECRETO']);
        SignosVitales::query()->create([
            'atencion_id' => $atencion->id,
            'peso_kg' => 23.47,
            'temperatura_c' => 39.63,
            'presion_arterial' => 'PA-131/87',
            'observaciones' => 'OBS-SIGNOS-SECRETA',
        ]);

        $vacuna = CatalogoVacuna::query()->create(['nombre' => 'Rabia', 'activo' => true]);
        Vacunacion::query()->create([
            'mascota_id' => $mascota->id,
            'vacuna_id' => $vacuna->id,
            'atencion_id' => $atencion->id,
            'fecha_aplicacion' => now()->subMonths(11)->toDateString(),
            'proxima_fecha' => now()->addDays(10)->toDateString(),
            'lote' => 'LOTE-VAC-XYZ',
            'dosis' => 7.31,
            'unidad_dosis' => 'ml',
            'observaciones' => 'OBS-VACUNA-SECRETA',
        ]);
        Desparasitacion::query()->create([
            'mascota_id' => $mascota->id,
            'atencion_id' => $atencion->id,
            'producto' => 'Desparasitante Plus',
            'fecha' => now()->subMonths(4)->toDateString(),
            'proxima_fecha' => now()->subDays(2)->toDateString(),
            'lote' => 'LOTE-DESP-ABC',
            'dosis' => 4.19,
            'unidad_dosis' => 'tableta',
            'observaciones' => 'OBS-DESP-SECRETA',
        ]);

        $secretos = [
            'OBS-MASCOTA-SECRETA', '987.65', '987,65',
            'MOTIVO-SECRETO-PROXIMA', 'OBS-SECRETA-PROXIMA', 'MOTIVO-SECRETO-PASADA', 'OBS-SECRETA-PASADA',
            'NOTA-CLINICA-SECRETA', 'DIAGNOSTICO-SECRETO', 'MOTIVO-ATENCION-SECRETO',
            '23.47', '39.63', 'PA-131/87', 'OBS-SIGNOS-SECRETA',
            'LOTE-VAC-XYZ', '7.31', 'OBS-VACUNA-SECRETA', 'LOTE-DESP-ABC', '4.19', 'OBS-DESP-SECRETA',
        ];

        $citas = $this->actingAs($cuenta)->get(route('cliente.citas.index'))->assertOk()
            ->assertSee($citaProxima->folio)
            ->assertSee($citaPasada->folio)
            ->assertSee('Consulta general');
        $cartilla = $this->actingAs($cuenta)->get(route('cliente.mascotas.show', $mascota->id))->assertOk()
            ->assertSee('Rabia')
            ->assertSee('Desparasitante Plus');
        $inicio = $this->actingAs($cuenta)->get(route('cliente.inicio'))->assertOk();
        $listado = $this->actingAs($cuenta)->get(route('cliente.mascotas.index'))->assertOk();

        foreach ([$citas, $cartilla, $inicio, $listado] as $respuesta) {
            foreach ($secretos as $secreto) {
                $respuesta->assertDontSee($secreto, false);
            }
        }
    });
});

describe('límite cliente-escritura', function (): void {
    it('responde 429 a la undécima escritura del minuto de la misma cuenta', function (): void {
        $cuenta = UserFactory::new()->propietario()->create();

        foreach (range(1, 10) as $intento) {
            $this->actingAs($cuenta)
                ->post(route('cliente.vinculacion.solicitar'))
                ->assertRedirect(route('cliente.inicio'));
        }

        $this->actingAs($cuenta)->post(route('cliente.alta.store'), [])->assertTooManyRequests();

        $otraCuenta = UserFactory::new()->propietario()->create();
        $this->actingAs($otraCuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertRedirect(route('cliente.inicio'));
    });
});

describe('número de consultas', function (): void {
    it('no crece con el número de citas, mascotas y servicios', function (string $ruta): void {
        [$cuenta, $ficha] = portalClienteCuentaConFicha();
        $crearCita = function (int $dia, bool $pasada = false) use ($ficha): void {
            $mascota = portalClienteMascota($ficha);
            $fecha = $pasada ? now()->subDays($dia)->setTime(9, 0) : now()->addDays($dia)->setTime(9, 0);
            CitaFactory::new()->conServicio()->conServicio()->programadaPara($fecha)
                ->state($pasada ? ['estado' => 'completada'] : [])
                ->create(['mascota_id' => $mascota->id, 'propietario_id' => $ficha->id]);
        };

        $crearCita(1);
        $crearCita(1, true);
        $this->actingAs($cuenta)->get(route($ruta))->assertOk();
        $consultasConPocas = portalClienteConsultas($this, $cuenta, route($ruta));

        foreach (range(2, 5) as $dia) {
            $crearCita($dia);
            $crearCita($dia, true);
        }
        $consultasConMuchas = portalClienteConsultas($this, $cuenta, route($ruta));

        expect(Cita::query()->count())->toBe(10)
            ->and($consultasConMuchas)->toBe($consultasConPocas)
            ->and($consultasConMuchas)->toBeLessThan(30);
    })->with(['cliente.inicio', 'cliente.citas.index', 'cliente.mascotas.index']);
});

describe('página 404 autenticado', function (): void {
    it('ofrece «Ir a mi cuenta» al cliente', function (): void {
        [$cuenta] = portalClienteCuentaConFicha();

        $this->actingAs($cuenta)
            ->get(route('cliente.mascotas.show', 999999))
            ->assertNotFound()
            ->assertSee('Ir a mi cuenta')
            ->assertSee(route('cliente.inicio'), false)
            ->assertDontSee('Ir al portal');
    });

    it('ofrece «Ir al portal» al personal', function (): void {
        $administrador = UserFactory::new()->administrador()->create();

        $this->actingAs($administrador)
            ->get(route('portal.propietarios.show', 999999))
            ->assertNotFound()
            ->assertSee('Ir al portal')
            ->assertSee(route('portal.dashboard'), false)
            ->assertDontSee('Ir a mi cuenta');
    });
});

it('pinta en /mi-cuenta el preloader y el valor final del contador, con el script de movimiento bajo el nonce', function (): void {
    [$cuenta, $ficha] = portalClienteCuentaConFicha();
    portalClienteMascota($ficha);
    portalClienteMascota($ficha);

    $respuesta = $this->actingAs($cuenta)
        ->get(route('cliente.inicio'))
        ->assertOk()
        ->assertSee('data-preloader-portal', false)
        ->assertSee('x-cascada', false);

    preg_match("/'nonce-([A-Za-z0-9]+)'/", $respuesta->headers->get('Content-Security-Policy'), $nonce);
    preg_match('/<script\b([^>]*)>(?:(?!<\/script>).)*?portal-preloader/s', $respuesta->getContent(), $scriptDeMovimiento);

    expect($respuesta->getContent())->toMatch('/<p\s[^>]*x-contador data-contador="2"[^>]*>\s*2\s*<\/p>/')
        ->and($scriptDeMovimiento)->not->toBeEmpty()
        ->and($scriptDeMovimiento[1])->toContain('nonce="'.$nonce[1].'"');
});
