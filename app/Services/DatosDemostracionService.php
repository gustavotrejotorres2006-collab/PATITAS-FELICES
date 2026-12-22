<?php

namespace App\Services;

use App\Models\Atencion;
use App\Models\Auditoria;
use App\Models\Caja;
use App\Models\CatalogoVacuna;
use App\Models\CategoriaProducto;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Desparasitacion;
use App\Models\EspacioClinico;
use App\Models\Especialidad;
use App\Models\HorarioProfesional;
use App\Models\Mascota;
use App\Models\Producto;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Carga datos de demostración realistas para revisar la aplicación de punta
 * a punta: fichas y horarios de profesionales, propietarios y mascotas
 * ficticios, citas pasadas y futuras, atenciones con expediente y vacunas,
 * una cirugía y hospitalizaciones, proveedores y compras, cajas cerradas con
 * sus ventas.
 *
 * Reglas:
 * - No crea usuarios ni contraseñas: liga las cuentas Veterinario existentes
 *   sin ficha y agrega fichas de profesionales sin cuenta.
 * - No modifica ni borra registros existentes; solo agrega.
 * - Cada evento se registra con los services de la aplicación (agenda,
 *   clínica, inventario, caja, ventas, quirófano), de modo que existencias,
 *   folios, lotes y arqueos quedan coherentes. Para que el historial tenga
 *   fechas reales, cada evento pasado se ejecuta con el reloj de la
 *   aplicación situado en su momento (`Carbon::setTestNow()`), que se
 *   restaura siempre al terminar.
 * - No deja cajas abiertas, no envía correos y no usa Mercado Pago.
 * - Es idempotente: la carga queda registrada en la auditoría
 *   (`datos_demostracion_cargados`) y una segunda ejecución no hace nada.
 */
class DatosDemostracionService
{
    public const ACCION_AUDITORIA = 'datos_demostracion_cargados';

    public const ACCION_COMPLEMENTO = 'datos_demostracion_complemento_cargado';

    /**
     * Visitas del día de complemento: mascota (índice en el orden de
     * `PROPIETARIOS`), servicios, productos vendidos y, si aplica, la alergia
     * detectada o la desparasitación aplicada.
     *
     * @var list<array{mascota: int, servicios: list<string>, productos: list<string>, alergia?: array{sustancia: string, reaccion: string, severidad: string, observaciones: string}, desparasitacion?: array{producto: string, dosis: string, unidad: string, proxima_dias: int}}>
     */
    private const VISITAS_COMPLEMENTO = [
        ['mascota' => 2, 'servicios' => ['SRV-CON-002'], 'productos' => [], 'alergia' => [
            'sustancia' => 'Penicilina', 'reaccion' => 'Urticaria y prurito generalizado tras la aplicación.', 'severidad' => 'moderada',
            'observaciones' => 'Usar antibióticos de otra familia; reacción documentada por el propietario.',
        ]],
        ['mascota' => 12, 'servicios' => ['SRV-CON-001'], 'productos' => ['TDA-ALG-001'], 'alergia' => [
            'sustancia' => 'Proteína de pollo', 'reaccion' => 'Prurito en orejas y vómito ocasional.', 'severidad' => 'leve',
            'observaciones' => 'Se indica dieta de proteína hidrolizada por 8 semanas.',
        ]],
        ['mascota' => 8, 'servicios' => ['SRV-DES-001'], 'productos' => ['TDA-ANT-004'], 'desparasitacion' => [
            'producto' => 'Prazicuantel, pamoato de pirantel y febantel (tableta)', 'dosis' => '1.00', 'unidad' => 'tableta', 'proxima_dias' => 90,
        ]],
    ];

    /**
     * Desparasitación registrada en el expediente de las atenciones pasadas
     * con el servicio de desparasitación interna.
     *
     * @var array{producto: string, dosis: string, unidad: string, proxima_dias: int}
     */
    private const DESPARASITACION_INTERNA = [
        'producto' => 'Prazicuantel, pamoato de pirantel y febantel (tableta)', 'dosis' => '1.00', 'unidad' => 'tableta', 'proxima_dias' => 90,
    ];

    /**
     * Servicios del catálogo inicial que usa la demostración.
     *
     * @var list<string>
     */
    private const SERVICIOS_REQUERIDOS = [
        'SRV-CON-001', 'SRV-CON-002', 'SRV-VAC-001', 'SRV-VAC-002', 'SRV-VAC-003',
        'SRV-DES-001', 'SRV-EST-002', 'SRV-EST-006', 'SRV-LAB-001', 'SRV-HOS-001', 'SRV-CIR-004',
    ];

    /**
     * Fichas de profesionales sin cuenta de usuario (personal de apoyo).
     *
     * @var list<array{nombre: string, apellido: string, cedula: string, telefono: string, especialidades: list<string>}>
     */
    private const PROFESIONALES_SIN_CUENTA = [
        ['nombre' => 'Mariana', 'apellido' => 'Ortega Ruiz', 'cedula' => '10458231', 'telefono' => '5550020001', 'especialidades' => ['Cirugía', 'Anestesiología']],
        ['nombre' => 'Julián', 'apellido' => 'Herrera Paz', 'cedula' => '11893407', 'telefono' => '5550020002', 'especialidades' => ['Medicina interna', 'Dermatología']],
    ];

    /**
     * Líneas de cada compra de resurtido de la tienda.
     */
    private const LINEAS_POR_RESURTIDO = 25;

    /**
     * Productos clínicos (uso interno): vacunas e insumos.
     *
     * @var list<array{codigo: string, categoria: string, nombre: string, unidad: string, costo: string, precio: string, lote: bool, caducidad: bool}>
     */
    private const PRODUCTOS_CLINICOS = [
        ['codigo' => 'CLI-VAC-001', 'categoria' => 'Vacunas y biológicos', 'nombre' => 'Vacuna múltiple canina (séxtuple), dosis', 'unidad' => 'dosis', 'costo' => '145.00', 'precio' => '0.00', 'lote' => true, 'caducidad' => true],
        ['codigo' => 'CLI-VAC-002', 'categoria' => 'Vacunas y biológicos', 'nombre' => 'Vacuna antirrábica, dosis', 'unidad' => 'dosis', 'costo' => '60.00', 'precio' => '0.00', 'lote' => true, 'caducidad' => true],
        ['codigo' => 'CLI-VAC-003', 'categoria' => 'Vacunas y biológicos', 'nombre' => 'Vacuna triple felina, dosis', 'unidad' => 'dosis', 'costo' => '150.00', 'precio' => '0.00', 'lote' => true, 'caducidad' => true],
        ['codigo' => 'CLI-INS-001', 'categoria' => 'Insumos quirúrgicos', 'nombre' => 'Sutura absorbible 3-0', 'unidad' => 'pieza', 'costo' => '68.00', 'precio' => '0.00', 'lote' => true, 'caducidad' => true],
        ['codigo' => 'CLI-INS-002', 'categoria' => 'Material de curación', 'nombre' => 'Gasas estériles, paquete de 10', 'unidad' => 'paquete', 'costo' => '18.00', 'precio' => '0.00', 'lote' => true, 'caducidad' => true],
        ['codigo' => 'CLI-INS-003', 'categoria' => 'Material de curación', 'nombre' => 'Jeringa desechable de 3 ml', 'unidad' => 'pieza', 'costo' => '3.50', 'precio' => '0.00', 'lote' => true, 'caducidad' => true],
        ['codigo' => 'CLI-MED-001', 'categoria' => 'Medicamentos', 'nombre' => 'Solución Hartmann de 500 ml', 'unidad' => 'bolsa', 'costo' => '32.00', 'precio' => '0.00', 'lote' => true, 'caducidad' => true],
    ];

    /**
     * Vacunas del catálogo clínico ligadas a su producto y al servicio que
     * las aplica.
     *
     * @var list<array{nombre: string, especie: string|null, producto: string, servicio: string, refuerzo: int}>
     */
    private const VACUNAS = [
        ['nombre' => 'Múltiple canina (séxtuple)', 'especie' => 'perro', 'producto' => 'CLI-VAC-001', 'servicio' => 'SRV-VAC-001', 'refuerzo' => 365],
        ['nombre' => 'Antirrábica', 'especie' => null, 'producto' => 'CLI-VAC-002', 'servicio' => 'SRV-VAC-002', 'refuerzo' => 365],
        ['nombre' => 'Triple felina', 'especie' => 'gato', 'producto' => 'CLI-VAC-003', 'servicio' => 'SRV-VAC-003', 'refuerzo' => 365],
    ];

    /**
     * @var list<array{nombre: string, telefono: string, email: null, direccion: string}>
     */
    private const PROVEEDORES = [
        ['nombre' => 'Distribuidora Veterinaria del Valle', 'telefono' => '5550030001', 'email' => null, 'direccion' => 'Av. Juárez 210, Texcoco, Estado de México'],
        ['nombre' => 'Alimentos y Accesorios Mascotín', 'telefono' => '5550030002', 'email' => null, 'direccion' => 'Calle Nezahualcóyotl 45, Chimalhuacán, Estado de México'],
        ['nombre' => 'Farmacia Veterinaria La Huerta', 'telefono' => '5550030003', 'email' => null, 'direccion' => 'Carretera Los Reyes-Texcoco km 18, Chicoloapan, Estado de México'],
    ];

