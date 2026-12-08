<?php

/**
 * Registro de clientes desde recepción (`PropietarioController` y
 * `MascotaController`, `PropietarioRequest`, `PropietarioService::registrar()`,
 * `PropietarioService::posiblesDuplicados()` y
 * `MascotaService::registrarParaPropietario()`):
 *
 * - La Recepcionista registra propietarios sin cuenta de usuario y mascotas
 *   para propietarios activos, pero no edita ninguno de los dos.
 * - El alta exige teléfono; el correo es opcional; `user_id`, `codigo` y
 *   `estado` los fija el servidor.
 * - Un teléfono (solo dígitos) o correo (sin mayúsculas) ya registrado detiene
 *   el alta hasta que se confirma que es otra persona.
 * - Cada alta queda en la auditoría sin valores personales.
 *
 * La matriz general de acceso por rol la cubre `Autorizacion/MatrizRolesTest`.
 */

use App\Models\Auditoria;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
use App\Services\MascotaService;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Datos válidos del alta de un propietario.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function recepcionDatosPropietario(array $cambios = []): array
{
    return array_merge([
        'nombre' => 'Ana',
        'apellido' => 'Ramírez',
        'telefono' => '55 1234 5678',
        'email' => 'ana.ramirez@example.test',
        'direccion' => 'Calle del Parque 10',
    ], $cambios);
}

