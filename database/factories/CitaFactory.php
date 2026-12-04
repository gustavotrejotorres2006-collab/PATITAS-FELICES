<?php

namespace Database\Factories;

use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Servicio;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Factory de citas (`citas`).
 *
 * El modelo no usa `HasFactory`: se instancia con `CitaFactory::new()`.
 *
 * Por defecto crea una mascota con propietario activo, toma ese propietario para
 * `propietario_id` (igual que valida `CitaController::store()`) y asigna un
 * profesional activo CON usuario Veterinario, para que el portal veterinario y
 * las pruebas de acceso entre profesionales funcionen sin estados adicionales.
 * La cita se crea sin servicios; usa `conServicio()` cuando el flujo los necesite.
 *
 * @extends Factory<Cita>
 */
class CitaFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<Cita>
     */
    protected $model = Cita::class;

    /**
     * Estado por defecto: cita pendiente mañana de 10:00 a 10:30.
     *
     * `propietario_id` y `fin` se derivan de `mascota_id` e `inicio`, por lo que
     * sobrescribir estos últimos mantiene la coherencia. El orden de las claves
     * importa: las closures se evalúan después de las claves anteriores.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folio' => 'CIT-'.Str::upper((string) Str::ulid()),
            'mascota_id' => MascotaFactory::new()->conPropietario(),
            'propietario_id' => fn (array $attributes): ?int => $this->propietarioActivoDe($attributes['mascota_id'] ?? null),
            'profesional_id' => ProfesionalFactory::new()->veterinario(),
            'inicio' => today()->addDay()->setTime(10, 0),
            'fin' => fn (array $attributes): Carbon => Carbon::parse($attributes['inicio'])->addMinutes(30),
            'estado' => 'pendiente',
            'urgente' => false,
            'motivo' => 'Consulta de revisión general.',
            'observaciones' => null,
            'creado_por' => null,
            'confirmado_por' => null,
            'confirmado_at' => null,
        ];
    }

    /**
     * Cita confirmada en este momento.
     */
    public function confirmada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'confirmada',
            'confirmado_at' => now(),
        ]);
    }

    /**
     * Cita cancelada (no bloquea la agenda del profesional).
     */
    public function cancelada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'cancelada',
        ]);
    }

    /**
     * Cita marcada como inasistencia (estado que deja
     * `CitaService::markNoShow()`; no ocupa la agenda).
     */
    public function noAsistio(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'no_asistio',
        ]);
    }

    /**
     * Cita completada (estado que deja `ClinicaService::recordAppointment()`).
     */
    public function completada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'completada',
        ]);
    }

    /**
     * Cita marcada como urgente.
     */
    public function urgente(): static
    {
        return $this->state(fn (array $attributes): array => [
            'urgente' => true,
        ]);
    }

    /**
     * Cita en curso: inició hace 30 minutos y termina ahora. No cambia `estado`
     * porque la aplicación no tiene un estado "en curso".
     */
    public function enCurso(): static
    {
        return $this->state(fn (array $attributes): array => [
            'inicio' => now()->subMinutes(30),
            'fin' => now(),
        ]);
    }

    /**
     * Programa la cita en el horario indicado; `fin` se recalcula con la duración.
     */
    public function programadaPara(DateTimeInterface $inicio, int $duracionMinutos = 30): static
    {
        return $this->state(fn (array $attributes): array => [
            'inicio' => Carbon::instance($inicio),
            'fin' => Carbon::instance($inicio)->addMinutes($duracionMinutos),
        ]);
    }

    /**
     * Adjunta un servicio en `cita_servicios` con su precio y duración actuales.
     * Si no se indica, crea un servicio de consulta. No recalcula `fin`.
     */
    public function conServicio(?Servicio $servicio = null): static
    {
        return $this->afterCreating(function (Cita $cita) use ($servicio): void {
            $servicioAsignado = $servicio ?? ServicioFactory::new()->create();

            $cita->servicios()->attach($servicioAsignado->id, [
                'precio' => $servicioAsignado->precio,
                'duracion_minutos' => $servicioAsignado->duracion_minutos,
            ]);
        });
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