    /**
     * Propietarios ficticios y sus mascotas.
     *
     * @var list<array{nombre: string, apellido: string, telefono: string, direccion: string, mascotas: list<array{nombre: string, especie: string, raza: string, sexo: string, edad: int, color: string, esterilizado: bool}>}>
     */
    private const PROPIETARIOS = [
        ['nombre' => 'Laura', 'apellido' => 'Méndez Ríos', 'telefono' => '5550010001', 'direccion' => 'Calle Fray Pedro de Gante 14, Centro, Texcoco', 'mascotas' => [
            ['nombre' => 'Canela', 'especie' => 'perro', 'raza' => 'Labrador Retriever', 'sexo' => 'hembra', 'edad' => 4, 'color' => 'Dorado', 'esterilizado' => true],
            ['nombre' => 'Misha', 'especie' => 'gato', 'raza' => 'Doméstico de pelo corto', 'sexo' => 'hembra', 'edad' => 2, 'color' => 'Atigrado', 'esterilizado' => false],
        ]],
        ['nombre' => 'Jorge', 'apellido' => 'Salinas Cortés', 'telefono' => '5550010002', 'direccion' => 'Privada Los Fresnos 8, San Miguel Coatlinchán, Texcoco', 'mascotas' => [
            ['nombre' => 'Rocco', 'especie' => 'perro', 'raza' => 'Schnauzer miniatura', 'sexo' => 'macho', 'edad' => 6, 'color' => 'Sal y pimienta', 'esterilizado' => false],
        ]],
        ['nombre' => 'Patricia', 'apellido' => 'Lozano Vega', 'telefono' => '5550010003', 'direccion' => 'Av. Hidalgo 102, Chiconcuac', 'mascotas' => [
            ['nombre' => 'Nube', 'especie' => 'gato', 'raza' => 'Persa', 'sexo' => 'hembra', 'edad' => 7, 'color' => 'Blanco', 'esterilizado' => true],
            ['nombre' => 'Copito', 'especie' => 'conejo', 'raza' => 'Cabeza de león', 'sexo' => 'macho', 'edad' => 1, 'color' => 'Blanco y gris', 'esterilizado' => false],
        ]],
        ['nombre' => 'Ricardo', 'apellido' => 'Aguirre Montes', 'telefono' => '5550010004', 'direccion' => 'Calle Allende 33, San Vicente Chicoloapan', 'mascotas' => [
            ['nombre' => 'Thor', 'especie' => 'perro', 'raza' => 'Pastor Alemán', 'sexo' => 'macho', 'edad' => 3, 'color' => 'Negro y fuego', 'esterilizado' => false],
        ]],
        ['nombre' => 'Elena', 'apellido' => 'Paredes Núñez', 'telefono' => '5550010005', 'direccion' => 'Cerrada Las Palmas 5, Los Reyes La Paz', 'mascotas' => [
            ['nombre' => 'Lola', 'especie' => 'perro', 'raza' => 'Chihuahua', 'sexo' => 'hembra', 'edad' => 9, 'color' => 'Café claro', 'esterilizado' => true],
            ['nombre' => 'Kiwi', 'especie' => 'ave', 'raza' => 'Perico australiano', 'sexo' => 'macho', 'edad' => 2, 'color' => 'Verde', 'esterilizado' => false],
        ]],
        ['nombre' => 'Arturo', 'apellido' => 'Bautista Ramos', 'telefono' => '5550010006', 'direccion' => 'Calle Morelos 71, Tepetlaoxtoc', 'mascotas' => [
            ['nombre' => 'Max', 'especie' => 'perro', 'raza' => 'Mestizo', 'sexo' => 'macho', 'edad' => 5, 'color' => 'Negro', 'esterilizado' => true],
        ]],
        ['nombre' => 'Mónica', 'apellido' => 'Estrada Gil', 'telefono' => '5550010007', 'direccion' => 'Av. del Trabajo 15, Texcoco', 'mascotas' => [
            ['nombre' => 'Simba', 'especie' => 'gato', 'raza' => 'Siamés', 'sexo' => 'macho', 'edad' => 3, 'color' => 'Crema y café', 'esterilizado' => true],
        ]],
        ['nombre' => 'Héctor', 'apellido' => 'Villanueva Soto', 'telefono' => '5550010008', 'direccion' => 'Calle Zaragoza 9, Atenco', 'mascotas' => [
            ['nombre' => 'Bruna', 'especie' => 'perro', 'raza' => 'Bóxer', 'sexo' => 'hembra', 'edad' => 2, 'color' => 'Atigrado', 'esterilizado' => false],
            ['nombre' => 'Pecas', 'especie' => 'perro', 'raza' => 'Beagle', 'sexo' => 'macho', 'edad' => 8, 'color' => 'Tricolor', 'esterilizado' => true],
        ]],
        ['nombre' => 'Gabriela', 'apellido' => 'Rosas Medina', 'telefono' => '5550010009', 'direccion' => 'Privada Juárez 22, Papalotla', 'mascotas' => [
            ['nombre' => 'Mora', 'especie' => 'gato', 'raza' => 'Doméstico de pelo largo', 'sexo' => 'hembra', 'edad' => 1, 'color' => 'Negro', 'esterilizado' => false],
        ]],
        ['nombre' => 'Fernando', 'apellido' => 'Ibarra Luna', 'telefono' => '5550010010', 'direccion' => 'Calle Independencia 58, Texcoco', 'mascotas' => [
            ['nombre' => 'Toby', 'especie' => 'perro', 'raza' => 'Poodle', 'sexo' => 'macho', 'edad' => 10, 'color' => 'Blanco', 'esterilizado' => true],
            ['nombre' => 'Luna', 'especie' => 'gato', 'raza' => 'Doméstico de pelo corto', 'sexo' => 'hembra', 'edad' => 5, 'color' => 'Gris', 'esterilizado' => true],
        ]],
        ['nombre' => 'Sandra', 'apellido' => 'Cervantes Olvera', 'telefono' => '5550010011', 'direccion' => 'Av. Revolución 140, Chimalhuacán', 'mascotas' => [
            ['nombre' => 'Kira', 'especie' => 'perro', 'raza' => 'Husky Siberiano', 'sexo' => 'hembra', 'edad' => 4, 'color' => 'Gris y blanco', 'esterilizado' => true],
        ]],
        ['nombre' => 'Raúl', 'apellido' => 'Domínguez Peña', 'telefono' => '5550010012', 'direccion' => 'Calle Guerrero 17, San Salvador Atenco', 'mascotas' => [
            ['nombre' => 'Chispa', 'especie' => 'perro', 'raza' => 'Bulldog Francés', 'sexo' => 'hembra', 'edad' => 3, 'color' => 'Leonado', 'esterilizado' => false],
            ['nombre' => 'Garfield', 'especie' => 'gato', 'raza' => 'Doméstico de pelo corto', 'sexo' => 'macho', 'edad' => 6, 'color' => 'Naranja', 'esterilizado' => true],
        ]],
    ];

    /**
     * Citas pasadas: días antes de hoy, mascota (índice en el orden de
     * `PROPIETARIOS`), servicios y desenlace. Los productos se venden en el
     * mismo cobro. `consulta`, `vacuna` y `estetica` terminan en atención y
     * venta; `cancelada` y `no_asistio` no.
     *
     * @var list<array{dias: int, mascota: int, servicios: list<string>, desenlace: string, productos?: list<string>}>
     */
    private const CITAS_PASADAS = [
        ['dias' => 54, 'mascota' => 0, 'servicios' => ['SRV-VAC-001'], 'desenlace' => 'vacuna'],
        ['dias' => 53, 'mascota' => 2, 'servicios' => ['SRV-CON-001'], 'desenlace' => 'consulta', 'productos' => ['TDA-ALG-001']],
        ['dias' => 51, 'mascota' => 5, 'servicios' => ['SRV-VAC-002'], 'desenlace' => 'vacuna'],
        ['dias' => 49, 'mascota' => 1, 'servicios' => ['SRV-VAC-003'], 'desenlace' => 'vacuna'],
        ['dias' => 47, 'mascota' => 6, 'servicios' => ['SRV-CON-001', 'SRV-LAB-001'], 'desenlace' => 'consulta'],
        ['dias' => 46, 'mascota' => 8, 'servicios' => ['SRV-EST-002', 'SRV-EST-006'], 'desenlace' => 'estetica', 'productos' => ['TDA-HIG-001']],
        ['dias' => 44, 'mascota' => 9, 'servicios' => ['SRV-CON-001'], 'desenlace' => 'cancelada'],
        ['dias' => 42, 'mascota' => 10, 'servicios' => ['SRV-DES-001'], 'desenlace' => 'consulta', 'productos' => ['TDA-ANT-001']],
        ['dias' => 40, 'mascota' => 11, 'servicios' => ['SRV-VAC-001', 'SRV-VAC-002'], 'desenlace' => 'vacuna'],
        ['dias' => 39, 'mascota' => 3, 'servicios' => ['SRV-CON-001'], 'desenlace' => 'consulta'],
        ['dias' => 37, 'mascota' => 13, 'servicios' => ['SRV-CON-001'], 'desenlace' => 'consulta', 'productos' => ['TDA-SUP-001']],
        ['dias' => 35, 'mascota' => 14, 'servicios' => ['SRV-VAC-001'], 'desenlace' => 'no_asistio'],
        ['dias' => 33, 'mascota' => 15, 'servicios' => ['SRV-VAC-001'], 'desenlace' => 'vacuna'],
        ['dias' => 32, 'mascota' => 8, 'servicios' => ['SRV-EST-002'], 'desenlace' => 'estetica'],
        ['dias' => 30, 'mascota' => 5, 'servicios' => ['SRV-CON-002'], 'desenlace' => 'consulta'],
        ['dias' => 28, 'mascota' => 12, 'servicios' => ['SRV-DES-001', 'SRV-EST-006'], 'desenlace' => 'consulta', 'productos' => ['TDA-ALP-001']],
        ['dias' => 26, 'mascota' => 16, 'servicios' => ['SRV-CON-001'], 'desenlace' => 'consulta'],
        ['dias' => 24, 'mascota' => 2, 'servicios' => ['SRV-CON-002'], 'desenlace' => 'consulta'],
        ['dias' => 21, 'mascota' => 17, 'servicios' => ['SRV-VAC-003'], 'desenlace' => 'vacuna', 'productos' => ['TDA-PRE-001']],
        ['dias' => 19, 'mascota' => 0, 'servicios' => ['SRV-EST-002', 'SRV-EST-006'], 'desenlace' => 'estetica'],
        ['dias' => 17, 'mascota' => 9, 'servicios' => ['SRV-CON-001', 'SRV-LAB-001'], 'desenlace' => 'consulta'],
        ['dias' => 14, 'mascota' => 4, 'servicios' => ['SRV-CON-001'], 'desenlace' => 'cancelada'],
        ['dias' => 12, 'mascota' => 6, 'servicios' => ['SRV-CON-002'], 'desenlace' => 'consulta', 'productos' => ['TDA-ARE-001']],
        ['dias' => 9, 'mascota' => 10, 'servicios' => ['SRV-VAC-002'], 'desenlace' => 'vacuna'],
        ['dias' => 7, 'mascota' => 14, 'servicios' => ['SRV-CON-001'], 'desenlace' => 'consulta'],
        ['dias' => 5, 'mascota' => 1, 'servicios' => ['SRV-CON-001'], 'desenlace' => 'consulta', 'productos' => ['TDA-ALG-003', 'TDA-JUG-004']],
    ];

