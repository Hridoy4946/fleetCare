@extends('layouts.guest')
@section('title', 'Login')

@section('content')
<div class="min-h-screen flex items-center justify-center bg-slate-100 px-4">
    <div class="w-full max-w-sm">

        {{-- Logo --}}
        <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-fleet-800 shadow-lg mb-3">
                <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10l1.5 1M13 16H3m10 0h4m2 0l1.5-1V11l-2-4H13v9m0 0h1"/>
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-slate-900">FleetCare</h1>
            <p class="text-sm text-slate-500 mt-1">Sign in to your account</p>
        </div>

        @if(session('success'))
        <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">{{ session('success') }}</div>
        @endif

        {{-- Card --}}
        <div class="bg-white rounded-2xl shadow-sm ring-1 ring-slate-200 p-7">
            <form method="POST" action="{{ route('login.submit') }}" class="space-y-5">
                @csrf

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus
                           class="w-full border border-slate-300 rounded-lg px-3 py-2.5 text-sm
                                  focus:ring-2 focus:ring-fleet-500 focus:outline-none
                                  @error('email') border-red-400 bg-red-50 @enderror" />
                    @error('email')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="password">Password</label>
                    <input id="password" type="password" name="password" autocomplete="current-password" required
                           class="w-full border border-slate-300 rounded-lg px-3 py-2.5 text-sm
                                  focus:ring-2 focus:ring-fleet-500 focus:outline-none
                                  @error('password') border-red-400 @enderror" />
                </div>

                <div class="flex items-center justify-between">
                    <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                        <input type="checkbox" name="remember" class="rounded text-fleet-600" />
                        Remember me
                    </label>
                </div>

                <button type="submit"
                        class="w-full py-2.5 text-sm font-semibold bg-fleet-700 text-white rounded-lg
                               hover:bg-fleet-800 transition shadow-sm">
                    Sign In
                </button>
            </form>
        </div>

        <p class="text-center text-sm text-slate-500 mt-5">
            No account? <a href="{{ route('signup') }}" class="font-semibold text-fleet-700 hover:underline">Sign up</a>
        </p>

        <p class="text-center text-xs text-slate-400 mt-5">
            FleetCare — Enterprise Vehicle Fleet Management Portal
        </p>
    </div>
</div>
@endsection
