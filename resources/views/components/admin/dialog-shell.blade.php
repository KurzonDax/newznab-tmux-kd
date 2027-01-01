{{-- Admin modal shell: backdrop, centred panel, title row with a close button. The body is the slot.
     `show` names the Alpine flag and `close` the Alpine method that hides the dialog. --}}
@props([
    'id',
    'show',
    'close',
    'width' => 'lg',
    'icon',
    'title',
])

@php
    $widthClass = [
        'md' => 'max-w-md',
        'lg' => 'max-w-lg',
        '2xl' => 'max-w-2xl',
    ][$width] ?? 'max-w-lg';
@endphp

<div id="{{ $id }}"
     x-cloak
     x-show="{{ $show }}"
     @keydown.escape.window="{{ $close }}()"
     class="fixed inset-0 z-50 overflow-y-auto">
    <!-- Backdrop -->
    <div class="fixed inset-0 transition-opacity bg-gray-500/75 dark:bg-gray-900/75"
         @click="{{ $close }}()"></div>

    <!-- Modal panel container -->
    <div class="fixed inset-0 z-10 overflow-y-auto" @click.self="{{ $close }}()">
        <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
            <!-- Modal Content -->
            <div class="relative w-full {{ $widthClass }} p-6 overflow-hidden text-left align-middle transition-all transform bg-white dark:bg-gray-800 shadow-xl rounded-lg">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                    <i class="{{ $icon }} mr-2"></i>{{ $title }}
                </h3>
                <button type="button" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300" @click="{{ $close }}()">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            {{ $slot }}
            </div>
        </div>
    </div>
</div>
