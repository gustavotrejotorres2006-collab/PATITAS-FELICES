{{--
    Paginación del proyecto: sustituye la vista de Laravel, cuyos grises eran casi
    ilegibles en tema oscuro. Usa los tokens de color y botones en píldora.
--}}
@php
    $claseBase = 'inline-flex min-h-11 min-w-11 items-center justify-center rounded-full border px-4 text-sm font-semibold';
    $claseEnlace = $claseBase.' border-outline-variant text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary';
    $claseInactivo = $claseBase.' cursor-not-allowed border-outline-variant/60 text-on-surface-variant';
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}">
        <div class="flex items-center justify-between gap-2 sm:hidden">
            @if ($paginator->onFirstPage())
                <span class="{{ $claseInactivo }}">{!! __('pagination.previous') !!}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $claseEnlace }}">{!! __('pagination.previous') !!}</a>
            @endif
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $claseEnlace }}">{!! __('pagination.next') !!}</a>
            @else
                <span class="{{ $claseInactivo }}">{!! __('pagination.next') !!}</span>
            @endif
        </div>

        <div class="hidden flex-wrap items-center justify-between gap-3 sm:flex">
            <p class="text-sm text-on-surface-variant">
                {!! __('Showing') !!}
                @if ($paginator->firstItem())
                    <span class="font-semibold text-on-surface">{{ $paginator->firstItem() }}</span>
                    {!! __('to') !!}
                    <span class="font-semibold text-on-surface">{{ $paginator->lastItem() }}</span>
                @else
                    {{ $paginator->count() }}
                @endif
                {!! __('of') !!}
                <span class="font-semibold text-on-surface">{{ $paginator->total() }}</span>
                {!! __('results') !!}
            </p>

            <div class="flex flex-wrap items-center gap-1 rtl:flex-row-reverse">
                @if ($paginator->onFirstPage())
                    <span aria-disabled="true" aria-label="{{ __('pagination.previous') }}" class="{{ $claseInactivo }}">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_back</span>
                    </span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous') }}" class="{{ $claseEnlace }}">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_back</span>
                    </a>
                @endif

                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span aria-disabled="true" class="px-2 text-sm text-on-surface-variant">{{ $element }}</span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="{{ $claseBase }} border-primary-container bg-primary-container text-on-primary">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}" class="{{ $claseEnlace }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach

                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next') }}" class="{{ $claseEnlace }}">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    </a>
                @else
                    <span aria-disabled="true" aria-label="{{ __('pagination.next') }}" class="{{ $claseInactivo }}">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    </span>
                @endif
            </div>
        </div>
    </nav>
@endif
