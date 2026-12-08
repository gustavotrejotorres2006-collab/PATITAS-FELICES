<?php

/**
 * Proceso trabajador de las pruebas de concurrencia contra MariaDB.
 *
 * Cada prueba lanza varias copias de este script como procesos PHP
 * independientes (cada uno con su propia conexión a la base). El script
 * arranca Laravel, espera hasta el instante común `inicio` para que todos
 * compitan a la vez y ejecuta una sola operación de servicio. Imprime en la
 * salida estándar un JSON con el resultado:
 *
 * - `{"ok": true, "id": int}` si la operación terminó bien;
 * - `{"ok": false, "tipo": "validacion", "errores": {...}}` si la rechazó una
 *   regla de negocio (el resultado esperado para los perdedores de la carrera);
 * - `{"ok": false, "tipo": "<clase>", "mensaje": "..."}` ante cualquier otro error
 *   (interbloqueo, error de SQL, etc.), que las pruebas consideran un fallo.
 *
 * Uso: php trabajador.php <tarea en JSON codificada en base64>
 */

use App\Models\Caja;
use App\Models\User;
use App\Services\CajaService;
use App\Services\VentaService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

$raiz = dirname(__DIR__, 3);

require $raiz.'/vendor/autoload.php';

/** @var array{operacion: string, inicio: float, usuario_id: int, datos?: array<string, mixed>, monto?: string, caja_id?: int} $tarea */
$tarea = json_decode((string) base64_decode($argv[1] ?? '', true), true, flags: JSON_THROW_ON_ERROR);

$app = require $raiz.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$usuario = User::query()->findOrFail($tarea['usuario_id']);

while (microtime(true) < $tarea['inicio']) {
    usleep(200);
}

try {
    $id = match ($tarea['operacion']) {
        'vender' => $app->make(VentaService::class)->registrar($tarea['datos'], $usuario)->id,
        'abrir_caja' => $app->make(CajaService::class)->abrir($usuario, $tarea['monto'])->id,
        'retirar' => $app->make(CajaService::class)->registrarMovimiento(
            Caja::query()->findOrFail($tarea['caja_id']),
            'retiro',
            $tarea['monto'],
            'Retiro de prueba de concurrencia',
            $usuario,
        )->id,
    };

    echo json_encode(['ok' => true, 'id' => $id]);
} catch (ValidationException $excepcion) {
    echo json_encode(['ok' => false, 'tipo' => 'validacion', 'errores' => $excepcion->errors()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $excepcion) {
    echo json_encode(['ok' => false, 'tipo' => $excepcion::class, 'mensaje' => $excepcion->getMessage()], JSON_UNESCAPED_UNICODE);
}
