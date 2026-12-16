@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex items-center justify-center gap-1 text-base">
        {{-- Previous Page Link --}}
        @if ($paginator->onFirstPage())
            <span class="inline-flex h-8 min-w-8 items-center justify-center px-2 text-ink-300" aria-disabled="true" aria-label="{{ __('pagination.previous') }}">
                <span aria-hidden="true">&lt;</span>
            </span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex h-8 min-w-8 items-center justify-center px-2 text-ink-500 transition hover:text-penro-900" aria-label="{{ __('pagination.previous') }}">&lt;</a>
        @endif

        {{-- Pagination Elements --}}
        @foreach ($elements as $element)
            {{-- "Three Dots" Separator --}}
            @if (is_string($element))
                <span class="inline-flex h-8 min-w-8 items-center justify-center px-2 text-ink-400" aria-disabled="true">{{ $element }}</span>
            @endif

            {{-- Array Of Links --}}
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="inline-flex h-8 min-w-8 items-center justify-center px-2 font-semibold text-penro-900" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="inline-flex h-8 min-w-8 items-center justify-center px-2 text-ink-500 transition hover:text-penro-900" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        {{-- Next Page Link --}}
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex h-8 min-w-8 items-center justify-center px-2 text-ink-500 transition hover:text-penro-900" aria-label="{{ __('pagination.next') }}">&gt;</a>
        @else
            <span class="inline-flex h-8 min-w-8 items-center justify-center px-2 text-ink-300" aria-disabled="true" aria-label="{{ __('pagination.next') }}">
                <span aria-hidden="true">&gt;</span>
            </span>
        @endif
    </nav>
@endif

