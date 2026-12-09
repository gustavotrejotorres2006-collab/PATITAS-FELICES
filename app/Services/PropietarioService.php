<?php

namespace App\Services;

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Propietario;
use App\Models\Venta;
use App\Models\VinculacionPropietario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PropietarioService
{
    /**
     * Mensaje de error cuando el alta coincide con un propietario existente.
     */
    public const MENSAJE_POSIBLE_DUPLICADO = 'Ya existe un propietario registrado con el mismo teléfono o correo. Revisa las coincidencias: selecciona el existente o confirma que se trata de otra persona.';

    /**
     * Acción de auditoría del borrado definitivo de un propietario sin historial.
     */
    public const ACCION_ELIMINADO_DEFINITIVAMENTE = 'propietario_eliminado_definitivamente';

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
     * Actualiza el propietario y, si cambió algún campo, registra
     * `propietario_actualizado` en la auditoría con los nombres de los
     * campos modificados (nunca sus valores).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(
        Propietario $propietario,
        array $data,
        ?int $userId = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Propietario {
        return DB::transaction(function () use ($propietario, $data, $userId, $ip, $userAgent): Propietario {
            $propietario->update($data);

            $this->auditoriaService->registrarEdicion(
                'propietario_actualizado',
                'propietario',
                $propietario,
                $userId,
                $ip,
                $userAgent,
            );

            return $propietario->fresh();
        }, attempts: 3);
    }

    /**
     * Convierte las coincidencias de `posiblesDuplicados()` en un arreglo
     * serializable para la sesión, indicando por qué dato coincide cada una.
     *
     * @param  Collection<int, Propietario>  $duplicados
     * @param  array<string, mixed>  $datos  Datos del propietario que se intentó registrar.
     * @return list<array{id: int, codigo: string, nombre_completo: string, telefono: ?string, email: ?string, estado: string, coincide_por: list<'telefono'|'correo'>}>
     */
    public function resumenDuplicados(Collection $duplicados, array $datos): array
    {
        $digitos = $this->soloDigitos($datos['telefono'] ?? null);
        $correo = Str::lower(trim((string) ($datos['email'] ?? '')));

        return $duplicados->map(function (Propietario $duplicado) use ($digitos, $correo): array {
            $coincidePor = [];

            if ($digitos !== '' && $this->soloDigitos($duplicado->telefono) === $digitos) {
                $coincidePor[] = 'telefono';
            }

            if ($correo !== '' && Str::lower((string) $duplicado->email) === $correo) {
                $coincidePor[] = 'correo';
            }

            return [
                'id' => $duplicado->id,
                'codigo' => $duplicado->codigo,
                'nombre_completo' => trim($duplicado->nombre.' '.$duplicado->apellido),
                'telefono' => $duplicado->telefono,
                'email' => $duplicado->email,
                'estado' => $duplicado->estado,
                'coincide_por' => $coincidePor,
            ];
        })->values()->all();
    }

    /**
     * Elimina físicamente (`forceDelete`) un propietario que no tenga historial y
     * registra la operación en la auditoría sin copiar sus datos personales.
     *
     * Bloquea la fila del propietario (incluso si ya estaba dado de baja con
     * soft delete) para que nadie le agregue historial entre la verificación y
     * el borrado.
     *
     * @throws ValidationException Si el propietario conserva historial.
     */
    public function eliminarDefinitivamente(
        Propietario $propietario,
        ?int $userId = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): void {
        DB::transaction(function () use ($propietario, $userId, $ip, $userAgent): void {
            $bloqueado = Propietario::withTrashed()
                ->whereKey($propietario->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->asegurarEliminacionDefinitivaPermitida($bloqueado);

            $bloqueado->forceDelete();

            $this->auditoriaService->registrar(
                self::ACCION_ELIMINADO_DEFINITIVAMENTE,
                'propietario',
                $bloqueado->id,
                ['codigo' => $bloqueado->codigo],
                null,
                $userId,
                $ip,
                $userAgent,
            );
        }, attempts: 3);
    }

    /**
     * Guard reutilizable: lanza una excepción con un mensaje claro si el
     * propietario tiene historial y, por tanto, no admite el borrado definitivo.
     *
     * Lo invocan `eliminarDefinitivamente()` y el evento `forceDeleting` del
     * modelo `Propietario`, de modo que también protege un `forceDelete()`
     * directo sobre el modelo.
     *
     * @throws ValidationException
     */
    public function asegurarEliminacionDefinitivaPermitida(Propietario $propietario): void
    {
        $motivos = $this->motivosHistorial($propietario);

        if ($motivos === []) {
            return;
        }

        throw ValidationException::withMessages([
            'propietario' => sprintf(
                'No se puede eliminar definitivamente al propietario %s porque conserva historial (%s). Desactívalo en lugar de eliminarlo.',
                $propietario->codigo,
                implode(', ', $motivos),
            ),
        ]);
    }

    /**
     * Indica si el propietario tiene historial que impide su borrado definitivo.
     */
    public function tieneHistorial(Propietario $propietario): bool
    {
        return $this->motivosHistorial($propietario) !== [];
    }

    /**
     * Describe el historial que conserva el propietario. Una lista vacía
     * significa que puede eliminarse definitivamente.
     *
     * Se considera historial:
     * - Cualquier vínculo con mascotas, activo o inactivo e incluidas las
     *   mascotas dadas de baja con soft delete (sus citas, atenciones y ventas
     *   dependen de ese vínculo).
     * - Citas, atenciones, ventas o cirugías registradas a su nombre.
     * - Una cuenta de usuario vinculada o cualquier registro en la bitácora de
     *   vinculaciones.
     *
     * @return list<string>
     */
    public function motivosHistorial(Propietario $propietario): array
    {
        $id = $propietario->getKey();

        $verificaciones = [
            'mascotas vinculadas' => fn (): bool => DB::table('mascota_propietario')->where('propietario_id', $id)->exists(),
            'citas' => fn (): bool => Cita::query()->where('propietario_id', $id)->exists(),
            'atenciones' => fn (): bool => Atencion::query()->where('propietario_id', $id)->exists(),
            'ventas' => fn (): bool => Venta::query()->where('propietario_id', $id)->exists(),
            'cirugías' => fn (): bool => Cirugia::query()->where('propietario_id', $id)->exists(),
            'cuenta de usuario vinculada' => fn (): bool => $propietario->user_id !== null
                || VinculacionPropietario::query()->where('propietario_id', $id)->exists(),
        ];

        $motivos = [];

        foreach ($verificaciones as $motivo => $verificar) {
            if ($verificar()) {
                $motivos[] = $motivo;
            }
        }

        return $motivos;
    }
}
