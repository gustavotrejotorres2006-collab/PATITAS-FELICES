{{--
    Formulario compartido de alta y edición de servicios.
    Recibe `$categorias` (activas y, en la edición, la actual aunque esté
    inactiva) y, en la edición, `$servicio`.
--}}
@php
    $claseCampo = 'min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    $categoriaSeleccionada = (string) old('categoria_id', $servicio->categoria_id ?? '');
@endphp
<div class="flex flex-col gap-5">
    <div class="grid gap-5 sm:grid-cols-2">
        <div class="flex flex-col gap-2">
            <label for="codigo" class="text-sm font-semibold text-primary">Código <span aria-hidden="true">*</span></label>
            <input id="codigo" name="codigo" value="{{ old('codigo', $servicio->codigo ?? '') }}" maxlength="50" required class="{{ $claseCampo }}" @error('codigo') aria-invalid="true" aria-describedby="codigo-error" @enderror>
            @error('codigo') <p id="codigo-error" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="nombre" class="text-sm font-semibold text-primary">Nombre <span aria-hidden="true">*</span></label>
            <input id="nombre" name="nombre" value="{{ old('nombre', $servicio->nombre ?? '') }}" maxlength="255" required class="{{ $claseCampo }}" @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror>
            @error('nombre') <p id="nombre-error" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
    </div>
    <div class="flex flex-col gap-2">
        <label for="categoria_id" class="text-sm font-semibold text-primary">Categoría</label>
        <select id="categoria_id" name="categoria_id" class="{{ $claseCampo }}" @error('categoria_id') aria-invalid="true" aria-describedby="categoria_id-ayuda categoria_id-error" @else aria-describedby="categoria_id-ayuda" @enderror>
            <option value="">Sin categoría</option>
            @foreach ($categorias as $categoria)
                <option value="{{ $categoria->id }}" @selected($categoriaSeleccionada === (string) $categoria->id)>{{ $categoria->nombre }}{{ $categoria->esQuirurgica() ? ' (Quirúrgica: se programa en quirófano, no en la agenda)' : '' }}{{ $categoria->activo ? '' : ' (inactiva)' }}</option>
            @endforeach
        </select>
        <p id="categoria_id-ayuda" class="text-sm text-on-surface-variant">Los servicios de una categoría quirúrgica se programan en quirófano, no en la agenda.</p>
        @error('categoria_id') <p id="categoria_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    <div class="grid gap-5 sm:grid-cols-2">
        <div class="flex flex-col gap-2">
            <label for="duracion_minutos" class="text-sm font-semibold text-primary">Duración (minutos) <span aria-hidden="true">*</span></label>
            <input id="duracion_minutos" name="duracion_minutos" type="number" min="5" max="480" step="5" value="{{ old('duracion_minutos', $servicio->duracion_minutos ?? 30) }}" required class="{{ $claseCampo }}" @error('duracion_minutos') aria-invalid="true" aria-describedby="duracion_minutos-error" @enderror>
            @error('duracion_minutos') <p id="duracion_minutos-error" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
        <div class="flex flex-col gap-2">
            <label for="precio" class="text-sm font-semibold text-primary">Precio <span aria-hidden="true">*</span></label>
            <input id="precio" name="precio" type="number" min="0" max="99999999.99" step="0.01" value="{{ old('precio', $servicio->precio ?? '') }}" required class="{{ $claseCampo }}" @error('precio') aria-invalid="true" aria-describedby="precio-error" @enderror>
            @error('precio') <p id="precio-error" class="text-sm text-error">{{ $message }}</p> @enderror
        </div>
    </div>
    <div class="flex flex-col gap-2">
        <label for="descripcion" class="text-sm font-semibold text-primary">Descripción</label>
        <textarea id="descripcion" name="descripcion" rows="4" maxlength="2000" class="rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30">{{ old('descripcion', $servicio->descripcion ?? '') }}</textarea>
        @error('descripcion') <p class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    @if (isset($servicio))
        <p class="text-sm text-on-surface-variant">Cambiar el precio o la duración solo afecta a las citas nuevas: las citas registradas conservan sus valores.</p>
        <label class="flex min-h-11 items-center gap-3 text-sm font-semibold text-primary">
            <input type="hidden" name="activo" value="0">
            <input type="checkbox" name="activo" value="1" @checked((bool) old('activo', $servicio->activo)) class="size-4 accent-primary">
            Servicio activo (los servicios inactivos no se ofrecen en la agenda)
        </label>
    @endif
</div>
