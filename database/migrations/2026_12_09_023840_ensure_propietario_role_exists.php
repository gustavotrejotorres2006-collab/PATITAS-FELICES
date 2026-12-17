<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Garantiza que exista el rol «Propietario» de las cuentas del portal de clientes.
 *
 * Si ya hay un rol con ese nombre (sin distinguir mayúsculas) no lo modifica,
 * aunque esté desactivado: activarlo o no es decisión de la administración.
 *
 * Usa el constructor de consultas en lugar de modelos para no depender del
 * código de la aplicación en el momento de migrar.
 */
return new class extends Migration
{
    /**
     * Crea el rol Propietario activo si aún no existe.
     */
    public function up(): void
    {
        $existe = DB::table('roles')
            ->whereRaw('LOWER(nombre) = ?', ['propietario'])
            ->exists();

        if ($existe) {
            return;
        }

        DB::table('roles')->insert([
            'nombre' => 'Propietario',
            'descripcion' => 'Cuenta de cliente del portal de propietarios.',
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Elimina el rol Propietario solo si ninguna cuenta lo usa; si alguna lo
     * tiene asignado lo conserva para no dejar usuarios sin rol.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            $roles = DB::table('roles')
                ->whereRaw('LOWER(nombre) = ?', ['propietario'])
                ->pluck('id');

            foreach ($roles as $rolId) {
                $enUso = DB::table('users')->where('role_id', $rolId)->exists();

                if (! $enUso) {
                    DB::table('roles')->where('id', $rolId)->delete();
                }
            }
        });
    }
};
