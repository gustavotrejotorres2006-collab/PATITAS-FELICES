<?php

/**
 * Verifica que cada factory y cada uno de sus estados persisten un modelo válido
 * (con claves foráneas resueltas) y que las relaciones derivadas son coherentes.
 *
 * Las pruebas de las fases siguientes dependen de estas factories, por eso este
 * archivo actúa como red de seguridad: si una factory se rompe, falla aquí primero.
 */

use App\Models\Atencion;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Producto;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\User;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('persiste un modelo válido con cada factory y estado', function (Model $modelo): void {
    expect($modelo->exists)->toBeTrue();

    $this->assertModelExists($modelo);
})->with([
    'usuario por defecto' => [fn () => UserFactory::new()->create()],
    'usuario conRol' => [fn () => UserFactory::new()->conRol('Auditor')->create()],
    'usuario administrador' => [fn () => UserFactory::new()->administrador()->create()],
    'usuario recepcionista' => [fn () => UserFactory::new()->recepcionista()->create()],
    'usuario veterinario' => [fn () => UserFactory::new()->veterinario()->create()],
    'usuario inactivo' => [fn () => UserFactory::new()->inactivo()->create()],
    'propietario por defecto' => [fn () => PropietarioFactory::new()->create()],
    'propietario inactivo' => [fn () => PropietarioFactory::new()->inactivo()->create()],
    'propietario conMascotas' => [fn () => PropietarioFactory::new()->conMascotas()->create()],
    'mascota por defecto' => [fn () => MascotaFactory::new()->create()],
    'mascota inactiva' => [fn () => MascotaFactory::new()->inactivo()->create()],
    'mascota gato' => [fn () => MascotaFactory::new()->gato()->create()],
    'mascota conPropietario' => [fn () => MascotaFactory::new()->conPropietario()->create()],
    'mascota conVinculoInactivo' => [fn () => MascotaFactory::new()->conVinculoInactivo()->create()],
    'profesional por defecto' => [fn () => ProfesionalFactory::new()->create()],
    'profesional inactivo' => [fn () => ProfesionalFactory::new()->inactivo()->create()],
    'profesional conUsuario' => [fn () => ProfesionalFactory::new()->conUsuario()->create()],
    'profesional veterinario' => [fn () => ProfesionalFactory::new()->veterinario()->create()],
    'profesional conEspecialidad' => [fn () => ProfesionalFactory::new()->conEspecialidad('Cardiología')->create()],
    'servicio por defecto' => [fn () => ServicioFactory::new()->create()],
    'servicio inactivo' => [fn () => ServicioFactory::new()->inactivo()->create()],
    'servicio categoria' => [fn () => ServicioFactory::new()->categoria('Estética')->create()],
    'servicio sinCategoria' => [fn () => ServicioFactory::new()->sinCategoria()->create()],
    'servicio cirugia' => [fn () => ServicioFactory::new()->cirugia()->create()],
    'servicio duracion' => [fn () => ServicioFactory::new()->duracion(45)->create()],
    'espacio por defecto' => [fn () => EspacioClinicoFactory::new()->create()],
    'espacio quirofano' => [fn () => EspacioClinicoFactory::new()->quirofano()->create()],
    'espacio hospitalizacion' => [fn () => EspacioClinicoFactory::new()->hospitalizacion()->create()],
    'espacio ocupado' => [fn () => EspacioClinicoFactory::new()->ocupado()->create()],
    'espacio enLimpieza' => [fn () => EspacioClinicoFactory::new()->enLimpieza()->create()],
    'espacio inactivo' => [fn () => EspacioClinicoFactory::new()->inactivo()->create()],
    'producto por defecto' => [fn () => ProductoFactory::new()->create()],
    'producto inactivo' => [fn () => ProductoFactory::new()->inactivo()->create()],
    'producto manejaLote' => [fn () => ProductoFactory::new()->manejaLote()->create()],
    'producto manejaCaducidad' => [fn () => ProductoFactory::new()->manejaCaducidad()->create()],
    'producto stockMinimo' => [fn () => ProductoFactory::new()->stockMinimo(3)->create()],
    'producto conStock' => [fn () => ProductoFactory::new()->conStock(5)->create()],
    'producto vacuna' => [fn () => ProductoFactory::new()->vacuna()->create()],
    'lote por defecto' => [fn () => LoteInventarioFactory::new()->create()],
    'lote cantidad' => [fn () => LoteInventarioFactory::new()->cantidad(2.5)->create()],
    'lote vencido' => [fn () => LoteInventarioFactory::new()->vencido()->create()],
    'lote agotado' => [fn () => LoteInventarioFactory::new()->agotado()->create()],
    'lote sinCaducidad' => [fn () => LoteInventarioFactory::new()->sinCaducidad()->create()],
    'lote caducaEn' => [fn () => LoteInventarioFactory::new()->caducaEn(0)->create()],
    'cita por defecto' => [fn () => CitaFactory::new()->create()],
    'cita confirmada' => [fn () => CitaFactory::new()->confirmada()->create()],
    'cita cancelada' => [fn () => CitaFactory::new()->cancelada()->create()],
    'cita completada' => [fn () => CitaFactory::new()->completada()->create()],
    'cita urgente' => [fn () => CitaFactory::new()->urgente()->create()],
    'cita enCurso' => [fn () => CitaFactory::new()->enCurso()->create()],
    'cita programadaPara' => [fn () => CitaFactory::new()->programadaPara(now()->addDays(3)->setTime(9, 0), 45)->create()],
    'cita conServicio' => [fn () => CitaFactory::new()->conServicio()->create()],
    'atencion por defecto' => [fn () => AtencionFactory::new()->create()],
    'atencion sinCita' => [fn () => AtencionFactory::new()->sinCita()->create()],
    'atencion sinPropietario' => [fn () => AtencionFactory::new()->sinPropietario()->create()],
    'atencion hospitalizacionRecomendada' => [fn () => AtencionFactory::new()->hospitalizacionRecomendada()->create()],
    'atencion cerrada' => [fn () => AtencionFactory::new()->cerrada()->create()],
    'atencion conNotaClinica' => [fn () => AtencionFactory::new()->conNotaClinica()->create()],
    'atencion conDiagnostico' => [fn () => AtencionFactory::new()->conDiagnostico()->create()],
]);

