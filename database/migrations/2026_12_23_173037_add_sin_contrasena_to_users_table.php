<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `sin_contrasena` marca las cuentas creadas con Google que aún no eligen
     * una contraseña. Se rellena a partir de la bitácora: registro con Google
     * sin un restablecimiento posterior.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('sin_contrasena')->default(false)->after('password');
        });

        $creadasConGoogle = DB::table('auditoria')
            ->where('accion', 'cuenta_cliente_registrada')
            ->where('datos_nuevos', 'like', '%"origen":"google"%')
            ->select('user_id');

        $restablecidas = DB::table('auditoria')
            ->where('accion', 'contrasena_restablecida')
            ->whereNotNull('user_id')
            ->select('user_id');

        DB::table('users')
            ->whereIn('id', $creadasConGoogle)
            ->whereNotIn('id', $restablecidas)
            ->update(['sin_contrasena' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('sin_contrasena');
        });
    }
};
