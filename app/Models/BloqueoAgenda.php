<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class BloqueoAgenda extends Model
{
    protected $table = 'bloqueos_agenda';

    protected $fillable = ['profesional_id', 'inicio', 'fin', 'motivo', 'creado_por'];

    protected $casts = [
        'inicio' => 'datetime',
        'fin' => 'datetime',
    ];

    /**
     * Impide guardar bloqueos con un intervalo vacío o invertido, que nunca
     * se cruzarían con una cita y dejarían la agenda sin bloquear.
     *
     * @throws InvalidArgumentException
     */
    protected static function booted(): void
    {
        static::saving(function (BloqueoAgenda $bloqueo): void {
            if ($bloqueo->inicio !== null && $bloqueo->fin !== null && $bloqueo->fin->lte($bloqueo->inicio)) {
                throw new InvalidArgumentException('El fin del bloqueo debe ser posterior a su inicio.');
            }
        });
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class, 'profesional_id');
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