it('asigna el rol indicado activo y reutiliza el existente', function (): void {
    $primero = UserFactory::new()->veterinario()->create();
    $segundo = UserFactory::new()->veterinario()->create();

    expect($primero->role->nombre)->toBe('Veterinario')
        ->and($primero->role->activo)->toBeTrue()
        ->and($segundo->role_id)->toBe($primero->role_id);
});

it('vincula la cita con el propietario activo de la mascota y un profesional con usuario veterinario', function (): void {
    /** @var Cita $cita */
    $cita = CitaFactory::new()->create();

    $propietarioVinculado = $cita->mascota->propietarios()->wherePivot('estado', 'activo')->first();

    expect($cita->propietario_id)->not->toBeNull()
        ->and($cita->propietario_id)->toBe($propietarioVinculado->id)
        ->and($cita->profesional->user_id)->not->toBeNull()
        ->and($cita->profesional->user->role->nombre)->toBe('Veterinario')
        ->and($cita->fin->diffInMinutes($cita->inicio, true))->toEqual(30);
});

it('adjunta el servicio a la cita con su precio y duración', function (): void {
    $servicio = ServicioFactory::new()->duracion(40)->create();

    $cita = CitaFactory::new()->conServicio($servicio)->create();

    $this->assertDatabaseHas('cita_servicios', [
        'cita_id' => $cita->id,
        'servicio_id' => $servicio->id,
        'duracion_minutos' => 40,
    ]);
});

it('deriva mascota, propietario y profesional de la cita en la atención', function (): void {
    /** @var Atencion $atencion */
    $atencion = AtencionFactory::new()->create();
    $cita = $atencion->cita;

    expect($cita->estado)->toBe('completada')
        ->and($atencion->mascota_id)->toBe($cita->mascota_id)
        ->and($atencion->propietario_id)->toBe($cita->propietario_id)
        ->and($atencion->profesional_id)->toBe($cita->profesional_id)
        ->and($atencion->creado_por)->toBe($cita->profesional->user_id)
        ->and($atencion->notas()->count())->toBe(0);
});

