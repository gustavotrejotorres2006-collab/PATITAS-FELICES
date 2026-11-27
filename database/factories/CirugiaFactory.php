<?php

namespace Database\Factories;

use App\Models\Atencion;
use App\Models\Cirugia;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de cirugías (`cirugias`).
 *
 * El modelo no usa `HasFactory`: se instancia con `CirugiaFactory::new()`.
 *
 * Por defecto crea una atención abierta con nota clínica, toma de ella el
 * propietario y usa a su profesional como cirujano y a otro veterinario como
 * anestesiólogo, en un quirófano activo y disponible. El consentimiento lo
 * verifica el creador de la atención. Valores de `estado`:
 * {programada, completada, cancelada}.
 *
 * @extends Factory<Cirugia>
 */
class CirugiaFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<Cirugia>
     */
    protected $model = Cirugia::class;

    /**
     * Estado por defecto: cirugía programada para mañana, de 60 minutos.
     *
     * El orden de las claves importa: cada closure lee las claves anteriores ya resueltas.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folio' => 'CIR-'.Str::upper((string) Str::ulid()),
            'atencion_id' => AtencionFactory::new()->conNotaClinica(),
            'espacio_id' => EspacioClinicoFactory::new()->quirofano(),
            'cirujano_id' => fn (array $attributes): int|ProfesionalFactory => $this->atencion($attributes)?->profesional_id
                ?? ProfesionalFactory::new()->veterinario(),
            'anestesiologo_id' => ProfesionalFactory::new()->veterinario(),
            'propietario_id' => fn (array $attributes): int|PropietarioFactory => $this->atencion($attributes)?->propietario_id
                ?? PropietarioFactory::new(),
            'programada_at' => now()->addDay()->startOfMinute(),
            'duracion_minutos' => 60,
            'estado' => 'programada',
            'consentimiento_firmado_at' => now(),
            'consentimiento_verificado_por' => fn (array $attributes): int|UserFactory => $this->atencion($attributes)?->creado_por
                ?? UserFactory::new()->veterinario(),
            'observaciones' => null,
            'completada_at' => null,
            'completada_por' => null,
            'cancelada_at' => null,
            'cancelada_por' => null,
            'motivo_cancelacion' => null,
        ];
    }

    /**
     * Cirugía programada (estado por defecto, explícito para legibilidad).
     */
    public function programada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'programada',
        ]);
    }

    /**
     * Cirugía completada, como la deja `HospitalizacionService::completeSurgery()`
     * (sin insumos). La cierra quien verificó el consentimiento.
     */
    public function completada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'completada',
            'completada_at' => now(),
            'completada_por' => fn (array $attributes): ?int => $attributes['consentimiento_verificado_por'] ?? null,
        ]);
    }

    /**
     * Cirugía cancelada, como la deja `HospitalizacionService::cancelSurgery()`.
     * La cancela quien verificó el consentimiento.
     */
    public function cancelada(string $motivo = 'El propietario solicitó posponer el procedimiento.'): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'cancelada',
            'cancelada_at' => now(),
            'cancelada_por' => fn (array $attributes): ?int => $attributes['consentimiento_verificado_por'] ?? null,
            'motivo_cancelacion' => $motivo,
        ]);
    }

    /**
     * Obtiene la atención referida por los atributos ya resueltos, si existe.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function atencion(array $attributes): ?Atencion
    {
        $atencionId = $attributes['atencion_id'] ?? null;

        return $atencionId === null ? null : Atencion::query()->find($atencionId);
    }
}
