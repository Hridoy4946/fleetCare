@props(['value', 'label' => '', 'color' => 'blue'])

@php
$colorMap = [
    'active'         => 'bg-emerald-100 text-emerald-800',
    'in maintenance' => 'bg-amber-100 text-amber-800',
    'retired'        => 'bg-slate-100 text-slate-600',
    'scheduled'      => 'bg-blue-100 text-blue-800',
    'in progress'    => 'bg-indigo-100 text-indigo-800',
    'completed'      => 'bg-emerald-100 text-emerald-800',
    'cancelled'      => 'bg-red-100 text-red-700',
    'pending approval' => 'bg-amber-100 text-amber-800',
    'approved'       => 'bg-blue-100 text-blue-800',
    'rejected'       => 'bg-red-100 text-red-700',
    'suspended'      => 'bg-orange-100 text-orange-800',
    'on leave'       => 'bg-purple-100 text-purple-800',
];
$display = $value ?? $label;
$key     = strtolower($display);
$cls     = $colorMap[$key] ?? 'bg-slate-100 text-slate-700';
@endphp

<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold {{ $cls }}">
    {{ $display }}
</span>

