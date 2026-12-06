<!DOCTYPE html>
<html lang="es" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="@yield('meta-description', 'Atención veterinaria cercana y profesional para cada etapa de la vida de tu mascota.')">

        <title>@yield('title', 'Patitas Felices') · Patitas Felices</title>

        <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,400,0,0&display=swap" rel="stylesheet">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @stack('head')
    </head>
    <body class="min-h-screen bg-surface font-sans text-on-surface antialiased">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-surface-container-lowest focus:px-4 focus:py-3 focus:text-primary focus:shadow-lg">
            Saltar al contenido
        </a>

        <header class="sticky top-0 z-30 border-b border-outline-variant/50 bg-surface-container-lowest/95 backdrop-blur">
            <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6 lg:px-8">
                <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-3 rounded-lg text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">
                    <span class="grid size-10 place-items-center rounded-xl bg-primary-container text-on-primary sm:size-11">
                        <span class="material-symbols-outlined text-2xl" aria-hidden="true">pets</span>
                    </span>
                    <span class="leading-tight">
                        <span class="block text-base font-bold tracking-tight sm:text-lg">Patitas Felices</span>
                        <span class="block text-xs font-medium text-on-surface-variant">Cuidado veterinario</span>
                    </span>
                </a>

                <div class="flex items-center gap-6 lg:gap-8">
                    <nav aria-label="Navegación principal" class="hidden items-center gap-6 md:flex">
                        @yield('public-navigation')
                    </nav>

                    <div class="hidden shrink-0 items-center gap-2.5 sm:flex">
                        @yield('header-actions')
                        @hasSection('header-actions')
                        @else
                            <a href="#contactos" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary-container px-4 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                <span>Contáctanos</span>
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            <nav aria-label="Navegación móvil" class="flex items-center gap-2 overflow-x-auto border-t border-outline-variant/40 px-4 py-2.5 md:hidden">
                @yield('mobile-navigation')
            </nav>
        </header>

        <main id="contenido">
            @yield('content')
        </main>

        <footer id="contactos" class="border-t border-outline-variant/50 bg-surface-container-lowest">
            <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <h2 class="text-center text-xl font-bold tracking-tight text-primary sm:text-2xl">Contactos</h2>

                <div class="mt-6 grid gap-6 text-center sm:grid-cols-3">
                    <div class="flex flex-col items-center gap-1.5 rounded-2xl bg-surface-container-low/70 px-4 py-4">
                        <span class="inline-flex items-center gap-1.5 text-sm font-bold text-primary">
                            <span class="material-symbols-outlined text-lg text-secondary" aria-hidden="true">call</span>
                            Teléfono
                        </span>
                        <a href="tel:5523448965" class="text-sm font-medium text-on-surface-variant transition-colors hover:text-primary">
                            5523448965
                        </a>
                    </div>

                    <div class="flex flex-col items-center gap-1.5 rounded-2xl bg-surface-container-low/70 px-4 py-4">
                        <span class="inline-flex items-center gap-1.5 text-sm font-bold text-primary">
                            <span class="material-symbols-outlined text-lg text-secondary" aria-hidden="true">mail</span>
                            Correo
                        </span>
                        <a href="mailto:patitasfelices@gmail.com" class="break-all text-sm font-medium text-on-surface-variant transition-colors hover:text-primary">
                            patitasfelices@gmail.com
                        </a>
                    </div>

                    <div class="flex flex-col items-center gap-1.5 rounded-2xl bg-surface-container-low/70 px-4 py-4">
                        <span class="inline-flex items-center gap-1.5 text-sm font-bold text-primary">
                            <span class="material-symbols-outlined text-lg text-secondary" aria-hidden="true">location_on</span>
                            Ubicación
                        </span>
                        <p class="text-sm font-medium text-on-surface-variant">
                            Av. Jardines de San Mateo 248, Col. Del Valle, Ciudad de México
                        </p>
                    </div>
                </div>

                <div class="mt-8 flex flex-col items-center justify-between gap-3 border-t border-outline-variant/40 pt-6 text-xs text-on-surface-variant sm:flex-row">
                    <a href="{{ route('home') }}" class="font-semibold text-primary">Patitas Felices</a>
                    <p class="text-center">Atención veterinaria cercana para quienes llenan tu vida de alegría.</p>
                    <p>&copy; {{ now()->year }} Todos los derechos reservados.</p>
                </div>
            </div>
        </footer>

        @stack('scripts')
    </body>
</html>
