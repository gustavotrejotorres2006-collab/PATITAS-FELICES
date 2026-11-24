<?php

namespace App\Services;

use App\Models\Propietario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PropietarioService
{
    /**
     * Número máximo de coincidencias que devuelve `posiblesDuplicados()`.
     */
    private const LIMITE_DUPLICADOS = 10;

    /**
     * Número mínimo de dígitos para comparar teléfonos.
     */
    private const MINIMO_DIGITOS_TELEFONO = 7;

    /**
     * Expresión SQL portable (SQLite/MariaDB) que reduce el teléfono
     * almacenado a sus dígitos, quitando los separadores admitidos.
     */
    private const TELEFONO_NORMALIZADO_SQL = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(telefono, ' ', ''), '-', ''), '(', ''), ')', ''), '.', ''), '+', '')";

    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Propietario
    {
        $data['codigo'] ??= 'P-'.Str::upper((string) Str::ulid());

        return Propietario::query()->create($data);
    }

    /**
     * Registra un propietario sin cuenta de usuario (`user_id` NULL) y deja
     * constancia en la auditoría sin copiar sus datos personales.
     *
     * @param  array<string, mixed>  $datos
     */
    public function registrar(array $datos, int $userId, ?string $ip, ?string $userAgent): Propietario
    {
        return DB::transaction(function () use ($datos, $userId, $ip, $userAgent): Propietario {
            unset($datos['user_id'], $datos['codigo'], $datos['estado']);

            $propietario = $this->create([...$datos, 'user_id' => null]);

            $this->auditoriaService->registrar(
                'propietario_registrado',
                'propietario',
                $propietario->id,
                null,
                $this->auditoriaService->resumenAlta($propietario->codigo, $datos),
                $userId,
                $ip,
                $userAgent,
            );

            return $propietario;
        }, attempts: 3);
    }

    /**
     * Propietarios (activos o inactivos, no eliminados) que comparten el
     * teléfono —comparando solo dígitos— o el correo —sin distinguir
     * mayúsculas— con los datos indicados. Nunca compara por nombre.
     *
     * @return Collection<int, Propietario>
     */
    public function posiblesDuplicados(?string $telefono, ?string $email, ?int $excluirId = null): Collection
    {
        $digitos = $this->soloDigitos($telefono);
        $compararTelefono = strlen($digitos) >= self::MINIMO_DIGITOS_TELEFONO;
        $correo = Str::lower(trim((string) $email));
        $compararCorreo = $correo !== '';

        if (! $compararTelefono && ! $compararCorreo) {
            return new Collection;
        }

        return Propietario::query()
            ->where(function (Builder $query) use ($compararTelefono, $digitos, $compararCorreo, $correo): void {
                if ($compararTelefono) {
                    $query->orWhereRaw(self::TELEFONO_NORMALIZADO_SQL.' = ?', [$digitos]);
                }

                if ($compararCorreo) {
                    $query->orWhereRaw('LOWER(email) = ?', [$correo]);
                }
            })
            ->when($excluirId !== null, fn (Builder $query) => $query->whereKeyNot($excluirId))
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->limit(self::LIMITE_DUPLICADOS)
            ->get(['id', 'codigo', 'nombre', 'apellido', 'telefono', 'email', 'estado']);
    }

    /**
     * Reduce un teléfono a sus dígitos.
     */
    public function soloDigitos(?string $telefono): string
    {
        return (string) preg_replace('/\D/', '', (string) $telefono);
    }

    public function findById(int $id): ?Propietario
    {
        return Propietario::query()->find($id);
    }

    /**
     * @return Collection<int, Propietario>
     */
    public function listActive(): Collection
    {
        return Propietario::query()->where('estado', 'activo')->get();
    }

    /**
     * Busca propietarios activos por código, nombre, apellido, teléfono o
     * correo, ordenados por nombre y limitados a `$limite` resultados.
     *
     * @return Collection<int, Propietario>
     */
    public function buscar(string $termino, int $limite = 20): Collection
    {
        return Propietario::query()
            ->activo()
            ->buscar($termino)
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->limit($limite)
            ->get(['id', 'codigo', 'nombre', 'apellido', 'telefono']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Propietario $propietario, array $data): Propietario
    {
        $propietario->update($data);

        return $propietario->fresh();
    }
}
