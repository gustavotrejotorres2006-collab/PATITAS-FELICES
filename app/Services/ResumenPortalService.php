<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\Hospitalizacion;
use App\Models\Mascota;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Indicadores y agenda del día que muestra el resumen del portal.
 *
 * "Hoy" es el rango semiabierto [00:00 de hoy, 00:00 de mañana) en la zona
 * horaria de la aplicación, el mismo criterio con el que `CitaController`
 * filtra la agenda por `fecha`. Cuentan y se listan las citas que ocupan la
 * agenda (`Cita::ocupaAgenda()`): no se incluyen las canceladas, las
 * expiradas ni las retenciones de pago (`pendiente_pago`) ya vencidas, aunque
 * todavía no las haya liberado `CitaService::liberarRetencionesVencidas()`.
 * Las marcadas como inasistencia (`no_asistio`) sí cuentan y se listan, aunque
 * ya no ocupen la agenda: son parte del día y la recepción necesita verlas.
 */
class ResumenPortalService
{
    /**
     * Número de mascotas con `estado = activo`; `SoftDeletes` excluye las eliminadas.
     */
    public function pacientesActivos(): int
    {
        return Mascota::query()
            ->where('estado', 'activo')
            ->count();
    }

    /**
     * Número de citas de hoy que ocupan la agenda o quedaron como inasistencia.
     */
    public function citasDeHoy(): int
    {
        return $this->citasVigentesDeHoy()->count();
    }

    /**
     * Número de hospitalizaciones vigentes (`estado = internada`; el alta las
     * deja en `alta`, según `HospitalizacionService`).
     */
    public function hospitalizados(): int
    {
        return Hospitalizacion::query()
            ->where('estado', 'internada')
            ->count();
    }

    /**
     * Primeras citas de hoy (las mismas que cuenta `citasDeHoy()`) en orden
     * cronológico, con mascota, propietario y profesional precargados con las
     * columnas que muestra la vista.
     *
     * @return Collection<int, Cita>
     */
    public function agendaDeHoy(int $limite = 8): Collection
    {
        return $this->citasVigentesDeHoy()
            ->select(['id', 'folio', 'mascota_id', 'propietario_id', 'profesional_id', 'inicio', 'fin', 'estado', 'urgente'])
            ->with([
                'mascota:id,nombre',
                'propietario:id,nombre,apellido',
                'profesional:id,nombre,apellido',
            ])
            ->orderBy('inicio')
            ->orderByDesc('urgente')
            ->orderBy('id')
            ->limit(max(1, $limite))
            ->get();
    }

    /**
     * Consulta base de las citas que inician hoy y ocupan la agenda, más las
     * marcadas como inasistencia.
     *
     * @return Builder<Cita>
     */
    private function citasVigentesDeHoy(): Builder
    {
        $inicioDeHoy = CarbonImmutable::today();

        return Cita::query()
            ->where('inicio', '>=', $inicioDeHoy)
            ->where('inicio', '<', $inicioDeHoy->addDay())
            ->where(function (Builder $query): void {
                $query->ocupaAgenda()->orWhere('citas.estado', 'no_asistio');
            });
    }
}
