{{--
    Plantilla común de las páginas de error 403, 404, 419 y 429.

    Se renderiza también fuera del grupo de middleware `web` (por ejemplo, un
    404 de una ruta inexistente, sin sesión iniciada), por lo que no consulta
    la base de datos: solo usa `@auth` para elegir la acción de la cabecera.

    Secciones que define cada página: `title`, `codigo`, `icono` (un span con la clase de
    Material Symbols y el nombre literal del icono), `titulo-error` y `mensaje-error`.
--}}
@extends('layouts.public')

@section('header-actions')
    @auth
        <a href="{{ route('portal.dashboard') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary-container px-4 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span>Ir al portal</span>
            <span class="material-symbols-outlined text-lg" aria-hidden="true">space_dashboard</span>
        </a>
    @else
        <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span>Iniciar sesión</span>
            <span class="material-symbols-outlined text-lg" aria-hidden="true">login</span>
        </a>
    @endauth
@endsection

@section('content')
    <section class="grid min-h-[60vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="flex w-full max-w-xl flex-col items-center gap-5 rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-6 text-center shadow-sm sm:p-10">
            <span class="grid size-16 place-items-center rounded-full bg-surface-container text-primary">
                @yield('icono')
            </span>
            <p class="text-sm font-bold uppercase tracking-widest text-secondary">Error @yield('codigo')</p>
            <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">@yield('titulo-error')</h1>
            <p class="max-w-md leading-7 text-on-surface-variant">@yield('mensaje-error')</p>
            <div class="flex flex-wrap justify-center gap-3">
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-outline-variant px-5 py-2.5 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Volver al inicio
                </a>
            </div>
        </div>
    </section>
@endsection
