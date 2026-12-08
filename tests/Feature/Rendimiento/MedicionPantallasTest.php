<?php

/**
 * Arnés de medición de rendimiento de las pantallas del portal.
 *
 * Construye, dentro de la base SQLite en memoria de `phpunit.xml`, un escenario
 * de volumen realista y determinista; recorre cada pantalla con su rol y
 * registra, por pantalla: código HTTP, número de consultas, consultas duplicadas
 * exactas (mismo SQL y mismos bindings), patrones N+1 (mismo SQL normalizado con
 * bindings distintos al menos `MEDICION_UMBRAL_N1` veces), mediana de tiempo de
 * `MEDICION_EJECUCIONES` ejecuciones tras una de calentamiento, tamaño del HTML,
 * número de `<option>` y las consultas más repetidas.
 *
 * El informe se escribe en `storage/framework/testing/rendimiento-<etiqueta>.json`
 * (directorio ignorado por Git); la etiqueta sale de la variable de entorno
 * `MEDICION_ETIQUETA` (por defecto `actual`), para comparar `antes` y `despues`.
 *
 * Aún no fija presupuestos de consultas: solo exige que cada pantalla responda 200
 * y que el informe se escriba. Los presupuestos se añadirán tras optimizar.
 *
 * Volúmenes del escenario (justificación):
 * - 60 propietarios con 1–2 mascotas (90 mascotas): supera la página de 15
 *   registros de los listados y llena los selects de mascotas de la agenda.
 * - 8 profesionales con horario los 7 días (56 horarios): plantilla de una clínica
 *   mediana; alimenta los selects de profesionales, cirujanos y anestesiólogos.
 * - 6 servicios (5 consultas y 1 cirugía): catálogo típico del formulario de citas.
 * - 40 productos con 1–3 lotes (80 lotes, 8 productos con un lote vencido y 10
 *   vacunas del catálogo): ejercita existencias, caducidades y vacunas críticas.
 * - 120 citas en 9 días, 24 de ellas hoy: el filtro por `fecha` devuelve más de
 *   una página y la agenda mezcla estados, urgencias y servicios.
 * - 40 atenciones con nota clínica y diagnóstico, 10 hospitalizaciones internadas
 *   con 3 monitoreos cada una (la mitad con el monitoreo vencido) y 10 cirugías
 *   programadas (4 ya vencidas para mostrar el formulario de insumos).
 * - 15 espacios clínicos (10 camas ocupadas, 3 quirófanos, 1 en limpieza y 1
 *   inactivo).
 *
 * Fecha simulada: martes 2026-12-01 10:00 (zona America/Mexico_City). Faker usa
 * una semilla fija para que el HTML (y su tamaño) sea reproducible.
 */

use App\Models\Atencion;
use App\Models\CatalogoVacuna;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\EspacioClinico;
use App\Models\HorarioProfesional;
use App\Models\Hospitalizacion;
use App\Models\LoteInventario;
use App\Models\Mascota;
use App\Models\MonitoreoHospitalario;
use App\Models\NotaClinica;
use App\Models\Producto;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const MEDICION_EJECUCIONES = 5;
const MEDICION_UMBRAL_N1 = 3;
const MEDICION_TOP_CONSULTAS = 5;
const MEDICION_DIA_CARGADO = '2026-12-01';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse(MEDICION_DIA_CARGADO.' 10:00:00'));
    fake()->seed(20261201);
});

/**
 * Construye el escenario de volumen descrito en el encabezado del archivo.
 *
 * @return array{
 *     administrador: User,
 *     recepcionista: User,
 *     veterinario: Profesional,
 *     propietario: Propietario,
 *     mascota: Mascota,
 *     citaEnVentana: Cita,
 *     atencionPropia: Atencion,
 * }
 */
