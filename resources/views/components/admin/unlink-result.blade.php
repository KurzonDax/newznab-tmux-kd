{{-- Result panel for the admin "remove from releases" pages (AniDB, TV shows). --}}
@props([
    'success' => false,
    'successTitle',
    'listUrl',
    'listLabel',
    'detailUrl' => null,
    'detailLabel' => null,
])

<div class="p-6">
    @if($success)
        <div class="bg-green-50 dark:bg-green-900 border-l-4 border-green-500 dark:border-green-600 p-4 rounded mb-6">
            <div class="flex">
                <div class="shrink-0">
                    <i class="fas fa-check-circle text-green-600 dark:text-green-400 text-xl"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-green-800 dark:text-green-200">
                        {{ $successTitle }}
                    </h3>
                    <div class="mt-2 text-sm text-green-700 dark:text-green-300">
                        <p>{{ $message }}</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg p-6">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-gray-200 mb-4">
                What was removed?
            </h3>
            <ul class="space-y-2 text-gray-600 dark:text-gray-400">
                {{ $removed }}
            </ul>
        </div>
    @else
        <div class="bg-red-50 dark:bg-red-900 border-l-4 border-red-500 dark:border-red-600 p-4 rounded mb-6">
            <div class="flex">
                <div class="shrink-0">
                    <i class="fas fa-exclamation-circle text-red-600 dark:text-red-400 text-xl"></i>
                </div>
                <div class="ml-3">
                    <h3 class="text-sm font-medium text-red-800 dark:text-red-200">
                        Operation Failed
                    </h3>
                    <div class="mt-2 text-sm text-red-700 dark:text-red-300">
                        <p>{{ $failure }}</p>
                        <ul class="list-disc list-inside mt-2 space-y-1">
                            {{ $reasons }}
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Info Box -->
    <div class="mt-6 bg-primary-50 dark:bg-primary-900 border-l-4 border-primary-500 dark:border-primary-600 p-4 rounded">
        <div class="flex">
            <div class="shrink-0">
                <i class="fas fa-info-circle text-primary-600 dark:text-primary-400"></i>
            </div>
            <div class="ml-3">
                <h3 class="text-sm font-medium text-primary-800 dark:text-primary-200">
                    About This Operation
                </h3>
                <div class="mt-2 text-sm text-primary-700 dark:text-primary-300">
                    <p>{{ $about }}</p>
                    <ul class="list-disc list-inside mt-2 space-y-1">
                        {{ $uses }}
                    </ul>
                    <p class="mt-2"><strong>Note:</strong> {{ $note }}</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Action Buttons -->
    <div class="mt-6 flex items-center justify-between border-t border-gray-200 dark:border-gray-700 pt-6">
        <x-button-link href="{{ $listUrl }}" icon="fas fa-list">{{ $listLabel }}</x-button-link>
        @if($detailUrl)
            <x-button-link href="{{ $detailUrl }}" variant="secondary" icon="fas fa-eye">{{ $detailLabel }}</x-button-link>
        @endif
    </div>
</div>
