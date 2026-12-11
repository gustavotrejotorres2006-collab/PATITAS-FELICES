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
        </script>
        @include('layouts.partials.material-symbols')

        @fonts
        @vite(['resources/css/app.css', 'resources/js/theme.js'])
        @stack('head')
    </head>
    <body class="min-h-screen bg-surface font-sans text-on-surface antialiased">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-surface-container-lowest focus:px-4 focus:py-3 focus:text-primary focus:shadow-lg">
            Saltar al contenido
        </a>

        <div class="min-h-screen">
            <aside x-data="sidebarPortal" class="portal-sidebar fixed bottom-4 left-4 top-4 z-40 hidden flex-col rounded-3xl border border-outline-variant/50 bg-surface-container-lowest text-on-surface shadow-lg md:flex">
                <button
                    type="button"
                    x-ref="alternar"
                    x-on:click="alternar"
                    aria-expanded="true"
                    aria-label="Contraer menú lateral"
                    class="portal-toggle absolute -right-3.5 top-6 z-10 grid size-7 place-items-center rounded-full border border-outline-variant/60 bg-surface-container-lowest text-on-surface-variant shadow transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
                >
                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 6-6 6 6 6" /></svg>
                </button>

                <a href="{{ route('home') }}" class="mx-3.5 mt-5 mb-3 flex h-12 shrink-0 items-center gap-3 rounded-2xl focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary">
                    <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-primary-container text-on-primary">
                        <span class="material-symbols-outlined text-[26px]" aria-hidden="true">pets</span>
                    </span>
                    <span class="portal-sidebar__marca min-w-0 leading-tight">
                        <span class="block truncate text-base font-bold tracking-tight">Patitas Felices</span>
                        <span class="block truncate text-xs font-medium text-on-surface-variant">Portal de gestión</span>
                    </span>
                </a>

                <nav aria-label="Navegación del portal" class="portal-nav min-h-0 flex-1 overflow-x-hidden overflow-y-auto px-3.5 py-2">
                    <div class="relative flex flex-col gap-1">
                        <span x-ref="indicador" class="portal-indicador" aria-hidden="true"></span>
                        @include('portal.partials.navigation', ['mobile' => false, 'lateral' => true])
                    </div>
                </nav>

                <div class="flex shrink-0 flex-col gap-1 border-t border-outline-variant/40 px-3.5 py-3">
                    @include('portal.partials.cuenta', ['compacta' => false, 'lateral' => true])
                </div>

                <div x-ref="etiqueta" role="tooltip" class="portal-etiqueta"></div>
            </aside>

            <div class="portal-contenido flex min-h-screen min-w-0 flex-col">
                <header class="sticky top-0 z-20 border-b border-outline-variant/50 bg-surface-container-lowest/95 backdrop-blur">
                    {{--
                        En móvil la cabecera se envuelve: primera fila con el título y la cuenta,
                        segunda fila con las acciones de la página. Desde `md` vuelve a una sola fila.
                    --}}
                    <div class="flex min-h-16 flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6 md:flex-nowrap lg:px-8">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <a href="{{ route('home') }}" aria-label="Ir al sitio público" class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary-container text-on-primary md:hidden">
                                <span class="material-symbols-outlined" aria-hidden="true">pets</span>
                            </a>
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold uppercase tracking-wider text-on-surface-variant">
                                    @yield('portal-section', 'Área privada')
                                </p>
                                {{-- El título largo se parte en líneas (sin recortarse) en pantallas angostas. --}}
                                <h1 class="text-balance break-words text-lg leading-snug font-bold tracking-tight text-primary sm:text-xl">
                                    @yield('page-heading', 'Resumen del portal')
                                </h1>
                            </div>
                        </div>
                        <x-theme-toggle />
                        @auth
                            <div class="shrink-0 md:hidden">
                                @include('portal.partials.cuenta', ['compacta' => true])
                            </div>
                        @endauth
                        <div @class([
                            'w-full flex-wrap items-center gap-3 md:flex md:w-auto md:shrink-0 md:flex-nowrap',
                            'flex' => View::hasSection('portal-header-actions'),
                            'hidden sm:flex' => ! View::hasSection('portal-header-actions'),
                        ])>
                            @yield('portal-header-actions')
                            <a href="{{ route('home') }}" class="hidden min-h-10 items-center gap-2 rounded-lg px-3 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:inline-flex">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">open_in_new</span>
                                <span>Ver sitio público</span>
                            </a>
                        </div>
                    </div>
                    <nav aria-label="Secciones del portal" class="flex gap-2 overflow-x-auto border-t border-outline-variant/40 px-4 py-2 md:hidden">
                        @include('portal.partials.navigation', ['mobile' => true])
                    </nav>
                </header>

                <main id="contenido" class="flex-1 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                    <div class="mx-auto w-full max-w-7xl">
                        @yield('breadcrumbs')
                        @yield('content')
                    </div>
                </main>

                <footer class="border-t border-outline-variant/50 px-4 py-4 text-center text-xs text-on-surface-variant sm:px-6 lg:px-8">
                    Portal privado · Patitas Felices
                </footer>
            </div>
        </div>

        @include('portal.partials.confirmacion')
    </body>
</html>
