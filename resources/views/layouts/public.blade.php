{{--
    Layout del sitio público (portada, páginas legales, errores y pantallas de acceso).

    La navegación vive aquí, no en cada página:
    - Escritorio (desde `lg`): enlaces a las secciones de la portada y el botón
      «Iniciar sesión» (o «Ir a mi cuenta» / «Ir al portal» con sesión iniciada).
    - Móvil: barra inferior flotante con las mismas secciones y el acceso.
    Fuera de la portada, los enlaces a secciones apuntan a `/#seccion`.

    Secciones: `title`, `meta-description`, `header-actions` (sustituye el botón
    «Contáctanos»), `sin-acceso` (si existe, oculta el botón de acceso, por
    ejemplo en el propio login) y `content`.
--}}
@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
    $enPortada = request()->routeIs('home');
    $prefijoSeccion = $enPortada ? '' : route('home');
    $seccionesPublicas = [
        ['href' => $prefijoSeccion.'#servicios', 'label' => 'Servicios', 'icon' => 'medical_services'],
        ['href' => $prefijoSeccion.'#equipo', 'label' => 'Nuestro cuidado', 'corto' => 'Cuidado', 'icon' => 'favorite'],
        ['href' => '#contacto', 'label' => 'Contacto', 'icon' => 'call'],
    ];

    /*
     * Destino del acceso: sin sesión, el login; con sesión, el inicio de la cuenta
     * según su rol. Las páginas de error se renderizan a veces sin el grupo `web`:
     * si la consulta del rol falla se usa el resumen del portal.
     */
    $rutaAcceso = 'login';
    $etiquetaAcceso = 'Iniciar sesión';
    $iconoAcceso = 'login';
    if (auth()->check()) {
        try {
            $rutaAcceso = auth()->user()->portalHomeRouteName();
        } catch (\Throwable) {
            $rutaAcceso = 'portal.dashboard';
        }
        $rutaAcceso = Route::has($rutaAcceso) ? $rutaAcceso : 'portal.dashboard';
        $etiquetaAcceso = $rutaAcceso === 'cliente.inicio' ? 'Ir a mi cuenta' : 'Ir al portal';
        $iconoAcceso = 'space_dashboard';
    }
    $mostrarAcceso = ! View::hasSection('sin-acceso');