    /**
     * Citas futuras: días después de hoy, mascota y servicios. Las de
     * índice par quedan confirmadas.
     *
     * @var list<array{dias: int, mascota: int, servicios: list<string>}>
     */
    private const CITAS_FUTURAS = [
        ['dias' => 1, 'mascota' => 3, 'servicios' => ['SRV-VAC-001']],
        ['dias' => 2, 'mascota' => 12, 'servicios' => ['SRV-VAC-003']],
        ['dias' => 3, 'mascota' => 11, 'servicios' => ['SRV-CON-002']],
        ['dias' => 5, 'mascota' => 5, 'servicios' => ['SRV-EST-002']],
        ['dias' => 6, 'mascota' => 15, 'servicios' => ['SRV-CON-001']],
        ['dias' => 8, 'mascota' => 0, 'servicios' => ['SRV-CON-002']],
        ['dias' => 9, 'mascota' => 12, 'servicios' => ['SRV-VAC-002']],
        ['dias' => 10, 'mascota' => 16, 'servicios' => ['SRV-DES-001']],
        ['dias' => 13, 'mascota' => 4, 'servicios' => ['SRV-CON-001']],
        ['dias' => 15, 'mascota' => 2, 'servicios' => ['SRV-CON-001']],
        ['dias' => 17, 'mascota' => 13, 'servicios' => ['SRV-EST-002', 'SRV-EST-006']],
        ['dias' => 20, 'mascota' => 17, 'servicios' => ['SRV-CON-002']],
    ];

    private CarbonImmutable $hoy;

    /** @var array<string, Servicio> */
    private array $servicios = [];

    /** @var array<string, Producto> */
    private array $productos = [];

    /** @var array<string, CatalogoVacuna> */
    private array $vacunasPorServicio = [];

    /** @var list<Mascota> */
    private array $mascotas = [];

    /** @var array<int, Propietario> */
    private array $propietarioDeMascota = [];

    /** @var list<Profesional> */
    private array $profesionales = [];

    /** @var array<string, int> */
    private array $resumen = [];

    public function __construct(
        private AuditoriaService $auditoriaService,
        private CitaService $citaService,
        private ClinicaService $clinicaService,
        private InventarioService $inventarioService,
        private HospitalizacionService $hospitalizacionService,
        private CajaService $cajaService,
        private VentaService $ventaService,
        private PropietarioService $propietarioService,
        private MascotaService $mascotaService,
        private DevolucionService $devolucionService,
        private BloqueoAgendaService $bloqueoAgendaService,
    ) {}

    public function yaCargados(): bool
    {
        return Auditoria::query()->where('accion', self::ACCION_AUDITORIA)->exists();
    }

    /**
     * Carga los datos de demostración en una sola transacción. Devuelve null
     * si ya estaban cargados.
     *
     * @return array<string, int>|null
     *
     * @throws RuntimeException Si faltan el catálogo inicial o cuentas para operar.
     */
    public function cargar(): ?array
    {
        if ($this->yaCargados()) {
            return null;
        }

        $this->hoy = CarbonImmutable::now();
        $relojOriginal = Carbon::getTestNow();
        $relojOriginalInmutable = CarbonImmutable::getTestNow();

        try {
            return DB::transaction(function (): array {
                $this->resumen = array_fill_keys([
                    'profesionales', 'horarios', 'espacios', 'proveedores', 'productos_clinicos', 'compras',
                    'propietarios', 'mascotas', 'citas_pasadas', 'atenciones', 'vacunas_aplicadas', 'cirugias',
                    'hospitalizaciones', 'cajas', 'ventas', 'citas_futuras',
                ], 0);

                $actores = $this->resolverActores();
                $this->cargarCatalogo();
                $this->asegurarProfesionales();
                $espacios = $this->asegurarEspacios($actores['administrador']);
                $proveedores = $this->asegurarProveedores();
                $this->asegurarProductosClinicos();
                $this->registrarCompras($proveedores, $actores['administrador']);
                $this->crearPropietariosYMascotas($actores['administrador']);
                $this->registrarHistorial($actores, $espacios);
                $this->agendarCitasFuturas($actores['administrador']);
                $this->programarCirugiaFutura($actores['administrador'], $espacios);

                $this->viajarA($this->hoy);
                $this->auditoriaService->registrar(
                    self::ACCION_AUDITORIA,
                    'datos_demostracion',
                    null,
                    null,
                    ['entorno' => app()->environment(), 'resumen' => $this->resumen],
                    null,
                    null,
                    'consola',
                );

                return $this->resumen;
            }, attempts: 1);
        } finally {
            Carbon::setTestNow($relojOriginal);
            CarbonImmutable::setTestNow($relojOriginalInmutable);
        }
    }

    public function complementoCargado(): bool
    {
        return Auditoria::query()->where('accion', self::ACCION_COMPLEMENTO)->exists();
    }

    /**
     * Complementa la carga de demostración con lo que la primera carga dejó
     * vacío: alergias, desparasitaciones, bloqueos de agenda, movimientos
     * manuales de caja y una devolución con su reembolso. Trabaja solo sobre
     * los propietarios, mascotas y ventas de demostración y agrega un día de
     * caja (el último día hábil anterior a hoy) con sus visitas. Devuelve
     * null si el complemento ya estaba cargado.
     *
     * @return array<string, int>|null
     *
     * @throws RuntimeException Si la carga de demostración no existe o está incompleta.
     */
    public function completar(): ?array
    {
        if ($this->complementoCargado()) {
            return null;
        }

        if (! $this->yaCargados()) {
            throw new RuntimeException('Primero se debe cargar la demostración (datos-demostracion:cargar).');
        }

        $this->hoy = CarbonImmutable::now();
        $relojOriginal = Carbon::getTestNow();
        $relojOriginalInmutable = CarbonImmutable::getTestNow();

        try {
            return DB::transaction(function (): array {
                $this->resumen = array_fill_keys([
                    'desparasitaciones', 'alergias', 'bloqueos', 'movimientos_caja', 'devoluciones',
                    'citas_pasadas', 'atenciones', 'vacunas_aplicadas', 'cajas', 'ventas',
                ], 0);

                $actores = $this->resolverActores();
                $this->cargarCatalogo();
                $this->cargarContextoDemostracion();
                $this->registrarDesparasitacionesPasadas();
                $this->registrarDiaComplemento($actores);
                $this->registrarBloqueos($actores['administrador']);

                $this->viajarA($this->hoy);
                $this->auditoriaService->registrar(
                    self::ACCION_COMPLEMENTO,
                    'datos_demostracion',
                    null,
                    null,
                    ['entorno' => app()->environment(), 'resumen' => $this->resumen],
                    null,
                    null,
                    'consola',
                );

                return $this->resumen;
            }, attempts: 1);
        } finally {
            Carbon::setTestNow($relojOriginal);
            CarbonImmutable::setTestNow($relojOriginalInmutable);
        }
    }

    /**
     * Localiza los propietarios y mascotas de demostración (sin cuenta de
     * usuario, por nombre, apellido y teléfono) en el orden de `PROPIETARIOS`
     * y los profesionales activos con horario.
     *
     * @throws RuntimeException Si falta alguno.
     */
    private function cargarContextoDemostracion(): void
    {
        $this->mascotas = [];
        $this->propietarioDeMascota = [];

        foreach (self::PROPIETARIOS as $datos) {
            $propietario = Propietario::query()
                ->whereNull('user_id')
                ->where('nombre', $datos['nombre'])
                ->where('apellido', $datos['apellido'])
                ->where('telefono', $datos['telefono'])
                ->where('estado', 'activo')
                ->first();

            if ($propietario === null) {
                throw new RuntimeException('No se encontraron todos los propietarios de demostración; el complemento no se aplicó.');
            }

            foreach ($datos['mascotas'] as $mascotaDatos) {
                $mascota = $propietario->mascotas()->where('mascotas.nombre', $mascotaDatos['nombre'])->first();

                if ($mascota === null) {
                    throw new RuntimeException('No se encontraron todas las mascotas de demostración; el complemento no se aplicó.');
                }

                $this->mascotas[] = $mascota;
                $this->propietarioDeMascota[$mascota->id] = $propietario;
            }
        }

        $this->profesionales = Profesional::query()
            ->where('estado', 'activo')
            ->whereHas('horarios', fn ($consulta) => $consulta->where('activo', true))
            ->orderBy('id')
            ->get()
            ->all();

        if (count($this->profesionales) < 2) {
            throw new RuntimeException('Se necesitan al menos dos profesionales activos con horario.');
        }
    }

