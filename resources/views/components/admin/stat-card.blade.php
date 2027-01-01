{{-- Admin statistic card: tinted icon circle, caption and the value passed as the slot. --}}
@props([
    'icon',
    'label',
    'tone' => 'primary',
])

@php
    $tones = [
        'primary' => ['circle' => 'bg-primary-100 dark:bg-primary-900', 'icon' => 'text-primary-600 dark:text-primary-400'],
        'green' => ['circle' => 'bg-green-100 dark:bg-green-900', 'icon' => 'text-green-600 dark:text-green-400'],
        'purple' => ['circle' => 'bg-purple-100 dark:bg-purple-900', 'icon' => 'text-purple-600 dark:text-purple-400'],
        'yellow' => ['circle' => 'bg-yellow-100 dark:bg-yellow-900', 'icon' => 'text-yellow-600 dark:text-yellow-400'],
        'red' => ['circle' => 'bg-red-100 dark:bg-red-900', 'icon' => 'text-red-600 dark:text-red-400'],
    ];
    $classes = $tones[$tone] ?? $tones['primary'];
@endphp

<x-admin.card class="p-6">
    <div class="flex items-center">
        <div class="shrink-0 {{ $classes['circle'] }} rounded-full p-3">
            <i class="{{ $icon }} text-2xl {{ $classes['icon'] }}"></i>
        </div>
        <div class="ml-4">
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
            <p class="text-2xl font-bold text-gray-800 dark:text-gray-200">{{ $slot }}</p>
        </div>
    </div>
</x-admin.card>