@endphp
<!DOCTYPE html>
<html lang="es" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="@yield('meta-description', 'Atención veterinaria cercana y profesional para cada etapa de la vida de tu mascota.')">

        <title>@yield('title', $nombreClinica) · {{ $nombreClinica }}</title>
        @include('layouts.partials.metadatos-publicos')

        @include('layouts.partials.theme-head')
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/theme.js'])
        @stack('head')
    </head>
    <body class="min-h-screen bg-surface font-sans text-on-surface antialiased">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-surface-container-lowest focus:px-4 focus:py-3 focus:text-primary focus:shadow-lg">
            Saltar al contenido
        </a>

        <header data-vt="cabecera-publica" class="border-b border-tarjeta-borde bg-lienzo lg:sticky lg:top-0 lg:z-40 lg:bg-lienzo/85 lg:backdrop-blur-md">
            {{-- El padding va fuera de `max-w-7xl`, como en las secciones, para alinear los bordes. --}}
            <div class="px-4 sm:px-6 lg:px-8">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2 py-4 sm:gap-6 lg:gap-4 xl:gap-6">
                    <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3 rounded-lg text-primary md:shrink-0 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">
                        <img src="{{ asset('favicon.svg') }}" alt="" width="44" height="44" class="size-11 shrink-0">
                        <span class="min-w-0 leading-tight">
                            <span class="block truncate text-lg font-bold tracking-tight">{{ $nombreClinica }}</span>
                            <span class="block truncate text-xs font-medium text-on-surface-variant lg:hidden xl:block">Cuidado veterinario</span>
                        </span>
                    </a>

                    <nav aria-label="Navegación principal" class="hidden items-center gap-1 lg:flex">
                        @foreach ($seccionesPublicas as $seccion)
                            <a href="{{ $seccion['href'] }}" class="inline-flex min-h-10 items-center rounded-full px-2 text-sm font-semibold whitespace-nowrap text-on-surface-variant xl:px-3.5 transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">{{ $seccion['label'] }}</a>
                        @endforeach
                    </nav>

                    <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                        <x-theme-toggle />
                        @if ($mostrarAcceso && ! View::hasSection('sin-acceso-cabecera'))
                            <a href="{{ route($rutaAcceso) }}" title="{{ $etiquetaAcceso }}" class="hidden min-h-11 min-w-11 items-center justify-center gap-2 rounded-full border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary lg:inline-flex">
                                <x-marca.icono :nombre="$iconoAcceso" class="text-lg" />
                                {{-- Entre `lg` y `xl` queda solo el icono para que la cabecera fija no se parta en dos filas. --}}
                                <span class="lg:sr-only xl:not-sr-only">{{ $etiquetaAcceso }}</span>
                            </a>
                        @endif
                        @yield('header-actions')
                        @hasSection('header-actions')
                        @else
                            <a href="#contacto" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-primary-container px-3 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:px-4">
                                <span>Contáctanos</span>
                                <span class="hidden sm:inline-flex lg:hidden xl:inline-flex" aria-hidden="true"><x-marca.icono nombre="arrow_forward" class="text-lg" /></span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </header>

        <main id="contenido">
            @yield('content')
        </main>

        {{-- En móvil el pie reserva la altura de la barra flotante. --}}
        <footer id="contacto" class="border-t border-tarjeta-borde bg-tarjeta pb-44 lg:pb-20">
            <div class="px-4 sm:px-6 lg:px-8">
                <div class="mx-auto flex max-w-7xl flex-col gap-8 py-8 text-sm text-on-surface-variant">
                    @include('layouts.partials.contacto-clinica')
                    <div class="flex flex-col gap-3 border-t border-outline-variant/40 pt-6 md:flex-row md:items-center md:justify-between">
                        <a href="{{ route('home') }}" class="rounded-md font-semibold text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">{{ $nombreClinica }}</a>
                        <p>Atención veterinaria cercana para quienes llenan tu vida de alegría.</p>
                        <nav aria-label="Información legal" class="flex flex-wrap gap-x-5 gap-y-2">
                            <a href="{{ route('legal.privacidad') }}" class="rounded-md underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Aviso de privacidad</a>
                            <a href="{{ route('legal.terminos') }}" class="rounded-md underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Términos y condiciones</a>
                            <a href="{{ route('legal.terminos') }}#devoluciones" class="rounded-md underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Política de devoluciones</a>
                        </nav>
                        <p class="text-pretty">&copy; {{ now()->year }} {{ $nombreClinica }}. Todos los derechos reservados.</p>
                    </div>
                </div>
            </div>
        </footer>

        <x-asistente posicion="bottom-28 lg:bottom-6" />

        {{-- Barra inferior flotante del móvil: secciones de la portada y el acceso. --}}
        <nav aria-label="Navegación móvil" data-vt="barra" class="fixed inset-x-0 bottom-6 z-50 flex justify-center px-4 pb-[env(safe-area-inset-bottom)] lg:hidden">
            <ul class="nav-liquido-vidrio flex items-center gap-1 rounded-full p-1.5">
                @foreach ($seccionesPublicas as $seccion)
                    <li>
                        <a href="{{ $seccion['href'] }}" class="nav-liquido-apilado focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                            <x-marca.icono :nombre="$seccion['icon']" class="text-xl" />
                            <span>{{ $seccion['corto'] ?? $seccion['label'] }}</span>
                        </a>
                    </li>
                @endforeach
                @if ($mostrarAcceso)
                    <li>
                        <a href="{{ route($rutaAcceso) }}" class="nav-liquido-apilado nav-liquido-apilado--acceso focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                            <x-marca.icono :nombre="$iconoAcceso" class="text-xl" />
                            <span>{{ $etiquetaAcceso }}</span>
                        </a>
                    </li>
                @endif
            </ul>
        </nav>

        <x-avisos />
    </body>
</html>
