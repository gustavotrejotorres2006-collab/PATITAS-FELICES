{{--
    Layout del portal de clientes (/mi-cuenta).

    Comparte tipografía, colores y marca con el sitio público.
    - Escritorio amplio: navegación lateral y área de trabajo extendida.
    - Pantallas medianas: cabecera con marca y cuenta, con navegación debajo.
    - Móvil: cabecera compacta y barra inferior fija para las secciones.
    - Avisos: por omisión muestra `session('success')` y todos los errores de
      validación. Las vistas con errores junto a cada campo redefinen la
      sección `alertas` para no repetirlos.
    - Pie con los datos de contacto de la clínica.

    Secciones: `title`, `alertas` (opcional) y `content`.
--}}
@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
    $cuentaCliente = auth()->user();
    $inicialCuenta = str($cuentaCliente?->name ?? '')->substr(0, 1)->upper();
    $enlacesCliente = [
        ['route' => 'cliente.inicio', 'label' => 'Inicio', 'icon' => 'space_dashboard', 'active' => request()->routeIs('cliente.inicio', 'cliente.alta.*')],
        ['route' => 'cliente.mascotas.index', 'label' => 'Mis mascotas', 'icon' => 'pets', 'active' => request()->routeIs('cliente.mascotas.*')],
        ['route' => 'cliente.citas.index', 'label' => 'Mis citas', 'icon' => 'calendar_month', 'active' => request()->routeIs('cliente.citas.*')],
        ['route' => 'cliente.tienda.index', 'label' => 'Tienda', 'icon' => 'storefront', 'active' => request()->routeIs('cliente.tienda.*', 'cliente.carrito.*')],
        ['route' => 'cliente.pedidos.index', 'label' => 'Mis pedidos', 'icon' => 'receipt_long', 'active' => request()->routeIs('cliente.pedidos.*')],
    ];
