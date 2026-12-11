<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\CategoriaProducto;
use App\Models\CategoriaServicio;
use App\Models\Cita;
use App\Models\CitaServicio;
use App\Models\DatosEjemploCarga;
use App\Models\DatosEjemploRegistro;
use App\Models\Devolucion;
use App\Models\DevolucionDetalle;
use App\Models\LoteInventario;
use App\Models\Mascota;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\PagoEnLinea;
use App\Models\Producto;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Reembolso;
use App\Models\Role;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\VentaDetalleLote;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Carga y borra el conjunto de datos ficticios de la clínica.
 *
 * Cada registro creado se marca en `datos_ejemplo_registros` para poder
 * retirarlo después sin tocar información real. Los roles nunca se marcan:
 * si la carga crea alguno, permanece después del borrado.
 */
class DatosEjemploService
{
    private const CLAVE_CARGA = 'veterinaria';

    /**
     * Tablas cuyos registros nunca se borran aunque cargas anteriores los
     * hayan marcado como datos de ejemplo.
     *
     * @var list<string>
     */
    private const TABLAS_CONSERVADAS = ['roles'];

    /**
     * @var array<string, class-string<Model>|null>
     */
    private const MODELOS_POR_TABLA = [
        'users' => User::class,
        'profesionales' => Profesional::class,
        'propietarios' => Propietario::class,
        'mascotas' => Mascota::class,
        'categorias_servicio' => CategoriaServicio::class,
        'servicios' => Servicio::class,
        'citas' => Cita::class,
        'cita_servicios' => CitaServicio::class,
        'categorias_productos' => CategoriaProducto::class,
        'productos' => Producto::class,
        'lotes_inventario' => LoteInventario::class,
        'movimientos_inventario' => MovimientoInventario::class,
        'mascota_propietario' => null,
        'cajas' => Caja::class,
        'ventas' => Venta::class,
        'venta_detalles' => VentaDetalle::class,
        'venta_detalle_lotes' => VentaDetalleLote::class,
        'pagos' => Pago::class,
        'devoluciones' => Devolucion::class,
        'devolucion_detalles' => DevolucionDetalle::class,
        'reembolsos' => Reembolso::class,
    ];

    /**
     * @var list<string>
     */
    private const ORDEN_BORRADO = [
        'reembolsos',
        'devolucion_detalles',
        'devoluciones',
        'venta_detalle_lotes',
        'venta_detalles',
        'pagos',
        'ventas',
        'movimientos_inventario',
        'cita_servicios',
        'citas',
        'lotes_inventario',
        'productos',
        'categorias_productos',
        'servicios',
        'categorias_servicio',
        'mascota_propietario',
        'cajas',
        'profesionales',
        'mascotas',
        'propietarios',
        'users',
    ];

    /**
     * @var list<array{nombre: string, correo: string, telefono: string, rol: string}>
     */
    private const CUENTAS = [
        ['nombre' => 'Adriana Sánchez', 'correo' => 'adriana.sanchez@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000001', 'rol' => 'Administrador'],
        ['nombre' => 'Marisol Vargas', 'correo' => 'marisol.vargas@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000002', 'rol' => 'Recepcionista'],
        ['nombre' => 'Ricardo Mendoza', 'correo' => 'ricardo.mendoza@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000003', 'rol' => 'Recepcionista'],
        ['nombre' => 'Paola Ramírez', 'correo' => 'paola.ramirez@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000004', 'rol' => 'Veterinario'],
        ['nombre' => 'Emilio Castillo', 'correo' => 'emilio.castillo@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000005', 'rol' => 'Veterinario'],
        ['nombre' => 'Daniela Fuentes', 'correo' => 'daniela.fuentes@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000006', 'rol' => 'Veterinario'],
        ['nombre' => 'Lucía Hernández', 'correo' => 'lucia.hernandez@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000007', 'rol' => 'Propietario'],
        ['nombre' => 'Diego Morales', 'correo' => 'diego.morales@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000008', 'rol' => 'Propietario'],
        ['nombre' => 'Fernanda Ruiz', 'correo' => 'fernanda.ruiz@clinicaveterinaria.uptex.com.mx', 'telefono' => '5510000009', 'rol' => 'Propietario'],
    ];

    /**
     * @var list<array{nombre: string, apellido: string}>
     */
    private const PROPIETARIOS = [
        ['nombre' => 'Lucía', 'apellido' => 'Hernández'],
        ['nombre' => 'Diego', 'apellido' => 'Morales'],
        ['nombre' => 'Fernanda', 'apellido' => 'Ruiz'],
        ['nombre' => 'Ana', 'apellido' => 'García'],
        ['nombre' => 'Carlos', 'apellido' => 'Martínez'],
        ['nombre' => 'Valentina', 'apellido' => 'López'],
        ['nombre' => 'José', 'apellido' => 'Ramírez'],
        ['nombre' => 'Sofía', 'apellido' => 'Torres'],
        ['nombre' => 'Miguel', 'apellido' => 'Flores'],
        ['nombre' => 'Camila', 'apellido' => 'Rivera'],
        ['nombre' => 'Alejandro', 'apellido' => 'Gómez'],
        ['nombre' => 'Isabella', 'apellido' => 'Díaz'],
        ['nombre' => 'Daniel', 'apellido' => 'Cruz'],
        ['nombre' => 'Regina', 'apellido' => 'Reyes'],
        ['nombre' => 'Pablo', 'apellido' => 'Ortiz'],
        ['nombre' => 'Ximena', 'apellido' => 'Castillo'],
        ['nombre' => 'Mateo', 'apellido' => 'Sánchez'],
        ['nombre' => 'Renata', 'apellido' => 'Álvarez'],
        ['nombre' => 'Leonardo', 'apellido' => 'Romero'],
        ['nombre' => 'Daniela', 'apellido' => 'Navarro'],
        ['nombre' => 'Santiago', 'apellido' => 'Vargas'],
        ['nombre' => 'Natalia', 'apellido' => 'Jiménez'],
        ['nombre' => 'Emiliano', 'apellido' => 'Rojas'],
        ['nombre' => 'Mariana', 'apellido' => 'Mendoza'],
        ['nombre' => 'Sebastián', 'apellido' => 'Aguilar'],
        ['nombre' => 'Valeria', 'apellido' => 'Medina'],
        ['nombre' => 'Gael', 'apellido' => 'Castro'],
        ['nombre' => 'Andrea', 'apellido' => 'Soto'],
        ['nombre' => 'Eduardo', 'apellido' => 'Pacheco'],
        ['nombre' => 'Paula', 'apellido' => 'Luna'],
        ['nombre' => 'Mauricio', 'apellido' => 'Silva'],
        ['nombre' => 'Alejandra', 'apellido' => 'Salas'],
        ['nombre' => 'Rodrigo', 'apellido' => 'Vega'],
        ['nombre' => 'Nicole', 'apellido' => 'Cárdenas'],
        ['nombre' => 'Felipe', 'apellido' => 'Mejía'],
        ['nombre' => 'Gabriela', 'apellido' => 'Contreras'],
        ['nombre' => 'Emilio', 'apellido' => 'Fuentes'],
        ['nombre' => 'Julia', 'apellido' => 'Campos'],
        ['nombre' => 'Bruno', 'apellido' => 'Delgado'],
        ['nombre' => 'Sara', 'apellido' => 'Pineda'],
    ];

