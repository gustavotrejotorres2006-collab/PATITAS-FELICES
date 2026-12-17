<?php

namespace App\Rules;

use App\Models\Especie;
use App\Models\Raza;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Exige que la raza corresponda a la especie elegida en el mismo formulario.
 *
 * - Si coincide (sin mayúsculas ni acentos) con una raza del catálogo de esa
 *   especie, es válida.
 * - Si coincide solo con razas de otras especies (p. ej. «Siamés» con
 *   especie perro), se rechaza.
 * - Cualquier otro texto se acepta como «Otra raza» (texto libre); el modelo
 *   deja `raza_id` en null.
 */
class RazaDeEspecie implements DataAwareRule, ValidationRule
{
    public const MENSAJE = 'La raza no corresponde a la especie seleccionada.';

    /**
     * @var array<string, mixed>
     */
    private array $datos = [];

    /**
     * @param  string  $campoEspecie  Nombre (con notación de puntos) del campo de especie.
     */
    public function __construct(private string $campoEspecie = 'especie') {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->datos = $data;

        return $this;
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $nombre = Raza::normalizarNombre(is_string($value) ? $value : null);
        $especieId = Especie::idPorClave((string) data_get($this->datos, $this->campoEspecie, ''));

        if ($nombre === '' || $especieId === null) {
            return;
        }

        $coincidencias = Raza::query()
            ->where('tipo', Raza::TIPO_RAZA)
            ->get(['id', 'especie_id', 'nombre'])
            ->filter(fn (Raza $raza): bool => Raza::normalizarNombre($raza->nombre) === $nombre);

        if ($coincidencias->isNotEmpty() && $coincidencias->doesntContain('especie_id', $especieId)) {
            $fail(self::MENSAJE);
        }
    }
}