/**
 * Datos válidos del alta de una mascota.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function recepcionDatosMascota(array $cambios = []): array
{
    return array_merge([
        'nombre' => 'Moka',
        'especie' => 'perro',
        'raza' => 'Mestiza',
        'microchip' => 'CHIP-RECEPCION-1',
    ], $cambios);
}

function recepcionRecepcionista(): User
{
    return UserFactory::new()->recepcionista()->create();
}

describe('alta de propietario', function (): void {
    it('registra un propietario sin cuenta de usuario y sin crear usuarios', function (): void {
        $recepcionista = recepcionRecepcionista();
        $usuariosAntes = User::query()->count();

        $respuesta = $this->actingAs($recepcionista)
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario());

        $propietario = Propietario::query()->sole();
        $respuesta->assertRedirect(route('portal.propietarios.show', $propietario))
            ->assertSessionHasNoErrors();

        expect($propietario->user_id)->toBeNull()
            ->and($propietario->estado)->toBe('activo')
            ->and($propietario->codigo)->toStartWith('P-')
            ->and($propietario->telefono)->toBe('55 1234 5678')
            ->and(User::query()->count())->toBe($usuariosAntes);
    });

    it('registra un propietario sin correo electrónico', function (): void {
        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['email' => null]))
            ->assertSessionHasNoErrors();

        expect(Propietario::query()->sole()->email)->toBeNull();
    });

    it('ignora el user_id, el código y el estado enviados en el formulario', function (): void {
        $recepcionista = recepcionRecepcionista();

        $this->actingAs($recepcionista)
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario([
                'user_id' => $recepcionista->id,
                'codigo' => 'P-FALSO',
                'estado' => 'inactivo',
            ]))
            ->assertSessionHasNoErrors();

        $propietario = Propietario::query()->sole();

        expect($propietario->user_id)->toBeNull()
            ->and($propietario->codigo)->not->toBe('P-FALSO')
            ->and($propietario->estado)->toBe('activo');
    });

    it('exige el teléfono en el alta', function (): void {
        $this->actingAs(recepcionRecepcionista())
            ->from(route('portal.propietarios.create'))
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['telefono' => '']))
            ->assertRedirect(route('portal.propietarios.create'))
            ->assertSessionHasErrors(['telefono' => 'El teléfono es obligatorio para registrar un propietario nuevo.']);

        $this->assertDatabaseCount('propietarios', 0);
    });

    it('rechaza un teléfono con formato inválido', function (string $telefono): void {
        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['telefono' => $telefono]))
            ->assertSessionHasErrors('telefono');

        $this->assertDatabaseCount('propietarios', 0);
    })->with([
        'con letras' => '55-ABCD-5678',
        'menos de 7 caracteres' => '123456',
        'separadores sin dígitos suficientes' => '(55) 12',
        'solo signos' => '+++++++',
        'más de 50 caracteres' => str_repeat('5', 51),
    ]);

    it('acepta teléfonos con los separadores permitidos', function (string $telefono): void {
        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['telefono' => $telefono]))
            ->assertSessionHasNoErrors();

        expect(Propietario::query()->sole()->telefono)->toBe($telefono);
    })->with([
        'exactamente 7 dígitos' => '5512345',
        'internacional con paréntesis y guion' => '+52 (55) 1234-5678',
        'con puntos' => '55.1234.5678',
    ]);

    it('mantiene opcional el teléfono al editar un propietario existente', function (): void {
        $propietario = PropietarioFactory::new()->create(['telefono' => null]);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.propietarios.update', $propietario), ['nombre' => 'Nombre editado'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.propietarios.show', $propietario));

        expect($propietario->refresh()->nombre)->toBe('Nombre editado');
    });

    it('permite editar a un propietario conservando su teléfono heredado', function (): void {
        $propietario = PropietarioFactory::new()->create(['telefono' => '555-001']);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.propietarios.update', $propietario), [
                'nombre' => $propietario->nombre,
                'telefono' => '555-001',
                'direccion' => 'Nueva dirección 42',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.propietarios.show', $propietario));

        $propietario->refresh();

        expect($propietario->telefono)->toBe('555-001')
            ->and($propietario->direccion)->toBe('Nueva dirección 42');
    });

    it('valida el formato completo cuando se cambia un teléfono heredado', function (): void {
        $propietario = PropietarioFactory::new()->create(['telefono' => '555-001']);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.propietarios.update', $propietario), [
                'nombre' => $propietario->nombre,
                'telefono' => '123',
            ])
            ->assertSessionHasErrors('telefono');

        expect($propietario->refresh()->telefono)->toBe('555-001');
    });

    it('acepta reemplazar un teléfono heredado por uno válido', function (): void {
        $propietario = PropietarioFactory::new()->create(['telefono' => '555-001']);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.propietarios.update', $propietario), [
                'nombre' => $propietario->nombre,
                'telefono' => '55 1234 5678',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.propietarios.show', $propietario));

        expect($propietario->refresh()->telefono)->toBe('55 1234 5678');
    });

    it('exige al menos 7 dígitos en el alta aunque el teléfono coincida con uno heredado', function (): void {
        PropietarioFactory::new()->create(['telefono' => '555-001']);

        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['telefono' => '555-001']))
            ->assertSessionHasErrors('telefono');

        expect(Propietario::query()->count())->toBe(1);
    });

    it('conserva los datos capturados cuando la validación falla', function (): void {
        $this->actingAs(recepcionRecepcionista())
            ->from(route('portal.propietarios.create'))
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario([
                'nombre' => 'Lucía Conservada',
                'telefono' => '',
            ]))
            ->assertSessionHasInput('nombre', 'Lucía Conservada');

        $this->from(route('portal.propietarios.create'))
            ->followingRedirects()
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario([
                'nombre' => 'Lucía Conservada',
                'telefono' => '',
            ]))
            ->assertOk()
            ->assertSee('value="Lucía Conservada"', false)
            ->assertSee('El teléfono es obligatorio para registrar un propietario nuevo.');
    });

    it('vuelve al formulario de cita con el propietario recién registrado', function (): void {
        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['volver_a_cita' => '1']))
            ->assertRedirect(route('portal.citas.create', ['propietario_id' => Propietario::query()->sole()->id]));
    });

    it('audita el alta sin copiar los datos personales', function (): void {
        $recepcionista = recepcionRecepcionista();
        $datos = recepcionDatosPropietario();

        $this->actingAs($recepcionista)
            ->post(route('portal.propietarios.store'), $datos)
            ->assertSessionHasNoErrors();

        $propietario = Propietario::query()->sole();
        $auditoria = Auditoria::query()->sole();

        expect($auditoria->accion)->toBe('propietario_registrado')
            ->and($auditoria->entidad)->toBe('propietario')
            ->and($auditoria->entidad_id)->toBe($propietario->id)
            ->and($auditoria->user_id)->toBe($recepcionista->id)
            ->and($auditoria->datos_nuevos['codigo'])->toBe($propietario->codigo)
            ->and($auditoria->datos_nuevos['campos'])->toEqualCanonicalizing(['nombre', 'apellido', 'telefono', 'email', 'direccion']);

        $registro = (string) Auditoria::query()->whereKey($auditoria->id)->toBase()->value('datos_nuevos');

        foreach ($datos as $valor) {
            expect($registro)->not->toContain($valor);
        }
    });

    it('omite de la auditoría los campos que no se informaron', function (): void {
        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['email' => '', 'apellido' => null, 'direccion' => null]))
            ->assertSessionHasNoErrors();

        expect(Auditoria::query()->sole()->datos_nuevos['campos'])->toEqualCanonicalizing(['nombre', 'telefono']);
    });
});

describe('posibles duplicados', function (): void {
    it('detiene el alta cuando el teléfono coincide aunque tenga otro formato', function (): void {
        $existente = PropietarioFactory::new()->create([
            'nombre' => 'Beatriz',
            'apellido' => 'Soto',
            'telefono' => '5512345678',
            'email' => 'beatriz@example.test',
        ]);

        $this->actingAs(recepcionRecepcionista())
            ->from(route('portal.propietarios.create'))
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['telefono' => '(55) 1234-5678']))
            ->assertRedirect(route('portal.propietarios.create'))
            ->assertSessionHasErrors('posible_duplicado')
            ->assertSessionHasInput('telefono', '(55) 1234-5678')
            ->assertSessionHas('posiblesDuplicados', [[
                'id' => $existente->id,
                'codigo' => $existente->codigo,
                'nombre_completo' => 'Beatriz Soto',
                'telefono' => '5512345678',
                'email' => 'beatriz@example.test',
                'estado' => 'activo',
                'coincide_por' => ['telefono'],
            ]]);

        $this->assertDatabaseCount('propietarios', 1);
        $this->assertDatabaseCount('auditoria', 0);
    });

    it('detiene el alta cuando el correo coincide sin distinguir mayúsculas', function (): void {
        PropietarioFactory::new()->create(['telefono' => '5599990000', 'email' => 'ana.ramirez@example.test']);

        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['email' => 'ANA.Ramirez@Example.TEST']))
            ->assertSessionHasErrors('posible_duplicado');

        expect(session('posiblesDuplicados.0.coincide_por'))->toBe(['correo']);
        $this->assertDatabaseCount('propietarios', 1);
    });

    it('detecta como posible duplicado a un propietario inactivo', function (): void {
        PropietarioFactory::new()->inactivo()->create(['telefono' => '55-1234-5678', 'email' => 'otro@example.test']);

        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario())
            ->assertSessionHasErrors('posible_duplicado');

        expect(session('posiblesDuplicados.0.estado'))->toBe('inactivo');
        $this->assertDatabaseCount('propietarios', 1);
    });

    it('no avisa cuando solo coincide el nombre', function (): void {
        PropietarioFactory::new()->create([
            'nombre' => 'Ana',
            'apellido' => 'Ramírez',
            'telefono' => '5500001111',
            'email' => 'otra.ana@example.test',
        ]);

        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario())
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('posiblesDuplicados');

        $this->assertDatabaseCount('propietarios', 2);
    });

    it('registra el propietario cuando se confirma que es otra persona', function (): void {
        PropietarioFactory::new()->create(['telefono' => '5512345678']);

        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario(['confirmar_posible_duplicado' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('propietarios', 2);
        $this->assertDatabaseHas('auditoria', ['accion' => 'propietario_registrado']);
    });

    it('no considera duplicado a un propietario eliminado', function (): void {
        PropietarioFactory::new()->create([
            'telefono' => '5512345678',
            'email' => 'ana.ramirez@example.test',
        ])->delete();

        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario())
            ->assertSessionHasNoErrors();

        expect(Propietario::query()->count())->toBe(1);
    });

    it('muestra las coincidencias y la confirmación al volver al formulario', function (): void {
        $existente = PropietarioFactory::new()->create(['telefono' => '5512345678']);
        $recepcionista = recepcionRecepcionista();

        $this->actingAs($recepcionista)
            ->get(route('portal.propietarios.create'))
            ->assertOk()
            ->assertDontSee('Posible propietario duplicado')
            ->assertDontSee('Confirmo que es una persona distinta y quiero registrarla');

        $this->from(route('portal.propietarios.create'))
            ->post(route('portal.propietarios.store'), recepcionDatosPropietario());

        $this->get(route('portal.propietarios.create'))
            ->assertOk()
            ->assertSee('Posible propietario duplicado')
            ->assertSee($existente->codigo)
            ->assertSee('Usar este propietario')
            ->assertSee(route('portal.propietarios.show', $existente->id), false)
            ->assertSee('Confirmo que es una persona distinta y quiero registrarla');
    });
});

describe('alta de mascota', function (): void {
    it('registra una mascota vinculada como principal sin crear usuarios', function (): void {
        $propietario = PropietarioFactory::new()->create();
        $recepcionista = recepcionRecepcionista();
        $usuariosAntes = User::query()->count();

        $this->actingAs($recepcionista)
            ->post(route('portal.propietarios.mascotas.store', $propietario), recepcionDatosMascota())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.propietarios.show', $propietario));

        $mascota = Mascota::query()->sole();

        expect($mascota->nombre)->toBe('Moka')
            ->and($mascota->estado)->toBe('activo')
            ->and($mascota->propietarios()->wherePivot('es_principal', true)->wherePivot('estado', 'activo')->pluck('propietarios.id')->all())
            ->toBe([$propietario->id])
            ->and(User::query()->count())->toBe($usuariosAntes);
    });

    it('registra el vínculo nuevo con la fecha de inicio de hoy', function (): void {
        $this->travelTo('2026-03-15 18:30:00');
        $propietario = PropietarioFactory::new()->create();

        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.mascotas.store', $propietario), recepcionDatosMascota())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('mascota_propietario', [
            'propietario_id' => $propietario->id,
            'mascota_id' => Mascota::query()->sole()->id,
            'fecha_inicio' => '2026-03-15',
            'fecha_fin' => null,
        ]);
    });

    it('conserva la fecha de inicio al reactivar un vínculo existente', function (): void {
        $propietario = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->create();
        $propietario->mascotas()->attach($mascota, [
            'es_principal' => false,
            'estado' => 'inactivo',
            'fecha_inicio' => '2024-01-10',
        ]);
        $this->travelTo('2026-03-15 10:00:00');

        app(MascotaService::class)->assignOwner($mascota, $propietario, true);

        $this->assertDatabaseHas('mascota_propietario', [
            'propietario_id' => $propietario->id,
            'mascota_id' => $mascota->id,
            'es_principal' => true,
            'estado' => 'activo',
            'fecha_inicio' => '2024-01-10',
        ]);
        $this->assertDatabaseCount('mascota_propietario', 1);
    });

    it('vuelve al formulario de cita con el propietario de la mascota', function (): void {
        $propietario = PropietarioFactory::new()->create();

        $this->actingAs(recepcionRecepcionista())
            ->post(route('portal.propietarios.mascotas.store', $propietario), recepcionDatosMascota(['volver_a_cita' => '1']))
            ->assertRedirect(route('portal.citas.create', ['propietario_id' => $propietario->id]));
    });

    it('responde 404 al registrar una mascota para un propietario inactivo', function (): void {
        $propietario = PropietarioFactory::new()->inactivo()->create();
        $recepcionista = recepcionRecepcionista();

        $this->actingAs($recepcionista)
            ->get(route('portal.propietarios.mascotas.create', $propietario))
            ->assertNotFound();

        $this->post(route('portal.propietarios.mascotas.store', $propietario), recepcionDatosMascota())
            ->assertNotFound();

        $this->assertDatabaseCount('mascotas', 0);
        $this->assertDatabaseCount('auditoria', 0);
    });

    it('rechaza en el servicio el alta para un propietario que dejó de estar activo', function (): void {
        $propietario = PropietarioFactory::new()->create();
        Propietario::query()->whereKey($propietario->id)->update(['estado' => 'inactivo']);

        expect(fn () => app(MascotaService::class)->registrarParaPropietario(
            $propietario,
            recepcionDatosMascota(),
            recepcionRecepcionista()->id,
            null,
            null,
        ))->toThrow(ValidationException::class, 'El propietario no está activo; no se le pueden registrar mascotas.');

        $this->assertDatabaseCount('mascotas', 0);
        $this->assertDatabaseCount('mascota_propietario', 0);
    });

    it('audita el alta con el propietario y sin copiar los valores', function (): void {
        $propietario = PropietarioFactory::new()->create();
        $recepcionista = recepcionRecepcionista();
        $datos = recepcionDatosMascota();

        $this->actingAs($recepcionista)
            ->post(route('portal.propietarios.mascotas.store', $propietario), $datos)
            ->assertSessionHasNoErrors();

        $mascota = Mascota::query()->sole();
        $auditoria = Auditoria::query()->sole();

        expect($auditoria->accion)->toBe('mascota_registrada')
            ->and($auditoria->entidad)->toBe('mascota')
            ->and($auditoria->entidad_id)->toBe($mascota->id)
            ->and($auditoria->user_id)->toBe($recepcionista->id)
            ->and($auditoria->datos_nuevos['codigo'])->toBe($mascota->codigo)
            ->and($auditoria->datos_nuevos['propietario_id'])->toBe($propietario->id)
            ->and($auditoria->datos_nuevos['campos'])->toContain('nombre', 'especie', 'raza', 'microchip');

        $registro = (string) Auditoria::query()->whereKey($auditoria->id)->toBase()->value('datos_nuevos');

        foreach (['Moka', 'Mestiza', 'CHIP-RECEPCION-1'] as $valor) {
            expect($registro)->not->toContain($valor);
        }
    });
});

describe('permisos de edición en las vistas', function (): void {
    it('rechaza con 403 la edición a la Recepcionista', function (string $metodo, Closure $url): void {
        $propietario = PropietarioFactory::new()->conMascotas()->create(['nombre' => 'Original']);

        $this->actingAs(recepcionRecepcionista())
            ->{$metodo}($url($propietario), ['nombre' => 'Alterado', 'especie' => 'gato'])
            ->assertForbidden();

        expect($propietario->refresh()->nombre)->toBe('Original')
            ->and($propietario->mascotas()->value('mascotas.nombre'))->not->toBe('Alterado');
    })->with([
        'propietarios.edit' => ['get', fn (Propietario $p): string => route('portal.propietarios.edit', $p)],
        'propietarios.update' => ['put', fn (Propietario $p): string => route('portal.propietarios.update', $p)],
        'mascotas.edit' => ['get', fn (Propietario $p): string => route('portal.mascotas.edit', $p->mascotas()->first())],
        'mascotas.update' => ['put', fn (Propietario $p): string => route('portal.mascotas.update', $p->mascotas()->first())],
    ]);

    it('oculta la edición a la Recepcionista y le ofrece la ficha', function (): void {
        $propietario = PropietarioFactory::new()->conMascotas()->create();
        $mascota = $propietario->mascotas()->first();
        $this->actingAs(recepcionRecepcionista());

        $this->get(route('portal.propietarios.index'))
            ->assertOk()
            ->assertViewHas('puedeEditar', false)
            ->assertSee('Ver ficha')
            ->assertDontSee(route('portal.propietarios.edit', $propietario), false);

        $this->get(route('portal.propietarios.show', $propietario))
            ->assertOk()
            ->assertViewHas('puedeEditar', false)
            ->assertDontSee(route('portal.propietarios.edit', $propietario), false);

        $this->get(route('portal.mascotas.index'))
            ->assertOk()
            ->assertViewHas('puedeEditar', false)
            ->assertDontSee(route('portal.mascotas.edit', $mascota), false);

        $this->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertViewHas('puedeEditar', false)
            ->assertDontSee(route('portal.mascotas.edit', $mascota), false);
    });

    it('muestra la edición al Administrador', function (): void {
        $propietario = PropietarioFactory::new()->conMascotas()->create();
        $mascota = $propietario->mascotas()->first();
        $this->actingAs(UserFactory::new()->administrador()->create());

        $this->get(route('portal.propietarios.index'))
            ->assertViewHas('puedeEditar', true)
            ->assertSee(route('portal.propietarios.edit', $propietario), false);

        $this->get(route('portal.propietarios.show', $propietario))
            ->assertViewHas('puedeEditar', true)
            ->assertSee(route('portal.propietarios.edit', $propietario), false);

        $this->get(route('portal.mascotas.index'))
            ->assertViewHas('puedeEditar', true)
            ->assertSee(route('portal.mascotas.edit', $mascota), false);

        $this->get(route('portal.mascotas.show', $mascota))
            ->assertViewHas('puedeEditar', true)
            ->assertSee(route('portal.mascotas.edit', $mascota), false);
    });

    it('ofrece agendar una cita desde la ficha del propietario', function (): void {
        $propietario = PropietarioFactory::new()->create();

        $this->actingAs(recepcionRecepcionista())
            ->get(route('portal.propietarios.show', $propietario))
            ->assertOk()
            ->assertSee('Agendar cita')
            ->assertSee(e(route('portal.citas.create', ['propietario_id' => $propietario->id])), false);
    });

    it('enlaza «Inicio» de las migas con el inicio del rol', function (string $rol, string $rutaInicio): void {
        $html = $this->actingAs(UserFactory::new()->conRol($rol)->create())
            ->get(route('portal.propietarios.index'))
            ->assertOk()
            ->getContent();

        expect($html)->toMatch('#<a href="'.preg_quote(route($rutaInicio), '#').'"[^>]*>Inicio</a>#');
    })->with([
        'Recepcionista a la agenda' => ['Recepcionista', 'portal.citas.index'],
        'Administrador al panel' => ['Administrador', 'portal.dashboard'],
    ]);
});

describe('parciales de formulario con prefijo', function (): void {
    it('agrupa los campos del propietario bajo el prefijo', function (): void {
        $this->withViewErrors(['propietario_nuevo.telefono' => 'Teléfono no válido.'])
            ->view('portal.propietarios.partials.form', ['prefijo' => 'propietario_nuevo', 'propietario' => null])
            ->assertSee('name="propietario_nuevo[nombre]"', false)
            ->assertSee('id="propietario_nuevo_telefono"', false)
            ->assertSee('name="propietario_nuevo[email]"', false)
            ->assertSee('name="propietario_nuevo[direccion]"', false)
            ->assertSee('aria-describedby="propietario-nuevo-telefono-error"', false)
            ->assertSee('Teléfono no válido.')
            ->assertDontSee('name="nombre"', false);
    });

    it('conserva los nombres simples del propietario sin prefijo', function (): void {
        $this->withViewErrors([])
            ->view('portal.propietarios.partials.form', ['propietario' => null])
            ->assertSee('name="nombre"', false)
            ->assertSee('name="telefono"', false)
            ->assertDontSee('[nombre]', false);
    });

    it('agrupa los campos de la mascota bajo el prefijo', function (): void {
        $this->withViewErrors([])
            ->view('portal.mascotas.partials.form', ['prefijo' => 'mascota_nueva', 'mascota' => null])
            ->assertSee('name="mascota_nueva[nombre]"', false)
            ->assertSee('name="mascota_nueva[especie]"', false)
            ->assertSee('id="mascota_nueva_nombre"', false)
            ->assertDontSee('name="nombre"', false);
    });
});
