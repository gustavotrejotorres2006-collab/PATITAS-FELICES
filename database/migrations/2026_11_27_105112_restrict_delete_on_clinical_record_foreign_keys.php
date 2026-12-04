<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Protege el expediente clínico contra el borrado en cascada (P-09).
 *
 * Cambia a `restrictOnDelete` las llaves foráneas que hoy eliminan en cascada el
 * historial al borrar su registro padre: notas, signos vitales, diagnósticos,
 * cirugías y hospitalizaciones de una atención, los insumos de una cirugía y los
 * monitoreos de una hospitalización. A partir de esta migración la base de datos
 * rechaza el borrado físico de una atención (o cirugía u hospitalización) que
 * conserve historial, incluso por SQL directo.
 *
 * No modifica columnas ni datos: cada llave se elimina y se vuelve a crear con el
 * mismo nombre (`{tabla}_{columna}_foreign`), las mismas columnas y otra política.
 *
 * - MariaDB/MySQL: `DROP FOREIGN KEY` conserva el índice de la columna y el
 *   `ADD CONSTRAINT` posterior lo reutiliza; no se reconstruye la tabla.
 * - SQLite: Laravel reconstruye cada tabla (tabla temporal, copia de filas,
 *   renombrado) con las llaves foráneas desactivadas, y recrea sus índices. Las
 *   migraciones en SQLite no se ejecutan dentro de una transacción, por lo que el
 *   `PRAGMA foreign_keys = OFF` del proceso sí surte efecto y la reconstrucción
 *   no dispara cascadas sobre las tablas hijas.
 *
 * Las llaves `atencion_id` con `nullOnDelete` de vacunaciones, desparasitaciones,
 * antecedentes clínicos y seguimientos se conservan: esos registros pertenecen a
 * la mascota y la protección de la atención se completa en el modelo `Atencion`.
 */
return new class extends Migration
{
    /**
     * Llaves foráneas a proteger: tabla hija => [columna, tabla referida].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const LLAVES = [
        'signos_vitales' => ['atencion_id', 'atenciones'],
        'notas_clinicas' => ['atencion_id', 'atenciones'],
        'atencion_diagnosticos' => ['atencion_id', 'atenciones'],
        'cirugias' => ['atencion_id', 'atenciones'],
        'hospitalizaciones' => ['atencion_id', 'atenciones'],
        'cirugia_insumos' => ['cirugia_id', 'cirugias'],
        'monitoreos_hospitalarios' => ['hospitalizacion_id', 'hospitalizaciones'],
    ];

    /**
     * Ejecuta la migración: cascada → restrict.
     */
    public function up(): void
    {
        $this->redefinirLlaves(cascada: false);
    }

    /**
     * Revierte la migración: restrict → cascada (comportamiento original).
     */
    public function down(): void
    {
        $this->redefinirLlaves(cascada: true);
    }

    /**
     * Elimina y vuelve a crear cada llave foránea con la política indicada.
     */
    private function redefinirLlaves(bool $cascada): void
    {
        foreach (self::LLAVES as $tabla => [$columna, $referida]) {
            Schema::table($tabla, function (Blueprint $table) use ($columna, $referida, $cascada): void {
                $table->dropForeign([$columna]);

                $llave = $table->foreign($columna)->references('id')->on($referida);

                $cascada ? $llave->cascadeOnDelete() : $llave->restrictOnDelete();
            });
        }
    }
};
