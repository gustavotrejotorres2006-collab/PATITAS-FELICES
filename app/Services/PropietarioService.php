<?php

namespace App\Services;

use App\Models\Propietario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class PropietarioService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Propietario
    {
        $data['codigo'] ??= 'P-'.Str::upper((string) Str::ulid());

        return Propietario::query()->create($data);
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