    /**
     * Registra en el expediente la desparasitación de las atenciones pasadas
     * de demostración que cobraron la desparasitación interna y aún no la
     * tienen. La aplicación no tiene un service de desparasitaciones (solo
     * las muestra), por lo que se crean con el modelo.
     */
    private function registrarDesparasitacionesPasadas(): void
    {
        $mascotaIds = array_map(fn (Mascota $mascota): int => $mascota->id, $this->mascotas);
        $atenciones = Atencion::query()
            ->whereIn('mascota_id', $mascotaIds)
            ->where('fecha_atencion', '<', $this->hoy)
            ->whereHas('cita.servicios', fn ($consulta) => $consulta->where('servicios.codigo', 'SRV-DES-001'))
            ->whereDoesntHave('desparasitaciones')
            ->orderBy('fecha_atencion')
            ->get();

        foreach ($atenciones as $atencion) {
            $this->crearDesparasitacion($atencion, self::DESPARASITACION_INTERNA);
        }
    }

    /**
     * @param  array{producto: string, dosis: string, unidad: string, proxima_dias: int}  $datos
     */
    private function crearDesparasitacion(Atencion $atencion, array $datos): void
    {
        $fecha = CarbonImmutable::instance($atencion->fecha_atencion);

        Desparasitacion::query()->create([
            'mascota_id' => $atencion->mascota_id,
            'atencion_id' => $atencion->id,
            'producto' => $datos['producto'],
            'fecha' => $fecha->toDateString(),
            'proxima_fecha' => $fecha->addDays($datos['proxima_dias'])->toDateString(),
            'dosis' => $datos['dosis'],
            'unidad_dosis' => $datos['unidad'],
            'aplicada_por' => $atencion->creado_por,
            'observaciones' => 'Dosis única por vía oral, con alimento.',
        ]);
        $this->resumen['desparasitaciones']++;
    }

    /**
     * Último día hábil anterior a hoy: abre la caja con un ingreso de cambio,
     * atiende las visitas (alergias y desparasitación), registra una
     * devolución de una venta de demostración, un retiro autorizado por el
     * Administrador y cierra la caja con el efectivo esperado.
     *
     * @param  array{administrador: User, cajero: User}  $actores
     */
    private function registrarDiaComplemento(array $actores): void
    {
        $dia = $this->diaHabil($this->hoy->subDay());
        $caja = $this->abrirCaja($actores['cajero'], $dia);
        $this->viajarA($dia->setTime(8, 45));
        $this->cajaService->registrarMovimiento($caja, CajaService::MOVIMIENTO_INGRESO, '500.00', 'Cambio adicional en monedas y billetes de 50.', $actores['cajero'], null, 'consola');
        $this->resumen['movimientos_caja']++;

        foreach (self::VISITAS_COMPLEMENTO as $turno => $visita) {
            $cita = $this->agendar($visita['mascota'], $visita['servicios'], $dia, $turno, $actores['administrador']);

            if ($cita === null) {
                continue;
            }

            $this->resumen['citas_pasadas']++;
            $atencion = $this->atender($cita, ['servicios' => $visita['servicios'], 'desenlace' => 'consulta'], false, $actores['administrador']);
            $profesional = $this->profesionalDe($cita);
            $usuario = $this->usuarioClinico($cita, $actores['administrador']);

            if (isset($visita['alergia'])) {
                $this->clinicaService->registrarAlergia($atencion, $profesional, $usuario, $visita['alergia'], null, 'consola');
                $this->resumen['alergias']++;
            }

            if (isset($visita['desparasitacion'])) {
                $this->crearDesparasitacion($atencion, $visita['desparasitacion']);
            }

            $this->clinicaService->closeAttention($atencion, $profesional, $usuario);
            $this->cobrar($cita, $visita['productos'], $actores['cajero'], $turno);
        }

        $this->registrarDevolucion($actores, $dia);

        $this->viajarA($dia->setTime(18, 30));
        $retiro = min(18000, $this->cajaService->calcularArqueo($caja->fresh())['esperado_efectivo']);

        if ($retiro > 0) {
            $this->cajaService->registrarMovimiento($caja->fresh(), CajaService::MOVIMIENTO_RETIRO, Dinero::deCentavos($retiro), 'Compra de garrafones de agua y artículos de limpieza.', $actores['administrador'], null, 'consola');
            $this->resumen['movimientos_caja']++;
        }

        $this->cerrarCaja($caja, $actores['cajero'], $dia);
    }

    /**
     * Devuelve al inventario un producto de la venta de demostración más
     * reciente que siga en plazo, reembolsado con el método original desde la
     * caja del día.
     *
     * @param  array{administrador: User, cajero: User}  $actores
     */
    private function registrarDevolucion(array $actores, CarbonImmutable $dia): void
    {
        $momento = $dia->setTime(17, 0);
        $this->viajarA($momento);
        $propietarioIds = array_values(array_unique(array_map(fn (Propietario $propietario): int => $propietario->id, $this->propietarioDeMascota)));

        $detalle = VentaDetalle::query()
            ->where('tipo', VentaService::TIPO_PRODUCTO)
            ->whereHas('venta', fn ($consulta) => $consulta
                ->whereIn('propietario_id', $propietarioIds)
                ->where('canal', '!=', 'en_linea')
                ->where('estado', '!=', VentaService::ESTADO_DEVUELTA)
                ->where('fecha', '<', $dia->startOfDay())
                ->where('fecha', '>=', $momento->subDays($this->devolucionService->plazoDias())->startOfDay()))
            ->whereDoesntHave('devoluciones')
            ->orderByDesc('id')
            ->first();

        if ($detalle === null) {
            return;
        }

        $this->devolucionService->registrar(
            Venta::query()->findOrFail($detalle->venta_id),
            [
                'motivo' => 'El propietario devuelve el producto con empaque cerrado; la mascota no lo aceptó.',
                'lineas' => [['venta_detalle_id' => $detalle->id, 'cantidad' => '1', 'destino' => DevolucionService::DESTINO_REINGRESO]],
            ],
            $actores['cajero'],
            $actores['administrador'],
            null,
            'consola',
        );
        $this->resumen['devoluciones']++;
    }

    /**
     * Un bloqueo pasado (capacitación) y uno futuro (junta clínica) de dos
     * horas, cada uno en una ventana sin citas ni cirugías del profesional,
     * de modo que la agenda conserva sus huecos.
     */
    private function registrarBloqueos(User $administrador): void
    {
        $planes = [
            ['profesional' => $this->profesionales[0], 'desde' => $this->hoy->subDays(10), 'pasos' => -1, 'motivo' => 'Capacitación en manejo del dolor.'],
            ['profesional' => $this->profesionales[1], 'desde' => $this->hoy->addDays(3), 'pasos' => 1, 'motivo' => 'Junta clínica mensual.'],
        ];

        foreach ($planes as $plan) {
            $ventana = $this->ventanaLibre($plan['profesional'], $plan['desde'], $plan['pasos']);

            if ($ventana === null) {
                continue;
            }

            [$inicio, $fin] = $ventana;
            $this->viajarA($inicio->gt($this->hoy) ? $this->hoy : $inicio->subDays(2)->setTime(9, 0));
            $this->bloqueoAgendaService->registrar([
                'profesional_id' => $plan['profesional']->id,
                'inicio' => $inicio,
                'fin' => $fin,
                'motivo' => $plan['motivo'],
            ], $administrador->id, null, 'consola');
            $this->resumen['bloqueos']++;
        }
    }

    /**
     * Primera ventana de dos horas (de lunes a viernes, 15:00 o 10:00) sin
     * citas, cirugías ni bloqueos del profesional, buscando hasta diez días
     * hacia atrás o hacia adelante.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function ventanaLibre(Profesional $profesional, CarbonImmutable $desde, int $pasos): ?array
    {
        for ($intento = 0; $intento < 10; $intento++) {
            $dia = $desde->addDays($intento * $pasos)->startOfDay();

            if ($dia->isWeekend()) {
                continue;
            }

            foreach ([15, 10] as $hora) {
                $inicio = $dia->setTime($hora, 0);
                $fin = $inicio->addHours(2);

                if (($pasos < 0 && $fin->gte($this->hoy)) || ($pasos > 0 && $inicio->lte($this->hoy))) {
                    continue;
                }

                $ocupado = Cita::query()
                    ->where('profesional_id', $profesional->id)
                    ->whereNotIn('estado', ['cancelada', 'expirada'])
                    ->where('inicio', '<', $fin)
                    ->where('fin', '>', $inicio)
                    ->exists()
                    || Cirugia::query()
                        ->where(fn ($consulta) => $consulta->where('cirujano_id', $profesional->id)->orWhere('anestesiologo_id', $profesional->id))
                        ->whereBetween('programada_at', [$inicio->subHours(12), $fin])
                        ->exists()
                    || $profesional->bloqueos()->where('inicio', '<', $fin)->where('fin', '>', $inicio)->exists();

                if (! $ocupado) {
                    return [$inicio, $fin];
                }
            }
        }

        return null;
    }

    /**
     * Cuenta que opera la caja (Recepcionista o, si no hay, Administrador)
     * sin caja abierta, y un Administrador para las demás operaciones. La
     * cuenta principal (Superadministrador) solo se usa si no hay otra.
     *
     * @return array{administrador: User, cajero: User}
     */
    private function resolverActores(): array
    {
        $usuarios = User::query()->with('role')->where('estado', 'activo')->orderBy('id')->get();
        $usuarios = $usuarios->sortBy(fn (User $usuario): int => $usuario->esSuperadministrador() ? 1 : 0)->values();
        $administrador = $usuarios->first(fn (User $usuario): bool => $usuario->esAdministrador());

        if ($administrador === null) {
            throw new RuntimeException('No hay una cuenta de Administrador activa para registrar los datos de demostración.');
        }

        $conCajaAbierta = Caja::query()->where('estado', 'abierta')->pluck('usuario_id')->all();
        $candidatos = $usuarios
            ->reject(fn (User $usuario): bool => in_array($usuario->id, $conCajaAbierta, true))
            ->filter(fn (User $usuario): bool => $usuario->esAdministrador() || Str::lower((string) $usuario->role?->nombre) === 'recepcionista');
        $cajero = $candidatos->first(fn (User $usuario): bool => Str::lower((string) $usuario->role?->nombre) === 'recepcionista')
            ?? $candidatos->first();

        if ($cajero === null) {
            throw new RuntimeException('Todas las cuentas que operan caja tienen una caja abierta; ciérrala antes de cargar la demostración.');
        }

        return ['administrador' => $administrador, 'cajero' => $cajero];
    }

