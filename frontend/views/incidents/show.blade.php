{{-- Feature 13 — One incident: details, photo gallery with lightbox, timeline, and the manager's investigation form. --}}
@extends('layouts.app')

@section('title', $incident->reference_code)
@section('page-title', 'Incident '.$incident->reference_code)

@push('head')
    <style>[x-cloak] { display: none !important; }</style>
@endpush

@section('content')
@use('App\Models\Incident')
@php
    $photoUrls = collect($incident->photos ?? [])->keys()
        ->map(fn ($i) => route('fleet.incidents.photo', [$incident, $i]))->values();
    $mapsUrl   = 'https://www.google.com/maps/search/?api=1&query='.urlencode($incident->location);
    $next      = $incident->nextStatuses()[0] ?? null;
    $inv       = $incident->investigation ?? [];
    $atFault   = array_key_exists('driver_at_fault', $inv)
        ? ($inv['driver_at_fault'] === true ? 'Yes' : ($inv['driver_at_fault'] === false ? 'No' : 'Undetermined'))
        : null;
    $when      = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('d M Y, H:i') : '—';
@endphp

<div x-data="{
        photos: @js($photoUrls),
        open: false,
        index: 0,
        show(i) { this.index = i; this.open = true; },
        next() { this.index = (this.index + 1) % this.photos.length; },
        prev() { this.index = (this.index - 1 + this.photos.length) % this.photos.length; },
     }"
     @keydown.escape.window="open = false"
     @keydown.arrow-right.window="open && next()"
     @keydown.arrow-left.window="open && prev()"
     class="space-y-6">

    <a href="{{ route('fleet.incidents.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-fleet-700 hover:underline">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        {{ $isManager ? 'Incident console' : 'My incident reports' }}
    </a>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- ================= Details and photos ================= --}}
        <div class="space-y-6 lg:col-span-2">
            <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-lg font-bold text-slate-900">{{ $incident->reference_code }}</span>
                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $incident->severity_badge }}">{{ $incident->severity_label }}</span>
                    <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">{{ $incident->category_label }}</span>
                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $incident->status_badge }}">{{ $incident->status_label }}</span>
                </div>

                <dl class="mt-5 grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Occurred</dt>
                        <dd class="mt-0.5 text-slate-800">{{ $incident->occurred_at?->format('d M Y, H:i') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Location</dt>
                        <dd class="mt-0.5 text-slate-800">
                            {{ $incident->location }}
                            <a href="{{ $mapsUrl }}" target="_blank" rel="noopener" class="ml-1 whitespace-nowrap text-fleet-700 hover:underline">Open map ↗</a>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Vehicle</dt>
                        <dd class="mt-0.5 text-slate-800">
                            @if ($vehicle)
                                {{ $vehicle->plate_number }} · {{ $vehicle->make }} {{ $vehicle->model }}
                            @else
                                Unknown vehicle
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Driver</dt>
                        <dd class="mt-0.5 text-slate-800">{{ $driverLabel }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Trip</dt>
                        <dd class="mt-0.5 text-slate-800">
                            @if ($trip)
                                {{ $trip->route_details['origin'] ?? 'Start' }} → {{ $trip->route_details['destination'] ?? 'Destination' }}
                                <span class="text-slate-500">({{ $trip->status }})</span>
                            @else
                                Not on a trip
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reported</dt>
                        <dd class="mt-0.5 text-slate-800">{{ $incident->created_at?->format('d M Y, H:i') }}{{ $reporter ? ' by '.$reporter : '' }}</dd>
                    </div>
                </dl>

                <div class="mt-5">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-500">What happened</h2>
                    <p class="mt-1 whitespace-pre-line text-sm leading-relaxed text-slate-800">{{ $incident->description }}</p>
                </div>
            </section>

            <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200" aria-labelledby="photos-title">
                <h2 id="photos-title" class="text-sm font-semibold text-slate-800">
                    Photo proof <span class="font-normal text-slate-500">· {{ $incident->photo_count }}</span>
                </h2>
                @if ($incident->photo_count > 0)
                    <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                        @foreach ($photoUrls as $i => $url)
                            <button type="button" @click="show({{ $i }})"
                                    class="group relative aspect-[4/3] overflow-hidden rounded-lg bg-slate-100 ring-1 ring-slate-200 focus:outline-none focus:ring-2 focus:ring-fleet-500">
                                <img src="{{ $url }}" alt="Incident photo {{ $i + 1 }}" loading="lazy"
                                     class="h-full w-full object-cover transition group-hover:scale-105">
                                <span class="absolute bottom-1 left-1 rounded bg-slate-900/60 px-1.5 text-[11px] text-white">
                                    {{ \Illuminate\Support\Str::limit($incident->photos[$i]['original_name'] ?? 'Photo '.($i + 1), 24) }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                @else
                    <p class="mt-2 text-sm text-slate-500">No photos attached.</p>
                @endif
            </section>
        </div>

        {{-- ================= Investigation ================= --}}
        <div class="space-y-6">
            <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200" aria-labelledby="investigation-title">
                <h2 id="investigation-title" class="text-sm font-semibold text-slate-800">Investigation</h2>

                @if ($incident->status === Incident::STATUS_CLOSED)
                    <dl class="mt-4 space-y-3 text-sm">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Closure note</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-slate-800">{{ $inv['closure_note'] ?? '—' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Driver at fault</dt>
                            <dd class="font-medium text-slate-800">{{ $atFault ?? '—' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Closed by</dt>
                            <dd class="font-medium text-slate-800">{{ $inv['investigator_name'] ?? '—' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="text-slate-500">Closed</dt>
                            <dd class="font-medium text-slate-800">{{ $when($inv['updated_at'] ?? null) }}</dd>
                        </div>
                    </dl>
                @elseif (! $isManager)
                    <p class="mt-3 text-sm text-slate-600">
                        {{ $incident->status === Incident::STATUS_OPEN
                            ? 'Your report has been received and is waiting for a fleet manager.'
                            : 'A fleet manager is investigating this incident'.(isset($inv['investigator_name']) ? ' ('.$inv['investigator_name'].')' : '').'.' }}
                    </p>
                @elseif ($next === Incident::STATUS_UNDER_INVESTIGATION)
                    <form method="POST" action="{{ route('fleet.incidents.update-status', $incident) }}" class="mt-4 space-y-4">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ Incident::STATUS_UNDER_INVESTIGATION }}">
                        <div>
                            <label for="investigation_note" class="block text-sm font-medium text-slate-700">Note <span class="text-slate-400">(optional)</span></label>
                            <textarea id="investigation_note" name="investigation_note" rows="3" maxlength="2000"
                                      placeholder="e.g. Called driver, requested insurance survey"
                                      class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500">{{ old('investigation_note') }}</textarea>
                        </div>
                        @error('status')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        <button type="submit" class="w-full rounded-lg bg-purple-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-purple-700">
                            Start investigation
                        </button>
                    </form>
                @elseif ($next === Incident::STATUS_CLOSED)
                    <form method="POST" action="{{ route('fleet.incidents.update-status', $incident) }}" class="mt-4 space-y-4"
                          x-data="{ note: @js(old('closure_note', '')) }">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ Incident::STATUS_CLOSED }}">
                        <div>
                            <label for="closure_note" class="block text-sm font-medium text-slate-700">Closure note</label>
                            <textarea id="closure_note" name="closure_note" rows="5" maxlength="2000" x-model="note" required
                                      minlength="{{ Incident::MIN_CLOSURE_NOTE }}"
                                      placeholder="Findings, damage cost, insurance claim, corrective action…"
                                      class="mt-1 block w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500 @error('closure_note') border-red-400 @else border-slate-300 @enderror"></textarea>
                            <p class="mt-1 text-xs" :class="note.trim().length < {{ Incident::MIN_CLOSURE_NOTE }} ? 'text-slate-500' : 'text-emerald-600'">
                                <span x-text="note.trim().length"></span> characters (at least {{ Incident::MIN_CLOSURE_NOTE }})
                            </p>
                            @error('closure_note')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <fieldset>
                            <legend class="text-sm font-medium text-slate-700">Was the driver at fault?</legend>
                            <div class="mt-2 grid grid-cols-3 gap-2 text-sm">
                                @foreach (['yes' => 'Yes', 'no' => 'No', 'undetermined' => 'Unsure'] as $value => $label)
                                    <label class="flex cursor-pointer items-center justify-center gap-1.5 rounded-lg px-2 py-2 ring-1 ring-slate-300 has-[:checked]:bg-fleet-50 has-[:checked]:ring-2 has-[:checked]:ring-fleet-500">
                                        <input type="radio" name="driver_at_fault" value="{{ $value }}" required @checked(old('driver_at_fault') === $value)
                                               class="h-4 w-4 border-slate-300 text-fleet-600 focus:ring-fleet-500">
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            <p class="mt-1 text-xs text-slate-500">Used by the driver scorecard (Feature 16).</p>
                            @error('driver_at_fault')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </fieldset>
                        @error('status')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        <button type="submit" :disabled="note.trim().length < {{ Incident::MIN_CLOSURE_NOTE }}"
                                class="w-full rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                            Close incident
                        </button>
                    </form>
                @endif
            </section>

            {{-- Timeline --}}
            <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200" aria-labelledby="timeline-title">
                <h2 id="timeline-title" class="text-sm font-semibold text-slate-800">Timeline</h2>
                <ol class="mt-4 space-y-4 border-l-2 border-slate-200 pl-4 text-sm">
                    <li class="relative">
                        <span class="absolute -left-[1.4rem] top-1 h-3 w-3 rounded-full bg-blue-500 ring-4 ring-white"></span>
                        <p class="font-medium text-slate-800">Reported</p>
                        <p class="text-xs text-slate-500">{{ $incident->created_at?->format('d M Y, H:i') }}{{ $reporter ? ' · '.$reporter : '' }}</p>
                    </li>
                    @foreach ($incident->status_history ?? [] as $event)
                        <li class="relative">
                            <span class="absolute -left-[1.4rem] top-1 h-3 w-3 rounded-full ring-4 ring-white {{ $event['to'] === Incident::STATUS_CLOSED ? 'bg-emerald-500' : 'bg-purple-500' }}"></span>
                            <p class="font-medium text-slate-800">{{ Incident::STATUSES[$event['to']] ?? $event['to'] }}</p>
                            <p class="text-xs text-slate-500">{{ $when($event['at'] ?? null) }} · {{ $event['by_name'] ?? 'Unknown' }}</p>
                            @if (! empty($event['note']))
                                <p class="mt-1 whitespace-pre-line text-slate-600">{{ $event['note'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>

    {{-- ================= Lightbox ================= --}}
    <div x-show="open" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex flex-col bg-slate-950/90"
         role="dialog" aria-modal="true" aria-label="Incident photos">
        <div class="flex items-center justify-between px-4 py-3 text-white">
            <span class="text-sm" x-text="(index + 1) + ' / ' + photos.length"></span>
            <div class="flex items-center gap-2">
                <a :href="photos[index]" target="_blank" rel="noopener" class="rounded-md px-3 py-1.5 text-sm font-semibold hover:bg-white/10">Open original</a>
                <button type="button" @click="open = false" class="rounded-md p-2 hover:bg-white/10" aria-label="Close">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>
        <div class="relative flex flex-1 items-center justify-center px-12 pb-6" @click.self="open = false">
            <button type="button" x-show="photos.length > 1" @click="prev()"
                    class="absolute left-2 rounded-full bg-white/10 p-3 text-white hover:bg-white/20" aria-label="Previous photo">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </button>
            <img :src="photos[index]" :alt="'Incident photo ' + (index + 1)" class="max-h-full max-w-full rounded-lg object-contain shadow-2xl">
            <button type="button" x-show="photos.length > 1" @click="next()"
                    class="absolute right-2 rounded-full bg-white/10 p-3 text-white hover:bg-white/20" aria-label="Next photo">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>
        </div>
    </div>
</div>
@endsection
