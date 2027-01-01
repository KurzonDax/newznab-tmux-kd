{{-- Validation error summary on the auth pages. $heading is optional; without it the list has no heading line and no top margin. --}}
@php($heading = $heading ?? null)
@if(isset($errors) && $errors->any())
    <div class="mb-4 p-4 rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-700">
        <div class="flex items-start">
            <i class="fas fa-exclamation-circle text-red-600 dark:text-red-400 mr-3 mt-0.5"></i>
            <div class="flex-1">
                @if($heading !== null)
                    <p class="text-sm font-medium text-red-800 dark:text-red-200">{{ $heading }}</p>
                @endif
                <ul class="{{ $heading !== null ? 'mt-2 ' : '' }}text-sm text-red-700 dark:text-red-300 list-disc list-inside">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif
