<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Propietario;
use App\Models\Role;
use App\Models\User;
use App\Services\AuthService;
use App\Services\PropietarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function __construct(
        private AuthService $authService,
        private PropietarioService $propietarioService,
    ) {}

    /**
     * Muestra el formulario público de registro de clientes.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Registra una nueva cuenta de cliente y vincula su perfil de propietario.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class.',email'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'name.required' => 'Ingresa tu nombre completo.',
            'email.required' => 'Ingresa tu correo electrónico.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'email.unique' => 'Ya existe una cuenta registrada con ese correo electrónico.',
            'password.required' => 'Ingresa una contraseña.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
        ]);

        $user = DB::transaction(function () use ($data): User {
            $clienteRole = Role::query()->firstOrCreate(
                ['nombre' => 'Cliente'],
                ['descripcion' => 'Propietario de mascotas', 'activo' => true],
            );

            $user = $this->authService->register([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'password' => $data['password'],
                'role_id' => $clienteRole->id,
                'estado' => 'activo',
                'telefono' => $data['telefono'] ?? null,
            ]);

            $propietarioExistente = Propietario::query()
                ->where('email', $user->email)
                ->whereNull('user_id')
                ->first();

            if ($propietarioExistente !== null) {
                $propietarioExistente->update([
                    'user_id' => $user->id,
                    'telefono' => $propietarioExistente->telefono ?? $user->telefono,
                ]);
            } else {
                [$nombre, $apellido] = $this->splitName($user->name);

                $this->propietarioService->create([
                    'user_id' => $user->id,
                    'nombre' => $nombre,
                    'apellido' => $apellido,
                    'telefono' => $user->telefono,
                    'email' => $user->email,
                    'estado' => 'activo',
                ]);
            }

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route($user->portalHomeRouteName())
            ->with('success', 'Tu cuenta en Patitas Felices se creó correctamente.');
    }

    /**
     * Separa el nombre completo en nombre y apellido para el perfil de propietario.
     *
     * @return array{0: string, 1: ?string}
     */
    private function splitName(string $fullName): array
    {
        $clean = (string) Str::of($fullName)->squish();
        $parts = explode(' ', $clean, 2);

        return [$parts[0], $parts[1] ?? null];
    }
}