    /**
     * @var list<array{nombre: string, categoria: string, unidad: string, costo: string, precio: string}>
     */
    private const PRODUCTOS = [
        ['nombre' => 'Croqueta Campo Alegre para perro adulto', 'categoria' => 'Alimentos', 'unidad' => 'kg', 'costo' => '115.00', 'precio' => '189.00'],
        ['nombre' => 'Alimento Nube Serena para gato', 'categoria' => 'Alimentos', 'unidad' => 'kg', 'costo' => '132.00', 'precio' => '219.00'],
        ['nombre' => 'Lata Bosque Claro para perro', 'categoria' => 'Alimentos', 'unidad' => 'pieza', 'costo' => '24.00', 'precio' => '42.00'],
        ['nombre' => 'Sobre Miau de Luna para gato', 'categoria' => 'Alimentos', 'unidad' => 'pieza', 'costo' => '13.00', 'precio' => '24.00'],
        ['nombre' => 'Pelota Travesura de caucho', 'categoria' => 'Juguetes', 'unidad' => 'pieza', 'costo' => '38.00', 'precio' => '75.00'],
        ['nombre' => 'Ratón de tela Bigotes', 'categoria' => 'Juguetes', 'unidad' => 'pieza', 'costo' => '18.00', 'precio' => '39.00'],
        ['nombre' => 'Correa Paseo Contento', 'categoria' => 'Accesorios', 'unidad' => 'pieza', 'costo' => '72.00', 'precio' => '139.00'],
        ['nombre' => 'Plato doble Hogar Peludo', 'categoria' => 'Accesorios', 'unidad' => 'pieza', 'costo' => '55.00', 'precio' => '109.00'],
        ['nombre' => 'Solución ótica veterinaria', 'categoria' => 'Medicamentos de mostrador', 'unidad' => 'frasco', 'costo' => '61.00', 'precio' => '118.00'],
        ['nombre' => 'Shampoo de avena para mascotas', 'categoria' => 'Higiene', 'unidad' => 'frasco', 'costo' => '49.00', 'precio' => '95.00'],
    ];

    public function __construct(private AuditoriaService $auditoriaService) {}

    public function hayDatosCargados(): bool
    {
        return DatosEjemploCarga::query()->where('clave', self::CLAVE_CARGA)->exists();
    }

    /**
     * @return array{usuarios: int, propietarios: int, mascotas: int, citas: int, servicios: int, productos: int, ventas: int, devoluciones: int}|null
     */
    public function cargar(string $rutaSalida): ?array
    {
        if ($this->hayDatosCargados()) {
            return null;
        }

        $rutaSalida = $this->validarRutaSalida($rutaSalida);
        $archivoCreado = false;

        try {
            return DB::transaction(function () use ($rutaSalida, &$archivoCreado): ?array {
                if ($this->hayDatosCargados()) {
                    return null;
                }

                $carga = new DatosEjemploCarga(['clave' => self::CLAVE_CARGA]);
                $carga->save();

                $cuentas = $this->crearCuentas($carga);
                $propietarios = $this->crearPropietarios($carga, $cuentas['propietarios']);
                $mascotas = $this->crearMascotas($carga, $propietarios);
                $servicios = $this->crearServicios($carga);
                $inventario = $this->crearInventario($carga, $cuentas['administrador']);
                $citas = $this->crearCitas($carga, $propietarios, $mascotas, $cuentas, $servicios);
                $devoluciones = $this->crearVentas(
                    $carga,
                    $propietarios,
                    $citas,
                    $servicios,
                    $inventario,
                    $cuentas,
                );

                $resumen = [
                    'usuarios' => count($cuentas['credenciales']),
                    'propietarios' => count($propietarios),
                    'mascotas' => count($mascotas),
                    'citas' => count($citas),
                    'servicios' => count($servicios),
                    'productos' => count($inventario['productos']),
                    'ventas' => 12,
                    'devoluciones' => $devoluciones,
                ];
                $this->registrarAuditoria('datos_ejemplo_cargados', $carga, $resumen);

                $this->escribirCredenciales($rutaSalida, $cuentas['credenciales']);
                $archivoCreado = true;

                return $resumen;
            }, attempts: 3);
        } catch (Throwable $exception) {
            if ($archivoCreado && is_file($rutaSalida) && ! unlink($rutaSalida)) {
                throw new RuntimeException('Falló la carga y no se pudo retirar el archivo de credenciales temporal.', previous: $exception);
            }

            throw $exception;
        }
    }

