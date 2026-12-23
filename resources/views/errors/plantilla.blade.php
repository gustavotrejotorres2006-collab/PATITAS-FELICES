{{--
    Plantilla común de las páginas de error 403, 404, 419 y 429.

    Puede renderizarse fuera del grupo de middleware `web`, sin sesión. Las
    direcciones inexistentes sí la cargan (`Route::fallback` en routes/web.php). Sin sesión no consulta la
    base de datos: `@auth` solo lee el guard. Con sesión, el destino del botón
    sale de `portalHomeRouteName()`, que lee la relación `role` del usuario: es
    una sola consulta (Eloquent conserva la relación en memoria) y se acepta
    para que un cliente vaya a «Mi cuenta» y el personal a su inicio del portal.
    Si la ruta no existe (o la consulta falla), se usa `portal.dashboard`.

    Secciones que define cada página: `title`, `codigo`, `icono` (un <x-marca.icono>), `titulo-error` y `mensaje-error`.
--}}
@extends('layouts.public')

{{-- Con sesión, el botón «Ir a mi cuenta» / «Ir al portal» de esta página sustituye al acceso del layout. --}}
@auth
    @section('sin-acceso', '1')
@endauth

{{-- La cabecera ya trae su botón de acceso: se omite el del layout para no repetirlo. --}}
@section('sin-acceso-cabecera', '1')

@section('header-actions')
    @auth
        @php
            try {
                $rutaInicioCuenta = auth()->user()->portalHomeRouteName();
            } catch (\Throwable) {
                $rutaInicioCuenta = 'portal.dashboard';
            }
            $rutaInicioCuenta = Route::has($rutaInicioCuenta) ? $rutaInicioCuenta : 'portal.dashboard';
            $esCuentaCliente = $rutaInicioCuenta === 'cliente.inicio';
        @endphp
        <a href="{{ route($rutaInicioCuenta) }}" class="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-full bg-primary-container px-3 sm:px-4 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span class="sr-only sm:not-sr-only">{{ $esCuentaCliente ? 'Ir a mi cuenta' : 'Ir al portal' }}</span>
            <x-marca.icono nombre="space_dashboard" class="text-lg" />
        </a>
    @else
        <a href="{{ route('login') }}" class="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-full border border-outline-variant px-3 sm:px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span class="sr-only sm:not-sr-only">Iniciar sesión</span>
            <x-marca.icono nombre="login" class="text-lg" />
        </a>
    @endauth
@endsection

@section('content')
    <section class="grid min-h-[60vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="tarjeta-bento flex w-full max-w-xl flex-col items-center gap-5 p-6 text-center sm:p-10">
            <span class="flex items-end justify-center gap-3 text-[6rem]">
                <x-marca.asomados />
                <span class="grid size-12 place-items-center rounded-full bg-surface-container text-primary">@yield('icono')</span>
            </span>
            <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">@yield('titulo-error')</h1>
            <p class="max-w-md leading-7 text-on-surface-variant">@yield('mensaje-error')</p>
            <p class="text-sm text-on-surface-variant">Código de error: <span class="font-semibold tabular-nums">@yield('codigo')</span></p>
            <div class="flex flex-wrap justify-center gap-3">
                <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-outline-variant px-5 py-2.5 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    Volver al inicio
                </a>
            </div>
        </div>
    </section>
@endsection