function medicionEscenario(): array
{
    $profesionales = collect(range(1, 8))
        ->map(fn (): Profesional => ProfesionalFactory::new()->veterinario()->conHorario()->create());

    $servicios = collect(range(1, 5))
        ->map(fn (): Servicio => ServicioFactory::new()->create())
        ->push(ServicioFactory::new()->cirugia()->create());
    $serviciosAgendables = $servicios->take(5)->values();

    foreach (range(0, 59) as $indice) {
        PropietarioFactory::new()->conMascotas($indice % 2 === 0 ? 2 : 1)->create();
    }
    $mascotas = Mascota::query()->orderBy('id')->get();

    foreach (range(0, 39) as $indice) {
        $factory = ProductoFactory::new()->manejaLote()->manejaCaducidad()->stockMinimo(5);
        $producto = ($indice % 4 === 0 ? $factory->vacuna(20) : $factory)->create();

        foreach (range(0, $indice % 3) as $lote) {
            $loteFactory = LoteInventarioFactory::new()->cantidad(3 + $lote * 4);
            $loteFactory = $lote === 0 && $indice % 5 === 0 ? $loteFactory->vencido() : $loteFactory->caducaEn(15 + 30 * $lote);
            $loteFactory->create(['producto_id' => $producto->id]);
        }
    }

    $camas = collect(range(1, 10))->map(fn (): EspacioClinico => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create());
    $quirofanos = collect(range(1, 3))->map(fn (): EspacioClinico => EspacioClinicoFactory::new()->quirofano()->create());
    EspacioClinicoFactory::new()->hospitalizacion()->enLimpieza()->create();
    EspacioClinicoFactory::new()->hospitalizacion()->inactivo()->create();

    $hoy = CarbonImmutable::parse(MEDICION_DIA_CARGADO);
    $citasAtendidas = collect();
    $citaEnVentana = null;

    foreach (range(0, 119) as $indice) {
        if ($indice < 24) {
            $profesional = $profesionales[$indice % 8];
            $turno = intdiv($indice, 8);
            $inicio = $hoy->setTime(9, 0)->addMinutes(30 * $turno);
            $atendida = $turno === 0 && $indice % 8 < 4;
        } else {
            $resto = $indice - 24;
            $desplazamiento = [-3, -2, -1, 1, 2, 3, 4, 5][intdiv($resto, 12)];
            $profesional = $profesionales[$resto % 8];
            $inicio = $hoy->addDays($desplazamiento)->setTime(8 + $resto % 12, 0);
            $atendida = $desplazamiento < 0;
        }

        $factory = CitaFactory::new()
            ->conServicio($serviciosAgendables[$indice % 5])
            ->programadaPara($inicio);
        $factory = match (true) {
            $atendida => $factory->completada(),
            $inicio->lessThan($hoy) => $factory->cancelada(),
            $indice % 3 === 0 => $factory->confirmada(),
            default => $factory,
        };
        $factory = $indice % 7 === 0 ? $factory->urgente() : $factory;

        $cita = $factory->create([
            'mascota_id' => $mascotas[$indice % $mascotas->count()]->id,
            'profesional_id' => $profesional->id,
        ]);

        if ($atendida) {
            $citasAtendidas->push($cita);
        }

        if ($indice === 16) {
            $citaEnVentana = $cita;
        }
    }

    $atenciones = $citasAtendidas->values()->map(function (Cita $cita, int $indice): Atencion {
        $factory = AtencionFactory::new()->conNotaClinica()->conDiagnostico();

        return ($indice < 15 ? $factory->hospitalizacionRecomendada() : $factory)->create([
            'cita_id' => $cita->id,
            'fecha_atencion' => $cita->inicio->copy()->addMinutes(5),
        ]);
    });

    foreach ($atenciones->take(10)->values() as $indice => $atencion) {
        $ingreso = $atencion->fecha_atencion->copy()->addHour();
        $hospitalizacion = Hospitalizacion::query()->create([
            'folio' => 'HOS-MEDICION-'.$indice,
            'atencion_id' => $atencion->id,
            'espacio_id' => $camas[$indice]->id,
            'ingresada_at' => $ingreso,
            'ingresada_por' => $atencion->creado_por,
            'estado' => 'internada',
        ]);
        $ultimoMonitoreo = $indice % 2 === 0 ? now()->subHours(6) : now()->subHour();

        foreach ([2, 1, 0] as $horasAntes) {
            MonitoreoHospitalario::query()->create([
                'hospitalizacion_id' => $hospitalizacion->id,
                'registrada_por' => $atencion->creado_por,
                'registrada_at' => $ultimoMonitoreo->copy()->subHours(4 * $horasAntes),
                'temperatura_c' => 38.5,
                'frecuencia_cardiaca' => 100,
                'frecuencia_respiratoria' => 24,
                'tratamiento' => 'Fluidoterapia de mantenimiento.',
                'nota_progreso' => 'Paciente estable.',
            ]);
        }
    }

    foreach ($atenciones->slice(10, 10)->values() as $indice => $atencion) {
        Cirugia::query()->create([
            'folio' => 'CIR-MEDICION-'.$indice,
            'atencion_id' => $atencion->id,
            'espacio_id' => $quirofanos[$indice % 3]->id,
            'cirujano_id' => $profesionales[$indice % 8]->id,
            'anestesiologo_id' => $profesionales[($indice + 1) % 8]->id,
            'propietario_id' => $atencion->propietario_id,
            'programada_at' => $indice < 4 ? now()->subHours($indice + 1) : now()->addDays($indice - 3),
            'duracion_minutos' => 60,
            'estado' => 'programada',
            'consentimiento_firmado_at' => now()->subDay(),
            'consentimiento_verificado_por' => $atencion->creado_por,
        ]);
    }

    $veterinario = $profesionales[0];

    return [
        'administrador' => UserFactory::new()->administrador()->create(),
        'recepcionista' => UserFactory::new()->recepcionista()->create(),
        'veterinario' => $veterinario,
        'propietario' => Propietario::query()->orderBy('id')->firstOrFail(),
        'mascota' => $mascotas->first(),
        'citaEnVentana' => $citaEnVentana,
        'atencionPropia' => $atenciones->firstOrFail(fn (Atencion $atencion): bool => $atencion->profesional_id === $veterinario->id),
    ];
}