    /**
     * Lee los servicios y productos del catálogo inicial que usa la carga.
     */
    private function cargarCatalogo(): void
    {
        $this->servicios = Servicio::query()
            ->with('categoria')
            ->whereIn('codigo', self::SERVICIOS_REQUERIDOS)
            ->where('activo', true)
            ->get()
            ->keyBy('codigo')
            ->all();

        $faltantes = array_diff(self::SERVICIOS_REQUERIDOS, array_keys($this->servicios));

        if ($faltantes !== []) {
            throw new RuntimeException('Faltan servicios del catálogo inicial ('.implode(', ', $faltantes).'). Ejecuta antes catalogo-inicial:cargar.');
        }

        $this->productos = Producto::query()
            ->where('codigo', 'like', 'TDA-%')
            ->where('estado', 'activo')
            ->get()
            ->keyBy('codigo')
            ->all();

        if (count($this->productos) < 20) {
            throw new RuntimeException('Faltan productos de la tienda del catálogo inicial. Ejecuta antes catalogo-inicial:cargar.');
        }
    }

    /**
     * Crea la ficha de cada cuenta Veterinario activa que no la tenga, las
     * fichas sin cuenta del personal de apoyo y el horario de los
     * profesionales activos que no tengan ninguno.
     */
    private function asegurarProfesionales(): void
    {
        $veterinarios = User::query()
            ->whereHas('role', fn ($consulta) => $consulta->whereRaw('LOWER(nombre) = ?', ['veterinario']))
            ->where('estado', 'activo')
            ->whereDoesntHave('profesional')
            ->orderBy('id')
            ->get();

        foreach ($veterinarios as $usuario) {
            [$nombre, $apellido] = array_pad(explode(' ', trim((string) $usuario->name), 2), 2, null);
            $profesional = Profesional::query()->create([
                'user_id' => $usuario->id,
                'nombre' => $nombre ?: 'Veterinario',
                'apellido' => $apellido,
                'telefono' => $usuario->telefono ?? null,
                'estado' => 'activo',
            ]);
            $this->asignarEspecialidades($profesional, ['Medicina general', 'Medicina preventiva']);
            $this->resumen['profesionales']++;
        }

        foreach (self::PROFESIONALES_SIN_CUENTA as $datos) {
            $existe = Profesional::query()
                ->where('nombre', $datos['nombre'])
                ->where('apellido', $datos['apellido'])
                ->exists();

            if ($existe) {
                continue;
            }

            $profesional = Profesional::query()->create([
                'user_id' => null,
                'nombre' => $datos['nombre'],
                'apellido' => $datos['apellido'],
                'cedula_profesional' => $datos['cedula'],
                'telefono' => $datos['telefono'],
                'estado' => 'activo',
            ]);
            $this->asignarEspecialidades($profesional, $datos['especialidades']);
            $this->resumen['profesionales']++;
        }

        $activos = Profesional::query()->where('estado', 'activo')->orderBy('id')->get();

        foreach ($activos as $profesional) {
            if ($profesional->horarios()->exists()) {
                continue;
            }

            foreach (range(1, 6) as $dia) {
                HorarioProfesional::query()->create([
                    'profesional_id' => $profesional->id,
                    'dia_semana' => $dia,
                    'hora_inicio' => '09:00:00',
                    'hora_fin' => $dia === 6 ? '14:00:00' : '18:00:00',
                    'activo' => true,
                ]);
                $this->resumen['horarios']++;
            }
        }

        $this->profesionales = $activos->filter(fn (Profesional $profesional): bool => $profesional->horarios()->where('activo', true)->exists())->values()->all();

        if (count($this->profesionales) < 2) {
            throw new RuntimeException('Se necesitan al menos dos profesionales activos con horario.');
        }
    }

    /**
     * @param  list<string>  $nombres
     */
    private function asignarEspecialidades(Profesional $profesional, array $nombres): void
    {
        $ids = Especialidad::query()->whereIn('nombre', $nombres)->pluck('id')->all();

        if ($ids !== []) {
            $profesional->especialidades()->syncWithoutDetaching($ids);
        }
    }

    /**
     * Usa los espacios clínicos existentes y crea un quirófano y dos lugares
     * de hospitalización si no hay de ese tipo.
     *
     * @return array{quirofano: EspacioClinico, hospitalizacion: list<EspacioClinico>}
     */
    private function asegurarEspacios(User $administrador): array
    {
        if (! EspacioClinico::query()->where('tipo', 'quirofano')->where('activo', true)->exists()) {
            $this->hospitalizacionService->createSpace(['nombre' => 'Quirófano 1', 'tipo' => 'quirofano'], $administrador);
            $this->resumen['espacios']++;
        }

        if (! EspacioClinico::query()->where('tipo', 'hospitalizacion')->where('activo', true)->exists()) {
            foreach (['Hospitalización 1', 'Hospitalización 2'] as $nombre) {
                $this->hospitalizacionService->createSpace(['nombre' => $nombre, 'tipo' => 'hospitalizacion'], $administrador);
                $this->resumen['espacios']++;
            }
        }

        $quirofano = EspacioClinico::query()->where('tipo', 'quirofano')->where('activo', true)->where('estado', 'disponible')->orderBy('id')->first();
        $hospitalizacion = EspacioClinico::query()->where('tipo', 'hospitalizacion')->where('activo', true)->where('estado', 'disponible')->orderBy('id')->get()->all();

        if ($quirofano === null || $hospitalizacion === []) {
            throw new RuntimeException('Se necesita un quirófano y un espacio de hospitalización disponibles.');
        }

        return ['quirofano' => $quirofano, 'hospitalizacion' => $hospitalizacion];
    }

    /**
     * @return array<string, Proveedor>
     */
    private function asegurarProveedores(): array
    {
        $proveedores = [];

        foreach (self::PROVEEDORES as $datos) {
            $proveedor = Proveedor::query()->where('nombre', $datos['nombre'])->first();

            if ($proveedor === null) {
                $proveedor = Proveedor::query()->create([...$datos, 'estado' => 'activo']);
                $this->resumen['proveedores']++;
            }

            $proveedores[$datos['nombre']] = $proveedor;
        }

        return $proveedores;
    }

    /**
     * Crea las vacunas e insumos de uso interno que falten y el catálogo de
     * vacunas ligado a ellos.
     */
    private function asegurarProductosClinicos(): void
    {
        foreach (self::PRODUCTOS_CLINICOS as $datos) {
            $producto = Producto::query()->withTrashed()->where('codigo', $datos['codigo'])->first();

            if ($producto === null) {
                $categoria = CategoriaProducto::query()->firstOrCreate(['nombre' => $datos['categoria']], ['activo' => true]);
                $producto = Producto::query()->create([
                    'categoria_id' => $categoria->id,
                    'codigo' => $datos['codigo'],
                    'nombre' => $datos['nombre'],
                    'descripcion' => 'Insumo de uso clínico.',
                    'unidad_base' => $datos['unidad'],
                    'costo_referencia' => $datos['costo'],
                    'precio_venta' => $datos['precio'],
                    'stock_minimo' => '5.000',
                    'venta_publico' => false,
                    'uso_interno' => true,
                    'maneja_lote' => $datos['lote'],
                    'maneja_caducidad' => $datos['caducidad'],
                    'estado' => 'activo',
                    'publicado_tienda' => false,
                ]);
                $this->resumen['productos_clinicos']++;
            }

            $this->productos[$datos['codigo']] = $producto;
        }

        foreach (self::VACUNAS as $datos) {
            $vacuna = CatalogoVacuna::query()->where('nombre', $datos['nombre'])->first()
                ?? CatalogoVacuna::query()->create([
                    'nombre' => $datos['nombre'],
                    'especie' => $datos['especie'],
                    'descripcion' => 'Vacuna del esquema preventivo.',
                    'activo' => true,
                    'producto_id' => $this->productos[$datos['producto']]->id,
                    'intervalo_refuerzo_dias' => $datos['refuerzo'],
                ]);

            if ($vacuna->activo && $vacuna->producto_id !== null) {
                $this->vacunasPorServicio[$datos['servicio']] = $vacuna;
            }
        }
    }

