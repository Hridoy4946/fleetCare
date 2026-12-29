{{-- Temporary landing page for Motiur's /fleet/* modules until each controller exists. --}}
@extends('layouts.app')

@section('title', $module)
@section('page-title', $module)

@section('content')
    <div class="max-w-2xl rounded-xl border border-dashed border-slate-300 bg-white p-8">
        <p class="text-xs font-semibold uppercase tracking-widest text-fleet-600">Feature {{ $feature }}</p>
        <h2 class="mt-1 text-lg font-semibold text-slate-800">{{ $module }}</h2>
        <p class="mt-2 text-sm text-slate-600">
            This module is under construction. The route
            <code class="rounded bg-slate-100 px-1 py-0.5 text-xs">{{ request()->route()?->getName() }}</code>
            is registered and protected by the <code class="rounded bg-slate-100 px-1 py-0.5 text-xs">auth</code> middleware.
        </p>
    </div>
@endsection
