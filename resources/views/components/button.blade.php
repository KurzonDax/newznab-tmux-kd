@blaze(fold: true)
@props([
    'type' => 'button',
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
])

@php
    $base = 'inline-flex items-center justify-center gap-2 rounded-lg border font-semibold transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 dark:focus:ring-offset-gray-900 disabled:cursor-not-allowed disabled:opacity-60';

    $sizes = \App\View\ButtonClasses::SIZES;
    $variants = \App\View\ButtonClasses::VARIANTS;

    $controlSize = in_array($size, ['sm'], true) ? 'ui-control-sm' : 'ui-control-md';
    $controlIcon = in_array($size, ['icon'], true) ? ' ui-control-icon' : '';
    $base .= ' ui-control '.$controlSize.$controlIcon;

    $classes = $base.' '.($sizes[$size] ?? $sizes['md']).' '.($variants[$variant] ?? $variants['primary']);
@endphp

<button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
    @if($icon)
        <i class="{{ $icon }}" aria-hidden="true"></i>
    @endif
    {{ $slot }}
</button>
