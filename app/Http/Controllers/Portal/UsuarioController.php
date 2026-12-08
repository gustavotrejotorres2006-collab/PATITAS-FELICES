<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CambiarEstadoUsuarioRequest;
use App\Http\Requests\Portal\UsuarioRequest;
use App\Models\Propietario;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cuentas del personal de la clínica (Administrador y Superadministrador).
 * Las cuentas no se eliminan: se desactivan para conservar la auditoría y el
 * historial. Solo el Superadministrador gestiona cuentas de Administrador y
 * nadie más gestiona la suya (`User::puedeGestionarCuenta()`).
 *
 * El parámetro `{usuario}` solo resuelve cuentas del personal (véase
 * `AppServiceProvider::configureRouteBindings()`): una cuenta de Propietario
 * responde 404 en la edición y en el cambio de estado.
 */
class UsuarioController extends Controller
{
    /**
     * Valores admitidos del filtro `estado` del listado.
     */
    private const ESTADOS = ['activo', 'inactivo'];

    public function __construct(private UserService $userService) {}

    /**
     * Listado paginado con búsqueda literal por nombre o correo y filtros por rol y estado.
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'rol' => ['nullable', Rule::in(User::ROLES_PERSONAL)],
            'estado' => ['nullable', Rule::in(self::ESTADOS)],
        ]);
        $search = trim($filters['buscar'] ?? '');
        $rol = $filters['rol'] ?? null;
        $estado = $filters['estado'] ?? null;

        $usuarios = User::query()
            ->personal()
            ->with(['role:id,nombre,activo', 'profesional:id,user_id,estado'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $patron = '%'.Propietario::escaparLike($search).'%';

                $query->where(fn (Builder $query) => $query
                    ->whereRaw('users.name LIKE ? ESCAPE ?', [$patron, '\\'])
                    ->orWhereRaw('users.email LIKE ? ESCAPE ?', [$patron, '\\']));
            })
            ->when($rol !== null, fn (Builder $query) => $query->whereHas(
                'role',
                fn (Builder $role) => $role->whereRaw('LOWER(roles.nombre) = ?', [strtolower($rol)]),
            ))
            ->when($estado !== null, fn (Builder $query) => $query->where('users.estado', $estado))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('portal.usuarios.index', [
            'usuarios' => $usuarios,
            'search' => $search,
            'rol' => $rol,
            'estado' => $estado,
            'roles' => User::ROLES_PERSONAL,
        ]);
    }

    public function create(Request $request): View
    {
        return view('portal.usuarios.create', [
            'roles' => $request->user()->rolesAsignables(),
        ]);
    }

    public function store(UsuarioRequest $request): RedirectResponse
    {
        $this->userService->registrarPersonal(
            $request->datosUsuario(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.usuarios.index')
            ->with('success', 'La cuenta se registró correctamente.');
    }

    public function edit(Request $request, User $usuario): View
    {
        $usuario->load(['role:id,nombre,activo', 'profesional:id,user_id,nombre,apellido,estado']);
        abort_unless($request->user()->puedeGestionarCuenta($usuario), 403, UserService::MENSAJE_CUENTA_NO_GESTIONABLE);

        return view('portal.usuarios.edit', [
            'usuario' => $usuario,
            'roles' => $usuario->rolesSeleccionables($request->user()),
        ]);
    }

    public function update(UsuarioRequest $request, User $usuario): RedirectResponse
    {
        $this->userService->actualizarPersonal(
            $usuario,
            $request->datosUsuario(),
            (int) $request->user()->getKey(),
            $request->session()->getId(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.usuarios.index')
            ->with('success', 'La cuenta se actualizó correctamente.');
    }

    public function cambiarEstado(CambiarEstadoUsuarioRequest $request, User $usuario): RedirectResponse
    {
        $estado = $request->estado();

        $this->userService->cambiarEstado(
            $usuario,
            $estado,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return back(fallback: route('portal.usuarios.index'))
            ->with('success', $estado === 'inactivo' ? 'La cuenta se desactivó.' : 'La cuenta se activó.');
    }
}
