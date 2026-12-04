{{-- Opciones de productos para los selects de insumos al cerrar una cirugía. Se renderiza una sola vez por página y se reutiliza en cada select. --}}
@foreach ($productos as $product)
    <option value="{{ $product->id }}">{{ $product->nombre }} ({{ $product->unidad_base }})</option>
@endforeach
