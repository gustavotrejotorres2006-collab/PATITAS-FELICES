<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\MovimientoCaja;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Turnos de caja: apertura, ingresos y retiros manuales, arqueo y cierre.
 *
 * Reglas de negocio:
 *
 * - Cada usuario (Administrador o Recepcionista) abre y cierra su propio turno
 *   y solo puede tener una caja abierta a la vez; el índice único de la
 *   columna generada `cajas.abierta_usuario_id` es la última defensa.
 * - La Recepcionista solo opera y consulta su propia caja; el Administrador
 *   consulta y opera todas (por ejemplo, retira efectivo o cierra la caja de
 *   una Recepcionista).
 * - Los ingresos manuales los registran Administrador y Recepcionista; los
 *   retiros, solo el Administrador, y nunca por más del efectivo esperado.
 *
 * Los importes se calculan en centavos enteros con `Dinero` y se guardan como
 * texto decimal en las columnas `decimal(12,2)`.
 *
 * Concurrencia: cada operación de escritura es una transacción con
 * `attempts: 3` cuya primera lectura bloquea (`lockForUpdate`) la fila que
 * serializa la operación: la del usuario al abrir y la de la caja al registrar
 * movimientos o cerrar. Orden de bloqueo de la casa: caja → venta → productos
 * (id ascendente) → lotes; las ventas deben bloquear la caja antes de cobrar
 * para que su pago no se cuele en un arqueo ya cerrado.
 */
class CajaService
{
    public const ESTADO_ABIERTA = 'abierta';

    public const ESTADO_CERRADA = 'cerrada';

    public const MOVIMIENTO_INGRESO = 'ingreso';

    public const MOVIMIENTO_RETIRO = 'retiro';

    /**
     * Tipos de movimiento manual de caja.
     *
     * @var list<string>
     */
    public const TIPOS_MOVIMIENTO = [self::MOVIMIENTO_INGRESO, self::MOVIMIENTO_RETIRO];

    public const METODO_EFECTIVO = 'efectivo';

    public const METODO_TARJETA = 'tarjeta';

    public const METODO_TRANSFERENCIA = 'transferencia';

    /**
     * Importe máximo admitido en una apertura, un movimiento o un conteo.
     */
    public const MONTO_MAXIMO = '999999.99';

    /**
     * Cajas por página en el historial.
     */
    public const CAJAS_POR_PAGINA = 15;

    public const MENSAJE_CAJA_YA_ABIERTA = 'Ya tienes una caja abierta. Ciérrala antes de abrir otro turno.';

    public const MENSAJE_CAJA_CERRADA = 'La caja ya está cerrada y no admite cambios.';

    public const MENSAJE_RETIRO_EXCEDE = 'El retiro no puede ser mayor que el efectivo esperado en la caja.';

    /**
     * Indica si `reembolsos.caja_id` existe, para restar del efectivo esperado
     * los reembolsos en efectivo pagados desde la caja (memoizado por instancia).
     */
    private ?bool $reembolsosConCaja = null;

    public function __construct(private AuditoriaService $auditoriaService = new AuditoriaService) {}

    /**
     * Crea una caja con los datos asignables indicados, sin reglas de negocio
     * (el estado queda en su valor por omisión, `abierta`).
     *
     * @deprecated Sin uso en controladores; usa `abrir()`, que aplica las reglas del turno y audita.
     *
     * @param  array<string, mixed>  $data
     */
    public function open(array $data): Caja
    {
        return Caja::query()->create($data);
    }

    /**
     * @deprecated Sin uso en controladores; usa la vinculación de rutas o `Caja::query()->find()`.
     */
    public function findById(int $id): ?Caja
    {
        return Caja::query()->find($id);
    }

    /**
     * @deprecated Sin uso en controladores; usa `cajaAbiertaDe()` o `historial()`.
     *
     * @return Collection<int, Caja>
     */
    public function listOpen(): Collection
    {
        return Caja::query()->where('estado', self::ESTADO_ABIERTA)->get();
    }

    /**
     * Caja abierta del usuario, si la tiene.
     */
    public function cajaAbiertaDe(User $user): ?Caja
    {
        return Caja::query()
            ->where('usuario_id', $user->id)
            ->where('estado', self::ESTADO_ABIERTA)
            ->first();
    }

    /**
     * Indica si el usuario puede consultar u operar la caja: el Administrador
     * cualquiera; los demás, solo la propia.
     */
    public function puedeAcceder(User $user, Caja $caja): bool
    {
        return $user->esAdministrador() || $caja->usuario_id === $user->id;
    }