    /**
     * Compras recibidas hace ocho semanas: los insumos clínicos y el
     * resurtido de todos los productos de la tienda.
     *
     * @param  array<string, Proveedor>  $proveedores
     */
    private function registrarCompras(array $proveedores, User $administrador): void
    {
        $fecha = $this->hoy->subDays(60)->setTime(10, 0);
        $this->viajarA($fecha);

        $insumos = [];

        foreach (self::PRODUCTOS_CLINICOS as $indice => $datos) {
            $insumos[] = [
                'producto_id' => $this->productos[$datos['codigo']]->id,
                'cantidad' => str_starts_with($datos['codigo'], 'CLI-VAC') ? 20 : 30,
                'costo_unitario' => $datos['costo'],
                'numero_lote' => sprintf('FVH-%s-%02d', $fecha->format('ym'), $indice + 1),
                'fecha_caducidad' => $fecha->addMonths(18)->toDateString(),
            ];
        }

        $this->inventarioService->receivePurchase([
            'proveedor_id' => $proveedores['Farmacia Veterinaria La Huerta']->id,
            'folio_proveedor' => 'FVH-'.$fecha->format('Ymd'),
            'fecha' => $fecha->toDateString(),
            'observaciones' => 'Vacunas e insumos clínicos.',
        ], $insumos, $administrador);
        $this->resumen['compras']++;

        $tienda = array_values(array_filter(
            $this->productos,
            fn (Producto $producto): bool => str_starts_with((string) $producto->codigo, 'TDA-'),
        ));
        $proveedoresTienda = [
            $proveedores['Distribuidora Veterinaria del Valle'],
            $proveedores['Alimentos y Accesorios Mascotín'],
        ];

        foreach (array_chunk($tienda, self::LINEAS_POR_RESURTIDO) as $indice => $bloque) {
            $proveedor = $proveedoresTienda[$indice % count($proveedoresTienda)];
            $prefijo = $indice % 2 === 0 ? 'DVV' : 'AAM';
            $diaCompra = $fecha->addDays($indice + 1);
            $this->viajarA($diaCompra);

            $this->inventarioService->receivePurchase([
                'proveedor_id' => $proveedor->id,
                'folio_proveedor' => $prefijo.'-'.$diaCompra->format('Ymd'),
                'fecha' => $diaCompra->toDateString(),
                'observaciones' => 'Resurtido de la tienda.',
            ], array_map(fn (Producto $producto): array => [
                'producto_id' => $producto->id,
                'cantidad' => 8,
                'costo_unitario' => (string) $producto->getRawOriginal('costo_referencia'),
                'numero_lote' => $producto->maneja_lote ? $prefijo.'-'.$diaCompra->format('ym').'-'.Str::after((string) $producto->codigo, 'TDA-') : null,
                'fecha_caducidad' => $producto->maneja_caducidad ? $diaCompra->addMonths(14)->toDateString() : null,
            ], $bloque), $administrador);
            $this->resumen['compras']++;
        }
    }

    private function crearPropietariosYMascotas(User $administrador): void
    {
        $this->viajarA($this->hoy->subDays(58)->setTime(9, 30));

        foreach (self::PROPIETARIOS as $datos) {
            $propietario = $this->propietarioService->registrar([
                'nombre' => $datos['nombre'],
                'apellido' => $datos['apellido'],
                'telefono' => $datos['telefono'],
                'direccion' => $datos['direccion'],
            ], $administrador->id, null, 'consola');
            $this->resumen['propietarios']++;

            foreach ($datos['mascotas'] as $mascotaDatos) {
                $mascota = $this->mascotaService->create([
                    'nombre' => $mascotaDatos['nombre'],
                    'especie' => $mascotaDatos['especie'],
                    'raza' => $mascotaDatos['raza'],
                    'sexo' => $mascotaDatos['sexo'],
                    'fecha_nacimiento' => $this->hoy->subYears($mascotaDatos['edad'])->subMonths(3)->toDateString(),
                    'color' => $mascotaDatos['color'],
                    'esterilizado' => $mascotaDatos['esterilizado'],
                    'estado' => 'activo',
                ]);
                $this->mascotaService->assignOwner($mascota, $propietario, true);
                $this->mascotas[] = $mascota;
                $this->propietarioDeMascota[$mascota->id] = $propietario;
                $this->resumen['mascotas']++;
            }
        }
    }

    /**
     * Registra las citas pasadas con su atención y cobro (una caja por día,
     * cerrada con el efectivo esperado), una cirugía completada y dos
     * hospitalizaciones: una con alta y otra que sigue internada.
     *
     * @param  array{administrador: User, cajero: User}  $actores
     * @param  array{quirofano: EspacioClinico, hospitalizacion: list<EspacioClinico>}  $espacios
     */
    private function registrarHistorial(array $actores, array $espacios): void
    {
        $porDia = collect(self::CITAS_PASADAS)->groupBy('dias')->sortKeysDesc();
        $indiceGlobal = 0;

        foreach ($porDia as $dias => $citas) {
            $dia = $this->hoy->subDays((int) $dias)->startOfDay();

            if ($dia->isSunday()) {
                $dia = $dia->subDay();
            }

            $caja = null;

            foreach ($citas as $plan) {
                $cita = $this->agendar($plan['mascota'], $plan['servicios'], $dia, $indiceGlobal++, $actores['administrador']);

                if ($cita === null) {
                    continue;
                }

                $this->resumen['citas_pasadas']++;

                if ($plan['desenlace'] === 'cancelada') {
                    $this->viajarA(CarbonImmutable::instance($cita->inicio)->subHours(3));
                    $this->citaService->cancel($cita, $actores['administrador']->id, null, 'consola');

                    continue;
                }

                if ($plan['desenlace'] === 'no_asistio') {
                    $this->viajarA(CarbonImmutable::instance($cita->fin)->addMinutes(30));
                    $this->citaService->markNoShow($cita, $actores['administrador']->id, null, 'consola');

                    continue;
                }

                $atencion = $this->atender($cita, $plan, false, $actores['administrador']);
                $this->clinicaService->closeAttention($atencion, $this->profesionalDe($cita), $this->usuarioClinico($cita, $actores['administrador']));

                $caja ??= $this->abrirCaja($actores['cajero'], $dia);
                $this->cobrar($cita, $plan['productos'] ?? [], $actores['cajero'], $indiceGlobal);
            }

            if ($caja !== null) {
                $this->cerrarCaja($caja, $actores['cajero'], $dia);
            }
        }

        $this->registrarCirugiaCompletada($actores, $espacios);
        $this->registrarHospitalizaciones($actores, $espacios);
    }

    /**
     * Agenda una cita en el primer horario libre del día (desde las 10:00)
     * de algún profesional, con el reloj situado dos días antes, y la
     * confirma un día antes. Devuelve null si ese día no hay lugar.
     *
     * @param  list<string>  $codigosServicio
     */
    private function agendar(int $indiceMascota, array $codigosServicio, CarbonImmutable $dia, int $turno, User $actor, bool $confirmar = true): ?Cita
    {
        $mascota = $this->mascotas[$indiceMascota];
        $propietario = $this->propietarioDeMascota[$mascota->id];
        $servicios = new Collection(array_map(fn (string $codigo): Servicio => $this->servicios[$codigo], $codigosServicio));
        $momentoAgenda = $dia->subDays(2)->setTime(10, 0);

        if ($momentoAgenda->gte($this->hoy)) {
            $momentoAgenda = $this->hoy;
        }

        $this->viajarA($momentoAgenda);

        foreach ($this->rotarProfesionales($turno) as $profesional) {
            $disponibles = $this->citaService->horariosDisponibles($profesional, $servicios, $dia, $mascota->id)['horarios'];
            $horario = collect($disponibles)->first(fn (string $hora): bool => $hora >= sprintf('%02d:00', 10 + ($turno % 6)))
                ?? $disponibles[0] ?? null;

            if ($horario === null) {
                continue;
            }

            try {
                $cita = $this->citaService->schedule(
                    $mascota,
                    $propietario,
                    $profesional,
                    $servicios,
                    $dia->setTimeFromTimeString($horario),
                    false,
                    $servicios->pluck('nombre')->join(', '),
                    $actor->id,
                );
            } catch (ValidationException) {
                continue;
            }

            if ($confirmar && $momentoAgenda->lt(CarbonImmutable::instance($cita->inicio)->subDay())) {
                $this->viajarA(CarbonImmutable::instance($cita->inicio)->subDay()->setTime(12, 0));
                $cita = $this->citaService->confirm($cita, $actor->id, null, 'consola');
            }

            return $cita;
        }

        return null;
    }

    /**
     * Profesionales empezando por uno distinto en cada turno.
     *
     * @return list<Profesional>
     */
    private function rotarProfesionales(int $turno): array
    {
        $cantidad = count($this->profesionales);
        $inicio = $turno % $cantidad;

        return [...array_slice($this->profesionales, $inicio), ...array_slice($this->profesionales, 0, $inicio)];
    }

    /**
     * Registra la atención de la cita a su hora, con signos vitales,
     * diagnóstico, nota y las vacunas de sus servicios.
     *
     * @param  array{servicios: list<string>, desenlace: string}  $plan
     */
    private function atender(Cita $cita, array $plan, bool $recomendarHospitalizacion, User $administrador): Atencion
    {
        $inicio = CarbonImmutable::instance($cita->inicio);
        $this->viajarA($inicio->addMinutes(5));
        $mascota = Mascota::query()->findOrFail($cita->mascota_id);
        $vacunas = new Collection(array_values(array_filter(
            array_map(fn (string $codigo): ?CatalogoVacuna => $this->vacunasPorServicio[$codigo] ?? null, $plan['servicios']),
        )));
        $vacunas = $vacunas->filter(fn (CatalogoVacuna $vacuna): bool => $vacuna->especie === null || $vacuna->especie === $mascota->especie)->values();
        [$diagnostico, $nota] = $this->textoClinico($plan['desenlace'], $mascota, $vacunas);
        $esPerro = $mascota->especie === 'perro';

        $atencion = $this->clinicaService->recordAppointment(
            $cita,
            $this->profesionalDe($cita),
            $this->usuarioClinico($cita, $administrador),
            [
                'fecha_atencion' => $inicio->format('Y-m-d\TH:i'),
                'motivo' => $cita->motivo,
                'diagnostico' => $diagnostico,
                'nota' => $nota,
                'peso_kg' => match ($mascota->especie) {
                    'perro' => 8 + ($mascota->id % 25),
                    'gato' => 3.5 + (($mascota->id % 4) / 2),
                    'conejo' => 1.8,
                    default => 0.1,
                },
                'temperatura_c' => $esPerro ? 38.6 : 38.4,
                'frecuencia_cardiaca' => $esPerro ? 96 : 150,
                'frecuencia_respiratoria' => $esPerro ? 22 : 28,
                'condicion_corporal' => 5,
                'hospitalizacion_recomendada' => $recomendarHospitalizacion,
                'vacunas_aplicadas' => $vacunas->modelKeys(),
            ],
            $vacunas,
            $this->inventarioService,
        );

        $this->resumen['atenciones']++;
        $this->resumen['vacunas_aplicadas'] += $vacunas->count();

        return $atencion;
    }

    /**
     * @param  Collection<int, CatalogoVacuna>  $vacunas
     * @return array{0: string, 1: string}
     */
    private function textoClinico(string $desenlace, Mascota $mascota, Collection $vacunas): array
    {
        if ($desenlace === 'vacuna' && $vacunas->isEmpty()) {
            $desenlace = 'consulta';
        }

        return match ($desenlace) {
            'vacuna' => [
                'Paciente sano, apto para vacunación.',
                'Exploración física sin hallazgos. Se aplica '.$vacunas->pluck('nombre')->join(' y ').'. Se indica observar el sitio de aplicación 24 horas y se agenda el refuerzo anual.',
            ],
            'estetica' => [
                'Servicio de estética sin hallazgos clínicos.',
                'Baño con champú neutro, secado y corte de uñas. Piel y pelaje en buen estado; sin parásitos externos visibles.',
            ],
            'hospitalizacion' => [
                'Gastroenteritis aguda con deshidratación moderada.',
                'Vómito y diarrea de 48 horas, mucosas secas y llenado capilar de 3 segundos. Se recomienda hospitalización para fluidoterapia y vigilancia.',
            ],
            'cirugia' => [
                'Valoración prequirúrgica para '.($mascota->sexo === 'hembra' ? 'ovariohisterectomía' : 'orquiectomía').' electiva.',
                'Paciente clínicamente sano, hemograma dentro de rangos. Se explica el procedimiento y se programa la cirugía con ayuno de 8 horas.',
            ],
            default => [
                match ($mascota->especie) {
                    'gato' => 'Dermatitis leve por alergia ambiental.',
                    'conejo' => 'Sobrecrecimiento dental leve.',
                    'ave' => 'Revisión general sin alteraciones.',
                    default => 'Otitis externa leve.',
                },
                'Se realiza exploración completa y se indica tratamiento ambulatorio por 7 días con revisión de seguimiento. El propietario recibe indicaciones por escrito.',
            ],
        };
    }

    private function profesionalDe(Cita $cita): Profesional
    {
        return Profesional::query()->findOrFail($cita->profesional_id);
    }

    /**
     * Cuenta que firma el acto clínico: la del profesional si tiene, o la del
     * Administrador para las fichas sin cuenta.
     */
    private function usuarioClinico(Cita $cita, User $administrador): User
    {
        return $this->profesionalDe($cita)->user ?? $administrador;
    }

    private function abrirCaja(User $cajero, CarbonImmutable $dia): Caja
    {
        $this->viajarA($dia->setTime(8, 30));
        $caja = $this->cajaService->abrir($cajero, '1000.00', null, 'consola');
        $this->resumen['cajas']++;

        return $caja;
    }

    /**
     * Cobra los servicios de la cita y los productos indicados, alternando
     * efectivo y tarjeta.
     *
     * @param  list<string>  $codigosProducto
     */
    private function cobrar(Cita $cita, array $codigosProducto, User $cajero, int $turno): void
    {
        $cita->load('servicios');
        $this->viajarA(CarbonImmutable::instance($cita->fin)->addMinutes(10));

        $productos = array_values(array_filter(array_map(
            fn (string $codigo): ?array => isset($this->productos[$codigo])
                ? ['producto_id' => $this->productos[$codigo]->id, 'cantidad' => '1']
                : null,
            $codigosProducto,
        )));
        $total = $cita->servicios->sum(fn (Servicio $servicio): float => (float) $servicio->pivot->precio)
            + array_sum(array_map(fn (string $codigo): float => isset($this->productos[$codigo]) ? (float) $this->productos[$codigo]->getRawOriginal('precio_venta') : 0.0, $codigosProducto));

        $this->ventaService->registrar([
            'cita_id' => $cita->id,
            'servicios' => $cita->servicios->map(fn (Servicio $servicio): array => ['servicio_id' => $servicio->id, 'cantidad' => 1])->all(),
            'productos' => $productos,
            'pagos' => [['metodo' => $turno % 2 === 0 ? 'efectivo' : 'tarjeta', 'monto' => number_format($total, 2, '.', '')]],
        ], $cajero, null, 'consola');
        $this->resumen['ventas']++;
    }

    /**
     * Cierra la caja a las 19:30 con el efectivo contado igual al esperado.
     */
    private function cerrarCaja(Caja $caja, User $cajero, CarbonImmutable $dia): void
    {
        $this->viajarA($dia->setTime(19, 30));
        $esperado = $this->cajaService->calcularArqueo($caja->fresh())['esperado_efectivo'];
        $this->cajaService->cerrar($caja->fresh(), Dinero::deCentavos($esperado), 'Corte del día sin diferencias.', $cajero, null, 'consola');
    }

    /**
     * Valoración, programación y cirugía completada de una orquiectomía, con
     * insumos descontados del inventario, desinfección del quirófano, cierre
     * de la atención y cobro.
     *
     * @param  array{administrador: User, cajero: User}  $actores
     * @param  array{quirofano: EspacioClinico, hospitalizacion: list<EspacioClinico>}  $espacios
     */
    private function registrarCirugiaCompletada(array $actores, array $espacios): void
    {
        $dia = $this->diaHabil($this->hoy->subDays(23));
        $plan = ['servicios' => ['SRV-CON-001'], 'desenlace' => 'cirugia'];
        $cita = $this->agendar(5, $plan['servicios'], $dia, 1, $actores['administrador']);

        if ($cita === null) {
            return;
        }

        $this->resumen['citas_pasadas']++;
        $atencion = $this->atender($cita, $plan, false, $actores['administrador']);
        $cirugia = $this->programarCirugiaEnHuecoLibre(
            $atencion,
            $this->profesionalDe($cita),
            $espacios['quirofano'],
            $dia->addDays(2)->setTime(9, 0),
            $this->hoy->subDay(),
            'Orquiectomía electiva con anestesia inhalada.',
            $actores['administrador'],
        );

        if ($cirugia === null) {
            $this->clinicaService->closeAttention($atencion, $this->profesionalDe($cita), $this->usuarioClinico($cita, $actores['administrador']));

            return;
        }

        $programada = CarbonImmutable::instance($cirugia->programada_at);

        $this->viajarA($programada->addMinutes(100));
        $this->hospitalizacionService->completeSurgery($cirugia, [
            ['producto_id' => $this->productos['CLI-INS-001']->id, 'cantidad' => 2],
            ['producto_id' => $this->productos['CLI-INS-002']->id, 'cantidad' => 3],
            ['producto_id' => $this->productos['CLI-INS-003']->id, 'cantidad' => 4],
            ['producto_id' => $this->productos['CLI-MED-001']->id, 'cantidad' => 1],
        ], $actores['administrador']);
        $this->resumen['cirugias']++;

        $this->viajarA($programada->addMinutes(130));
        $this->hospitalizacionService->disinfect($espacios['quirofano']->fresh(), $actores['administrador']);
        $this->clinicaService->closeAttention($atencion, $this->profesionalDe($cita), $this->usuarioClinico($cita, $actores['administrador']));

        $caja = $this->abrirCaja($actores['cajero'], $programada->startOfDay());
        $this->viajarA($programada->addMinutes(140));
        $this->ventaService->registrar([
            'cita_id' => $cita->id,
            'servicios' => [
                ['servicio_id' => $this->servicios['SRV-CON-001']->id, 'cantidad' => 1],
                ['servicio_id' => $this->servicios['SRV-CIR-004']->id, 'cantidad' => 1],
            ],
            'pagos' => [['metodo' => 'tarjeta', 'monto' => number_format(
                (float) $cita->servicios()->sum('cita_servicios.precio') + (float) $this->servicios['SRV-CIR-004']->getRawOriginal('precio'),
                2,
                '.',
                '',
            )]],
        ], $actores['cajero'], null, 'consola');
        $this->resumen['ventas']++;
        $this->cerrarCaja($caja, $actores['cajero'], $programada->startOfDay());
    }

