@php
    $navegacion = app(\App\Services\NavegacionService::class);
    $enlacesPersonal = $navegacion->enlacesPersonal(auth()->user());
@endphp
<!DOCTYPE html>
<html lang="es" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="@yield('meta-description', 'Portal privado de gestión veterinaria de Patitas Felices.')">

        <title>@yield('title', 'Portal') · Patitas Felices</title>

        @include('layouts.partials.theme-head')
        <script nonce="{{ Vite::cspNonce() }}">
            try {
                document.documentElement.dataset.sidebar = localStorage.getItem('portal-sidebar') === 'colapsado' ? 'colapsado' : 'expandido';
            } catch (error) {
                document.documentElement.dataset.sidebar = 'expandido';
            }

            {{--
                Movimiento (resources/js/movimiento-portal.js). Se decide antes de pintar para
                que el preloader, la cascada y la entrada del <main> no parpadeen. Con
                prefers-reduced-motion no se marca nada y la página se muestra tal cual.
            --}}
            (function () {
                var raiz = document.documentElement;

                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    return;
                }

                raiz.dataset.movimiento = 'completo';

                try {
                    if (!sessionStorage.getItem('portal-preloader')) {
                        sessionStorage.setItem('portal-preloader', '1');
                        raiz.dataset.preloader = 'si';
                    } else if (sessionStorage.getItem('portal-transicion')) {
                        raiz.dataset.entrada = 'si';
                    }

                    sessionStorage.removeItem('portal-transicion');
                } catch (error) {
                    // Sin sessionStorage no hay preloader ni transición entre páginas.
                }
            })();
        </script>
        @include('layouts.partials.material-symbols')

        @fonts
        @vite(['resources/css/app.css', 'resources/js/theme.js'])
        @stack('head')
    </head>
    <body class="min-h-screen bg-lienzo font-sans text-on-surface antialiased">
        <a href="#contenido" data-oculto-por-preloader class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-surface-container-lowest focus:px-4 focus:py-3 focus:text-primary focus:shadow-lg">
            Saltar al contenido
        </a>

        {{-- Preloader de la primera visita de la sesión; solo se ve con html[data-preloader]. --}}
        <div data-preloader-portal class="preloader-portal" aria-hidden="true">
            <div class="flex flex-col items-center gap-4 text-center">
                <span class="flex items-center gap-3 text-white">
                    <span class="material-symbols-outlined text-[44px]">pets</span>
                    <span class="text-3xl font-bold tracking-tight">Patitas Felices</span>
                </span>
                <span class="text-sm font-medium tracking-wide text-white/55">Portal de gestión</span>
            </div>
        </div>

        <div data-oculto-por-preloader class="min-h-screen">
            <x-sidebar-flotante
                :enlaces="$enlacesPersonal"
                :inicio="route('home')"
                subtitulo="Portal de gestión"
                etiqueta="Navegación del portal"
            >
                <x-slot:pie>
                    @include('portal.partials.cuenta', ['compacta' => false, 'lateral' => true])
                </x-slot:pie>
            </x-sidebar-flotante>

            <div class="portal-contenido flex min-h-screen min-w-0 flex-col">
                <header class="sticky top-0 z-20 border-b border-tarjeta-borde bg-lienzo/85 backdrop-blur-md">
                    {{--
                        En móvil la cabecera tiene una sola fila (marca, título y tema): la cuenta y
                        las secciones están en la barra inferior y en el panel «Menú». Las acciones
                        de la página bajan a una segunda fila hasta `xl`.
                    --}}
                    <div class="flex min-h-16 flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6 lg:px-8 xl:flex-nowrap">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <a href="{{ route('home') }}" aria-label="Ir al sitio público" class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary-container text-on-primary md:hidden">
                                <span class="material-symbols-outlined" aria-hidden="true">pets</span>
                            </a>
                            <div class="min-w-0">
                                <p class="hidden truncate text-xs font-semibold uppercase tracking-wider text-on-surface-variant md:block">
                                    @yield('portal-section', 'Área privada')
                                </p>
                                {{-- El título largo se parte en líneas (sin recortarse) en pantallas angostas. --}}
                                <h1 class="text-balance break-words text-lg leading-snug font-bold tracking-tight text-primary sm:text-xl">
                                    @yield('page-heading', 'Resumen del portal')
                                </h1>
                            </div>
                        </div>
                        <x-theme-toggle />
                        <div @class([
                            'w-full flex-wrap items-center gap-3 md:flex xl:w-auto xl:shrink-0 xl:flex-nowrap',
                            'flex' => View::hasSection('portal-header-actions'),
                            'hidden' => ! View::hasSection('portal-header-actions'),
                        ])>
                            @yield('portal-header-actions')
                            <a href="{{ route('home') }}" class="hidden min-h-10 items-center gap-2 rounded-full px-3 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary md:inline-flex">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">open_in_new</span>
                                <span>Ver sitio público</span>
                            </a>
                        </div>
                    </div>
                </header>

                {{-- El espacio inferior en móvil reserva la altura de la barra flotante. --}}
                <main id="contenido" class="flex-1 px-4 pt-6 pb-28 sm:px-6 sm:pt-8 md:pb-8 lg:px-8">
                    <div class="mx-auto w-full max-w-7xl">
                        @yield('breadcrumbs')
                        @yield('content')
                    </div>
                </main>

                <footer class="border-t border-tarjeta-borde px-4 pt-4 pb-28 text-center text-xs text-on-surface-variant sm:px-6 md:pb-4 lg:px-8">
                    Portal privado · Patitas Felices
                </footer>
            </div>
        </div>

        @auth
            @if (count($enlacesPersonal) > 0)
                @include('portal.partials.menu-movil', ['enlaces' => $enlacesPersonal])
            @endif
        @endauth

        @include('portal.partials.confirmacion')
    </body>
</html>
