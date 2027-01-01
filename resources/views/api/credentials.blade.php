{{-- API credentials box on the API help pages; $param is the key query parameter (apikey on v1, api_token on v2). --}}
<div class="surface-panel-alt rounded-lg p-6 mb-6 border">
    <h4 class="text-lg font-semibold mb-3 text-gray-900 dark:text-gray-100 dark:text-white flex items-center">
        <i class="fa fa-key mr-2 text-gray-600 dark:text-gray-400"></i>Your API Credentials
    </h4>
    <div class="flex rounded-md shadow-sm" x-data="copyToClipboard()">
        <x-input type="text" class="min-w-0 flex-1 rounded-l-md border-gray-300 dark:border-gray-600 font-mono text-sm focus:border-primary-500 focus:ring-primary-500 dark:bg-(--surface-panel-alt-dark) dark:border-gray-500 dark:text-white" value="{{ $param }}={{ auth()->user()->api_token }}" readonly id="apikeyInput" />
        <button class="inline-flex items-center px-4 py-2 border border-l-0 border-gray-300 dark:border-gray-600 rounded-r-md bg-(--surface-card) dark:bg-(--surface-panel-alt-dark) text-gray-700 dark:text-gray-200 hover:bg-(--public-surface-hover) dark:hover:bg-(--public-surface-hover-dark) focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 dark:border-gray-500" type="button" @click="copy('apikeyInput')" title="Copy to clipboard" :class="copied ? 'text-green-600' : ''">
            <i class="fa" :class="copied ? 'fa-check' : 'fa-copy'"></i>
        </button>
    </div>
</div>