    /**
     * Borra los registros marcados de la carga de ejemplo.
     *
     * Antes de borrar, desvincula las referencias externas que la base de
     * datos pondría en `null` (llaves `nullOnDelete`) y las referencias
     * polimórficas a registros de ejemplo. Cualquier otra dependencia externa
     * cancela la operación completa sin borrar nada.
     */
    public function borrar(): int
    {
        return DB::transaction(function (): int {
            $carga = DatosEjemploCarga::query()
                ->where('clave', self::CLAVE_CARGA)
                ->lockForUpdate()
                ->first();

            if ($carga === null) {
                return 0;
            }

            $registros = $carga->registros()
                ->whereNotIn('tabla', self::TABLAS_CONSERVADAS)
                ->get();
            $idsPorTabla = $registros
                ->groupBy('tabla')
                ->map(fn ($grupo): array => $grupo->pluck('registro_id')->map(fn ($id): int => (int) $id)->all())
                ->all();

            $desvinculaciones = $this->revisarReferenciasExternas($idsPorTabla);
            $pagosEnLinea = $this->pagosEnLineaDeEjemplo($idsPorTabla);

            foreach ($desvinculaciones as $desvinculacion) {
                $this->desvincularReferencias($desvinculacion, $idsPorTabla);
            }

            $this->desvincularMovimientosPolimorficos($idsPorTabla);

            if ($pagosEnLinea !== []) {
                PagoEnLinea::query()->whereKey($pagosEnLinea)->delete();
            }

            foreach (self::ORDEN_BORRADO as $tabla) {
                $ids = $idsPorTabla[$tabla] ?? [];

                if ($ids === []) {
                    continue;
                }

                $modelo = self::MODELOS_POR_TABLA[$tabla] ?? null;

                if ($modelo === null) {
                    DB::table($tabla)->whereIn('id', $ids)->delete();

                    continue;
                }

                foreach ($ids as $id) {
                    $consulta = in_array(SoftDeletes::class, class_uses_recursive($modelo), true)
                        ? $modelo::withTrashed()
                        : $modelo::query();
                    $registro = $consulta->find($id);

                    if ($registro === null) {
                        continue;
                    }

                    if ($registro instanceof Propietario) {
                        $registro->forceFill(['user_id' => null])->save();
                    }

                    if (in_array(SoftDeletes::class, class_uses_recursive($modelo), true)) {
                        $registro->forceDelete();
                    } else {
                        $registro->delete();
                    }
                }
            }

            $cantidad = $registros->count();
            $this->registrarAuditoria('datos_ejemplo_borrados', $carga, [
                'registros' => $cantidad,
                'referencias_desvinculadas' => array_sum(array_column($desvinculaciones, 'filas')),
                'pagos_en_linea_borrados' => count($pagosEnLinea),
            ]);
            $carga->delete();

            return $cantidad;
        }, attempts: 3);
    }

    /**
     * @return array{administrador: User, recepcionistas: list<User>, veterinarios: list<User>, profesionales: list<Profesional>, propietarios: list<User>, credenciales: list<array{rol: string, nombre: string, correo: string, contrasena: string}>}
     */
    private function crearCuentas(DatosEjemploCarga $carga): array
    {
        $roles = [];
        $cuentasPorRol = [];
        $credenciales = [];
        $descripciones = [
            'Administrador' => 'Administración de la clínica',
            'Recepcionista' => 'Recepción y agenda de citas',
            'Veterinario' => 'Atención clínica y hospitalaria',
            'Propietario' => 'Cliente con acceso a sus mascotas',
        ];

        foreach ($descripciones as $nombre => $descripcion) {
            $roles[$nombre] = $this->rolDisponible($nombre, $descripcion);
        }

        foreach (self::CUENTAS as $cuenta) {
            if (User::query()->where('email', $cuenta['correo'])->exists()) {
                throw new LogicException('Ya existe una cuenta con el correo de ejemplo '.$cuenta['correo'].'. No se modificó ningún registro.');
            }

            $contrasena = Str::random(16);
            $usuario = new User([
                'name' => $cuenta['nombre'],
                'email' => $cuenta['correo'],
                'telefono' => $cuenta['telefono'],
                'password' => $contrasena,
            ]);
            $usuario->forceFill([
                'role_id' => $roles[$cuenta['rol']]->id,
                'estado' => 'activo',
                'email_verified_at' => now(),
            ]);
            $this->guardarModelo($carga, $usuario);
            $cuentasPorRol[$cuenta['rol']][] = $usuario;
            $credenciales[] = [
                'rol' => $cuenta['rol'],
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
                'contrasena' => $contrasena,
            ];
        }

        $profesionales = [];

        foreach ($cuentasPorRol['Veterinario'] as $indice => $usuario) {
            $nombre = self::CUENTAS[3 + $indice]['nombre'];
            [$nombreProfesional, $apellido] = explode(' ', $nombre, 2);
            $profesional = new Profesional([
                'user_id' => $usuario->id,
                'nombre' => $nombreProfesional,
                'apellido' => $apellido,
                'cedula_profesional' => sprintf('EJEMPLO-CED-%03d', $indice + 1),
                'telefono' => $usuario->telefono,
                'estado' => 'activo',
            ]);
            $this->guardarModelo($carga, $profesional);
            $profesionales[] = $profesional;
        }

        return [
            'administrador' => $cuentasPorRol['Administrador'][0],
            'recepcionistas' => $cuentasPorRol['Recepcionista'],
            'veterinarios' => $cuentasPorRol['Veterinario'],
            'profesionales' => $profesionales,
            'propietarios' => $cuentasPorRol['Propietario'],
            'credenciales' => $credenciales,
        ];
    }

    /**
     * Devuelve el rol indicado o lo crea sin marcarlo como dato de ejemplo,
     * de modo que el borrado posterior lo conserve.
     */
    private function rolDisponible(string $nombre, string $descripcion): Role
    {
        $rol = Role::query()->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();

        if ($rol === null) {
            $rol = new Role([
                'nombre' => $nombre,
                'descripcion' => $descripcion,
                'activo' => true,
            ]);

            if (! $rol->save()) {
                throw new RuntimeException('No se pudo guardar un rol necesario para los datos de ejemplo.');
            }
        }

        if (! $rol->activo) {
            throw new LogicException('El rol '.$nombre.' está inactivo. Actívalo antes de cargar los datos de ejemplo.');
        }

        return $rol;
    }

