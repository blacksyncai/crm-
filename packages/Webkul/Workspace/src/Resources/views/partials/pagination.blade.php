@if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $paginator->lastPage() > 1)
    <div class="ws-pagination">
        <span>@lang('workspace::app.common.page-of', ['page' => $paginator->currentPage(), 'pages' => $paginator->lastPage()]) · {{ number_format($paginator->total()) }}</span>
        <div class="ws-btn-group">
            <a class="ws-btn is-sm" href="{{ $paginator->previousPageUrl() ?? '#' }}" @if ($paginator->onFirstPage()) aria-disabled="true" style="pointer-events: none; opacity: .5;" @endif>
                @include('workspace::partials.icon', ['name' => 'chevron-left', 'size' => 14]) @lang('workspace::app.common.previous')
            </a>
            <a class="ws-btn is-sm" href="{{ $paginator->nextPageUrl() ?? '#' }}" @if (! $paginator->hasMorePages()) aria-disabled="true" style="pointer-events: none; opacity: .5;" @endif>
                @lang('workspace::app.common.next') @include('workspace::partials.icon', ['name' => 'chevron-right', 'size' => 14])
            </a>
        </div>
    </div>
@endif
