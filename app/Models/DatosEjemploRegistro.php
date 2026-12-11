<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatosEjemploRegistro extends Model
{
    protected $table = 'datos_ejemplo_registros';

    protected $fillable = ['datos_ejemplo_carga_id', 'tabla', 'registro_id'];

    protected $casts = [
        'registro_id' => 'integer',
    ];

    public function carga(): BelongsTo
    {
        return $this->belongsTo(DatosEjemploCarga::class, 'datos_ejemplo_carga_id');
    }
}
