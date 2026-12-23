<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarProfesionalesRequest;
use App\Models\Especialidad;
use App\Models\Profesional;
use App\Rules\CorreoUsuarioDisponible;
use App\Services\BusquedaTexto;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfesionalController extends Controller
{
    private const DIAS = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    private const MENSAJE_CEDULA_DUPLICADA = 'Ya existe un profesional con esa cédula.';

    public function __construct(private UserService $userService) {}

    /**
     * Listado de profesionales con búsqueda (nombre, apellido, cédula o
     * teléfono), filtros por especialidad y estado, orden y paginación.
     */
    public function index(FiltrarProfesionalesRequest $request): View
    {
        $filtros = $request->filtros();
        $search = $filtros['buscar'];

        $profesionales = Profesional::query()
            ->with('especialidades:id,nombre')
            ->withCount([
                'citas',
                'horarios as horarios_activos_count' => fn (Builder $query) => $query->where('activo', true),
            ])
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, [
                'profesionales.nombre',
                'profesionales.apellido',
                'profesionales.cedula_profesional',
                'profesionales.telefono',
            ], $search))
            ->when($filtros['especialidad_id'], fn (Builder $query, int $especialidadId) => $query->whereHas(
                'especialidades',
                fn (Builder $especialidad) => $especialidad->whereKey($especialidadId),
            ))
            ->when($filtros['estado'], fn (Builder $query, string $estado) => $query->where('profesionales.estado', $estado))
            ->tap(fn (Builder $query) => match ($filtros['orden']) {
                'nombre_desc' => $query->orderByDesc('profesionales.nombre')->orderByDesc('profesionales.apellido'),
                'recientes' => $query->orderByDesc('profesionales.created_at'),
                default => $query->orderBy('profesionales.nombre')->orderBy('profesionales.apellido'),
            })
            ->orderBy('profesionales.id')
            ->paginate($filtros['por_pagina'])
            ->withQueryString();

        return view('portal.profesionales.index', [
            ...$request->contextoVista(),
            'profesionales' => $profesionales,
            'search' => $search,
            'especialidades' => Especialidad::query()->orderBy('nombre')->pluck('nombre', 'id')->all(),
            'conteoEspecialidades' => Especialidad::query()->withCount('profesionales')->pluck('profesionales_count', 'id')->all(),
        ]);
    }

    public function create(): View
    {
        $especialidades = Especialidad::query()->orderBy('nombre')->get();
        $profesional = new Profesional;

        return view('portal.profesionales.create', compact('especialidades', 'profesional'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedProfessionalData($request);
        $especialidades = $data['especialidades'] ?? [];
        $usuarioEmail = $data['usuario_email'] ?? null;
        $usuarioPassword = $data['usuario_password'] ?? null;
        unset($data['especialidades'], $data['usuario_email'], $data['usuario_password']);

        $profesional = $this->guardarSinDuplicarCedula(fn (): Profesional => DB::transaction(function () use ($request, $data, $especialidades, $usuarioEmail, $usuarioPassword): Profesional {
            $profesional = Profesional::query()->create($data);
            $profesional->especialidades()->sync($especialidades);

            if ($usuarioEmail !== null && $usuarioEmail !== '') {
                $this->syncVeterinarianAccount($request, $profesional, $usuarioEmail, $usuarioPassword);
            }

            return $profesional;
        }));

        return redirect()
            ->route('portal.profesionales.edit', $profesional)
            ->with('success', 'Profesional '.trim($profesional->nombre.' '.$profesional->apellido).' registrado. Ahora configura su horario semanal.');
    }

    public function show(Profesional $profesional): View
    {
        $profesional->load([
            'especialidades' => fn (BelongsToMany $query) => $query->orderBy('nombre'),
            'horarios' => fn (HasMany $query) => $query->orderBy('dia_semana'),
            'user',
        ]);

        return view('portal.profesionales.show', [
            'profesional' => $profesional,
            'dias' => self::DIAS,
        ]);
    }

    public function edit(Profesional $profesional): View
    {
        $profesional->load(['especialidades:id', 'horarios', 'user']);
        $especialidades = Especialidad::query()->orderBy('nombre')->get();
        $horarios = $profesional->horarios->keyBy('dia_semana');

        return view('portal.profesionales.edit', [
            'profesional' => $profesional,
            'especialidades' => $especialidades,
            'dias' => self::DIAS,
            'horarios' => $horarios,
        ]);
    }

    public function update(Request $request, Profesional $profesional): RedirectResponse
    {
        $data = $this->validatedProfessionalData($request, $profesional, true);
        $especialidades = $data['especialidades'] ?? [];
        $horarios = $data['horarios'];
        $usuarioEmail = $data['usuario_email'] ?? null;
        $usuarioPassword = $data['usuario_password'] ?? null;
        unset($data['especialidades'], $data['horarios'], $data['usuario_email'], $data['usuario_password']);

        $this->guardarSinDuplicarCedula(fn () => DB::transaction(function () use ($request, $profesional, $data, $especialidades, $horarios, $usuarioEmail, $usuarioPassword): void {
            Profesional::query()->whereKey($profesional->getKey())->lockForUpdate()->firstOrFail();

            $profesional->update($data);
            $profesional->especialidades()->sync($especialidades);

            if ($usuarioEmail !== null && $usuarioEmail !== '') {
                $this->syncVeterinarianAccount($request, $profesional, $usuarioEmail, $usuarioPassword);
            }

            $profesional->horarios()->delete();

            foreach ($horarios as $dia => $horario) {
                if (! $horario['activo']) {
                    continue;
                }

                $profesional->horarios()->create([
                    'dia_semana' => $dia,
                    'hora_inicio' => $horario['hora_inicio'],
                    'hora_fin' => $horario['hora_fin'],
                    'activo' => true,
                ]);
            }
        }));

        return redirect()
            ->route('portal.profesionales.show', $profesional)
            ->with('success', 'Perfil y horario de '.trim($profesional->nombre.' '.$profesional->apellido).' actualizados.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedProfessionalData(
        Request $request,
        ?Profesional $profesional = null,
        bool $withSchedule = false,
    ): array {
        $usuarioEmail = $request->input('usuario_email');

        if (is_string($usuarioEmail)) {
            $request->merge(['usuario_email' => mb_strtolower(trim($usuarioEmail))]);
        }

        $rules = [
            'nombre' => ['required', 'string', 'max:255'],
            'apellido' => ['nullable', 'string', 'max:255'],
            'cedula_profesional' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('profesionales', 'cedula_profesional')->ignore($profesional),
            ],
            'telefono' => ['nullable', 'string', 'max:50'],
            'estado' => ['required', Rule::in(['activo', 'inactivo'])],
            'especialidades' => ['nullable', 'array'],
            'especialidades.*' => ['integer', 'distinct', Rule::exists('especialidades', 'id')],
            'usuario_email' => [
                $profesional?->user_id ? 'required' : 'nullable',
                'email',
                'max:255',
                new CorreoUsuarioDisponible($profesional?->user_id),
            ],
            'usuario_password' => $profesional?->user_id
                ? ['nullable', 'string', 'confirmed', Password::defaults()]
                : ['required_with:usuario_email', 'string', 'confirmed', Password::defaults()],
        ];

        if ($profesional?->user_id) {
            $rules['password_actual'] = ['nullable', 'required_with:usuario_password', 'string', 'current_password'];
        }

        if ($withSchedule) {
            $rules['horarios'] = ['required', 'array', 'size:7'];

            foreach (self::DIAS as $dia => $nombre) {
                $rules["horarios.{$dia}.activo"] = ['required', 'boolean'];
                $rules["horarios.{$dia}.hora_inicio"] = ['nullable', 'date_format:H:i'];
                $rules["horarios.{$dia}.hora_fin"] = ['nullable', 'date_format:H:i'];
            }
        }

        $data = $request->validate($rules, [
            'nombre.required' => 'El nombre del profesional es obligatorio.',
            'cedula_profesional.unique' => self::MENSAJE_CEDULA_DUPLICADA,
            'especialidades.*.exists' => 'Selecciona especialidades registradas.',
            'usuario_password.required_with' => 'Indica una contraseña para la cuenta del profesional.',
            'usuario_password.min' => 'La contraseña debe tener al menos 12 caracteres.',
            'usuario_password.max' => 'La contraseña admite como máximo 72 caracteres.',
            'usuario_password.confirmed' => 'Las contraseñas no coinciden.',
            'password_actual.required_with' => 'Escribe tu contraseña para cambiar la de esta cuenta.',
            'password_actual.current_password' => 'Tu contraseña no es correcta.',
        ]);

        unset($data['password_actual']);

        if ($withSchedule) {
            foreach (self::DIAS as $dia => $nombre) {
                $horario = $data['horarios'][$dia] ?? null;

                if (! $horario || ! $horario['activo']) {
                    continue;
                }

                if (empty($horario['hora_inicio']) || empty($horario['hora_fin'])) {
                    throw ValidationException::withMessages([
                        "horarios.{$dia}.hora_inicio" => "Indica la hora de inicio y fin para {$nombre}.",
                    ]);
                }

                if ($horario['hora_fin'] <= $horario['hora_inicio']) {
                    throw ValidationException::withMessages([
                        "horarios.{$dia}.hora_fin" => "La hora de fin de {$nombre} debe ser posterior al inicio.",
                    ]);
                }
            }
        }

        return $data;
    }

    /**
     * Ejecuta la escritura y traduce la violación del índice único de
     * `profesionales.cedula_profesional` (dos altas o ediciones simultáneas con
     * la misma cédula que superaron la validación) en un error de validación.
     * Cualquier otra violación de unicidad se propaga sin cambios.
     *
     * @template TResultado
     *
     * @param  callable(): TResultado  $escritura
     * @return TResultado
     *
     * @throws ValidationException
     */
    private function guardarSinDuplicarCedula(callable $escritura): mixed
    {
        try {
            return $escritura();
        } catch (UniqueConstraintViolationException $excepcion) {
            if (! str_contains($excepcion->getMessage(), 'cedula_profesional')) {
                throw $excepcion;
            }

            throw ValidationException::withMessages(['cedula_profesional' => self::MENSAJE_CEDULA_DUPLICADA]);
        }
    }

    /**
     * Crea o actualiza la cuenta Veterinario del profesional delegando en
     * `UserService::sincronizarCuentaProfesional()` (correo normalizado,
     * bloqueo, rotación del token, cierre de sesiones y auditoría).
     */
    private function syncVeterinarianAccount(
        Request $request,
        Profesional $profesional,
        string $email,
        ?string $password,
    ): void {
        $this->userService->sincronizarCuentaProfesional(
            $profesional,
            $email,
            $password,
            (int) $request->user()->getKey(),
            $request->session()->getId(),
            $request->ip(),
            $request->userAgent(),
        );
    }
}
