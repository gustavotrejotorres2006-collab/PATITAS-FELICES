{{--
    Lista de errores de validación de una bolsa (`role="alert"`).

    - `bag`: nombre de la bolsa de errores (`default` por omisión). Útil en
      páginas con varios formularios que validan con `validateWithBag()` o
      `$errorBag` en su Form Request.
    - `excepto`: campos cuyos errores ya se muestran junto a su control y
      no deben repetirse en la lista.
    No se renderiza nada si no queda ningún error. Las clases adicionales
    (por ejemplo, un margen) se añaden con `class`.
--}}
@props([
    'bag' => 'default',
    'excepto' => [],
])
@php
    $mensajesDeError = collect(($errors ?? new \Illuminate\Support\ViewErrorBag)->getBag($bag)->messages())
        ->except($excepto)
        ->flatten();
@endphp
@if ($mensajesDeError->isNotEmpty())
    <div role="alert" {{ $attributes->class('rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container') }}>
        <ul class="list-inside list-disc">
            @foreach ($mensajesDeError as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
