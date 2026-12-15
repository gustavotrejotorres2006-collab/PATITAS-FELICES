@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
@endphp
<!DOCTYPE html>
<html lang="es" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="@yield('meta-description', 'Atención veterinaria cercana y profesional para cada etapa de la vida de tu mascota.')">

        <title>@yield('title', $nombreClinica) · {{ $nombreClinica }}</title>

        @include('layouts.partials.theme-head')
        @include('layouts.partials.material-symbols')

        @fonts
        @vite(['resources/css/app.css', 'resources/js/theme.js'])
        @stack('head')
    </head>
    <body class="min-h-screen bg-surface font-sans text-on-surface antialiased">
        <a href="#contenido" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-surface-container-lowest focus:px-4 focus:py-3 focus:text-primary focus:shadow-lg">
            Saltar al contenido
        </a>

        <header class="border-b border-tarjeta-borde bg-lienzo">
            {{-- El padding va fuera de `max-w-7xl`, como en las secciones, para alinear los bordes. --}}
            <div class="px-4 sm:px-6 lg:px-8">
                <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 py-4 sm:gap-6 lg:gap-4 xl:gap-6">
                    <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3 rounded-lg text-primary md:shrink-0 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary-container text-on-primary">
                            <span class="material-symbols-outlined text-2xl" aria-hidden="true">pets</span>
                        </span>
                        <span class="min-w-0 leading-tight">
                            <span class="block truncate text-lg font-bold tracking-tight">{{ $nombreClinica }}</span>
                            <span class="block truncate text-xs font-medium text-on-surface-variant">Cuidado veterinario</span>
                        </span>
                    </a>

                    <nav aria-label="Navegación principal" class="hidden items-center gap-4 lg:flex xl:gap-7">
                        @yield('public-navigation')
                    </nav>

                    <div class="flex shrink-0 items-center gap-3">
                        <x-theme-toggle />
                        @yield('header-actions')
                        @hasSection('header-actions')
                        @else
                            <a href="#contacto" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-primary-container px-3 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:px-4">
                                <span>Contáctanos</span>
                                <span class="material-symbols-outlined hidden text-lg sm:inline" aria-hidden="true">arrow_forward</span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>
            @hasSection('mobile-navigation')
                <nav aria-label="Navegación móvil" class="grid grid-cols-2 gap-2 border-t border-tarjeta-borde px-4 py-2 sm:flex sm:flex-wrap sm:justify-center sm:px-6 lg:hidden">
                    @yield('mobile-navigation')
                </nav>
            @endif
        </header>

        <main id="contenido">
            @yield('content')
        </main>

        <footer id="contacto" class="border-t border-tarjeta-borde bg-tarjeta">
            <div class="px-4 sm:px-6 lg:px-8">
                <div class="mx-auto flex max-w-7xl flex-col gap-8 py-8 text-sm text-on-surface-variant">
                    @include('layouts.partials.contacto-clinica')
                    <div class="flex flex-col gap-3 border-t border-outline-variant/40 pt-6 md:flex-row md:items-center md:justify-between">
                        <a href="{{ route('home') }}" class="rounded-md font-semibold text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">{{ $nombreClinica }}</a>
                        <p>Atención veterinaria cercana para quienes llenan tu vida de alegría.</p>
                        <nav aria-label="Información legal" class="flex flex-wrap gap-x-5 gap-y-2">
                            <a href="{{ route('legal.privacidad') }}" class="rounded-md underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Aviso de privacidad</a>
                            <a href="{{ route('legal.terminos') }}" class="rounded-md underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Términos y condiciones</a>
                        </nav>
                        <p class="text-pretty">&copy; {{ now()->year }} {{ $nombreClinica }}. Todos los derechos reservados.</p>
                    </div>
                </div>
            </div>
        </footer>
    </body>
</html>
