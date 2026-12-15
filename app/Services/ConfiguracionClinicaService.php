<?php

namespace App\Services;

use App\Models\ConfiguracionClinica;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Datos públicos de contacto de la clínica.
 *
 * Se guardan en la tabla clave-valor `configuracion_clinica` con las claves
 * `contacto.{campo}` y los edita el Administrador desde el portal. Mientras
 * no se haya guardado ninguno, se usan los valores de `config/clinica.php`
 * (variables `CLINICA_*` del `.env`).
 */
class ConfiguracionClinicaService
{
    /**
     * Campos editables de los datos de contacto.
     */
    public const CAMPOS = ['telefono', 'whatsapp', 'correo', 'direccion', 'horario', 'facebook_url', 'instagram_url'];

    /**
     * Prefijo de las claves en `configuracion_clinica`.
     */
    private const PREFIJO = 'contacto.';

    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * Datos de contacto vigentes; los valores vacíos se devuelven como `null`.
     *
     * Si la base de datos no responde, se usan los valores de
     * `config/clinica.php` (y se reporta el error) para que el pie del sitio
     * público no impida mostrar la página.
     *
     * @return array{telefono: ?string, whatsapp: ?string, correo: ?string, direccion: ?string, horario: ?string, facebook_url: ?string, instagram_url: ?string}
     */
    public function contacto(): array
    {
        $guardados = rescue(
            fn (): array => $this->valoresGuardados(ConfiguracionClinica::query()->whereIn('clave', $this->claves())->get()),
            [],
        );

        $valores = $guardados !== [] ? $guardados : [
            'telefono' => config('clinica.contacto.telefono'),
            'whatsapp' => config('clinica.contacto.whatsapp'),
            'correo' => config('clinica.contacto.correo'),
            'direccion' => config('clinica.contacto.direccion'),
            'horario' => config('clinica.contacto.horario'),
            'facebook_url' => config('clinica.redes.facebook'),
            'instagram_url' => config('clinica.redes.instagram'),
        ];

        return $this->normalizar($valores);
    }

    /**
     * Destino de los botones «Agendar» del sitio público.
     *
     * Las citas se agendan en línea desde `mi-cuenta`, nunca por WhatsApp:
     * - Sin sesión: crear la cuenta de cliente (`registro`), que ofrece
     *   Google, el registro con correo y el enlace para iniciar sesión.
     * - Cuenta de cliente (Propietario): el formulario para agendar
     *   (`cliente.citas.create`).
     * - Personal de la clínica: su pantalla de inicio del portal.
     *
     * `externo` se conserva para la vista: siempre es falso porque todos los
     * destinos son del propio sitio.
     *
     * @return array{url: string, externo: bool}
     */
    public function destinoParaAgendar(?User $usuario = null): array
    {
        $ruta = match (true) {
            $usuario === null => 'registro',
            $usuario->esPropietario() => 'cliente.citas.create',
            default => $usuario->portalHomeRouteName(),
        };

        return ['url' => route($ruta), 'externo' => false];
    }

    /**
     * Guarda los datos de contacto y registra `configuracion_clinica_actualizada`
     * con los nombres de los campos que cambiaron (nunca sus valores). Si nada
     * cambió, no audita.
     *
     * @param  array<string, ?string>  $datos
     * @return list<string> campos modificados
     */
    public function actualizar(array $datos, int $actorId, ?string $ip, ?string $userAgent): array
    {
        return DB::transaction(function () use ($datos, $actorId, $ip, $userAgent): array {
            $filas = ConfiguracionClinica::query()
                ->whereIn('clave', $this->claves())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $hayGuardados = $filas->isNotEmpty();
            $anteriores = $this->normalizar($this->valoresGuardados($filas));
            $nuevos = $this->normalizar(array_intersect_key($datos, array_flip(self::CAMPOS)) + $anteriores);

            foreach ($nuevos as $campo => $valor) {
                ConfiguracionClinica::query()->updateOrCreate(['clave' => self::PREFIJO.$campo], ['valor' => $valor]);
            }

            $cambiados = array_keys(array_filter(
                $nuevos,
                fn (?string $valor, string $campo): bool => $hayGuardados ? $valor !== $anteriores[$campo] : $valor !== null,
                ARRAY_FILTER_USE_BOTH,
            ));

            if ($cambiados !== []) {
                $this->auditoriaService->registrar(
                    'configuracion_clinica_actualizada',
                    'configuracion_clinica',
                    null,
                    null,
                    ['campos' => $cambiados],
                    $actorId,
                    $ip,
                    $userAgent,
                );
            }

            return $cambiados;
        }, attempts: 3);
    }

    /**
     * @return list<string>
     */
    private function claves(): array
    {
        return array_map(fn (string $campo): string => self::PREFIJO.$campo, self::CAMPOS);
    }

    /**
     * Valores guardados indexados por campo (sin el prefijo de la clave).
     *
     * @param  iterable<ConfiguracionClinica>  $filas
     * @return array<string, ?string>
     */
    private function valoresGuardados(iterable $filas): array
    {
        $valores = [];

        foreach ($filas as $fila) {
            $valores[substr($fila->clave, strlen(self::PREFIJO))] = $fila->valor;
        }

        return $valores;
    }

    /**
     * Completa todos los campos y convierte los vacíos en `null`.
     *
     * @param  array<string, mixed>  $valores
     * @return array{telefono: ?string, whatsapp: ?string, correo: ?string, direccion: ?string, horario: ?string, facebook_url: ?string, instagram_url: ?string}
     */
    private function normalizar(array $valores): array
    {
        $completos = [];

        foreach (self::CAMPOS as $campo) {
            $valor = $valores[$campo] ?? null;
            $completos[$campo] = filled($valor) ? trim((string) $valor) : null;
        }

        return $completos;
    }
}
