{{--
    Tarjeta de la cuenta autenticada con su cierre de sesión.

    Parámetros:
    - compacta (bool): versión reducida para la cabecera móvil (inicial, nombre, rol y botón «Salir»).
      Por defecto se muestra la tarjeta completa de la barra lateral.

    El rol se lee de la relación `role` del usuario autenticado, la misma que usa
    `portal.partials.navigation`; Eloquent la conserva en memoria tras la primera lectura.
--}}
@auth
    @php
        $compacta = $compacta ?? false;
        $usuario = auth()->user();
        $inicial = str($usuario->name)->substr(0, 1)->upper();
        $nombreRol = $usuario->role?->nombre ?? 'Cuenta del portal';
    @endphp

    @if ($compacta)
        <div class="flex items-center gap-2">
            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-secondary-container text-sm font-bold text-on-secondary-container" aria-hidden="true">
                {{ $inicial }}
            </span>
            {{-- En pantallas muy estrechas solo se ven la inicial y «Salir»; el nombre y el rol siguen accesibles para lectores de pantalla y se muestran desde `sm`. --}}
            <span class="sr-only min-w-0 leading-tight sm:not-sr-only">
                <span class="block max-w-32 truncate text-sm font-semibold">{{ $usuario->name }}</span>
                <span class="block max-w-32 truncate text-xs text-on-surface-variant">{{ $nombreRol }}</span>
            </span>
            @if (Route::has('logout'))
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" aria-label="Salir (cerrar sesión)" class="inline-flex min-h-10 items-center gap-1 rounded-lg px-2 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-error-container hover:text-on-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">logout</span>
                        <span>Salir</span>
                    </button>
                </form>
            @endif
        </div>
    @else
        <div class="flex items-center gap-3 rounded-xl bg-surface-container-low p-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-secondary-container font-bold text-on-secondary-container" aria-hidden="true">
                {{ $inicial }}
            </span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-sm font-semibold">{{ $usuario->name }}</span>
                <span class="block truncate text-xs text-on-surface-variant">{{ $nombreRol }}</span>
            </span>
        </div>
        @if (Route::has('logout'))
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button type="submit" class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-error-container hover:text-on-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    <span class="material-symbols-outlined text-xl" aria-hidden="true">logout</span>
                    Cerrar sesión
                </button>
            </form>
        @endif
    @endif
@endauth
