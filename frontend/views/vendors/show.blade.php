@extends('layouts.app')
@section('title','Vendor performance')
@section('page-title','Vendor Performance & Work History')
@section('content')
<div class="space-y-5"><a href="{{ route('vendors.index') }}" class="text-blue-700">← Vendor directory</a>
<div class="bg-white p-5 border rounded-xl"><h2 class="font-bold text-xl">{{ $vendor->business_name }}</h2><p>{{ $vendor->contact_person }} · {{ $vendor->phone }} · {{ $vendor->email }}</p><p>{{ $vendor->address }}</p><p class="mt-3 text-lg">Overall: <strong>{{ $score['is_rated'] ? $score['overall_score'].' / 100' : 'Not rated' }}</strong> · {{ $score['qualifying_jobs'] }} completed or closed jobs</p></div>
<div class="bg-white p-5 border rounded-xl"><h2 class="font-bold mb-3">How the score is calculated</h2>
<table class="w-full text-left"><tr><th>Component</th><th>Score / 100</th><th>Configured weight</th></tr>
@foreach(['completion'=>'Completion rate','on_time'=>'Timeliness','invoice'=>'Estimate accuracy'] as $key=>$label)<tr><td class="py-2">{{ $label }}</td><td>{{ $score[$key]['score']===null ? 'Insufficient data' : number_format($score[$key]['score'],1) }}</td><td>{{ 100*($score['weights'][$key] ?? 0) }}%</td></tr>@endforeach</table>
<p class="text-sm text-slate-600 mt-3">Completion is completed/closed jobs divided by assigned non-rejected jobs. Timeliness starts at 100 and deducts 10 per late day. Estimate accuracy deducts the percentage difference between actual and estimated total cost. Scores cannot fall below zero. Missing dates or estimates are excluded from that component; remaining weights are normalized. Legacy jobs without an estimate are not treated as inaccurate invoices.</p></div>
<div class="bg-white p-5 border rounded-xl overflow-x-auto"><h2 class="font-bold mb-3">Work history</h2><table class="w-full text-sm text-left"><tr><th>Work order</th><th>Status</th><th>Scheduled</th><th>Completed</th><th>Estimate</th><th>Actual</th></tr>
@forelse($orders as $order)<tr class="border-b"><td class="py-3"><a class="text-blue-700" href="{{ route('maintenance.show',$order) }}">{{ $order->description }}</a></td><td>{{ $order->status }}</td><td>{{ $order->scheduled_date?->format('d M Y') ?? '—' }}</td><td>{{ $order->completed_date?->format('d M Y') ?? '—' }}</td><td>{{ $order->estimated_cost===null ? 'Not recorded' : number_format($order->estimated_cost,2) }}</td><td>{{ number_format($order->cost,2) }}</td></tr>@empty<tr><td colspan="6">No jobs assigned.</td></tr>@endforelse</table>{{ $orders->links() }}</div></div>
@endsection
