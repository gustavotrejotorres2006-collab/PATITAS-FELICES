{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach (array_keys($paginas) as $ruta)
    <url><loc>{{ route($ruta) }}</loc></url>
@endforeach
</urlset>
