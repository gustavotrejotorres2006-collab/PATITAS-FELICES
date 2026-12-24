{{--
    Layout del portal de clientes (/mi-cuenta), con la misma estructura del portal
    del personal (layouts/portal.blade.php).

    - Escritorio (desde `md`): sidebar flotante colapsable, cabecera sticky con el
      título de la página y sus acciones, y contenido sobre el lienzo gris.
    - Móvil: cabecera compacta con la marca y la cuenta, y la barra inferior
      flotante con las secciones y el carrito.
    - Avisos: `session('success')` y los errores salen en <x-avisos>, flotante. Además
      se listan los errores de validación sobre el contenido. Las vistas con
      errores junto a cada campo redefinen la sección `alertas` para no
      repetirlos.
    - Pie con los datos de contacto de la clínica.

    Secciones: `title`, `page-heading` (título de la página: en escritorio se ve en
    la cabecera y en móvil al inicio del contenido; sin él, la cabecera muestra un
    enlace de regreso a la sección actual y la vista pone su propio <h1>),
    `header-actions` (opcional), `alertas` (opcional) y `content`.
--}}
@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
    $cuentaCliente = auth()->user();
    $inicialCuenta = str($cuentaCliente?->name ?? '')->substr(0, 1)->upper();
    $claseOpcionCuenta = 'flex min-h-12 items-center gap-3 rounded-xl px-2 py-1.5 transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-secondary';
    $claseIconoCuenta = 'grid size-9 shrink-0 place-items-center rounded-full bg-surface-container text-on-surface';
    $totalCarrito = is_array(session('carrito')) ? count(session('carrito')) : 0;
    $enlacesCliente = app(\App\Services\NavegacionService::class)->enlacesCliente();
    $seccionActual = collect($enlacesCliente)->firstWhere('active', true);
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
        {{-- Estado del sidebar (expandido o colapsado) antes de pintar, como en el portal. --}}
        <script nonce="{{ Vite::cspNonce() }}">
            try {
                document.documentElement.dataset.sidebar = localStorage.getItem('portal-sidebar') === 'colapsado' ? 'colapsado' : 'expandido';
            } catch (error) {
                document.documentElement.dataset.sidebar = 'expandido';
            }
        </script>
        @include('layouts.partials.movimiento-head')
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/theme.js'])
        @stack('head')
    </head>
    <body class="min-h-screen bg-lienzo font-sans text-on-surface antialiased">
        <a href="#contenido" data-oculto-por-preloader class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-surface-container-lowest focus:px-4 focus:py-3 focus:text-primary focus:shadow-lg">
            Saltar al contenido
        </a>

        @include('layouts.partials.preloader', ['subtitulo' => 'Portal de clientes'])

        {{-- Lo que tapa el preloader: queda inerte mientras se ve (movimiento-portal.js). --}}
        <div data-oculto-por-preloader>
            <x-sidebar-flotante
                :enlaces="$enlacesCliente"
                :inicio="route('cliente.inicio')"
                subtitulo="Portal de clientes"
                etiqueta="Secciones de mi cuenta"
            >
                <x-slot:pie>
                    <a
                        href="{{ route('home') }}"
                        data-etiqueta="Ir al sitio público"
                        x-on:mouseenter="mostrarEtiqueta"
                        x-on:mouseleave="ocultarEtiqueta"
                        x-on:focus="mostrarEtiqueta"
                        x-on:blur="ocultarEtiqueta"
                        class="portal-item"
                    >
                        <x-marca.icono nombre="open_in_new" class="shrink-0 text-[22px]" />
                        <span class="portal-item__texto">Ir al sitio público</span>
                    </a>
                    @auth
                        <button
                            type="button"
                            popovertarget="menu-cuenta"
                            data-etiqueta="{{ $cuentaCliente->name }}"
                            x-on:mouseenter="mostrarEtiqueta"
                            x-on:mouseleave="ocultarEtiqueta"
                            x-on:focus="mostrarEtiqueta"
                            x-on:blur="ocultarEtiqueta"
                            class="portal-item w-full cursor-pointer text-left"
                        >
                            <span class="grid size-[22px] shrink-0 place-items-center rounded-full bg-secondary-container text-xs font-bold text-on-secondary-container" aria-hidden="true">{{ $inicialCuenta }}</span>
                            <span class="portal-item__texto min-w-0 flex-1 leading-tight">
                                <span class="block truncate text-sm font-semibold">{{ $cuentaCliente->name }}</span>
                                <span class="block truncate text-xs font-normal text-on-surface-variant">Cuenta de cliente</span>
                            </span>
                        </button>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="submit"
                                data-etiqueta="Cerrar sesión"
                                x-on:mouseenter="mostrarEtiqueta"
                                x-on:mouseleave="ocultarEtiqueta"
                                x-on:focus="mostrarEtiqueta"
                                x-on:blur="ocultarEtiqueta"
                                class="portal-item hover:bg-error-container hover:text-on-error-container"
                            >
                                <x-marca.icono nombre="logout" class="shrink-0 text-[22px]" />
                                <span class="portal-item__texto">Cerrar sesión</span>
                            </button>
                        </form>
                    @endauth
                </x-slot:pie>
            </x-sidebar-flotante>

            <div class="portal-contenido flex min-h-screen min-w-0 flex-col">
                <header data-vt="cabecera" class="sticky top-0 z-30 border-b border-tarjeta-borde bg-lienzo/85 backdrop-blur-md">
                    <div class="flex min-h-16 flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6 lg:px-8 xl:flex-nowrap">
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <a href="{{ route('cliente.inicio') }}" class="flex min-w-0 items-center gap-3 rounded-lg text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary md:hidden">
                                <x-marca.logo class="size-10 shrink-0" />
                                <span class="min-w-0 leading-tight">
                                    <span class="block truncate text-base font-bold tracking-tight">{{ $nombreClinica }}</span>
                                    <span class="block truncate text-xs font-medium text-on-surface-variant">Mi cuenta</span>
                                </span>
                            </a>
                            <div class="hidden min-w-0 md:block">
                                @hasSection('page-heading')
                                    {{-- Copia visual del <h1> del contenido, que en escritorio queda solo para lectores de pantalla. --}}
                                    <p class="text-balance break-words text-xl leading-snug font-bold tracking-tight text-primary" aria-hidden="true">@yield('page-heading')</p>
                                @elseif ($seccionActual)
                                    <a href="{{ route($seccionActual['route']) }}" class="inline-flex min-h-10 items-center gap-1.5 rounded-full pr-3 pl-1.5 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                        <x-marca.icono nombre="arrow_back" class="text-xl" />
                                        {{ $seccionActual['label'] }}
                                    </a>
                                @endif
                            </div>
                        </div>
                        <x-theme-toggle />
                        @auth
                            {{-- En escritorio la cuenta vive en el sidebar; en móvil queda en la cabecera. --}}
                            <div class="flex shrink-0 items-center gap-2 md:hidden">
                                <button type="button" popovertarget="menu-cuenta" aria-label="Menú de tu cuenta" class="grid size-9 shrink-0 cursor-pointer place-items-center rounded-full bg-secondary-container text-sm font-bold text-on-secondary-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                    {{ $inicialCuenta }}
                                </button>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" aria-label="Salir (cerrar sesión)" class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-2.5 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-error-container hover:text-on-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                        <x-marca.icono nombre="logout" class="text-lg" />
                                        <span class="sr-only sm:not-sr-only">Salir</span>
                                    </button>
                                </form>
                            </div>
                        @endauth
                        @hasSection('header-actions')
                            <div class="flex w-full flex-wrap items-center gap-3 md:w-auto md:shrink-0">
                                @yield('header-actions')
                            </div>
                        @endif
                    </div>
                </header>

                {{--
                    El espacio inferior en móvil reserva la altura de la barra flotante. `x-cascada`
                    hace entrar escalonadas las tarjetas [data-bento-card] de la vista (movimiento-portal.js).
                --}}
                <main id="contenido" x-data x-cascada class="min-w-0 flex-1 px-4 pt-6 pb-28 sm:px-6 sm:pt-8 md:pb-12 lg:px-8">
                    <div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
                        @hasSection('page-heading')
                            <h1 class="text-balance break-words text-3xl font-bold tracking-tight text-primary md:sr-only">@yield('page-heading')</h1>
                        @endif

                        {{-- `@hasSection` sería falso si la sección queda vacía y repetiría los errores de cada campo. --}}
                        @if (array_key_exists('alertas', $__env->getSections()))
                            @yield('alertas')
                        @else
                            <x-alerta-errores />
                        @endif

                        @yield('content')
                    </div>
                </main>

                <footer class="border-t border-tarjeta-borde pb-44 md:pb-20">
                    <div class="px-4 sm:px-6 lg:px-8">
                        <div class="mx-auto flex max-w-7xl flex-col gap-6 py-8 text-sm text-on-surface-variant">
                            @include('layouts.partials.contacto-clinica')
                            <div class="flex flex-col gap-2 border-t border-outline-variant/40 pt-6 sm:flex-row sm:items-center sm:justify-between">
                                <a href="{{ route('home') }}" class="rounded-md font-semibold text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary md:hidden">Ir al sitio de {{ $nombreClinica }}</a>
                                <nav aria-label="Información legal" class="flex flex-wrap gap-x-5 gap-y-2">
                                    <a href="{{ route('legal.privacidad') }}" class="rounded-md underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Aviso de privacidad</a>
                                    <a href="{{ route('legal.terminos') }}" class="rounded-md underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Términos y condiciones</a>
                                    <a href="{{ route('legal.terminos') }}#devoluciones" class="rounded-md underline-offset-4 hover:text-primary hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Política de devoluciones</a>
                                </nav>
                                <p>&copy; {{ now()->year }} {{ $nombreClinica }}.</p>
                            </div>
                        </div>
                    </div>
                </footer>
            </div>

            {{-- Sin asistente en carrito y pedidos: ahí no debe tapar los botones de pago. --}}
            @unless (request()->routeIs('cliente.carrito.*', 'cliente.pedidos.*'))
                <x-asistente posicion="bottom-28 md:bottom-6" />
            @endunless

            {{-- Panel del perfil. Usa `popover`: se cierra con clic fuera o Esc, sin JavaScript. --}}
            @auth
                <div id="menu-cuenta" popover class="fixed inset-auto top-16 right-3 m-0 md:top-auto md:right-auto md:bottom-4 md:left-4 w-[min(22rem,calc(100vw-1.5rem))] rounded-2xl border border-tarjeta-borde bg-surface-container-lowest p-3 text-on-surface shadow-2xl sm:right-6">
                                <div class="rounded-xl p-2 shadow-md ring-1 ring-outline-variant/40">
                                    <a href="{{ route('cliente.acceso.show') }}" class="{{ $claseOpcionCuenta }}">
                                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-secondary-container text-base font-bold text-on-secondary-container" aria-hidden="true">{{ $inicialCuenta }}</span>
                                        <span class="min-w-0">
                                            <span class="block truncate font-bold">{{ $cuentaCliente->name }}</span>
                                            <span class="block truncate text-xs text-on-surface-variant">{{ $cuentaCliente->email }}</span>
                                        </span>
                                    </a>
                                </div>
                                <div class="mt-3 flex flex-col gap-1">
                                    <a href="{{ route('cliente.acceso.show') }}" class="{{ $claseOpcionCuenta }}">
                                        <span class="{{ $claseIconoCuenta }}" aria-hidden="true"><x-marca.icono nombre="lock" class="text-xl" /></span>
                                        <span class="flex-1 font-semibold">Contraseña y acceso</span>
                                        <x-marca.icono nombre="arrow_forward" class="text-lg text-on-surface-variant" />
                                    </a>
                                    <a href="{{ route('home') }}" class="{{ $claseOpcionCuenta }}">
                                        <span class="{{ $claseIconoCuenta }}" aria-hidden="true"><x-marca.icono nombre="open_in_new" class="text-xl" /></span>
                                        <span class="flex-1 font-semibold">Ir al sitio público</span>
                                        <x-marca.icono nombre="arrow_forward" class="text-lg text-on-surface-variant" />
                                    </a>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit" aria-label="Salir (cerrar sesión)" class="{{ $claseOpcionCuenta }} w-full cursor-pointer text-left">
                                            <span class="{{ $claseIconoCuenta }}" aria-hidden="true"><x-marca.icono nombre="logout" class="text-xl" /></span>
                                            <span class="flex-1 font-semibold">Cerrar sesión</span>
                                        </button>
                                    </form>
                                </div>
                                <p class="mt-2 px-2 text-xs text-on-surface-variant">
                                    <a href="{{ route('legal.privacidad') }}" class="hover:underline">Privacidad</a> ·
                                    <a href="{{ route('legal.terminos') }}" class="hover:underline">Condiciones</a>
                                </p>
                            </div>
            @endauth

            <x-barra-flotante :enlaces="$enlacesCliente" etiqueta="Secciones de mi cuenta (móvil)">
                <a
                    href="{{ route('cliente.carrito.index') }}"
                    aria-label="Carrito{{ $totalCarrito > 0 ? ' ('.$totalCarrito.')' : '' }}"
                    class="nav-liquido-vidrio relative grid size-12 shrink-0 place-items-center rounded-full text-primary transition-transform duration-150 active:scale-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
                >
                    <x-marca.icono nombre="shopping_cart" class="text-2xl" />
                    @if ($totalCarrito > 0)
                        <span class="absolute -right-0.5 -top-0.5 grid min-w-5 place-items-center rounded-full bg-error px-1 text-[11px] leading-5 font-bold text-on-error" aria-hidden="true">{{ $totalCarrito }}</span>
                    @endif
                </a>
            </x-barra-flotante>
        </div>

        <x-avisos con-errores />

        @include('portal.partials.confirmacion')
    </body>
</html>
