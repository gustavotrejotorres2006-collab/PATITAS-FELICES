{{-- Fragmento que pide resources/js/asistente.js: sugerencias y una <template> por respuesta. --}}
<div>
    <ul aria-label="Preguntas sugeridas" class="flex w-max gap-1.5 p-1">
        @foreach ($preguntas as $entrada)
            @if ($entrada['sugerida'])
                <li>
                    <button type="button" data-tema="{{ $entrada['id'] }}" class="min-h-9 whitespace-nowrap rounded-full border border-outline-variant px-3 text-[13px] font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">{{ $entrada['pregunta'] }}</button>
                </li>
            @endif
        @endforeach
    </ul>

    @foreach ($respuestas as $entrada)
        <template data-tema="{{ $entrada['id'] }}" data-peso="{{ $entrada['peso'] }}" data-claves="{{ implode('|', $entrada['claves']) }}">
            <div class="asistente-fila">
                <x-marca.soporte class="size-8" />
                <div class="asistente-burbuja">
                    @foreach ($entrada['lineas'] as $linea)
                        <p @class(['mt-2' => ! $loop->first])>{{ $linea }}</p>
                    @endforeach
                    @if ($entrada['enlaces'] !== [])
                        <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                            @foreach ($entrada['enlaces'] as $enlace)
                                <a href="{{ $enlace['url'] }}" class="inline-flex min-h-9 items-center font-bold text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">{{ $enlace['texto'] }}</a>
                            @endforeach
                        </p>
                    @endif
                </div>
            </div>
        </template>
    @endforeach
</div>
