{{--
    Categorías como píldoras: un enlace por opción que conserva el resto de la
    consulta y vuelve a la primera página. Funciona sin JavaScript.

    Props:
    - campo: parámetro de la consulta.
    - opciones: [valor => etiqueta].
    - conteos: [valor => número de registros]. Si se pasa, solo se ofrecen las opciones
      con registros (y la elegida), de la más usada a la menos.
    - etiqueta: nombre accesible del grupo.
    - todas: texto de la opción sin filtro.
--}}
@props([
    'campo',
    'opciones',
    'etiqueta',
    'conteos' => null,
    'todas' => 'Todas',
])
@php
    $actual = (string) request()->query($campo, '');
    $lista = collect($opciones);

    if ($conteos !== null) {
        $conteos = collect($conteos);
        $lista = $lista
            ->filter(fn ($texto, $valor): bool => (int) $conteos->get($valor, 0) > 0 || (string) $valor === $actual)
            ->sortBy(fn ($texto, $valor): int => -(int) $conteos->get($valor, 0));
    }

    $enlace = fn (string $valor, string $texto, ?int $conteo): array => [
        'texto' => $texto,
        'url' => request()->fullUrlWithQuery([$campo => $valor === '' ? null : $valor, 'page' => null]),
        'elegida' => $actual === $valor,
        'conteo' => $conteo,
    ];
    $enlaces = [
        $enlace('', $todas, null),
        ...$lista->map(fn ($texto, $valor): array => $enlace((string) $valor, $texto, $conteos === null ? null : (int) $conteos->get($valor, 0)))->values()->all(),
    ];
@endphp

<x-pildoras-plegables :enlaces="$enlaces" :etiqueta="$etiqueta" {{ $attributes }} />
