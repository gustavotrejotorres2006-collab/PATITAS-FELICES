{{--
    Barra inferior flotante «liquid glass» del móvil (oculta desde `md`).

    La pestaña de la página actual se expande con su etiqueta; al pulsar otra, la
    animación acompaña el cambio de página (`navLiquido` en resources/js/navegacion.js).

    Props:
    - enlaces: accesos principales (route, label, corto, icon, active).
    - etiqueta: nombre accesible del <nav>.
    Slot: botón redondo a la derecha (carrito del cliente o «Menú» del personal).
--}}
@props([
    'enlaces' => [],
    'etiqueta',
])

<div x-data="navLiquido" data-vt="barra" class="fixed inset-x-0 bottom-6 z-50 flex items-center justify-center gap-3 px-4 pb-[env(safe-area-inset-bottom)] md:hidden">
    @if (count($enlaces) > 0)
        <nav aria-label="{{ $etiqueta }}" class="nav-liquido-vidrio min-w-0 rounded-full p-1.5">
            <ul class="flex items-center gap-1">
                @foreach ($enlaces as $enlace)
                    <li>
                        <a
                            href="{{ route($enlace['route']) }}"
                            @if ($enlace['active']) aria-current="page" @endif
                            aria-label="{{ $enlace['label'] }}"
                            x-on:click="ir"
                            class="nav-liquido-tab focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
                        >
                            <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $enlace['icon'] }}</span>
                            <span class="nav-liquido-etiqueta" aria-hidden="true"><span>{{ $enlace['corto'] }}</span></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif
    {{ $slot }}
</div>
