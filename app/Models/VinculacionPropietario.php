<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro auditado de la vinculación de un propietario con una cuenta de usuario.
 *
 * La vinculación efectiva vive en `propietarios.user_id`; este modelo conserva
 * la solicitud, la verificación y, en su caso, la reversión.
 * No usa `HasFactory`: se instancia con `VinculacionPropietarioFactory::new()`.
 */
class VinculacionPropietario extends Model
{
    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_ACTIVA = 'activa';

    public const ESTADO_REVERTIDA = 'revertida';

    public const ESTADO_RECHAZADA = 'rechazada';

    public const ESTADO_EXPIRADA = 'expirada';

    public const METODO_CORREO_COINCIDENTE = 'correo_coincidente';

    public const METODO_PRESENCIAL = 'presencial';

    /**
     * Vinculación trasladada desde un propietario duplicado al fusionarlo.
     */
    public const METODO_FUSION = 'fusion';

    /**
     * Ficha creada por el propio cliente desde el portal: queda vinculada a la
     * cuenta que la registró. No forma parte de los métodos que el
     * Administrador puede elegir (`VinculacionPropietarioService::METODOS`).
     */
    public const METODO_ALTA_PORTAL = 'alta_portal';

    protected $table = 'vinculaciones_propietario';

    /**
     * Atributos asignables masivamente. Se conservan todos (incluidos
     * `estado`, `verificada_por` y `metodo_verificacion`) porque esta tabla es
     * una bitácora que solo escribe `VinculacionPropietarioService`, que crea
     * cada registro con `create()` a partir de valores fijados en el servidor
     * y nunca con datos de la petición; los cierres usan `forceFill()`.
     *
     * @var list<string>
     */
    protected $fillable = [
        'propietario_id',
        'user_id',
        'estado',
        'metodo_verificacion',
        'evidencia',
        'solicitada_por',
        'verificada_por',
        'vinculada_at',
        'revertida_por',
        'revertida_at',
        'motivo_reversion',
        'snapshot',
    ];

    /**
     * Conversiones de atributos.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'vinculada_at' => 'datetime',
            'revertida_at' => 'datetime',
        ];
    }

    /**
     * Propietario provisional que se vincula.
     */
    public function propietario(): BelongsTo
    {
        return $this->belongsTo(Propietario::class, 'propietario_id');
    }

    /**
     * Cuenta de usuario a la que se vincula el propietario.
     */
    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Usuario que solicitó la vinculación.
     */
    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitada_por');
    }

    /**
     * Usuario del personal que verificó la vinculación.
     */
    public function verificador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verificada_por');
    }

    /**
     * Usuario que revirtió la vinculación.
     */
    public function revertidor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revertida_por');
    }

    /**
     * Limita la consulta a las vinculaciones activas.
     */
    #[Scope]
    protected function activa(Builder $query): void
    {
        $query->where('vinculaciones_propietario.estado', self::ESTADO_ACTIVA);
    }

    /**
     * Limita la consulta a las solicitudes de vinculación pendientes de revisión.
     */
    #[Scope]
    protected function pendiente(Builder $query): void
    {
        $query->where('vinculaciones_propietario.estado', self::ESTADO_PENDIENTE);
    }
}
