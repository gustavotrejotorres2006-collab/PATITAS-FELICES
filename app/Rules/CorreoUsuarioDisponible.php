<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Exige que ninguna otra cuenta use el correo, sin distinguir mayúsculas.
 *
 * `Rule::unique` compara con `=`, que en SQLite distingue mayúsculas; esta
 * regla compara `LOWER(email)` para que el resultado no dependa del motor ni
 * de cómo se guardaron los correos antiguos. La violación del índice único en
 * una escritura simultánea la traduce `UserService`.
 */
class CorreoUsuarioDisponible implements ValidationRule
{
    public const MENSAJE = 'Ya existe una cuenta con ese correo electrónico.';

    /**
     * @param  int|null  $ignorarUserId  Cuenta editada, que puede conservar su correo.
     */
    public function __construct(private ?int $ignorarUserId = null) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $existe = User::query()
            ->whereRaw('LOWER(email) = ?', [mb_strtolower(trim((string) $value))])
            ->when($this->ignorarUserId !== null, fn ($query) => $query->whereKeyNot($this->ignorarUserId))
            ->exists();

        if ($existe) {
            $fail(self::MENSAJE);
        }
    }
}
