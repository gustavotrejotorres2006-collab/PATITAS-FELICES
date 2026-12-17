<?php

/**
 * Regla «bloquear antes de leer» de las transacciones de agenda y quirófano.
 *
 * En MariaDB/MySQL con REPEATABLE READ, InnoDB fija la instantánea de la
 * transacción en su primera lectura sin bloqueo: si esa lectura ocurre antes
 * de esperar un `lockForUpdate()`, las comprobaciones posteriores no ven lo
 * que confirmó quien tenía el candado. La conexión usa READ COMMITTED
 * (`config/database.php`) y, además, cada transacción toma sus candados como
 * primeras sentencias. Estas pruebas fijan ese orden.
 *
 * Limitación: la suite usa SQLite en memoria, que serializa las escrituras y
 * cuya gramática no emite `FOR UPDATE`. No puede reproducirse la carrera ni
 * comprobarse el candado en el SQL; se comprueba la TABLA de cada una de las
 * primeras sentencias de la transacción, en orden, y, si el driver emite el
 * candado (MySQL/MariaDB), también que terminen en `for update`.
 */

use App\Models\BloqueoAgenda;
use App\Models\Profesional;
use App\Services\BloqueoAgendaService;
use App\Services\CitaService;
use App\Services\HospitalizacionService;
use App\Services\RegistroCitaService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\BloqueoAgendaFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Día de las operaciones: martes 1 de diciembre de 2026 (día ISO 2).
 */
const BLOQUEO_LECTURA_FECHA = '2026-12-01';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

/**
 * Ejecuta la acción y devuelve el SQL de las sentencias ejecutadas desde que
 * se abre su primera transacción (las lecturas previas, fuera de ella, no
 * fijan la instantánea).
 *
 * @return list<string>
 */
function bloqueoLecturaSentencias(Closure $accion): array
{
    $enTransaccion = false;
    $sentencias = [];

    Event::listen(TransactionBeginning::class, function () use (&$enTransaccion): void {
        $enTransaccion = true;
    });
    DB::listen(function (QueryExecuted $consulta) use (&$enTransaccion, &$sentencias): void {
        if ($enTransaccion) {
            $sentencias[] = $consulta->sql;
        }
    });

    $accion();

    return $sentencias;
}

/**
 * Comprueba que las primeras sentencias de la transacción sean lecturas de
 * las tablas indicadas, en ese orden, y que lleven `for update` cuando el
 * driver lo emite.
 *
 * @param  list<string>  $sentencias
 * @param  list<string>  $tablas
 */
function bloqueoLecturaEsperarCandados(array $sentencias, array $tablas): void
{
    $primeras = array_slice($sentencias, 0, count($tablas));

    expect(array_map(fn (string $sql): ?string => bloqueoLecturaTabla($sql), $primeras))->toBe($tablas);

    foreach ($primeras as $sql) {
        expect($sql)->toStartWith('select');

        if (DB::connection()->getDriverName() !== 'sqlite') {
            expect($sql)->toEndWith('for update');
        }
    }
}

/**
 * Tabla de la cláusula `from` más externa de la sentencia.
 */
function bloqueoLecturaTabla(string $sql): ?string
{
    return preg_match('/\bfrom [`"]?(\w+)[`"]?/', $sql, $coincidencia) === 1 ? $coincidencia[1] : null;
}

/**
 * Posición de la primera sentencia que lee la tabla indicada.
 *
 * @param  list<string>  $sentencias
 */
function bloqueoLecturaPosicion(array $sentencias, string $tabla): int|false
{
    foreach ($sentencias as $posicion => $sql) {
        if (bloqueoLecturaTabla($sql) === $tabla) {
            return $posicion;
        }
    }

    return false;
}

/**
 * Profesional con jornada de 09:00 a 14:00 el día de las operaciones.
 */
function bloqueoLecturaProfesional(): Profesional
{
    return ProfesionalFactory::new()
        ->conHorario([CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA)->isoWeekday()], '09:00', '14:00')
        ->create();
}

it('agenda una cita bloqueando profesional y mascota antes de leer', function (): void {
    $mascota = MascotaFactory::new()->conPropietario()->create();
    $propietario = $mascota->propietarios()->firstOrFail();
    $profesional = bloqueoLecturaProfesional();
    $servicios = new Collection([ServicioFactory::new()->duracion(30)->create()->load('categoria')]);
    $usuarioId = UserFactory::new()->recepcionista()->create()->id;

    $sentencias = bloqueoLecturaSentencias(fn () => app(CitaService::class)->schedule(
        $mascota,
        $propietario,
        $profesional,
        $servicios,
        CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 10:00'),
        false,
        null,
        $usuarioId,
    ));

    bloqueoLecturaEsperarCandados($sentencias, ['citas', 'profesionales', 'mascotas']);
});