    /**
     * Abre el turno de caja del usuario con el fondo inicial indicado y
     * registra `caja_abierta` (solo el importe).
     *
     * La primera sentencia bloquea la fila del usuario para serializar dos
     * aperturas simultáneas; si aun así otra escritura sin candado choca con el
     * índice único de caja abierta, se informa como error de validación.
     *
     * @throws AuthorizationException Si el usuario no es Administrador ni Recepcionista.
     * @throws ValidationException Si ya tiene una caja abierta o el importe es inválido.
     */
    public function abrir(
        User $user,
        string|int|float $montoInicial,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Caja {
        $this->asegurarRolDeCaja($user);
        $centavos = $this->centavosNoNegativos($montoInicial, 'monto_inicial');

        try {
            return DB::transaction(function () use ($user, $centavos, $ip, $userAgent): Caja {
                User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail(['id']);

                if ($this->cajaAbiertaDe($user) !== null) {
                    throw ValidationException::withMessages(['caja' => self::MENSAJE_CAJA_YA_ABIERTA]);
                }

                $caja = new Caja([
                    'usuario_id' => $user->id,
                    'abierta_at' => now(),
                    'monto_inicial' => Dinero::deCentavos($centavos),
                ]);
                $caja->forceFill(['estado' => self::ESTADO_ABIERTA])->save();

                $this->auditoriaService->registrar(
                    'caja_abierta',
                    'caja',
                    $caja->id,
                    null,
                    ['monto_inicial' => Dinero::deCentavos($centavos)],
                    $user->id,
                    $ip,
                    $userAgent,
                );

                return $caja;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['caja' => self::MENSAJE_CAJA_YA_ABIERTA]);
        }
    }

    /**
     * Registra un ingreso o un retiro manual en una caja abierta y
     * `caja_movimiento` (tipo e importe; nunca el concepto, que es texto libre).
     *
     * La primera sentencia bloquea la caja: el estado, el acceso y el efectivo
     * disponible para un retiro se comprueban sobre la fila bloqueada, no sobre
     * la instancia recibida, que puede estar obsoleta.
     *
     * @param  'ingreso'|'retiro'  $tipo
     *
     * @throws AuthorizationException Si el usuario no puede operar la caja o un no Administrador intenta un retiro.
     * @throws ValidationException Si la caja está cerrada, el importe es inválido o el retiro excede el efectivo.
     */
    public function registrarMovimiento(
        Caja $caja,
        string $tipo,
        string|int|float $monto,
        string $concepto,
        User $user,
        ?string $ip = null,
        ?string $userAgent = null,
    ): MovimientoCaja {
        if (! in_array($tipo, self::TIPOS_MOVIMIENTO, true)) {
            throw ValidationException::withMessages(['tipo' => 'El tipo de movimiento no es válido.']);
        }

        $this->asegurarRolDeCaja($user);

        if ($tipo === self::MOVIMIENTO_RETIRO && ! $user->esAdministrador()) {
            throw new AuthorizationException('Solo el Administrador puede registrar retiros de caja.');
        }

        $centavos = $this->centavosNoNegativos($monto, 'monto');

        if ($centavos === 0) {
            throw ValidationException::withMessages(['monto' => 'El monto debe ser mayor que cero.']);
        }

        return DB::transaction(function () use ($caja, $tipo, $centavos, $concepto, $user, $ip, $userAgent): MovimientoCaja {
            $bloqueada = $this->bloquearCajaAbierta($caja, $user);

            if ($tipo === self::MOVIMIENTO_RETIRO && $centavos > $this->calcularArqueo($bloqueada)['esperado_efectivo']) {
                throw ValidationException::withMessages(['monto' => self::MENSAJE_RETIRO_EXCEDE]);
            }

            $movimiento = MovimientoCaja::query()->create([
                'caja_id' => $bloqueada->id,
                'tipo' => $tipo,
                'monto' => Dinero::deCentavos($centavos),
                'concepto' => $concepto,
                'autorizado_por' => $tipo === self::MOVIMIENTO_RETIRO ? $user->id : null,
                'usuario_id' => $user->id,
            ]);

            $this->auditoriaService->registrar(
                'caja_movimiento',
                'caja',
                $bloqueada->id,
                null,
                [
                    'movimiento_id' => $movimiento->id,
                    'tipo' => $tipo,
                    'monto' => Dinero::deCentavos($centavos),
                ],
                $user->id,
                $ip,
                $userAgent,
            );

            return $movimiento;
        }, attempts: 3);
    }

    /**
     * Arqueo de la caja en centavos.
     *
     * Efectivo esperado = fondo inicial + pagos en efectivo de las ventas de la
     * caja (`ventas.caja_id`) + ingresos − retiros − reembolsos en efectivo
     * pagados desde la caja. Los pagos con tarjeta y transferencia no entran
     * en el efectivo: se informan aparte.
     *
     * Los reembolsos solo se restan cuando exista `reembolsos.caja_id` (llegará
     * con las devoluciones, funcionalidad 6); hasta entonces valen 0, porque no
     * hay forma de saber desde qué caja se pagaron.
     *
     * Las sumas se hacen en la base de datos sobre `round(monto * 100)`, de
     * modo que tanto MariaDB (decimal) como SQLite (real) devuelven centavos
     * enteros exactos.
     *
     * @return array{monto_inicial: int, ventas_efectivo: int, ingresos: int, retiros: int, reembolsos_efectivo: int, esperado_efectivo: int, ventas_tarjeta: int, ventas_transferencia: int, ventas_otros: int}
     */
    public function calcularArqueo(Caja $caja): array
    {
        $pagos = DB::table('pagos')
            ->join('ventas', 'ventas.id', '=', 'pagos.venta_id')
            ->where('ventas.caja_id', $caja->id)
            ->groupBy('pagos.metodo')
            ->selectRaw('pagos.metodo as metodo, sum(round(pagos.monto * 100)) as centavos')
            ->pluck('centavos', 'metodo')
            ->map(fn (mixed $centavos): int => (int) round((float) $centavos));

        $movimientos = DB::table('movimientos_caja')
            ->where('caja_id', $caja->id)
            ->whereIn('tipo', self::TIPOS_MOVIMIENTO)
            ->groupBy('tipo')
            ->selectRaw('tipo, sum(round(monto * 100)) as centavos')
            ->pluck('centavos', 'tipo')
            ->map(fn (mixed $centavos): int => (int) round((float) $centavos));

        $inicial = Dinero::aCentavos((string) $caja->getRawOriginal('monto_inicial'));
        $ventasEfectivo = $pagos->get(self::METODO_EFECTIVO, 0);
        $ingresos = $movimientos->get(self::MOVIMIENTO_INGRESO, 0);
        $retiros = $movimientos->get(self::MOVIMIENTO_RETIRO, 0);
        $reembolsos = $this->reembolsosEnEfectivo($caja);

        return [
            'monto_inicial' => $inicial,
            'ventas_efectivo' => $ventasEfectivo,
            'ingresos' => $ingresos,
            'retiros' => $retiros,
            'reembolsos_efectivo' => $reembolsos,
            'esperado_efectivo' => $inicial + $ventasEfectivo + $ingresos - $retiros - $reembolsos,
            'ventas_tarjeta' => $pagos->get(self::METODO_TARJETA, 0),
            'ventas_transferencia' => $pagos->get(self::METODO_TRANSFERENCIA, 0),
            'ventas_otros' => $pagos->except([self::METODO_EFECTIVO, self::METODO_TARJETA, self::METODO_TRANSFERENCIA])->sum(),
        ];
    }

    /**
     * Cierra el turno: guarda el efectivo esperado según el arqueo, el
     * contado y la diferencia (contado − esperado), y registra `caja_cerrada`
     * con esos importes (nunca las observaciones, que son texto libre).
     *
     * La primera sentencia bloquea la caja, de modo que un movimiento o una
     * venta simultáneos quedan antes o después del cierre, nunca a medias.
     *
     * @throws AuthorizationException Si el usuario no es el titular ni Administrador.
     * @throws ValidationException Si la caja ya está cerrada o el importe es inválido.
     */
    public function cerrar(
        Caja $caja,
        string|int|float $montoContado,
        ?string $observaciones,
        User $user,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Caja {
        $this->asegurarRolDeCaja($user);
        $contado = $this->centavosNoNegativos($montoContado, 'monto_contado');

        return DB::transaction(function () use ($caja, $contado, $observaciones, $user, $ip, $userAgent): Caja {
            $bloqueada = $this->bloquearCajaAbierta($caja, $user);
            $esperado = $this->calcularArqueo($bloqueada)['esperado_efectivo'];
            $diferencia = $contado - $esperado;

            $bloqueada->forceFill([
                'estado' => self::ESTADO_CERRADA,
                'cerrada_at' => now(),
                'monto_esperado' => Dinero::deCentavos($esperado),
                'monto_contado' => Dinero::deCentavos($contado),
                'diferencia' => Dinero::deCentavos($diferencia),
                'observaciones_cierre' => filled($observaciones) ? $observaciones : null,
            ])->save();

            $this->auditoriaService->registrar(
                'caja_cerrada',
                'caja',
                $bloqueada->id,
                ['estado' => self::ESTADO_ABIERTA],
                [
                    'estado' => self::ESTADO_CERRADA,
                    'monto_esperado' => Dinero::deCentavos($esperado),
                    'monto_contado' => Dinero::deCentavos($contado),
                    'diferencia' => Dinero::deCentavos($diferencia),
                ],
                $user->id,
                $ip,
                $userAgent,
            );

            return $bloqueada;
        }, attempts: 3);
    }

    /**
     * Historial paginado de cajas, de la más reciente a la más antigua.
     *
     * El Administrador ve todas y puede filtrar por usuario; los demás solo
     * ven las propias (el filtro de usuario se ignora). El rango de fechas se
     * aplica a la apertura, semiabierto `[desde, hasta + 1 día)`.
     *
     * @param  array{usuario_id?: ?int, desde?: ?CarbonImmutable, hasta?: ?CarbonImmutable}  $filtros
     * @return LengthAwarePaginator<int, Caja>
     */
    public function historial(User $user, array $filtros): LengthAwarePaginator
    {
        $usuarioId = $user->esAdministrador() ? ($filtros['usuario_id'] ?? null) : $user->id;
        $desde = $filtros['desde'] ?? null;
        $hasta = $filtros['hasta'] ?? null;
        $estado = $filtros['estado'] ?? null;
        $diferencia = $filtros['diferencia'] ?? null;

        return Caja::query()
            ->with('usuario:id,name')
            ->withCount('movimientos')
            ->when($usuarioId !== null, fn (Builder $query) => $query->where('usuario_id', $usuarioId))
            ->when($desde !== null, fn (Builder $query) => $query->where('abierta_at', '>=', $desde->startOfDay()))
            ->when($hasta !== null, fn (Builder $query) => $query->where('abierta_at', '<', $hasta->startOfDay()->addDay()))
            ->when($estado !== null, fn (Builder $query) => $query->where('estado', $estado))
            ->when($diferencia === 'con', fn (Builder $query) => $query->where('diferencia', '!=', 0))
            ->when($diferencia === 'sin', fn (Builder $query) => $query->where('diferencia', 0))
            ->orderByDesc('abierta_at')
            ->orderByDesc('id')
            ->paginate(self::CAJAS_POR_PAGINA)
            ->withQueryString();
    }

    /**
     * Carga el titular y los movimientos (del más reciente al más antiguo,
     * con quien los registró) para mostrar la caja.
     */
    public function detalle(Caja $caja): Caja
    {
        return $caja->load([
            'usuario:id,name',
            'movimientos' => fn (HasMany $query) => $query->with('usuario:id,name')->orderByDesc('id'),
        ]);
    }

    /**
     * Bloquea la fila de la caja (primera lectura de la transacción) y
     * comprueba sobre ella el acceso del usuario y que siga abierta.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    private function bloquearCajaAbierta(Caja $caja, User $user): Caja
    {
        $bloqueada = Caja::query()->whereKey($caja->getKey())->lockForUpdate()->firstOrFail();

        if (! $this->puedeAcceder($user, $bloqueada)) {
            throw new AuthorizationException('No puedes operar la caja de otro usuario.');
        }

        if ($bloqueada->estado !== self::ESTADO_ABIERTA) {
            throw ValidationException::withMessages(['caja' => self::MENSAJE_CAJA_CERRADA]);
        }

        return $bloqueada;
    }

    /**
     * Solo el Administrador y la Recepcionista operan cajas.
     *
     * @throws AuthorizationException
     */
    private function asegurarRolDeCaja(User $user): void
    {
        $rol = strtolower($user->role?->nombre ?? '');

        if (! $user->esAdministrador() && $rol !== 'recepcionista') {
            throw new AuthorizationException('Solo el Administrador y la Recepcionista operan la caja.');
        }
    }

    /**
     * Convierte el importe a centavos exigiendo que no sea negativo ni supere
     * `MONTO_MAXIMO`; los errores se informan en el campo indicado.
     *
     * @throws ValidationException
     */
    private function centavosNoNegativos(string|int|float $importe, string $campo): int
    {
        try {
            $centavos = Dinero::aCentavos($importe);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$campo => 'El importe debe ser un número con como máximo dos decimales.']);
        }

        if ($centavos < 0 || $centavos > Dinero::aCentavos(self::MONTO_MAXIMO)) {
            throw ValidationException::withMessages([$campo => 'El importe debe estar entre 0 y '.self::MONTO_MAXIMO.'.']);
        }

        return $centavos;
    }

    /**
     * Reembolsos en efectivo pagados desde la caja, en centavos. Vale 0
     * mientras `reembolsos.caja_id` no exista (ver `calcularArqueo()`).
     */
    private function reembolsosEnEfectivo(Caja $caja): int
    {
        $this->reembolsosConCaja ??= Schema::hasColumn('reembolsos', 'caja_id');

        if (! $this->reembolsosConCaja) {
            return 0;
        }

        $centavos = DB::table('reembolsos')
            ->where('caja_id', $caja->id)
            ->where('metodo', self::METODO_EFECTIVO)
            ->selectRaw('sum(round(monto * 100)) as centavos')
            ->value('centavos');

        return (int) round((float) $centavos);
    }
}