/**
 * Conteo de registros del escenario, incluido en el informe.
 *
 * @return array<string, int>
 */
function medicionConteos(): array
{
    return [
        'usuarios' => User::query()->count(),
        'propietarios' => Propietario::query()->count(),
        'mascotas' => Mascota::query()->count(),
        'vinculos_mascota_propietario' => DB::table('mascota_propietario')->count(),
        'profesionales' => Profesional::query()->count(),
        'horarios_profesionales' => HorarioProfesional::query()->count(),
        'servicios' => Servicio::query()->count(),
        'productos' => Producto::query()->count(),
        'lotes' => LoteInventario::query()->count(),
        'lotes_vencidos' => LoteInventario::query()->whereDate('fecha_caducidad', '<', today())->count(),
        'vacunas_catalogo' => CatalogoVacuna::query()->count(),
        'citas' => Cita::query()->count(),
        'citas_dia_cargado' => Cita::query()->whereDate('inicio', MEDICION_DIA_CARGADO)->count(),
        'atenciones' => Atencion::query()->count(),
        'notas_clinicas' => NotaClinica::query()->count(),
        'hospitalizaciones_internadas' => Hospitalizacion::query()->where('estado', 'internada')->count(),
        'monitoreos' => MonitoreoHospitalario::query()->count(),
        'cirugias_programadas' => Cirugia::query()->where('estado', 'programada')->count(),
        'cirugias_vencidas' => Cirugia::query()->where('estado', 'programada')->where('programada_at', '<=', now())->count(),
        'espacios_clinicos' => EspacioClinico::query()->count(),
    ];
}

/**
 * Normaliza un SQL para agrupar consultas con la misma forma: sustituye los
 * literales numéricos por `?` (las cargas ansiosas incrustan los IDs enteros con
 * `whereIntegerInRaw`) y después colapsa las listas `in (?, ?, …)`.
 */