    /**
     * @param  list<User>  $cuentasPropietario
     * @return list<Propietario>
     */
    private function crearPropietarios(DatosEjemploCarga $carga, array $cuentasPropietario): array
    {
        $propietarios = [];

        foreach (self::PROPIETARIOS as $indice => $datos) {
            $numero = $indice + 1;
            $cuenta = $cuentasPropietario[$indice] ?? null;
            $propietario = new Propietario([
                'codigo' => sprintf('EJEMPLO-PRO-%03d', $numero),
                'nombre' => $datos['nombre'],
                'apellido' => $datos['apellido'],
                'telefono' => $cuenta?->telefono ?? sprintf('552%07d', $numero),
                'email' => $cuenta?->email ?? sprintf('propietario%02d@datos-ejemplo.invalid', $numero),
                'direccion' => sprintf('Colonia Las Flores, alcaldía de ejemplo %02d, Ciudad de México', (($numero - 1) % 16) + 1),
                'estado' => 'activo',
            ]);

            if ($cuenta !== null) {
                $propietario->forceFill(['user_id' => $cuenta->id]);
            }

            $this->guardarModelo($carga, $propietario);
            $propietarios[] = $propietario;
        }

        return $propietarios;
    }

    /**
     * @param  list<Propietario>  $propietarios
     * @return list<Mascota>
     */
    private function crearMascotas(DatosEjemploCarga $carga, array $propietarios): array
    {
        $nombres = ['Luna', 'Milo', 'Nube', 'Rocky', 'Kira', 'Toby', 'Mora', 'Bruno', 'Canela', 'Simba', 'Coco', 'Maya', 'Chispa', 'Max', 'Pelusa', 'Frida', 'Bongo', 'Nala', 'Pecas', 'Rufus'];
        $razas = ['Mestizo', 'Labrador', 'Schnauzer', 'Doméstico de pelo corto', 'Poodle', 'Criollo', 'Beagle', 'Doméstico de pelo largo'];
        $mascotas = [];
        $indiceMascota = 0;

        foreach ($propietarios as $indicePropietario => $propietario) {
            $cantidad = $indicePropietario < 20 ? 2 : 1;

            foreach (range(1, $cantidad) as $numeroMascota) {
                $indiceMascota++;
                $esGato = $indiceMascota % 3 === 0;
                $mascota = new Mascota([
                    'codigo' => sprintf('EJEMPLO-MAS-%03d', $indiceMascota),
                    'nombre' => $nombres[($indiceMascota - 1) % count($nombres)].($indiceMascota > count($nombres) ? ' '.$indiceMascota : ''),
                    'especie' => $esGato ? 'gato' : 'perro',
                    'raza' => $esGato ? 'Doméstico de pelo corto' : $razas[($indiceMascota - 1) % count($razas)],
                    'sexo' => $indiceMascota % 2 === 0 ? 'macho' : 'hembra',
                    'fecha_nacimiento' => now()->subYears(1 + ($indiceMascota % 12))->subMonths($indiceMascota % 11)->toDateString(),
                    'color' => ['Café', 'Negro', 'Blanco', 'Atigrado', 'Dorado'][($indiceMascota - 1) % 5],
                    'esterilizado' => $indiceMascota % 2 === 0,
                    'observaciones' => 'Registro ficticio para datos de ejemplo.',
                    'estado' => 'activo',
                ]);
                $this->guardarModelo($carga, $mascota);

                $pivoteId = DB::table('mascota_propietario')->insertGetId([
                    'mascota_id' => $mascota->id,
                    'propietario_id' => $propietario->id,
                    'es_principal' => true,
                    'fecha_inicio' => today()->subYears(1)->toDateString(),
                    'fecha_fin' => null,
                    'estado' => 'activo',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->marcarRegistro($carga, 'mascota_propietario', $pivoteId);

                $mascotas[] = $mascota;
            }
        }

        return $mascotas;
    }

    /**
     * @return list<Servicio>
     */
    private function crearServicios(DatosEjemploCarga $carga): array
    {
        $catalogo = [
            ['categoria' => 'Consultas', 'codigo' => 'EJ-SRV-001', 'nombre' => 'Consulta general', 'descripcion' => 'Revisión clínica general de perro o gato.', 'duracion' => 30, 'precio' => '450.00'],
            ['categoria' => 'Consultas', 'codigo' => 'EJ-SRV-002', 'nombre' => 'Consulta de seguimiento', 'descripcion' => 'Revisión de evolución y tratamiento.', 'duracion' => 20, 'precio' => '320.00'],
            ['categoria' => 'Vacunación', 'codigo' => 'EJ-SRV-003', 'nombre' => 'Aplicación de vacuna', 'descripcion' => 'Aplicación y registro de vacuna preventiva.', 'duracion' => 25, 'precio' => '380.00'],
            ['categoria' => 'Desparasitación', 'codigo' => 'EJ-SRV-004', 'nombre' => 'Desparasitación', 'descripcion' => 'Evaluación y desparasitación de rutina.', 'duracion' => 20, 'precio' => '290.00'],
            ['categoria' => 'Estética', 'codigo' => 'EJ-SRV-005', 'nombre' => 'Baño y cepillado', 'descripcion' => 'Baño higiénico y cepillado para mascota.', 'duracion' => 60, 'precio' => '520.00'],
            ['categoria' => 'Cirugías', 'codigo' => 'EJ-SRV-006', 'nombre' => 'Esterilización de gato', 'descripcion' => 'Procedimiento quirúrgico con valoración previa.', 'duracion' => 90, 'precio' => '1850.00'],
            ['categoria' => 'Cirugías', 'codigo' => 'EJ-SRV-007', 'nombre' => 'Esterilización de perro', 'descripcion' => 'Procedimiento quirúrgico con valoración previa.', 'duracion' => 120, 'precio' => '2450.00'],
            ['categoria' => 'Cirugías', 'codigo' => 'EJ-SRV-008', 'nombre' => 'Limpieza dental veterinaria', 'descripcion' => 'Procedimiento con valoración y anestesia.', 'duracion' => 75, 'precio' => '1650.00'],
            ['categoria' => 'Consultas', 'codigo' => 'EJ-SRV-009', 'nombre' => 'Certificado de salud', 'descripcion' => 'Valoración general y certificado clínico.', 'duracion' => 30, 'precio' => '600.00'],
        ];
        $categorias = [];
        $servicios = [];

        foreach ($catalogo as $datos) {
            if (! isset($categorias[$datos['categoria']])) {
                $categoria = new CategoriaServicio([
                    'nombre' => 'Ejemplo - '.$datos['categoria'],
                    'activo' => true,
                ]);
                $this->guardarModelo($carga, $categoria);
                $categorias[$datos['categoria']] = $categoria;
            }

            $servicio = new Servicio([
                'categoria_id' => $categorias[$datos['categoria']]->id,
                'codigo' => $datos['codigo'],
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'],
                'duracion_minutos' => $datos['duracion'],
                'precio' => $datos['precio'],
                'requiere_atencion' => true,
                'activo' => true,
            ]);
            $this->guardarModelo($carga, $servicio);
            $servicios[] = $servicio;
        }

        return $servicios;
    }

    /**
     * @return array{productos: list<Producto>, lotes: array<int, list<LoteInventario>>}
     */
    private function crearInventario(DatosEjemploCarga $carga, User $administrador): array
    {
        $productos = [];
        $lotesPorProducto = [];
        $categorias = [];

        foreach (self::PRODUCTOS as $indice => $datos) {
            if (! isset($categorias[$datos['categoria']])) {
                $categoria = new CategoriaProducto([
                    'nombre' => 'Ejemplo - '.$datos['categoria'],
                    'activo' => true,
                ]);
                $this->guardarModelo($carga, $categoria);
                $categorias[$datos['categoria']] = $categoria;
            }

            $numero = $indice + 1;
            $producto = new Producto([
                'categoria_id' => $categorias[$datos['categoria']]->id,
                'codigo' => sprintf('EJEMPLO-PROD-%03d', $numero),
                'nombre' => $datos['nombre'],
                'descripcion' => 'Artículo ficticio para una veterinaria de ejemplo.',
                'unidad_base' => $datos['unidad'],
                'costo_referencia' => $datos['costo'],
                'precio_venta' => $datos['precio'],
                'stock_minimo' => '5.000',
                'stock_optimo' => '50.000',
                'venta_publico' => true,
                'uso_interno' => false,
                'maneja_lote' => true,
                'maneja_caducidad' => true,
                'estado' => 'activo',
                'publicado_tienda' => $numero % 2 === 1,
                'descripcion_tienda' => $numero % 2 === 1 ? 'Producto de ejemplo con existencias por lote.' : null,
            ]);
            $this->guardarModelo($carga, $producto);
            $productos[] = $producto;
            $lotesPorProducto[$producto->id] = [];

            foreach ([1, 2] as $numeroLote) {
                $cantidad = '40.000';
                $meses = 4 + ($numero % 5) + (($numeroLote - 1) * 8);
                $lote = new LoteInventario([
                    'producto_id' => $producto->id,
                    'numero_lote' => sprintf('EJ-%03d-%02d', $numero, $numeroLote),
                    'fecha_caducidad' => today()->addMonths($meses)->toDateString(),
                    'cantidad_inicial' => $cantidad,
                    'cantidad_disponible' => $cantidad,
                    'costo_unitario' => $datos['costo'],
                    'estado' => 'disponible',
                ]);
                $this->guardarModelo($carga, $lote);
                $lotesPorProducto[$producto->id][] = $lote;

                $movimiento = new MovimientoInventario([
                    'producto_id' => $producto->id,
                    'lote_id' => $lote->id,
                    'tipo' => 'entrada',
                    'cantidad' => $cantidad,
                    'costo_unitario' => $datos['costo'],
                    'referencia_tipo' => self::class,
                    'referencia_id' => $lote->id,
                    'motivo' => 'Existencia inicial de datos de ejemplo.',
                    'usuario_id' => $administrador->id,
                ]);
                $this->guardarModelo($carga, $movimiento);
            }
        }

        return ['productos' => $productos, 'lotes' => $lotesPorProducto];
    }

    /**
     * @param  list<Propietario>  $propietarios
     * @param  list<Mascota>  $mascotas
     * @param  array{administrador: User, recepcionistas: list<User>, veterinarios: list<User>, profesionales: list<Profesional>, propietarios: list<User>, credenciales: list<array{rol: string, nombre: string, correo: string, contrasena: string}>}  $cuentas
     * @param  list<Servicio>  $servicios
     * @return list<Cita>
     */
    private function crearCitas(
        DatosEjemploCarga $carga,
        array $propietarios,
        array $mascotas,
        array $cuentas,
        array $servicios,
    ): array {
        $citas = [];

        foreach (range(0, 47) as $indice) {
            $pasada = $indice < 24;
            $indiceMascota = $pasada ? $indice : 12 + ($indice - 24);
            $mascota = $mascotas[$indiceMascota];
            $indicePropietario = $indiceMascota < 40
                ? intdiv($indiceMascota, 2)
                : 20 + ($indiceMascota - 40);
            $propietario = $propietarios[$indicePropietario];
            $profesionalRegistro = $cuentas['profesionales'][$indice % count($cuentas['profesionales'])];
            $servicio = $servicios[$indice % 5];
            $fecha = $pasada
                ? CarbonImmutable::now()->subDays(7 + (($indice * 3) % 55))
                : CarbonImmutable::now()->addDays(1 + (($indice * 2) % 30));
            $inicio = $fecha->setTime(8 + ($indice % 8), 0);
            $estado = $pasada ? 'completada' : ($indice % 2 === 0 ? 'confirmada' : 'pendiente');
            $cita = new Cita([
                'folio' => sprintf('EJ-CIT-%03d', $indice + 1),
                'mascota_id' => $mascota->id,
                'propietario_id' => $propietario->id,
                'profesional_id' => $profesionalRegistro->id,
                'inicio' => $inicio,
                'fin' => $inicio->addMinutes($servicio->duracion_minutos),
                'estado' => $estado,
                'urgente' => false,
                'motivo' => $servicio->nombre,
                'observaciones' => 'Cita ficticia de ejemplo.',
                'creado_por' => $cuentas['recepcionistas'][$indice % count($cuentas['recepcionistas'])]->id,
                'confirmado_por' => $estado === 'confirmada' ? $cuentas['administrador']->id : null,
                'confirmado_at' => $estado === 'confirmada' ? now() : null,
            ]);
            $this->guardarModelo($carga, $cita);

            $pivoteId = DB::table('cita_servicios')->insertGetId([
                'cita_id' => $cita->id,
                'servicio_id' => $servicio->id,
                'precio' => $servicio->precio,
                'duracion_minutos' => $servicio->duracion_minutos,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->marcarRegistro($carga, 'cita_servicios', $pivoteId);
            $citas[] = $cita;
        }

        return $citas;
    }

    /**
     * @param  list<Propietario>  $propietarios
     * @param  list<Cita>  $citas
     * @param  list<Servicio>  $servicios
     * @param  array{productos: list<Producto>, lotes: array<int, list<LoteInventario>>}  $inventario
     * @param  array{administrador: User, recepcionistas: list<User>, veterinarios: list<User>, profesionales: list<Profesional>, propietarios: list<User>, credenciales: list<array{rol: string, nombre: string, correo: string, contrasena: string}>}  $cuentas
     */
    private function crearVentas(
        DatosEjemploCarga $carga,
        array $propietarios,
        array $citas,
        array $servicios,
        array $inventario,
        array $cuentas,
    ): int {
        $cantidadDevoluciones = 0;

        foreach (range(0, 11) as $indice) {
            $esServicio = $indice < 8;
            $fecha = CarbonImmutable::now()->subDays(7 + ($indice * 3))->setTime(10, 0);
            $cajero = $cuentas['recepcionistas'][$indice % count($cuentas['recepcionistas'])];
            $cita = $esServicio ? $citas[$indice] : null;
            $propietario = $esServicio
                ? $propietarios[intdiv($indice, 2)]
                : $propietarios[($indice + 8) % count($propietarios)];
            $servicio = $esServicio ? $servicios[$indice % 5] : null;
            $producto = $esServicio ? null : $inventario['productos'][($indice - 8) % count($inventario['productos'])];
            $lote = $producto === null ? null : $inventario['lotes'][$producto->id][0];
            $precio = $servicio?->precio ?? $producto?->precio_venta;

            if (! is_string($precio)) {
                $precio = (string) $precio;
            }

            $metodo = $indice < 2 ? 'tarjeta' : ($indice % 2 === 0 ? 'efectivo' : 'tarjeta');
            $montoEsperado = $metodo === 'efectivo'
                ? number_format(1000 + (float) $precio, 2, '.', '')
                : '1000.00';
            $caja = $this->crearCaja($carga, $cajero, $fecha, $montoEsperado);
            $venta = new Venta([
                'folio' => sprintf('EJ-VTA-%03d', $indice + 1),
                'propietario_id' => $propietario->id,
                'caja_id' => $caja->id,
                'usuario_id' => $cajero->id,
                'cita_id' => $cita?->id,
                'fecha' => $fecha,
                'subtotal' => $precio,
                'descuento' => '0.00',
                'total' => $precio,
                'estado' => $indice < 2 ? 'devuelta' : 'pagada',
                'canal' => 'mostrador',
                'observaciones' => 'Venta ficticia para datos de ejemplo.',
            ]);
            $this->guardarModelo($carga, $venta);

            $detalle = new VentaDetalle([
                'venta_id' => $venta->id,
                'tipo' => $esServicio ? VentaService::TIPO_SERVICIO : VentaService::TIPO_PRODUCTO,
                'producto_id' => $producto?->id,
                'servicio_id' => $servicio?->id,
                'descripcion' => $servicio?->nombre ?? $producto?->nombre,
                'cantidad' => '1.000',
                'precio_unitario' => $precio,
                'descuento' => '0.00',
                'total' => $precio,
            ]);
            $this->guardarModelo($carga, $detalle);

            if ($producto !== null && $lote !== null) {
                $lote->cantidad_disponible = number_format((float) $lote->cantidad_disponible - 1, 3, '.', '');
                $lote->save();
                $ventaLote = new VentaDetalleLote([
                    'venta_detalle_id' => $detalle->id,
                    'lote_id' => $lote->id,
                    'cantidad' => '1.000',
                    'cantidad_devuelta' => '0.000',
                ]);
                $this->guardarModelo($carga, $ventaLote);
                $movimiento = new MovimientoInventario([
                    'producto_id' => $producto->id,
                    'lote_id' => $lote->id,
                    'tipo' => 'salida',
                    'cantidad' => '1.000',
                    'costo_unitario' => $producto->costo_referencia,
                    'referencia_tipo' => Venta::class,
                    'referencia_id' => $venta->id,
                    'motivo' => 'Venta de ejemplo.',
                    'usuario_id' => $cajero->id,
                ]);
                $this->guardarModelo($carga, $movimiento);
            }

            $pago = new Pago([
                'venta_id' => $venta->id,
                'metodo' => $metodo,
                'monto' => $precio,
                'referencia' => sprintf('EJ-PAG-%03d', $indice + 1),
            ]);
            $this->guardarModelo($carga, $pago);

            if ($indice < 2) {
                $fechaDevolucion = $fecha->addDays(2);
                $devolucion = new Devolucion([
                    'folio' => sprintf('EJ-DEV-%03d', $indice + 1),
                    'venta_id' => $venta->id,
                    'usuario_id' => $cajero->id,
                    'autorizado_por' => $cuentas['administrador']->id,
                    'fecha' => $fechaDevolucion,
                    'motivo' => 'Ajuste de servicio de ejemplo.',
                    'total' => $precio,
                    'estado' => 'procesada',
                ]);
                $this->guardarModelo($carga, $devolucion);

                $detalleDevolucion = new DevolucionDetalle([
                    'devolucion_id' => $devolucion->id,
                    'venta_detalle_id' => $detalle->id,
                    'cantidad' => '1.000',
                    'monto' => $precio,
                    'condicion_producto' => null,
                    'reingresa_inventario' => false,
                ]);
                $this->guardarModelo($carga, $detalleDevolucion);

                $reembolso = new Reembolso([
                    'devolucion_id' => $devolucion->id,
                    'pago_id' => $pago->id,
                    'metodo' => $metodo,
                    'monto' => $precio,
                    'referencia' => sprintf('EJ-REF-%03d', $indice + 1),
                ]);
                $this->guardarModelo($carga, $reembolso);
                $cantidadDevoluciones++;
            }
        }

        return $cantidadDevoluciones;
    }

    private function crearCaja(DatosEjemploCarga $carga, User $usuario, CarbonImmutable $fecha, string $montoEsperado): Caja
    {
        $caja = new Caja([
            'usuario_id' => $usuario->id,
            'abierta_at' => $fecha->setTime(8, 0),
            'monto_inicial' => '1000.00',
        ]);
        $caja->forceFill([
            'cerrada_at' => $fecha->setTime(18, 0),
            'monto_esperado' => $montoEsperado,
            'monto_contado' => $montoEsperado,
            'diferencia' => '0.00',
            'estado' => 'cerrada',
        ]);
        $this->guardarModelo($carga, $caja);

        return $caja;
    }

    /**
     * @param  list<array{rol: string, nombre: string, correo: string, contrasena: string}>  $credenciales
     */
    private function escribirCredenciales(string $ruta, array $credenciales): void
    {
        $contenido = json_encode(
            $credenciales,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ).PHP_EOL;
        $archivo = fopen($ruta, 'x');

        if (! is_resource($archivo)) {
            throw new RuntimeException('No se pudo crear el archivo de credenciales indicado.');
        }

        try {
            if (fwrite($archivo, $contenido) !== strlen($contenido) || ! fflush($archivo)) {
                throw new RuntimeException('No se pudo escribir el archivo de credenciales completo.');
            }

            if (! fclose($archivo)) {
                $archivo = null;
                throw new RuntimeException('No se pudo cerrar el archivo de credenciales.');
            }
            $archivo = null;

            if (DIRECTORY_SEPARATOR !== '\\' && ! chmod($ruta, 0600)) {
                throw new RuntimeException('No se pudieron limitar los permisos del archivo de credenciales.');
            }
        } catch (Throwable $exception) {
            if (is_resource($archivo)) {
                fclose($archivo);
            }

            if (is_file($ruta) && ! unlink($ruta)) {
                throw new RuntimeException('No se pudo retirar el archivo de credenciales incompleto.', previous: $exception);
            }

            throw $exception;
        }
    }

    /**
     * Valida la ruta del archivo de credenciales y devuelve su forma absoluta
     * normalizada.
     *
     * Rechaza rutas dentro del directorio público y del propio proyecto
     * (salvo `storage/app/private`), resolviendo el directorio padre con
     * `realpath()` para impedir evasiones con `..` o enlaces simbólicos.
     */
    private function validarRutaSalida(string $ruta): string
    {
        if (trim($ruta) === '') {
            throw new InvalidArgumentException('Indica la ruta de salida con --salida=RUTA.');
        }

        $nombreArchivo = basename(str_replace('\\', '/', $ruta));
        $directorio = realpath(dirname($ruta));

        if (in_array($nombreArchivo, ['', '.', '..'], true)) {
            throw new InvalidArgumentException('Indica un nombre de archivo válido para la ruta de salida.');
        }

        if ($directorio === false || ! is_dir($directorio) || ! is_writable($directorio)) {
            throw new InvalidArgumentException('El directorio de salida no existe o no permite escritura.');
        }

        $rutaAbsoluta = rtrim($directorio, '/\\').DIRECTORY_SEPARATOR.$nombreArchivo;
        $rutaNormalizada = $this->normalizarRuta($rutaAbsoluta);

        if (! $this->estaDentroDe($rutaNormalizada, storage_path('app/private'))
            && ($this->estaDentroDe($rutaNormalizada, public_path()) || $this->estaDentroDe($rutaNormalizada, base_path()))) {
            throw new InvalidArgumentException('Guarda las credenciales fuera del proyecto y del directorio público (o dentro de storage/app/private).');
        }

        if (file_exists($rutaAbsoluta) || is_link($rutaAbsoluta)) {
            throw new InvalidArgumentException('El archivo de salida ya existe; elige una ruta nueva para no sobrescribirlo.');
        }

        return $rutaAbsoluta;
    }

    /**
     * Unifica separadores y, en Windows, mayúsculas y minúsculas para poder
     * comparar rutas de forma fiable.
     */
    private function normalizarRuta(string $ruta): string
    {
        $normalizada = rtrim(str_replace('\\', '/', $ruta), '/');

        return PHP_OS_FAMILY === 'Windows' ? mb_strtolower($normalizada) : $normalizada;
    }

    /**
     * Indica si la ruta normalizada coincide con el directorio base o está
     * dentro de él. El directorio base se resuelve con `realpath()` cuando
     * existe.
     */
    private function estaDentroDe(string $rutaNormalizada, string $directorioBase): bool
    {
        $base = $this->normalizarRuta(realpath($directorioBase) ?: $directorioBase);

        return $base !== '' && ($rutaNormalizada === $base || str_starts_with($rutaNormalizada, $base.'/'));
    }

    /**
     * Revisa las llaves foráneas que apuntan a registros de ejemplo desde
     * registros ajenos a la carga. Las llaves `nullOnDelete` se toleran y se
     * devuelven para desvincularlas; cualquier otra cancela el borrado.
     *
     * @param  array<string, list<int>>  $idsPorTabla
     * @return list<array{tabla: string, columna: string, tabla_padre: string, filas: int}>
     */
    private function revisarReferenciasExternas(array $idsPorTabla): array
    {
        $desvinculaciones = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $tablaHija) {
            foreach (Schema::getForeignKeys($tablaHija) as $llaveForanea) {
                $tablaPadre = $llaveForanea['foreign_table'] ?? null;
                $columnasHijas = $llaveForanea['columns'] ?? [];
                $columnasPadre = $llaveForanea['foreign_columns'] ?? [];
                $idsPadre = is_string($tablaPadre) ? ($idsPorTabla[$tablaPadre] ?? []) : [];

                if ($idsPadre === [] || count($columnasHijas) !== 1 || count($columnasPadre) !== 1) {
                    continue;
                }

                $tieneId = Schema::hasColumn($tablaHija, 'id');
                $filasExternas = DB::table($tablaHija)
                    ->whereIn($columnasHijas[0], $idsPadre)
                    ->when($tieneId && ($idsPorTabla[$tablaHija] ?? []) !== [], fn ($consulta) => $consulta->whereNotIn('id', $idsPorTabla[$tablaHija]))
                    ->count();

                if ($filasExternas === 0) {
                    continue;
                }

                if (! $tieneId && ($idsPorTabla[$tablaHija] ?? []) !== []) {
                    throw new LogicException('Hay registros externos que dependen de datos de ejemplo; no se borró ningún registro.');
                }

                if (($llaveForanea['on_delete'] ?? null) !== 'set null') {
                    throw new LogicException('Hay registros externos que dependen de datos de ejemplo; no se borró ningún registro.');
                }

                $desvinculaciones[] = [
                    'tabla' => $tablaHija,
                    'columna' => $columnasHijas[0],
                    'tabla_padre' => $tablaPadre,
                    'filas' => $filasExternas,
                ];
            }
        }

        return $desvinculaciones;
    }

    /**
     * Pone en `null` una columna `nullOnDelete` de registros ajenos a la
     * carga que apuntan a registros de ejemplo, igual que haría la base de
     * datos al borrar el registro padre.
     *
     * @param  array{tabla: string, columna: string, tabla_padre: string, filas: int}  $desvinculacion
     * @param  array<string, list<int>>  $idsPorTabla
     */
    private function desvincularReferencias(array $desvinculacion, array $idsPorTabla): void
    {
        $idsMarcados = $idsPorTabla[$desvinculacion['tabla']] ?? [];

        DB::table($desvinculacion['tabla'])
            ->whereIn($desvinculacion['columna'], $idsPorTabla[$desvinculacion['tabla_padre']])
            ->when($idsMarcados !== [], fn ($consulta) => $consulta->whereNotIn('id', $idsMarcados))
            ->update([$desvinculacion['columna'] => null]);
    }

    /**
     * Quita la referencia polimórfica de los movimientos de inventario ajenos
     * a la carga que apuntan a registros de ejemplo. El movimiento real se
     * conserva; solo pierde la referencia al registro que se borrará.
     *
     * @param  array<string, list<int>>  $idsPorTabla
     */
    private function desvincularMovimientosPolimorficos(array $idsPorTabla): void
    {
        $idsMovimientosMarcados = $idsPorTabla['movimientos_inventario'] ?? [];

        foreach ($this->tiposPolimorficos($idsPorTabla) as $tipo => $ids) {
            DB::table('movimientos_inventario')
                ->where('referencia_tipo', $tipo)
                ->whereIn('referencia_id', $ids)
                ->when($idsMovimientosMarcados !== [], fn ($consulta) => $consulta->whereNotIn('id', $idsMovimientosMarcados))
                ->update(['referencia_tipo' => null, 'referencia_id' => null]);
        }
    }

    /**
     * Identifica los pagos en línea cuyo objeto pagable es un registro de
     * ejemplo. Solo se pueden borrar si no tienen rastro de un cobro real en
     * Mercado Pago; si lo tienen, se cancela el borrado completo.
     *
     * @param  array<string, list<int>>  $idsPorTabla
     * @return list<int>
     */
    private function pagosEnLineaDeEjemplo(array $idsPorTabla): array
    {
        $ids = [];

        foreach ($this->tiposPolimorficos($idsPorTabla) as $tipo => $idsPagables) {
            $pagos = PagoEnLinea::query()
                ->where('pagable_type', $tipo)
                ->whereIn('pagable_id', $idsPagables)
                ->get(['id', 'mp_payment_id', 'aprobado_at']);

            foreach ($pagos as $pago) {
                if ($pago->mp_payment_id !== null || $pago->aprobado_at !== null) {
                    throw new LogicException('Hay pagos en línea con cobro registrado asociados a datos de ejemplo; no se borró ningún registro.');
                }

                $ids[] = (int) $pago->id;
            }
        }

        return $ids;
    }

    /**
     * Relaciona el tipo polimórfico de cada modelo de ejemplo con sus ids.
     *
     * @param  array<string, list<int>>  $idsPorTabla
     * @return array<string, list<int>>
     */
    private function tiposPolimorficos(array $idsPorTabla): array
    {
        $tipos = [];

        foreach ($idsPorTabla as $tabla => $ids) {
            $modelo = self::MODELOS_POR_TABLA[$tabla] ?? null;

            if ($modelo === null || $ids === []) {
                continue;
            }

            $tipos[(new $modelo)->getMorphClass()] = $ids;
        }

        return $tipos;
    }

    /**
     * Registra en la bitácora quién ejecutó la operación desde la consola,
     * en qué entorno y con qué resultado.
     *
     * @param  array<string, int>  $resumen
     */
    private function registrarAuditoria(string $accion, DatosEjemploCarga $carga, array $resumen): void
    {
        $this->auditoriaService->registrar(
            $accion,
            'datos_ejemplo',
            $carga->id,
            null,
            [
                'operador' => $this->operadorConsola(),
                'entorno' => app()->environment(),
                'fecha' => now()->toIso8601String(),
                'resumen' => $resumen,
            ],
            null,
            null,
            'consola',
        );
    }

    /**
     * Obtiene el usuario del sistema operativo que ejecuta el comando o
     * `consola` si no se puede determinar.
     */
    private function operadorConsola(): string
    {
        foreach (['USER', 'USERNAME'] as $variable) {
            $valor = getenv($variable);

            if (is_string($valor) && trim($valor) !== '') {
                return trim($valor);
            }
        }

        return 'consola';
    }

    private function guardarModelo(DatosEjemploCarga $carga, Model $modelo): void
    {
        if (! $modelo->save()) {
            throw new RuntimeException('No se pudo guardar un registro de ejemplo.');
        }

        $this->marcarRegistro($carga, $modelo->getTable(), (int) $modelo->getKey());
    }

    private function marcarRegistro(DatosEjemploCarga $carga, string $tabla, int $registroId): void
    {
        DatosEjemploRegistro::query()->create([
            'datos_ejemplo_carga_id' => $carga->id,
            'tabla' => $tabla,
            'registro_id' => $registroId,
        ]);
    }
}
