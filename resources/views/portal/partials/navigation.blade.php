{{--
    Navegación del portal del personal según el rol del usuario autenticado.

    Los enlaces salen de NavegacionService (reflejan los middleware `role:` de
    routes/web.php). Parámetros opcionales:
    - enlaces: lista ya calculada (si no, se calcula aquí).
    - variante: `lateral` (sidebar de escritorio, por omisión) o `menu` (panel «Menú» del móvil).
--}}
@php
    $enlaces = $enlaces ?? app(\App\Services\NavegacionService::class)->navegacionPersonal(auth()->user());
@endphp

@include('layouts.partials.enlaces-navegacion', ['enlaces' => $enlaces, 'variante' => $variante ?? 'lateral'])
