<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Una sola caja abierta por usuario (Etapa 6, funcionalidad 4: Caja).
 *
 * Añade a `cajas` la columna generada `abierta_usuario_id`, que vale
 * `usuario_id` solo mientras la caja está abierta y NULL cuando está cerrada,
 * con un índice único: los NULL no chocan, por lo que cada usuario puede
 * acumular cajas cerradas pero solo tener una abierta. Es el mismo patrón que
 * el principal activo de `mascota_propietario` (índices parciales no
 * disponibles en MariaDB): VIRTUAL en SQLite, porque `ALTER TABLE ADD COLUMN`
 * no admite columnas STORED, y STORED (PERSISTENT) en MariaDB/MySQL.
 *
 * Antes del DDL se comprueba que ningún usuario tenga ya más de una caja
 * abierta; si lo hay, la migración se detiene sin modificar nada.
 *
 * La columna no es llave foránea y el índice `cajas_usuario_id_estado_index`
 * (que respalda la llave de `usuario_id`) no se toca, así que `down()` no
 * necesita respaldar ninguna llave antes de soltar el índice único.
 *
 * No modifica ni elimina datos.
 */
return new class extends Migration
{
    private const COLUMNA = 'abierta_usuario_id';

    private const INDICE = 'cajas_abierta_usuario_id_unique';

    private const EXPRESION = "case when estado = 'abierta' then usuario_id end";

    /**
     * Crea la columna generada y su índice único tras comprobar los datos.
     */
    public function up(): void
    {
        $this->detenerSiHayCajasAbiertasDuplicadas();

        Schema::table('cajas', function (Blueprint $table): void {
            $columna = $table->unsignedBigInteger(self::COLUMNA)->nullable();

            Schema::getConnection()->getDriverName() === 'sqlite'
                ? $columna->virtualAs(self::EXPRESION)
                : $columna->storedAs(self::EXPRESION);
        });

        Schema::table('cajas', function (Blueprint $table): void {
            $table->unique(self::COLUMNA, self::INDICE);
        });
    }

    /**
     * Elimina el índice único y después la columna generada.
     */
    public function down(): void
    {
        Schema::table('cajas', function (Blueprint $table): void {
            $table->dropUnique(self::INDICE);
        });

        Schema::table('cajas', function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNA);
        });
    }

    /**
     * Lanza una excepción, antes de cualquier DDL, si algún usuario tiene más
     * de una caja abierta. En modo `pretend` no consulta datos.
     *
     * @throws RuntimeException
     */
    private function detenerSiHayCajasAbiertasDuplicadas(): void
    {
        if (DB::pretending()) {
            return;
        }

        $usuarios = DB::table('cajas')
            ->select('usuario_id')
            ->where('estado', 'abierta')
            ->groupBy('usuario_id')
            ->havingRaw('count(*) > 1')
            ->pluck('usuario_id');

        if ($usuarios->isNotEmpty()) {
            throw new RuntimeException(
                'Hay usuarios con más de una caja abierta ('.$usuarios->implode(', ')
                .'); cierra las cajas sobrantes y vuelve a ejecutar la migración.',
            );
        }
    }
};
