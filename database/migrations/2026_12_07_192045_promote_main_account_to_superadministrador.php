<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Convierte la cuenta principal existente en Superadministrador.
 *
 * Si todavía no hay ningún Superadministrador, crea el rol y se lo asigna a
 * la cuenta activa más antigua (menor id) con el rol Administrador. En una
 * base sin Administradores no hace nada: el comando
 * `app:create-administrator` creará después la cuenta principal.
 *
 * Usa el constructor de consultas en lugar de modelos para no depender del
 * código de la aplicación en el momento de migrar.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $existeSuperadministrador = DB::table('users')
                ->join('roles', 'roles.id', '=', 'users.role_id')
                ->whereRaw('LOWER(roles.nombre) = ?', ['superadministrador'])
                ->exists();

            if ($existeSuperadministrador) {
                return;
            }

            $cuentaPrincipal = DB::table('users')
                ->join('roles', 'roles.id', '=', 'users.role_id')
                ->whereRaw('LOWER(roles.nombre) = ?', ['administrador'])
                ->where('users.estado', 'activo')
                ->orderBy('users.id')
                ->value('users.id');

            if ($cuentaPrincipal === null) {
                return;
            }

            $rolId = $this->rolId('Superadministrador', 'Cuenta principal del portal');

            DB::table('users')->where('id', $cuentaPrincipal)->update([
                'role_id' => $rolId,
                'updated_at' => now(),
            ]);
        });
    }

    /**
     * Devuelve las cuentas Superadministrador al rol Administrador y elimina
     * el rol Superadministrador.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            $superadministrador = DB::table('roles')
                ->whereRaw('LOWER(nombre) = ?', ['superadministrador'])
                ->value('id');

            if ($superadministrador === null) {
                return;
            }

            DB::table('users')->where('role_id', $superadministrador)->update([
                'role_id' => $this->rolId('Administrador', 'Acceso administrador al portal'),
                'updated_at' => now(),
            ]);

            DB::table('roles')->where('id', $superadministrador)->delete();
        });
    }

    /**
     * Id del rol con el nombre indicado (sin distinguir mayúsculas), creándolo activo si no existe.
     */
    private function rolId(string $nombre, string $descripcion): int
    {
        $id = DB::table('roles')->whereRaw('LOWER(nombre) = ?', [strtolower($nombre)])->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('roles')->insertGetId([
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
