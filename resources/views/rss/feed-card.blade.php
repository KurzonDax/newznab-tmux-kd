{{-- One feed on the RSS help page: $icon (full icon class), $title, $url, $inputId and an optional $note. --}}
<div class="p-4">
    <div class="flex justify-between items-center mb-3">
        <strong class="text-gray-900 dark:text-gray-100 dark:text-white flex items-center">
            <i class="{{ $icon }}"></i>{{ $title }}
        </strong>
        <x-button-link href="{{ $url }}" variant="secondary" size="sm" target="_blank" icon="fas fa-up-right-from-square">Open Feed</x-button-link>
    </div>
    <div class="flex rounded-md shadow-sm" x-data="copyToClipboard">
        <input type="text" class="flex-1 rounded-l-md border-gray-300 dark:border-gray-600 font-mono text-xs focus:border-primary-500 focus:ring-primary-500 dark:bg-(--surface-panel-alt-dark) dark:border-gray-600 dark:text-white" value="{{ $url }}" readonly id="{{ $inputId }}">
        <button class="inline-flex items-center px-3 py-2 border border-l-0 border-gray-300 dark:border-gray-600 rounded-r-md bg-(--surface-card) dark:bg-(--surface-panel-alt-dark) text-gray-700 dark:text-gray-200 hover:bg-(--public-surface-hover) dark:hover:bg-(--public-surface-hover-dark) focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 dark:border-gray-500" type="button" @click="copy('{{ $inputId }}')">
            <i class="fa" :class="copied ? 'fa-check' : 'fa-copy'"></i>
        </button>
    </div>
    @if(! empty($note))
        <small class="text-gray-500 text-xs mt-2 block dark:text-gray-400">{{ $note }}</small>
    @endif
</div>
