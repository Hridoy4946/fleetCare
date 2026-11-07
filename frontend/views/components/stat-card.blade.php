@props(['value', 'label' => '', 'color' => 'blue'])

@php
$colorMap = [
    'blue'   => 'bg-blue-50 text-blue-700 ring-blue-200',
    'green'  => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    'amber'  => 'bg-amber-50 text-amber-700 ring-amber-200',
    'red'    => 'bg-red-50 text-red-700 ring-red-200',
    'slate'  => 'bg-slate-50 text-slate-700 ring-slate-200',
    'purple' => 'bg-purple-50 text-purple-700 ring-purple-200',
];
$ringClass = $colorMap[$color] ?? $colorMap['blue'];
@endphp

<div class="bg-white rounded-xl shadow-sm ring-1 {{ $ringClass }} p-5">
    <p class="text-xs font-semibold uppercase tracking-widest opacity-70">{{ $label }}</p>
    <p class="mt-1.5 text-3xl font-bold">{{ $value }}</p>
</div>

