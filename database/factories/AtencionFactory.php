<?php

namespace Database\Factories;

use App\Models\Atencion;
use App\Models\AtencionDiagnostico;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\NotaClinica;
use App\Models\Profesional;
use App\Models\SignosVitales;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de atenciones clínicas (`atenciones`).
 *
 * El modelo no usa `HasFactory`: se instancia con `AtencionFactory::new()`.
 *
 * Por defecto crea una cita completada y deriva de ella mascota, propietario y
 * profesional, igual que `ClinicaService::recordAppointment()`. Para reutilizar una
 * cita existente basta con `AtencionFactory::new()->create(['cita_id' => $cita->id])`.
 *
 * Importante: la atención se crea SIN nota clínica ni diagnóstico. Los flujos
 * `ClinicaService::appendNote()`, `HospitalizacionService::scheduleSurgery()` y
 * `HospitalizacionService::admit()` exigen al menos una nota: usa `conNotaClinica()`.
 * `admit()` además requiere `hospitalizacionRecomendada()` y `scheduleSurgery()`
 * requiere propietario (no uses `sinPropietario()` en ese caso).
 *
 * @extends Factory<Atencion>
 */
class AtencionFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<Atencion>
     */
    protected $model = Atencion::class;

    /**
     * Estado por defecto: atención abierta registrada hace una hora.
     *
     * El orden de las claves importa: cada closure lee las claves anteriores ya resueltas.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folio' => 'ATN-'.Str::upper((string) Str::ulid()),
            'cita_id' => CitaFactory::new()->completada(),
            'mascota_id' => fn (array $attributes): int|MascotaFactory => $this->cita($attributes)?->mascota_id
                ?? MascotaFactory::new()->conPropietario(),
            'propietario_id' => fn (array $attributes): ?int => ($cita = $this->cita($attributes))
                ? $cita->propietario_id
                : $this->propietarioActivoDe($attributes['mascota_id'] ?? null),
            'profesional_id' => fn (array $attributes): int|ProfesionalFactory|null => ($cita = $this->cita($attributes))
                ? $cita->profesional_id
                : ProfesionalFactory::new()->veterinario(),
            'creado_por' => fn (array $attributes): int|UserFactory => Profesional::query()
                ->find($attributes['profesional_id'] ?? null)?->user_id
                ?? UserFactory::new()->veterinario(),
            'fecha_atencion' => now()->subHour(),
            'estado' => 'abierta',
            'motivo' => 'Consulta de revisión general.',
            'hospitalizacion_recomendada' => false,
        ];
    }

    /**
     * Atención sin cita: crea mascota con propietario y profesional veterinario propios.
     */
    public function sinCita(): static
    {
        return $this->state(fn (array $attributes): array => [
            'cita_id' => null,
        ]);
    }

    /**
     * Atención sin propietario (`scheduleSurgery()` la rechaza por falta de consentimiento).
     */
    public function sinPropietario(): static
    {
        return $this->state(fn (array $attributes): array => [
            'propietario_id' => null,
        ]);
    }

    /**
     * Atención que recomienda hospitalización (requisito de `admit()`).
     */
    public function hospitalizacionRecomendada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'hospitalizacion_recomendada' => true,
        ]);
    }

    /**
     * Atención cerrada, como la deja `ClinicaService::closeAttention()`.
     *
     * Rellena `cerrada_at` (hace media hora) y `cerrada_por` con el creador de la
     * atención, que en la factory es el usuario del profesional responsable.
     * Sirve para verificar que los flujos que exigen una atención 'abierta'
     * (notas, monitoreo, cirugía, ingreso y selectores del tablero) la rechazan.
     */
    public function cerrada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'cerrada',
            'cerrada_at' => now()->subMinutes(30),
            'cerrada_por' => fn (array $attributes): ?int => $attributes['creado_por'] ?? null,
        ]);
    }

    /**
     * Registra la nota clínica inicial (versión 1) del profesional de la atención,
     * con el creador de la atención como autor.
     */
    public function conNotaClinica(string $contenido = 'Paciente estable; se registra la exploración física inicial.'): static
    {
        return $this->afterCreating(function (Atencion $atencion) use ($contenido): void {
            NotaClinica::query()->create([
                'atencion_id' => $atencion->id,
                'profesional_id' => $atencion->profesional_id,
                'autor_id' => $atencion->creado_por,
                'contenido' => $contenido,
                'version' => 1,
                'nota_anterior_id' => null,
            ]);
        });
    }

    /**
     * Registra un diagnóstico personalizado, como hace `recordAppointment()`.
     */
    public function conDiagnostico(string $diagnostico = 'Paciente clínicamente sano.'): static
    {
        return $this->afterCreating(function (Atencion $atencion) use ($diagnostico): void {
            AtencionDiagnostico::query()->create([
                'atencion_id' => $atencion->id,
                'diagnostico_id' => null,
                'diagnostico_personalizado' => $diagnostico,
                'observaciones' => null,
            ]);
        });
    }

    /**
     * Registra una toma de signos vitales dentro de rangos normales.
     */
    public function conSignosVitales(): static
    {
        return $this->afterCreating(function (Atencion $atencion): void {
            SignosVitales::query()->create([
                'atencion_id' => $atencion->id,
                'peso_kg' => 12.5,
                'temperatura_c' => 38.5,
                'frecuencia_cardiaca' => 100,
                'frecuencia_respiratoria' => 24,
            ]);
        });
    }

    /**
     * Obtiene la cita referida por los atributos ya resueltos, si existe.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function cita(array $attributes): ?Cita
    {
        $citaId = $attributes['cita_id'] ?? null;

        return $citaId === null ? null : Cita::query()->find($citaId);
    }

    /**
     * Devuelve el propietario con vínculo activo de la mascota, priorizando el principal.
     */
    private function propietarioActivoDe(mixed $mascotaId): ?int
    {
        if ($mascotaId === null) {
            return null;
        }

        return Mascota::query()->find($mascotaId)?->propietarios()
            ->wherePivot('estado', 'activo')
            ->orderByDesc('mascota_propietario.es_principal')
            ->first()
            ?->id;
    }
}
