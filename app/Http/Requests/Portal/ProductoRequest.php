<?php

namespace App\Http\Requests\Portal;

use App\Models\Producto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Valida el alta (POST) y la edición (PUT/PATCH) de un producto de inventario.
 *
 * - `codigo` y `codigo_barras` son únicos también frente a los productos
 *   eliminados (las columnas son únicas en la tabla); en la edición se ignora
 *   el propio producto.
 * - `categoria_id` debe ser una categoría activa, salvo que sea la categoría
 *   actual del producto editado.
 * - `vacuna_id` solo se acepta en el alta: el vínculo con el catálogo de
 *   vacunas no se cambia desde la edición.
 * - `stock_optimo` es obligatorio si el producto es (o será) una vacuna clínica.
 * - `estado` no se expone: se cambia con `CambiarEstadoCatalogoRequest`.
 */
class ProductoRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * El selector de categoría envía la raíz (`categoria_raiz_id`) y la
     * subcategoría (`categoria_id`). Si solo se eligió la raíz, se usa como
     * categoría del producto; la validación de `categoria_id` se aplica igual.
     */
    protected function prepareForValidation(): void
    {
        if (blank($this->input('categoria_id')) && filled($this->input('categoria_raiz_id'))) {
            $this->merge(['categoria_id' => $this->input('categoria_raiz_id')]);
        }
    }

    /**
     * Reglas de validación de la petición actual.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $producto = $this->productoActual();
        $categoriaActualId = $producto?->categoria_id;
        $esVacuna = $producto === null
            ? $this->filled('vacuna_id')
            : $producto->vacuna()->exists();

        $reglas = [
            'categoria_raiz_id' => ['nullable', 'integer'],
            'categoria_id' => [
                'nullable',
                'integer',
                Rule::exists('categorias_productos', 'id')->where(
                    fn (Builder $query) => $query
                        ->where('activo', true)
                        ->when($categoriaActualId !== null, fn (Builder $query) => $query->orWhere('id', $categoriaActualId)),
                ),
            ],
            'marca_id' => [
                'nullable',
                'integer',
                Rule::exists('marcas', 'id')->where(
                    fn (Builder $query) => $query
                        ->where('activo', true)
                        ->when($producto?->marca_id !== null, fn (Builder $query) => $query->orWhere('id', $producto->marca_id)),
                ),
            ],
            'contenido' => ['nullable', 'string', 'max:60'],
            'etapa_vida' => ['nullable', Rule::in(Producto::ETAPAS_VIDA)],
            'tamano_mascota' => ['nullable', Rule::in(Producto::TAMANOS_MASCOTA)],
            'especies' => ['sometimes', 'array', 'max:20'],
            'especies.*' => ['nullable', 'integer', 'distinct', Rule::exists('especies', 'id')],
            'codigo' => ['required', 'string', 'max:100', Rule::unique('productos', 'codigo')->ignore($producto)],
            'codigo_barras' => ['nullable', 'string', 'max:100', Rule::unique('productos', 'codigo_barras')->ignore($producto)],
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'unidad_base' => ['required', 'string', 'max:50'],
            'costo_referencia' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'precio_venta' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'stock_minimo' => ['required', 'numeric', 'min:0', 'max:999999999.999', 'decimal:0,3'],
            'stock_optimo' => [
                Rule::requiredIf($esVacuna),
                'nullable',
                'numeric',
                'gt:0',
                'max:999999999.999',
                'decimal:0,3',
            ],
            'venta_publico' => ['required', 'boolean'],
            'uso_interno' => ['required', 'boolean'],
            'maneja_lote' => ['required', 'boolean'],
            'maneja_caducidad' => ['required', 'boolean'],
            'publicado_tienda' => ['sometimes', 'boolean'],
            'descripcion_tienda' => ['nullable', 'string', 'max:2000'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048'],
        ];

        if ($producto === null) {
            $reglas['vacuna_id'] = [
                'nullable',
                'integer',
                Rule::exists('catalogo_vacunas', 'id')
                    ->where('activo', true)
                    ->whereNull('producto_id'),
            ];
        }

        return $reglas;
    }

    /**
     * Impide publicar productos que no sean vendibles al público o no tengan
     * descripción para la tienda.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->boolean('publicado_tienda')) {
                    return;
                }

                if (! $this->boolean('venta_publico') || $this->boolean('uso_interno')) {
                    $validator->errors()->add('publicado_tienda', 'Solo puedes publicar productos de venta al público y no destinados a uso interno.');
                }

                if (! filled($this->input('descripcion_tienda'))) {
                    $validator->errors()->add('descripcion_tienda', 'Agrega una descripción antes de publicar el producto en la tienda.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.unique' => 'Ya existe un producto con ese código (incluidos los dados de baja).',
            'codigo_barras.unique' => 'Ya existe un producto con ese código de barras.',
            'categoria_id.exists' => 'La categoría seleccionada no existe o está inactiva.',
            'stock_optimo.required' => 'Indica la capacidad óptima para generar alertas del inventario de vacunas.',
            'foto.image' => 'La fotografía debe ser una imagen válida.',
            'foto.mimes' => 'La fotografía debe estar en formato JPEG, PNG o WebP.',
            'foto.max' => 'La fotografía no puede superar los 2 MB.',
            'foto.dimensions' => 'La fotografía no puede superar 2048 píxeles de ancho ni de alto.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'categoria_id' => 'categoría',
            'marca_id' => 'marca',
            'etapa_vida' => 'etapa de vida',
            'tamano_mascota' => 'tamaño de mascota',
            'especies' => 'especies',
            'especies.*' => 'especie',
            'codigo' => 'código',
            'codigo_barras' => 'código de barras',
            'nombre' => 'nombre',
            'descripcion' => 'descripción',
            'unidad_base' => 'unidad base',
            'costo_referencia' => 'costo de referencia',
            'precio_venta' => 'precio de venta',
            'stock_minimo' => 'stock mínimo',
            'stock_optimo' => 'capacidad óptima',
            'venta_publico' => 'venta al público',
            'uso_interno' => 'uso interno',
            'maneja_lote' => 'maneja lote',
            'maneja_caducidad' => 'maneja caducidad',
            'publicado_tienda' => 'publicación en tienda',
            'descripcion_tienda' => 'descripción para la tienda',
            'foto' => 'fotografía del producto',
            'vacuna_id' => 'vacuna',
        ];
    }

    /**
     * Datos del producto aptos para asignación masiva (sin `vacuna_id` ni `estado`).
     *
     * @return array{categoria_id: ?int, codigo: string, codigo_barras: ?string, nombre: string, descripcion: ?string, unidad_base: string, costo_referencia: string, precio_venta: string, stock_minimo: string, stock_optimo: ?string, venta_publico: bool, uso_interno: bool, maneja_lote: bool, maneja_caducidad: bool, publicado_tienda: bool, descripcion_tienda: ?string, marca_id: ?int, contenido: ?string, etapa_vida: ?string, tamano_mascota: ?string}
     */
    public function datosProducto(): array
    {
        $datos = $this->validated();
        $categoriaId = $datos['categoria_id'] ?? null;
        $stockOptimo = $datos['stock_optimo'] ?? null;

        return [
            'categoria_id' => $categoriaId === null ? null : (int) $categoriaId,
            'codigo' => (string) $datos['codigo'],
            'codigo_barras' => filled($datos['codigo_barras'] ?? null) ? (string) $datos['codigo_barras'] : null,
            'nombre' => (string) $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'unidad_base' => (string) $datos['unidad_base'],
            'costo_referencia' => (string) $datos['costo_referencia'],
            'precio_venta' => (string) $datos['precio_venta'],
            'stock_minimo' => (string) $datos['stock_minimo'],
            'stock_optimo' => $stockOptimo === null ? null : (string) $stockOptimo,
            'venta_publico' => $this->boolean('venta_publico'),
            'uso_interno' => $this->boolean('uso_interno'),
            'maneja_lote' => $this->boolean('maneja_lote'),
            'maneja_caducidad' => $this->boolean('maneja_caducidad'),
            'publicado_tienda' => array_key_exists('publicado_tienda', $datos)
                ? $this->boolean('publicado_tienda')
                : ($this->productoActual()?->publicado_tienda ?? false),
            'descripcion_tienda' => array_key_exists('descripcion_tienda', $datos)
                ? (filled($datos['descripcion_tienda']) ? (string) $datos['descripcion_tienda'] : null)
                : $this->productoActual()?->descripcion_tienda,
            ...$this->atributosTienda($datos),
        ];
    }

    /**
     * Marca, contenido, etapa de vida y tamaño. Un campo que el formulario no
     * envía conserva el valor actual (o queda vacío en el alta), para que un
     * formulario que aún no los muestra no borre lo cargado por el catálogo.
     *
     * @param  array<string, mixed>  $datos
     * @return array{marca_id: ?int, contenido: ?string, etapa_vida: ?string, tamano_mascota: ?string}
     */
    private function atributosTienda(array $datos): array
    {
        $actual = $this->productoActual();
        $valor = fn (string $campo): mixed => array_key_exists($campo, $datos)
            ? (filled($datos[$campo]) ? $datos[$campo] : null)
            : $actual?->{$campo};

        $marcaId = $valor('marca_id');

        return [
            'marca_id' => $marcaId === null ? null : (int) $marcaId,
            'contenido' => $valor('contenido') === null ? null : trim((string) $valor('contenido')),
            'etapa_vida' => $valor('etapa_vida'),
            'tamano_mascota' => $valor('tamano_mascota'),
        ];
    }

    /**
     * Especies de destino a sincronizar, o `null` si el formulario no envía el
     * campo (no se tocan). Para poder desmarcarlas todas, el formulario envía
     * un `especies[]` vacío oculto junto a las casillas.
     *
     * @return list<int>|null
     */
    public function especieIds(): ?array
    {
        if (! array_key_exists('especies', $this->validated())) {
            return null;
        }

        return collect($this->validated('especies') ?? [])
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Vacuna del catálogo a vincular en el alta, si se indicó.
     */
    public function vacunaId(): ?int
    {
        $vacunaId = $this->validated('vacuna_id');

        return $vacunaId === null ? null : (int) $vacunaId;
    }

    /**
     * Producto de la ruta en una edición; `null` en el alta.
     */
    private function productoActual(): ?Producto
    {
        $producto = $this->route('producto');

        return $producto instanceof Producto ? $producto : null;
    }
}
