{{--
    Metadatos del sitio público para buscadores, redes y herramientas de IA.

    Solo las páginas de `SitioPublicoService::paginas()` llevan URL canónica y
    Open Graph; el resto (acceso, contraseñas, errores) se marca `noindex`.
    Los datos estructurados van únicamente en la portada.
--}}
@inject('sitio', 'App\Services\SitioPublicoService')
@php
    $rutaActual = request()->route()?->getName();
    $indexable = $rutaActual !== null && array_key_exists($rutaActual, $sitio->paginas());
@endphp
@if ($indexable)
    <link rel="canonical" href="{{ route($rutaActual) }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_MX">
    <meta property="og:site_name" content="{{ $sitio->nombre() }}">
    <meta property="og:title" content="@yield('title', $sitio->nombre())">
    <meta property="og:description" content="@yield('meta-description', $sitio->descripcion())">
    <meta property="og:url" content="{{ route($rutaActual) }}">
    <meta property="og:image" content="{{ asset($sitio::IMAGEN) }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Canela y Frijol, las mascotas de {{ $sitio->nombre() }}">
    <meta name="twitter:card" content="summary_large_image">
@else
    <meta name="robots" content="noindex">
@endif
@if ($rutaActual === 'home')
    <script type="application/ld+json" nonce="{{ Vite::cspNonce() }}">{!! json_encode($sitio->datosEstructurados(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
@endif