function medicionNormalizarSql(string $sql): string
{
    $sql = preg_replace('/\b\d+\b/', '?', $sql);
    $sql = preg_replace('/\bin\s*\((?:\s*\?\s*,?)+\)/i', 'in (?)', $sql);

    return trim(preg_replace('/\s+/', ' ', $sql));
}

/**
 * Analiza el registro de consultas de una ejecución.
 *
 * Una duplicada exacta repite SQL y bindings; un patrón N+1 es un SQL normalizado
 * ejecutado al menos `MEDICION_UMBRAL_N1` veces con más de una variante (SQL
 * crudo más bindings).
 *
 * @param  list<array{query: string, bindings: array<int, mixed>, time: float|null}>  $consultas
 * @return array{consultas: int, duplicadas_exactas: int, patrones_n1: list<array{sql: string, veces: int, variantes: int}>, mas_repetidas: list<array{sql: string, veces: int}>}
 */
function medicionAnalizarConsultas(array $consultas): array
{
    $exactas = [];
    $normalizadas = [];

    foreach ($consultas as $consulta) {
        $bindings = json_encode(array_map(
            fn (mixed $valor): mixed => $valor instanceof DateTimeInterface ? $valor->format('Y-m-d H:i:s') : $valor,
            $consulta['bindings'],
        ));
        $clave = $consulta['query'].'|'.$bindings;
        $exactas[$clave] = ($exactas[$clave] ?? 0) + 1;

        $sql = medicionNormalizarSql($consulta['query']);
        $normalizadas[$sql]['veces'] = ($normalizadas[$sql]['veces'] ?? 0) + 1;
        $normalizadas[$sql]['variantes'][$clave] = true;
    }

    $patrones = [];

    foreach ($normalizadas as $sql => $grupo) {
        if ($grupo['veces'] >= MEDICION_UMBRAL_N1 && count($grupo['variantes']) > 1) {
            $patrones[] = ['sql' => $sql, 'veces' => $grupo['veces'], 'variantes' => count($grupo['variantes'])];
        }
    }

    uasort($normalizadas, fn (array $a, array $b): int => $b['veces'] <=> $a['veces']);
    $masRepetidas = [];

    foreach (array_slice($normalizadas, 0, MEDICION_TOP_CONSULTAS, true) as $sql => $grupo) {
        $masRepetidas[] = ['sql' => $sql, 'veces' => $grupo['veces']];
    }

    return [
        'consultas' => count($consultas),
        'duplicadas_exactas' => array_sum(array_map(fn (int $veces): int => $veces - 1, $exactas)),
        'patrones_n1' => $patrones,
        'mas_repetidas' => $masRepetidas,
    ];
}

/**
 * Mide una pantalla: una ejecución de calentamiento y `MEDICION_EJECUCIONES`
 * ejecuciones medidas, con el registro de consultas de cada una.
 *
 * @return array<string, mixed>
 */
function medicionMedirPantalla(TestCase $test, User $usuario, string $url): array
{
    $test->actingAs($usuario)->get($url);

    $tiempos = [];
    $consultasPorEjecucion = [];
    $respuesta = null;
    $registro = [];

    foreach (range(1, MEDICION_EJECUCIONES) as $ejecucion) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $inicio = hrtime(true);
        $respuesta = $test->actingAs($usuario)->get($url);
        $tiempos[] = (hrtime(true) - $inicio) / 1_000_000;
        $registro = DB::getQueryLog();
        DB::disableQueryLog();
        $consultasPorEjecucion[] = count($registro);
    }

    sort($tiempos);
    $html = (string) $respuesta->getContent();
    $analisis = medicionAnalizarConsultas($registro);

    return [
        'url' => $url,
        'http' => $respuesta->getStatusCode(),
        'consultas' => $analisis['consultas'],
        'consultas_estables' => count(array_unique($consultasPorEjecucion)) === 1,
        'duplicadas_exactas' => $analisis['duplicadas_exactas'],
        'patrones_n1' => count($analisis['patrones_n1']),
        'detalle_patrones_n1' => $analisis['patrones_n1'],
        'mediana_ms' => round($tiempos[intdiv(count($tiempos), 2)], 2),
        'bytes_html' => strlen($html),
        'opciones' => substr_count(strtolower($html), '<option'),
        'mas_repetidas' => $analisis['mas_repetidas'],
    ];
}