@endphp
<!DOCTYPE html>
<html lang="es" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="description" content="@yield('meta-description', 'Consulta tus mascotas y citas en '.$nombreClinica.'.')">
        <meta name="robots" content="noindex">

        <title>@yield('title', 'Mi cuenta') · {{ $nombreClinica }}</title>

        @include('layouts.partials.theme-head')
        @include('layouts.partials.material-symbols')

        @fonts
        @vite(['resources/css/app.css', 'resources/js/theme.js'])
        @stack('head')
    </head>
    <body class="flex min-h-screen flex-col bg-surface font-sans text-on-surface antialiased xl:pl-72">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-surface-container-lowest focus:px-4 focus:py-3 focus:text-primary focus:shadow-lg">
            Saltar al contenido
        </a>

        <aside class="fixed inset-y-0 left-0 z-40 hidden h-screen w-72 flex-col border-r border-outline-variant/50 bg-surface-container-lowest xl:flex">
            <a href="{{ route('cliente.inicio') }}" class="flex items-center gap-3 border-b border-outline-variant/40 px-6 py-5 text-primary focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-secondary">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary-container text-on-primary">
                    <span class="material-symbols-outlined text-2xl" aria-hidden="true">pets</span>
                </span>
                <span class="min-w-0 leading-tight">
                    <span class="block truncate text-lg font-bold tracking-tight">{{ $nombreClinica }}</span>
                    <span class="block truncate text-xs font-medium text-on-surface-variant">Portal de clientes</span>
                </span>
            </a>

            <nav aria-label="Secciones de mi cuenta" class="flex-1 space-y-1 px-4 py-6">
                @foreach ($enlacesCliente as $enlace)
                    <a
                        href="{{ route($enlace['route']) }}"
                        @if ($enlace['active']) aria-current="page" @endif
                        @class([
                            'flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary',
                            'bg-primary-container text-on-primary' => $enlace['active'],
                            'text-on-surface-variant hover:bg-surface-container-low hover:text-primary' => ! $enlace['active'],
                        ])
                    >
                        <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $enlace['icon'] }}</span>
                        {{ $enlace['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="border-t border-outline-variant/40 p-4">
                <a href="{{ route('home') }}" class="inline-flex min-h-11 w-full items-center gap-2 rounded-lg px-3 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">open_in_new</span>
                    Ir al sitio público
                </a>
            </div>
        </aside>

        <header class="sticky top-0 z-30 border-b border-outline-variant/50 bg-surface-container-lowest/95 backdrop-blur">
            <div class="px-4 sm:px-6 lg:px-8">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 py-3 sm:gap-6 xl:justify-end">
                    <a href="{{ route('cliente.inicio') }}" class="flex min-w-0 items-center gap-3 rounded-lg text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary xl:hidden">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary-container text-on-primary">
                            <span class="material-symbols-outlined text-2xl" aria-hidden="true">pets</span>
                        </span>
                        <span class="min-w-0 leading-tight">
                            <span class="block truncate text-lg font-bold tracking-tight">{{ $nombreClinica }}</span>
                            <span class="block truncate text-xs font-medium text-on-surface-variant">Mi cuenta</span>
                        </span>
                    </a>

                    <nav aria-label="Secciones de mi cuenta" class="order-3 hidden w-full items-center justify-center gap-1 md:flex xl:hidden">
                        @foreach ($enlacesCliente as $enlace)
                            <a
                                href="{{ route($enlace['route']) }}"
                                @if ($enlace['active']) aria-current="page" @endif
                                @class([
                                    'inline-flex min-h-11 items-center gap-2 rounded-lg px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary',
                                    'bg-primary-container text-on-primary' => $enlace['active'],
                                    'text-on-surface-variant hover:bg-surface-container-low hover:text-primary' => ! $enlace['active'],
                                ])
                            >
                                <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $enlace['icon'] }}</span>
                                {{ $enlace['label'] }}
                            </a>
                        @endforeach
                    </nav>

                    <x-theme-toggle />
                    @auth
                        <div class="flex shrink-0 items-center gap-2">
                            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-secondary-container text-sm font-bold text-on-secondary-container" aria-hidden="true">
                                {{ $inicialCuenta }}
                            </span>
                            {{-- En pantallas angostas el nombre queda solo para lectores de pantalla. --}}
                            <span class="sr-only lg:not-sr-only lg:block lg:max-w-40 lg:truncate lg:text-sm lg:font-semibold">{{ $cuentaCliente->name }}</span>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2.5 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-error-container hover:text-on-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                    <span class="material-symbols-outlined text-lg" aria-hidden="true">logout</span>
                                    <span class="sm:hidden">Salir</span>
                                    <span class="hidden sm:inline">Cerrar sesión</span>
                                </button>
                            </form>
                        </div>
                    @endauth
                </div>
            </div>
        </header>

        {{-- El espacio inferior en móvil reserva la altura de la barra de navegación fija. --}}
        <main id="contenido" class="min-w-0 flex-1 px-4 pt-6 pb-36 sm:px-6 sm:pt-8 md:pb-12 lg:px-8 xl:px-10 xl:pt-10">
            <div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
                @hasSection('alertas')
                    @yield('alertas')
                @else
                    <x-alerta-exito variante="suave" />
                    <x-alerta-errores />
                @endif

                @yield('content')
            </div>
        </main>

        <footer class="border-t border-outline-variant/50 bg-surface-container-lowest pb-36 md:pb-0">
            <div class="px-4 sm:px-6 lg:px-8 xl:px-10">
                <div class="mx-auto flex max-w-7xl flex-col gap-6 py-8 text-sm text-on-surface-variant">
                    @include('layouts.partials.contacto-clinica')
                    <div class="flex flex-col gap-2 border-t border-outline-variant/40 pt-6 sm:flex-row sm:items-center sm:justify-between">
                        <a href="{{ route('home') }}" class="rounded-md font-semibold text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary xl:hidden">Ir al sitio de {{ $nombreClinica }}</a>
                        <p>&copy; {{ now()->year }} {{ $nombreClinica }}.</p>
                    </div>
                </div>
            </div>
        </footer>
        <nav aria-label="Secciones de mi cuenta (móvil)" class="fixed inset-x-0 bottom-0 z-30 border-t border-outline-variant/50 bg-surface-container-lowest/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden">
            <ul class="mx-auto grid max-w-xl grid-cols-5">
                @foreach ($enlacesCliente as $enlace)
                    <li>
                        <a
                            href="{{ route($enlace['route']) }}"
                            @if ($enlace['active']) aria-current="page" @endif
                            @class([
                                'flex min-h-14 flex-col items-center justify-center gap-0.5 px-2 py-1.5 text-xs font-semibold focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary',
                                'text-primary' => $enlace['active'],
                                'text-on-surface-variant' => ! $enlace['active'],
                            ])
                        >
                            <span @class([
                                'material-symbols-outlined grid h-7 w-14 place-items-center rounded-full text-xl',
                                'bg-secondary-container text-on-secondary-container' => $enlace['active'],
                            ]) aria-hidden="true">{{ $enlace['icon'] }}</span>
                            {{ $enlace['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    </body>
</html>
