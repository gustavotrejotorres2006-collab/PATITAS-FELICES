<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Producto extends Model
{
    use SoftDeletes;

    /**
     * Etapas de vida a las que se dirige un producto (filtro de la tienda).
     *
     * @var list<string>
     */
    public const ETAPAS_VIDA = ['cachorro', 'adulto', 'senior', 'todas'];

    /**
     * Tamaños de mascota a los que se dirige un producto (filtro de la tienda).
     *
     * @var list<string>
     */
    public const TAMANOS_MASCOTA = ['mini', 'chica', 'mediana', 'grande', 'todas'];

    /**
     * Etiquetas para mostrar de cada etapa de vida (valor => etiqueta).
     */
    public const ETIQUETAS_ETAPAS_VIDA = [
        'cachorro' => 'Cachorro',
        'adulto' => 'Adulto',
        'senior' => 'Senior',
        'todas' => 'Todas las etapas',
    ];

    /**
     * Etiquetas para mostrar de cada tamaño de mascota (valor => etiqueta).
     */
    public const ETIQUETAS_TAMANOS_MASCOTA = [
        'mini' => 'Mini',
        'chica' => 'Chica',
        'mediana' => 'Mediana',
        'grande' => 'Grande',
        'todas' => 'Todos los tamaños',
    ];

    protected $table = 'productos';

    protected $fillable = ['categoria_id', 'marca_id', 'contenido', 'etapa_vida', 'tamano_mascota', 'codigo', 'codigo_barras', 'nombre', 'descripcion', 'unidad_base', 'costo_referencia', 'precio_venta', 'stock_minimo', 'stock_optimo', 'venta_publico', 'uso_interno', 'maneja_lote', 'maneja_caducidad', 'estado', 'publicado_tienda', 'descripcion_tienda', 'foto_path'];

    protected $casts = [
        'costo_referencia' => 'decimal:2',
        'precio_venta' => 'decimal:2',
        'stock_minimo' => 'decimal:3',
        'stock_optimo' => 'decimal:3',
        'venta_publico' => 'boolean',
        'uso_interno' => 'boolean',
        'maneja_lote' => 'boolean',
        'maneja_caducidad' => 'boolean',
        'publicado_tienda' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaProducto::class, 'categoria_id');
    }

    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class, 'marca_id');
    }

    /**
     * Especies de destino del producto (perro, gato…).
     */
    public function especies(): BelongsToMany
    {
        return $this->belongsToMany(Especie::class, 'especie_producto', 'producto_id', 'especie_id')->withTimestamps();
    }

    public function presentaciones(): HasMany
    {
        return $this->hasMany(PresentacionProducto::class, 'producto_id');
    }

    public function lotes(): HasMany
    {
        return $this->hasMany(LoteInventario::class, 'producto_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'producto_id');
    }

    public function vacuna(): HasOne
    {
        return $this->hasOne(CatalogoVacuna::class, 'producto_id');
    }

    public function pedidoDetalles(): HasMany
    {
        return $this->hasMany(PedidoDetalle::class, 'producto_id');
    }
}
