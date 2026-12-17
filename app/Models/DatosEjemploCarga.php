<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DatosEjemploCarga extends Model
{
    protected $table = 'datos_ejemplo_cargas';

    protected $fillable = ['clave'];

    public function registros(): HasMany
    {
        return $this->hasMany(DatosEjemploRegistro::class, 'datos_ejemplo_carga_id');
    }
}