it('registra una cita con propietario y mascota existentes bloqueando profesional y mascota antes de leer', function (): void {
    $mascota = MascotaFactory::new()->conPropietario()->create();
    $profesional = bloqueoLecturaProfesional();
    $servicio = ServicioFactory::new()->duracion(30)->create();
    $propietarioId = $mascota->propietarios()->firstOrFail()->id;
    $usuarioId = UserFactory::new()->recepcionista()->create()->id;

    $sentencias = bloqueoLecturaSentencias(fn () => app(RegistroCitaService::class)->registrar([
        'propietario_modo' => 'existente',
        'propietario_id' => $propietarioId,
        'mascota_modo' => 'existente',
        'mascota_id' => $mascota->id,
        'profesional_id' => $profesional->id,
        'servicios' => [$servicio->id],
        'inicio' => CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 10:00'),
        'urgente' => false,
        'motivo' => null,
        'observaciones' => null,
    ], $usuarioId));

    bloqueoLecturaEsperarCandados($sentencias, ['profesionales', 'mascotas']);
});

it('reprograma una cita bloqueando cita, profesional destino y mascota antes de leer', function (): void {
    $cita = CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 10:00'))
        ->conServicio(ServicioFactory::new()->duracion(30)->create())
        ->create(['profesional_id' => bloqueoLecturaProfesional()->id]);
    $destino = bloqueoLecturaProfesional();
    $usuarioId = UserFactory::new()->recepcionista()->create()->id;

    $sentencias = bloqueoLecturaSentencias(fn () => app(CitaService::class)->reschedule(
        $cita,
        $destino,
        CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 12:00'),
        $usuarioId,
    ));

    bloqueoLecturaEsperarCandados($sentencias, ['citas', 'profesionales', 'mascotas']);
});

it('programa una cirugía bloqueando atención, quirófano y profesionales antes de leer las notas', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $datos = [
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'programada_at' => BLOQUEO_LECTURA_FECHA.'T10:00',
        'duracion_minutos' => 60,
    ];
    $usuario = $atencion->profesional->user;

    $sentencias = bloqueoLecturaSentencias(fn () => app(HospitalizacionService::class)->scheduleSurgery($datos, $usuario));

    bloqueoLecturaEsperarCandados($sentencias, ['atenciones', 'espacios_clinicos', 'profesionales']);
    expect(bloqueoLecturaPosicion($sentencias, 'notas_clinicas'))->toBeGreaterThan(2);
});

it('reprograma una cirugía bloqueando atención, cirugía, quirófano y profesionales antes de leer', function (): void {
    $cirugia = CirugiaFactory::new()->create(['programada_at' => CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 10:00')]);
    $usuario = $cirugia->atencion->profesional->user;

    $sentencias = bloqueoLecturaSentencias(fn () => app(HospitalizacionService::class)->rescheduleSurgery($cirugia, [
        'espacio_id' => $cirugia->espacio_id,
        'cirujano_id' => $cirugia->cirujano_id,
        'anestesiologo_id' => $cirugia->anestesiologo_id,
        'programada_at' => '2026-12-02T15:00',
        'duracion_minutos' => 60,
        'consentimiento_firmado' => '1',
    ], $usuario));

    bloqueoLecturaEsperarCandados($sentencias, ['atenciones', 'cirugias', 'espacios_clinicos', 'profesionales']);
});

it('un cierre de clínica bloquea todas las filas de profesionales en una sola sentencia', function (): void {
    ProfesionalFactory::new()->count(3)->create();
    $administradorId = UserFactory::new()->administrador()->create()->id;

    $sentencias = bloqueoLecturaSentencias(fn () => app(BloqueoAgendaService::class)->registrar([
        'profesional_id' => null,
        'inicio' => CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 10:00'),
        'fin' => CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 12:00'),
        'motivo' => null,
    ], $administradorId, null, null));

    bloqueoLecturaEsperarCandados($sentencias, ['profesionales']);
    expect($sentencias[0])->not->toContain('where')
        ->and($sentencias[0])->toContain('order by');
});

it('un bloqueo de profesional bloquea solo la fila de ese profesional', function (): void {
    $profesional = ProfesionalFactory::new()->create();
    $administradorId = UserFactory::new()->administrador()->create()->id;

    $sentencias = bloqueoLecturaSentencias(fn () => app(BloqueoAgendaService::class)->registrar([
        'profesional_id' => $profesional->id,
        'inicio' => CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 10:00'),
        'fin' => CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 12:00'),
        'motivo' => null,
    ], $administradorId, null, null));

    bloqueoLecturaEsperarCandados($sentencias, ['profesionales']);
    expect($sentencias[0])->toContain('where');
});

it('convertir un bloqueo en cierre de clínica bloquea primero el bloqueo y después todos los profesionales', function (): void {
    $bloqueo = BloqueoAgendaFactory::new()
        ->entre(CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 10:00'), CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 12:00'))
        ->paraProfesional(ProfesionalFactory::new()->create())
        ->create();
    $administradorId = UserFactory::new()->administrador()->create()->id;

    $sentencias = bloqueoLecturaSentencias(fn (): BloqueoAgenda => app(BloqueoAgendaService::class)->actualizar($bloqueo, [
        'profesional_id' => null,
        'inicio' => CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 10:00'),
        'fin' => CarbonImmutable::parse(BLOQUEO_LECTURA_FECHA.' 12:00'),
        'motivo' => null,
    ], $administradorId, null, null));

    bloqueoLecturaEsperarCandados($sentencias, ['bloqueos_agenda', 'profesionales']);
    expect($sentencias[1])->not->toContain('where');
});
