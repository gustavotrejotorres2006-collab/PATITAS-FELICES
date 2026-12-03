<?php

namespace Database\Factories;

use App\Models\VinculacionPropietario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory de vinculaciones de propietario (`vinculaciones_propietario`).
 *
 * El modelo no usa `HasFactory`: se instancia con `VinculacionPropietarioFactory::new()`.
 * Solo construye el registro de auditoría; no asigna `propietarios.user_id`.
 *
 * @extends Factory<VinculacionPropietario>
 */
class VinculacionPropietarioFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<VinculacionPropietario>
     */
    protected $model = VinculacionPropietario::class;

    /**
     * Estado por defecto: solicitud pendiente por correo coincidente.
     *
     * @return array{propietario_id: PropietarioFactory, user_id: UserFactory, estado: string, metodo_verificacion: string, evidencia: null, solicitada_por: UserFactory, verificada_por: null, vinculada_at: null, revertida_por: null, revertida_at: null, motivo_reversion: null, snapshot: null}
     */
    public function definition(): array
    {
        return [
            'propietario_id' => PropietarioFactory::new(),
            'user_id' => UserFactory::new(),
            'estado' => VinculacionPropietario::ESTADO_PENDIENTE,
            'metodo_verificacion' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
            'evidencia' => null,
            'solicitada_por' => UserFactory::new(),
            'verificada_por' => null,
            'vinculada_at' => null,
            'revertida_por' => null,
            'revertida_at' => null,
            'motivo_reversion' => null,
            'snapshot' => null,
        ];
    }

    /**
     * Vinculación verificada y activa.
     */
    public function activa(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => VinculacionPropietario::ESTADO_ACTIVA,
            'verificada_por' => UserFactory::new(),
            'vinculada_at' => now(),
            'snapshot' => [
                'mascota_ids' => [],
                'conteos' => ['mascotas' => 0, 'citas' => 0, 'atenciones' => 0, 'cirugias' => 0, 'ventas' => 0],
            ],
        ]);
    }

    /**
     * Vinculación que estuvo activa y fue revertida.
     */
    public function revertida(): static
    {
        return $this->activa()->state(fn (array $attributes): array => [
            'estado' => VinculacionPropietario::ESTADO_REVERTIDA,
            'revertida_por' => UserFactory::new(),
            'revertida_at' => now(),
            'motivo_reversion' => 'Vinculación realizada por error',
        ]);
    }

    /**
     * Verificación presencial con evidencia resumida (nunca el documento completo).
     */
    public function presencial(): static
    {
        return $this->state(fn (array $attributes): array => [
            'metodo_verificacion' => VinculacionPropietario::METODO_PRESENCIAL,
            'evidencia' => 'INE terminación 1234',
        ]);
    }
}
