@props(['href', 'active' => false])

@php
    $classes = $active
        ? 'flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium bg-fleet-700 text-white'
        : 'flex items-center gap-3 px-3 py-2 rounded-lg text-sm font-medium text-fleet-200 hover:bg-fleet-800 hover:text-white transition-colors duration-150';
@endphp

<a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>

