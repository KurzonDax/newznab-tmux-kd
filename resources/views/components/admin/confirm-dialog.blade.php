{{-- Confirmation dialog driven by the adminGroups component's handleAction() --}}
@props([
    'show',
    'hide',
    'confirm',
    'title',
    'tone' => 'red',
    'variant' => 'danger',
    'label',
])

@php
    $warningClass = [
        'orange' => 'text-sm text-orange-600 dark:text-orange-400 mb-2',
        'red' => 'text-sm text-red-600 dark:text-red-400 mb-2',
    ][$tone] ?? 'text-sm text-red-600 dark:text-red-400 mb-2';
@endphp

<div x-show="{{ $show }}"
     x-cloak
     x-transition:enter="transition ease-out duration-200"
     x-transition:enter-start="opacity-0"
     x-transition:enter-end="opacity-100"
     x-transition:leave="transition ease-in duration-150"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     class="fixed inset-0 bg-gray-600/50 overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-md bg-white dark:bg-gray-800"
         @click.outside="handleAction('{{ $hide }}')">
        <div class="mt-3">
            <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100 mb-4">{{ $title }}</h3>
            <p class="{{ $warningClass }}">
                <i class="fas fa-exclamation-triangle mr-2"></i>{{ $warning }}
            </p>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
                {{ $slot }}
            </p>
            {{ $extra ?? '' }}
            <div class="flex justify-end gap-3">
                <x-button type="button"
                        variant="muted"
                        @click="handleAction('{{ $hide }}')">
                    Cancel
                </x-button>
                <x-button type="button"
                        :variant="$variant"
                        @click="handleAction('{{ $confirm }}')">
                    {{ $label }}
                </x-button>
            </div>
        </div>
    </div>
</div>