    /**
     * Una hospitalización de dos días con monitoreos, alta y cobro, y otra
     * que sigue internada para probar el monitoreo y el alta.
     *
     * @param  array{administrador: User, cajero: User}  $actores
     * @param  array{quirofano: EspacioClinico, hospitalizacion: list<EspacioClinico>}  $espacios
     */
    private function registrarHospitalizaciones(array $actores, array $espacios): void
    {
        $plan = ['servicios' => ['SRV-CON-001'], 'desenlace' => 'hospitalizacion'];

        $dia = $this->diaHabil($this->hoy->subDays(16));
        $cita = $this->agendar(13, $plan['servicios'], $dia, 2, $actores['administrador']);

        if ($cita !== null) {
            $this->resumen['citas_pasadas']++;
            $atencion = $this->atender($cita, $plan, true, $actores['administrador']);
            $usuario = $this->usuarioClinico($cita, $actores['administrador']);
            $ingreso = CarbonImmutable::instance($cita->fin)->addMinutes(15);
            $this->viajarA($ingreso);
            $espacio = $this->espacioHospitalizacionLibre();

            if ($espacio === null) {
                $this->clinicaService->closeAttention($atencion, $this->profesionalDe($cita), $usuario);

                return;
            }

            $hospitalizacion = $this->hospitalizacionService->admit($atencion, $espacio, $usuario);

            foreach ([[6, 39.4, 'Fluidoterapia con solución Hartmann y antiemético.', 'Sin vómito desde el ingreso; tolera agua.'], [22, 38.7, 'Continúa fluidoterapia; se inicia dieta blanda.', 'Hidratación recuperada, heces de consistencia normal.']] as [$horas, $temperatura, $tratamiento, $progreso]) {
                $this->viajarA($ingreso->addHours($horas));
                $this->hospitalizacionService->recordMonitoring($hospitalizacion, [
                    'temperatura_c' => $temperatura,
                    'frecuencia_cardiaca' => 104,
                    'frecuencia_respiratoria' => 24,
                    'tratamiento' => $tratamiento,
                    'nota_progreso' => $progreso,
                ], $usuario);
            }

            $alta = $ingreso->addHours(26);
            $this->viajarA($alta);
            $this->hospitalizacionService->discharge($hospitalizacion, $usuario);
            $this->viajarA($alta->addMinutes(40));
            $this->hospitalizacionService->disinfect($espacio->fresh(), $actores['administrador']);
            $this->clinicaService->closeAttention($atencion, $this->profesionalDe($cita), $usuario);
            $this->resumen['hospitalizaciones']++;

            $diaCobro = $alta->startOfDay();
            $caja = $this->abrirCaja($actores['cajero'], $diaCobro);
            $this->viajarA($alta->addMinutes(50));
            $this->ventaService->registrar([
                'cita_id' => $cita->id,
                'servicios' => [
                    ['servicio_id' => $this->servicios['SRV-CON-001']->id, 'cantidad' => 1],
                    ['servicio_id' => $this->servicios['SRV-HOS-001']->id, 'cantidad' => 1],
                ],
                'pagos' => [['metodo' => 'efectivo', 'monto' => number_format(
                    (float) $cita->servicios()->sum('cita_servicios.precio') + (float) $this->servicios['SRV-HOS-001']->getRawOriginal('precio'),
                    2,
                    '.',
                    '',
                )]],
            ], $actores['cajero'], null, 'consola');
            $this->resumen['ventas']++;
            $this->cerrarCaja($caja, $actores['cajero'], $diaCobro);
        }

        $ayer = $this->diaHabil($this->hoy->subDay());
        $actual = $this->agendar(9, $plan['servicios'], $ayer, 3, $actores['administrador']);

        if ($actual === null) {
            return;
        }

        $this->resumen['citas_pasadas']++;
        $atencion = $this->atender($actual, $plan, true, $actores['administrador']);
        $this->viajarA(CarbonImmutable::instance($actual->fin)->addMinutes(15));
        $espacio = $this->espacioHospitalizacionLibre();

        if ($espacio === null) {
            $this->clinicaService->closeAttention($atencion, $this->profesionalDe($actual), $this->usuarioClinico($actual, $actores['administrador']));

            return;
        }

        $hospitalizacion = $this->hospitalizacionService->admit($atencion, $espacio, $this->usuarioClinico($actual, $actores['administrador']));
        $this->viajarA(CarbonImmutable::instance($actual->fin)->addHours(5));
        $this->hospitalizacionService->recordMonitoring($hospitalizacion, [
            'temperatura_c' => 39.1,
            'frecuencia_cardiaca' => 110,
            'frecuencia_respiratoria' => 26,
            'tratamiento' => 'Fluidoterapia de mantenimiento y protector gástrico.',
            'nota_progreso' => 'Paciente estable, alerta; continúa en observación.',
        ], $this->usuarioClinico($actual, $actores['administrador']));
        $this->resumen['hospitalizaciones']++;
    }

    /**
     * Programa la cirugía en el primer hueco libre entre `$desde` y `$hasta`
     * (de 09:00 a 15:30, cada 30 minutos, sin domingos), probando primero al
     * profesional de la cita como cirujano y después a los demás, con
     * cualquier otro profesional como anestesiólogo. La disponibilidad la
     * decide `HospitalizacionService::scheduleSurgery()` (horarios, bloqueos,
     * citas y otras cirugías); un intento rechazado se deshace en su propio
     * punto de guardado. Devuelve null si no hay hueco en el periodo.
     */
    private function programarCirugiaEnHuecoLibre(
        Atencion $atencion,
        Profesional $preferido,
        EspacioClinico $quirofano,
        CarbonImmutable $desde,
        CarbonImmutable $hasta,
        string $observaciones,
        User $actor,
    ): ?Cirugia {
        $duracion = 90;
        $cirujanos = collect($this->profesionales)
            ->sortBy(fn (Profesional $profesional): int => $profesional->id === $preferido->id ? 0 : 1)
            ->values();

        for ($dia = $desde->startOfDay(); $dia->lte($hasta); $dia = $dia->addDay()) {
            if ($dia->isSunday()) {
                continue;
            }

            for ($inicio = $dia->setTime(9, 0); $inicio->lte($dia->setTime(15, 30)); $inicio = $inicio->addMinutes(30)) {
                if ($inicio->lt($desde) || $inicio->addMinutes($duracion)->gt($hasta)) {
                    continue;
                }

                foreach ($cirujanos as $cirujano) {
                    foreach ($cirujanos as $anestesiologo) {
                        if ($anestesiologo->id === $cirujano->id) {
                            continue;
                        }

                        try {
                            return $this->hospitalizacionService->scheduleSurgery([
                                'atencion_id' => $atencion->id,
                                'espacio_id' => $quirofano->id,
                                'cirujano_id' => $cirujano->id,
                                'anestesiologo_id' => $anestesiologo->id,
                                'programada_at' => $inicio->toDateTimeString(),
                                'duracion_minutos' => $duracion,
                                'observaciones' => $observaciones,
                            ], $actor);
                        } catch (ValidationException) {
                            continue;
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Primer espacio de hospitalización activo y disponible en este momento.
     */
    private function espacioHospitalizacionLibre(): ?EspacioClinico
    {
        return EspacioClinico::query()
            ->where('tipo', 'hospitalizacion')
            ->where('activo', true)
            ->where('estado', 'disponible')
            ->orderBy('id')
            ->first();
    }

    /**
     * Citas de las próximas semanas, pendientes y confirmadas, repartidas
     * para dejar huecos libres en la agenda.
     */
    private function agendarCitasFuturas(User $administrador): void
    {
        foreach (self::CITAS_FUTURAS as $indice => $plan) {
            $dia = $this->hoy->addDays($plan['dias'])->startOfDay();

            if ($dia->isSunday()) {
                $dia = $dia->addDay();
            }

            $cita = $this->agendar($plan['mascota'], $plan['servicios'], $dia, $indice, $administrador, false);

            if ($cita === null) {
                continue;
            }

            if ($indice % 2 === 0) {
                $this->viajarA($this->hoy);
                $this->citaService->confirm($cita, $administrador->id, null, 'consola');
            }

            $this->resumen['citas_futuras']++;
        }
    }

    /**
     * Valoración de hace dos días con una cirugía programada para la próxima
     * semana (la atención queda abierta hasta operar), para probar el
     * calendario de quirófano.
     *
     * @param  array{quirofano: EspacioClinico, hospitalizacion: list<EspacioClinico>}  $espacios
     */
    private function programarCirugiaFutura(User $administrador, array $espacios): void
    {
        $dia = $this->diaHabil($this->hoy->subDays(2));
        $cita = $this->agendar(10, ['SRV-CON-001'], $dia, 4, $administrador);

        if ($cita === null) {
            return;
        }

        $plan = ['servicios' => ['SRV-CON-001'], 'desenlace' => 'cirugia'];
        $atencion = $this->atender($cita, $plan, false, $administrador);
        $desde = $this->diaHabil($this->hoy->addDays(6))->setTime(9, 0);
        $cirugia = $this->programarCirugiaEnHuecoLibre(
            $atencion,
            $this->profesionalDe($cita),
            $espacios['quirofano'],
            $desde,
            $desde->addDays(14),
            'Esterilización electiva; ayuno de 8 horas.',
            $administrador,
        );

        if ($cirugia === null) {
            $this->clinicaService->closeAttention($atencion, $this->profesionalDe($cita), $this->usuarioClinico($cita, $administrador));
            $this->resumen['citas_pasadas']++;

            return;
        }

        $this->resumen['cirugias']++;
        $this->resumen['citas_pasadas']++;
    }

    /**
     * Mismo día o el anterior si cae en domingo (la clínica no da citas).
     */
    private function diaHabil(CarbonImmutable $dia): CarbonImmutable
    {
        $dia = $dia->startOfDay();

        return $dia->isSunday() ? $dia->subDay() : $dia;
    }

    /**
     * Sitúa el reloj de la aplicación en el momento indicado.
     */
    private function viajarA(CarbonImmutable $momento): void
    {
        Carbon::setTestNow($momento);
        CarbonImmutable::setTestNow($momento);
    }
}