it('reutiliza una cita existente al crear la atención', function (): void {
    $cita = CitaFactory::new()->completada()->create();

    $atencion = AtencionFactory::new()->create(['cita_id' => $cita->id]);

    expect($atencion->mascota_id)->toBe($cita->mascota_id)
        ->and($atencion->profesional_id)->toBe($cita->profesional_id)
        ->and(Cita::query()->count())->toBe(1);
});

it('crea la atención sin cita con mascota, propietario y profesional propios', function (): void {
    $atencion = AtencionFactory::new()->sinCita()->create();

    expect($atencion->cita_id)->toBeNull()
        ->and($atencion->propietario_id)->not->toBeNull()
        ->and($atencion->mascota->propietarios()->whereKey($atencion->propietario_id)->exists())->toBeTrue()
        ->and($atencion->profesional->user_id)->not->toBeNull();
});

it('registra la nota clínica v1 del profesional de la atención', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica('Nota inicial')->create();

    $this->assertDatabaseHas('notas_clinicas', [
        'atencion_id' => $atencion->id,
        'profesional_id' => $atencion->profesional_id,
        'autor_id' => $atencion->creado_por,
        'contenido' => 'Nota inicial',
        'version' => 1,
        'nota_anterior_id' => null,
    ]);
});

it('vincula tres mascotas activas y principales con conMascotas(3)', function (): void {
    /** @var Propietario $propietario */
    $propietario = PropietarioFactory::new()->conMascotas(3)->create();

    $mascotas = $propietario->mascotas()->get();

    expect($mascotas)->toHaveCount(3)
        ->and($mascotas->every(fn (Mascota $mascota): bool => $mascota->pivot->estado === 'activo'
            && (bool) $mascota->pivot->es_principal))->toBeTrue();
});

it('vincula tres mascotas al mismo propietario con conPropietario', function (): void {
    $propietario = PropietarioFactory::new()->create();

    MascotaFactory::new()->count(3)->conPropietario($propietario)->create();

    expect($propietario->mascotas()->wherePivot('estado', 'activo')->count())->toBe(3)
        ->and(Propietario::query()->count())->toBe(1);
});

it('registra el vínculo inactivo con fecha de fin', function (): void {
    $mascota = MascotaFactory::new()->conVinculoInactivo()->create();

    $vinculo = $mascota->propietarios()->first()->pivot;

    expect($vinculo->estado)->toBe('inactivo')
        ->and($vinculo->fecha_fin)->not->toBeNull();
});

it('crea un lote vigente de cinco unidades con conStock(5)', function (): void {
    /** @var Producto $producto */
    $producto = ProductoFactory::new()->conStock(5)->create();

    $lotes = $producto->lotes()->get();

    expect($lotes)->toHaveCount(1)
        ->and((float) $lotes->first()->cantidad_disponible)->toBe(5.0)
        ->and((float) $lotes->first()->cantidad_inicial)->toBe(5.0)
        ->and($lotes->first()->estado)->toBe('disponible')
        ->and($lotes->first()->fecha_caducidad->isFuture())->toBeTrue()
        ->and($producto->lotes()->first()->movimientos()->count())->toBe(0);
});

it('vincula el producto vacuna al catálogo con su stock óptimo', function (): void {
    $producto = ProductoFactory::new()->vacuna(20)->create();

    expect($producto->vacuna)->not->toBeNull()
        ->and((float) $producto->stock_optimo)->toBe(20.0);
});

it('crea el profesional veterinario con un usuario propio', function (): void {
    /** @var Profesional $profesional */
    $profesional = ProfesionalFactory::new()->veterinario()->create();

    expect($profesional->user)->toBeInstanceOf(User::class)
        ->and($profesional->user->role->nombre)->toBe('Veterinario')
        ->and($profesional->user->estado)->toBe('activo');
});
