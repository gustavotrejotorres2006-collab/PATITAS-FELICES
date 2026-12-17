{{--
    Filtro de lista desplegable de x-buscador, con la opción «sin filtro».

    Props: campo (parámetro de la consulta), etiqueta, opciones [valor => texto] y todas.
--}}
@props([
    'campo',
    'etiqueta',
    'opciones',
    'todas' => 'Todos',
])

<x-campo-filtro :para="'filtro-'.$campo" :etiqueta="$etiqueta">
    <select id="filtro-{{ $campo }}" name="{{ $campo }}" @if (count($opciones) > 15) data-buscable @endif class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
        <option value="">{{ $todas }}</option>
        @foreach ($opciones as $valor => $texto)
            <option value="{{ $valor }}" @selected((string) request()->query($campo) === (string) $valor)>{{ $texto }}</option>
        @endforeach
    </select>
</x-campo-filtro>
