{{--
    Barra de pasos de un formulario guiado (`asistentePasos`), solo desde `lg`.

    Props:
    - pasos: lista de [título, selector del valor elegido|null].
--}}
@props(['pasos'])

<div data-asistente hidden {{ $attributes->class('hidden lg:block') }}>
    <ol aria-label="Pasos" class="flex gap-2">
        @foreach ($pasos as [$titulo, $valor])
            <li class="min-w-0 flex-1">
                <button type="button" data-ir="{{ $loop->iteration }}" x-on:click="ir" class="flex h-full w-full min-w-0 flex-col items-start gap-1 rounded-2xl border border-outline-variant/60 px-3 py-2 text-left text-sm text-primary transition-colors enabled:hover:bg-surface-container-low disabled:cursor-not-allowed disabled:opacity-60 aria-[current=step]:border-primary aria-[current=step]:bg-surface-container-low">
                    <span class="font-bold">{{ $loop->iteration }}. {{ $titulo }}</span>
                    @if ($valor)
                        <span data-valor-de="{{ $valor }}" class="line-clamp-2 text-xs text-on-surface-variant empty:hidden"></span>
                    @endif
                </button>
            </li>
        @endforeach
    </ol>
</div>
