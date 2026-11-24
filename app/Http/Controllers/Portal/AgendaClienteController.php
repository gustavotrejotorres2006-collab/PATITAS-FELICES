<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Services\MascotaService;
use App\Services\PropietarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoints JSON de apoyo al formulario guiado de nueva cita: búsqueda de
 * propietarios y mascotas activas de un propietario.
 */
class AgendaClienteController extends Controller
{
    /**
     * Busca propietarios activos por código, nombre, apellido, teléfono o correo.
     *
     * Respuesta: `{"data": [{"id", "codigo", "nombre_completo", "telefono"}]}`.
     */
    public function buscarPropietarios(Request $request, PropietarioService $propietarioService): JsonResponse
    {
        $datos = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $propietarios = $propietarioService->buscar(trim($datos['q']));

        return response()->json([
            'data' => $propietarios->map(fn (Propietario $propietario): array => [
                'id' => $propietario->id,
                'codigo' => $propietario->codigo,
                'nombre_completo' => trim($propietario->nombre.' '.$propietario->apellido),
                'telefono' => $propietario->telefono,
            ])->values(),
        ]);
    }

    /**
     * Lista las mascotas activas vinculadas al propietario; 404 si el
     * propietario no está activo.
     *
     * Respuesta: `{"data": [{"id", "nombre", "especie", "raza"}]}`.
     */
    public function mascotas(Propietario $propietario, MascotaService $mascotaService): JsonResponse
    {
        abort_unless($propietario->estado === 'activo', 404);

        return response()->json([
            'data' => $mascotaService->activasDePropietario($propietario)
                ->map(fn (Mascota $mascota): array => [
                    'id' => $mascota->id,
                    'nombre' => $mascota->nombre,
                    'especie' => $mascota->especie,
                    'raza' => $mascota->raza,
                ])->values(),
        ]);
    }
}
