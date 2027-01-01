{{-- Signed-in example link on the API help pages; the caller passes the full href and the label. --}}
@props(['href'])
<a href="{{ $href }}" class="inline-flex items-center px-3 py-1.5 border border-primary-300 rounded text-xs font-medium text-primary-700 bg-(--surface-card) dark:bg-(--surface-card-dark) hover:bg-primary-50 dark:text-primary-400 dark:border-primary-600 dark:hover:bg-(--public-surface-hover-dark) focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 dark:bg-(--surface-panel-alt-dark) dark:text-primary-400 dark:border-primary-600 dark:hover:bg-(--public-surface-hover-dark)">
    <i class="fa fa-external-link-alt mr-1"></i>
    <code class="text-primary-700 dark:text-primary-400">{{ $slot }}</code>
</a>