it('mide consultas, tiempo y tamaño de las pantallas del portal y escribe el informe', function (): void {
    if (! file_exists(public_path('build/manifest.json'))) {
        $this->withoutVite();
    }

    $escenario = medicionEscenario();
    $administrador = $escenario['administrador'];
    $recepcionista = $escenario['recepcionista'];
    $veterinario = $escenario['veterinario']->user;

    $pantallas = [
        ['Administrador', 'portal.dashboard', $administrador, route('portal.dashboard')],
        ['Administrador', 'portal.inventario.index', $administrador, route('portal.inventario.index')],
        ['Administrador', 'portal.inventario.reportes', $administrador, route('portal.inventario.reportes')],
        ['Administrador', 'portal.propietarios.index', $administrador, route('portal.propietarios.index')],
        ['Administrador', 'portal.propietarios.show', $administrador, route('portal.propietarios.show', $escenario['propietario'])],
        ['Administrador', 'portal.mascotas.index', $administrador, route('portal.mascotas.index')],
        ['Administrador', 'portal.mascotas.show', $administrador, route('portal.mascotas.show', $escenario['mascota'])],
        ['Administrador', 'portal.profesionales.index', $administrador, route('portal.profesionales.index')],
        ['Administrador', 'portal.profesionales.show', $administrador, route('portal.profesionales.show', $escenario['veterinario'])],
        ['Administrador', 'portal.citas.index', $administrador, route('portal.citas.index')],
        ['Administrador', 'portal.citas.index?fecha', $administrador, route('portal.citas.index', ['fecha' => MEDICION_DIA_CARGADO])],
        ['Administrador', 'portal.citas.create', $administrador, route('portal.citas.create')],
        ['Administrador', 'portal.hospitalizaciones.index', $administrador, route('portal.hospitalizaciones.index')],
        ['Recepcionista', 'portal.citas.index', $recepcionista, route('portal.citas.index')],
        ['Recepcionista', 'portal.citas.create', $recepcionista, route('portal.citas.create')],
        ['Veterinario', 'portal.atenciones.index', $veterinario, route('portal.atenciones.index')],
        ['Veterinario', 'portal.atenciones.create', $veterinario, route('portal.atenciones.create', $escenario['citaEnVentana'])],
        ['Veterinario', 'portal.atenciones.show', $veterinario, route('portal.atenciones.show', $escenario['atencionPropia'])],
        ['Veterinario', 'portal.hospitalizaciones.index', $veterinario, route('portal.hospitalizaciones.index')],
    ];

    $mediciones = array_map(
        fn (array $pantalla): array => ['pantalla' => $pantalla[1], 'rol' => $pantalla[0]]
            + medicionMedirPantalla($this, $pantalla[2], $pantalla[3]),
        $pantallas,
    );

    $etiqueta = preg_replace('/[^A-Za-z0-9_-]/', '', (string) (getenv('MEDICION_ETIQUETA') ?: 'actual')) ?: 'actual';
    $ruta = storage_path("framework/testing/rendimiento-{$etiqueta}.json");
    $informe = [
        'etiqueta' => $etiqueta,
        'fecha_simulada' => now()->toIso8601String(),
        'ejecuciones_medidas' => MEDICION_EJECUCIONES,
        'umbral_n1' => MEDICION_UMBRAL_N1,
        'escenario' => medicionConteos(),
        'pantallas' => $mediciones,
    ];
    file_put_contents($ruta, json_encode($informe, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    expect($ruta)->toBeFile()
        ->and(json_decode((string) file_get_contents($ruta), true)['pantallas'])->toHaveCount(count($pantallas))
        ->and(collect($mediciones)->mapWithKeys(fn (array $medicion): array => [
            "{$medicion['rol']} {$medicion['pantalla']}" => $medicion['http'],
        ])->all())->each->toBe(200);
});
