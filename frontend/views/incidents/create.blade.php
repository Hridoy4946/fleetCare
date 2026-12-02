{{-- Feature 13 — Report an incident. Mobile-first, four short steps, built for the roadside. --}}
@extends('layouts.app')

@section('title', 'Report Incident')
@section('page-title', 'Report an Incident')

@push('head')
    {{-- The shared sidebar is fixed at 16rem wide; hide it on phones so the form gets the full screen. --}}
    <style>
        @media (max-width: 767px) { #sidebar { display: none; } }
        [x-cloak] { display: none !important; }
    </style>
@endpush

@section('content')
@use('App\Models\Incident')
@php
    $plate = fn ($id) => $vehicles->first(fn ($v) => (string) $v->getKey() === (string) $id)?->plate_number ?? 'Unknown vehicle';

    $tripOptions = $trips->map(fn ($trip) => [
        'id'         => (string) $trip->getKey(),
        'vehicle_id' => (string) $trip->vehicle_id,
        'driver_id'  => (string) $trip->driver_id,
        'label'      => ($trip->route_details['origin'] ?? 'Start').' → '.($trip->route_details['destination'] ?? 'Destination')
            .' · '.$plate($trip->vehicle_id)
            .($isManager ? ' · '.($driverLabels[(string) $trip->driver_id] ?? 'Unknown driver') : '')
            .($trip->status === \App\Models\Trip::STATUS_IN_PROGRESS ? ' (on the road)' : ''),
    ])->values();

    // Jump straight to the first step that has a server-side validation error.
    $stepOf = ['category' => 1, 'severity' => 1, 'vehicle_id' => 2, 'driver_id' => 2, 'trip_id' => 2,
               'location' => 2, 'occurred_at' => 2, 'photos' => 3, 'description' => 4];
    $firstErrorStep = collect($errors->keys())->map(fn ($key) => $stepOf[explode('.', $key)[0]] ?? 4)->min() ?? 1;

    $formConfig = [
        'isManager'   => $isManager,
        'step'        => $firstErrorStep,
        'category'    => old('category', ''),
        'severity'    => old('severity', ''),
        'tripId'      => (string) old('trip_id', $currentTrip ? (string) $currentTrip->getKey() : ''),
        'vehicleId'   => (string) old('vehicle_id', $currentTrip ? (string) $currentTrip->vehicle_id : ''),
        'driverId'    => (string) old('driver_id', ''),
        'location'    => old('location', ''),
        'occurredAt'  => old('occurred_at', now()->format('Y-m-d\TH:i')),
        'description' => old('description', ''),
        'trips'       => $tripOptions,
        'maxPhotos'   => Incident::MAX_PHOTOS,
        'hadPhotoError' => $errors->has('photos') || $errors->has('photos.*'),
    ];

    $severityHints = [
        'minor'    => 'Scratch or dent, nobody hurt',
        'moderate' => 'Damage, vehicle still drivable',
        'severe'   => 'Not drivable, or someone hurt',
        'critical' => 'Serious injury or road blocked',
    ];

    $field = 'block w-full h-14 rounded-xl border border-slate-300 bg-white px-4 text-lg text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-fleet-500';
    $label = 'block text-sm font-semibold text-slate-700 mb-1.5';
    $err   = 'mt-1 text-sm text-red-600';
@endphp

<div class="mx-auto max-w-lg pb-4">
    <a href="{{ route('fleet.incidents.index') }}"
       class="mb-3 inline-flex items-center gap-1 py-2 text-sm font-medium text-fleet-700 hover:underline">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        {{ $isManager ? 'Incident console' : 'My incident reports' }}
    </a>

    <p class="mb-4 rounded-xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-200">
        If anyone is hurt or the road is blocked, call <a href="tel:999" class="font-bold underline">999</a> first. Report here once everyone is safe.
    </p>

    <form method="POST" action="{{ route('fleet.incidents.store') }}" enctype="multipart/form-data"
          x-data="incidentForm(@js($formConfig))" @submit="onSubmit($event)">
        @csrf

        {{-- Progress --}}
        <ol class="mb-6 grid grid-cols-4 gap-2" aria-label="Report steps">
            @foreach (['What', 'Where', 'Photos', 'Details'] as $i => $name)
                <li>
                    <button type="button" @click="goTo({{ $i + 1 }})"
                            class="w-full text-left" :aria-current="step === {{ $i + 1 }} ? 'step' : null">
                        <span class="block h-1.5 rounded-full"
                              :class="step >= {{ $i + 1 }} ? 'bg-fleet-600' : 'bg-slate-200'"></span>
                        <span class="mt-1.5 block text-xs font-semibold"
                              :class="step === {{ $i + 1 }} ? 'text-fleet-700' : 'text-slate-400'">{{ $i + 1 }}. {{ $name }}</span>
                    </button>
                </li>
            @endforeach
        </ol>

        {{-- ============ STEP 1: what happened ============ --}}
        <section x-show="step === 1" class="space-y-6">
            <fieldset>
                <legend class="{{ $label }}">What happened?</legend>
                <div class="grid grid-cols-3 gap-3">
                    @foreach (Incident::CATEGORIES as $value => $text)
                        <label class="flex h-20 cursor-pointer flex-col items-center justify-center rounded-xl text-center text-base font-semibold shadow-sm ring-1"
                               :class="category === @js($value) ? 'bg-fleet-600 text-white ring-fleet-600' : 'bg-white text-slate-700 ring-slate-300'">
                            <input type="radio" name="category" value="{{ $value }}" x-model="category" class="sr-only">
                            {{ $text }}
                        </label>
                    @endforeach
                </div>
                @error('category')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </fieldset>

            <fieldset>
                <legend class="{{ $label }}">How serious is it?</legend>
                <div class="grid grid-cols-2 gap-3">
                    @foreach (Incident::SEVERITIES as $value => $text)
                        <label class="flex min-h-[4.5rem] cursor-pointer flex-col justify-center rounded-xl px-4 py-2 shadow-sm ring-1"
                               :class="severity === @js($value)
                                    ? @js($value === 'critical' ? 'bg-red-600 text-white ring-red-600' : 'bg-fleet-600 text-white ring-fleet-600')
                                    : 'bg-white text-slate-700 ring-slate-300'">
                            <input type="radio" name="severity" value="{{ $value }}" x-model="severity" class="sr-only">
                            <span class="text-base font-semibold">{{ $text }}</span>
                            <span class="text-xs opacity-80">{{ $severityHints[$value] }}</span>
                        </label>
                    @endforeach
                </div>
                @error('severity')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </fieldset>
        </section>

        {{-- ============ STEP 2: where and when ============ --}}
        <section x-show="step === 2" x-cloak class="space-y-5">
            @if ($trips->isNotEmpty())
                <div>
                    <label for="trip_id" class="{{ $label }}">Trip <span class="font-normal text-slate-400">(optional)</span></label>
                    <select id="trip_id" name="trip_id" x-model="tripId" @change="useTrip()" class="{{ $field }} text-base">
                        <option value="">Not on a trip</option>
                        @foreach ($tripOptions as $option)
                            <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                    @error('trip_id')<p class="{{ $err }}">{{ $message }}</p>@enderror
                </div>
            @endif

            <div>
                <label for="vehicle_id" class="{{ $label }}">Vehicle</label>
                <select id="vehicle_id" name="vehicle_id" x-model="vehicleId" class="{{ $field }}">
                    <option value="">Select vehicle…</option>
                    @foreach ($vehicles as $vehicle)
                        <option value="{{ $vehicle->getKey() }}">{{ $vehicle->plate_number }} · {{ $vehicle->make }} {{ $vehicle->model }}</option>
                    @endforeach
                </select>
                @error('vehicle_id')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>

            @if ($isManager)
                <div>
                    <label for="driver_id" class="{{ $label }}">Driver</label>
                    <select id="driver_id" name="driver_id" x-model="driverId" class="{{ $field }}">
                        <option value="">Select driver…</option>
                        @foreach ($drivers as $driver)
                            <option value="{{ $driver->getKey() }}">{{ $driverLabels[(string) $driver->getKey()] ?? $driver->employee_id }}</option>
                        @endforeach
                    </select>
                    @error('driver_id')<p class="{{ $err }}">{{ $message }}</p>@enderror
                </div>
            @endif

            <div>
                <label for="location" class="{{ $label }}">Location</label>
                <input id="location" name="location" type="text" maxlength="255" autocomplete="off" x-model="location"
                       placeholder="e.g. Kanchpur Bridge, Dhaka–Chattogram Highway" class="{{ $field }}">
                <button type="button" @click="useMyLocation()" :disabled="locating"
                        class="mt-2 inline-flex min-h-[44px] items-center gap-2 rounded-lg px-3 text-sm font-semibold text-fleet-700 ring-1 ring-fleet-200 active:bg-fleet-50 disabled:opacity-60">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span x-text="locating ? 'Finding you…' : 'Use my current location'"></span>
                </button>
                <p x-show="locationError" x-cloak class="{{ $err }}" x-text="locationError"></p>
                @error('location')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="occurred_at" class="{{ $label }}">When did it happen?</label>
                <input id="occurred_at" name="occurred_at" type="datetime-local" x-model="occurredAt"
                       max="{{ now()->format('Y-m-d\TH:i') }}" class="{{ $field }}">
                @error('occurred_at')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>
        </section>

        {{-- ============ STEP 3: photos ============ --}}
        <section x-show="step === 3" x-cloak class="space-y-4">
            <div>
                <p class="{{ $label }}">Photos of the scene and damage</p>
                <p class="text-sm text-slate-500">
                    Add 1 to {{ Incident::MAX_PHOTOS }} photos: damage close-up, the whole vehicle, number plates of others involved, and the road.
                </p>
            </div>

            <p x-show="hadPhotoError && photos.length === 0" x-cloak class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                Photos are not kept after an error. Please add them again.
            </p>

            {{-- The named input that is submitted; kept in sync with the thumbnails below. --}}
            <input x-ref="photosInput" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" tabindex="-1">
            {{-- Picker used for each "add" action, so photos accumulate across several picks. --}}
            <input x-ref="picker" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" tabindex="-1"
                   @change="addPhotos($event)">

            <div class="grid grid-cols-3 gap-3">
                <template x-for="(photo, i) in photos" :key="photo.url">
                    <figure class="relative aspect-square overflow-hidden rounded-xl bg-slate-200 shadow-sm ring-1 ring-slate-200">
                        <img :src="photo.url" :alt="'Photo ' + (i + 1)" class="h-full w-full object-cover">
                        <button type="button" @click="removePhoto(i)"
                                class="absolute right-1 top-1 flex h-9 w-9 items-center justify-center rounded-full bg-slate-900/70 text-white"
                                :aria-label="'Remove photo ' + (i + 1)">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                        <figcaption class="absolute inset-x-0 bottom-0 bg-slate-900/60 px-1.5 py-0.5 text-[11px] text-white" x-text="photo.size"></figcaption>
                    </figure>
                </template>
                <div x-show="compressing" x-cloak class="flex aspect-square items-center justify-center rounded-xl bg-slate-100 text-xs font-medium text-slate-500 ring-1 ring-slate-200">
                    Shrinking…
                </div>
            </div>

            <div x-show="photos.length < maxPhotos" class="grid grid-cols-2 gap-3">
                <button type="button" @click="pick(true)"
                        class="flex h-14 items-center justify-center gap-2 rounded-xl bg-white text-base font-semibold text-slate-700 shadow-sm ring-1 ring-slate-300 active:bg-slate-50">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    Take photo
                </button>
                <button type="button" @click="pick(false)"
                        class="flex h-14 items-center justify-center gap-2 rounded-xl bg-white text-base font-semibold text-slate-700 shadow-sm ring-1 ring-slate-300 active:bg-slate-50">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    From gallery
                </button>
            </div>
            <p class="text-sm text-slate-500"><span x-text="photos.length"></span> of <span x-text="maxPhotos"></span> photos added</p>
            <p x-show="photoError" x-cloak class="{{ $err }}" x-text="photoError"></p>
            @error('photos')<p class="{{ $err }}">{{ $message }}</p>@enderror
            @foreach ($errors->get('photos.*') as $messages)
                <p class="{{ $err }}">{{ $messages[0] }}</p>
            @endforeach
        </section>

        {{-- ============ STEP 4: description and review ============ --}}
        <section x-show="step === 4" x-cloak class="space-y-5">
            <div>
                <label for="description" class="{{ $label }}">Describe what happened</label>
                <textarea id="description" name="description" rows="6" maxlength="2000" x-model="description"
                          placeholder="What happened, who was involved, any injuries, damage to other vehicles or property…"
                          class="block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base shadow-sm focus:outline-none focus:ring-2 focus:ring-fleet-500"></textarea>
                <p class="mt-1 text-right text-xs" :class="description.trim().length < 20 ? 'text-slate-400' : 'text-emerald-600'">
                    <span x-text="description.trim().length"></span> / 2000 (at least 20)
                </p>
                @error('description')<p class="{{ $err }}">{{ $message }}</p>@enderror
            </div>

            <dl class="divide-y divide-slate-100 rounded-xl bg-white text-sm shadow-sm ring-1 ring-slate-200">
                <div class="flex justify-between gap-4 px-4 py-3"><dt class="text-slate-500">Type</dt><dd class="font-medium text-slate-800" x-text="labels.category[category] ?? '—'"></dd></div>
                <div class="flex justify-between gap-4 px-4 py-3"><dt class="text-slate-500">Severity</dt><dd class="font-medium text-slate-800" x-text="labels.severity[severity] ?? '—'"></dd></div>
                <div class="flex justify-between gap-4 px-4 py-3"><dt class="text-slate-500">Location</dt><dd class="text-right font-medium text-slate-800" x-text="location || '—'"></dd></div>
                <div class="flex justify-between gap-4 px-4 py-3"><dt class="text-slate-500">Photos</dt><dd class="font-medium text-slate-800" x-text="photos.length"></dd></div>
            </dl>
        </section>

        <p x-show="stepError" x-cloak class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-700" x-text="stepError"></p>

        {{-- Navigation stays reachable above the phone keyboard --}}
        <div class="sticky bottom-0 -mx-1 mt-6 flex gap-3 bg-slate-100/95 px-1 pb-2 pt-3 backdrop-blur">
            <button type="button" x-show="step > 1" x-cloak @click="back()"
                    class="h-14 flex-1 rounded-xl bg-white text-lg font-semibold text-slate-700 shadow-sm ring-1 ring-slate-300">Back</button>
            <button type="button" x-show="step < 4" @click="next()"
                    class="h-14 flex-[2] rounded-xl bg-fleet-600 text-lg font-semibold text-white shadow-md active:bg-fleet-700">Next</button>
            <button type="submit" x-show="step === 4" x-cloak :disabled="submitting || compressing"
                    class="h-14 flex-[2] rounded-xl bg-red-600 text-lg font-semibold text-white shadow-md active:bg-red-700 disabled:opacity-60">
                <span x-text="submitting ? 'Sending report…' : 'Submit report'">Submit report</span>
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    function incidentForm(config) {
        // Shrink phone photos so up to five fit comfortably in one upload.
        const SHRINK_ABOVE_BYTES = 1024 * 1024;
        const MAX_BYTES = 5 * 1024 * 1024;
        const MAX_EDGE_PX = 1600;

        return {
            ...config,
            photos: [],
            compressing: false,
            submitting: false,
            locating: false,
            stepError: '',
            photoError: '',
            locationError: '',
            labels: {
                category: @js(\App\Models\Incident::CATEGORIES),
                severity: @js(\App\Models\Incident::SEVERITIES),
            },

            // ---- step navigation ----
            problemWith(step) {
                if (step === 1 && (!this.category || !this.severity)) return 'Choose what happened and how serious it is.';
                if (step === 2) {
                    if (!this.vehicleId) return 'Select the vehicle.';
                    if (this.isManager && !this.driverId) return 'Select the driver.';
                    if (this.location.trim().length < 3) return 'Enter the location, or tap "Use my current location".';
                    if (!this.occurredAt) return 'Enter when it happened.';
                }
                if (step === 3 && this.photos.length < 1) return 'Add at least one photo.';
                if (step === 4 && this.description.trim().length < 20) return 'Describe what happened in at least 20 characters.';
                return '';
            },
            next() {
                this.stepError = this.problemWith(this.step);
                if (!this.stepError) { this.step++; window.scrollTo({ top: 0, behavior: 'smooth' }); }
            },
            back() { this.stepError = ''; this.step--; },
            goTo(target) {
                // Moving forward only past steps that are complete.
                for (let s = this.step; s < target; s++) {
                    this.stepError = this.problemWith(s);
                    if (this.stepError) { this.step = s; return; }
                }
                this.stepError = '';
                this.step = target;
            },
            onSubmit(event) {
                for (let s = 1; s <= 4; s++) {
                    this.stepError = this.problemWith(s);
                    if (this.stepError) { event.preventDefault(); this.step = s; return; }
                }
                if (this.compressing) { event.preventDefault(); return; }
                this.submitting = true;
            },

            // ---- trip and location ----
            useTrip() {
                const trip = this.trips.find(t => t.id === this.tripId);
                if (!trip) return;
                this.vehicleId = trip.vehicle_id;
                if (this.isManager) this.driverId = trip.driver_id;
            },
            useMyLocation() {
                this.locationError = '';
                if (!('geolocation' in navigator) || !window.isSecureContext) {
                    this.locationError = 'Location is not available here (it needs HTTPS). Type the place instead.';
                    return;
                }
                this.locating = true;
                navigator.geolocation.getCurrentPosition(
                    pos => {
                        this.location = pos.coords.latitude.toFixed(6) + ', ' + pos.coords.longitude.toFixed(6);
                        this.locating = false;
                    },
                    () => {
                        this.locationError = 'Could not get your location. Allow location access or type the place.';
                        this.locating = false;
                    },
                    { enableHighAccuracy: true, timeout: 15000 }
                );
            },

            // ---- photos ----
            pick(useCamera) {
                const picker = this.$refs.picker;
                useCamera ? picker.setAttribute('capture', 'environment') : picker.removeAttribute('capture');
                useCamera ? picker.removeAttribute('multiple') : picker.setAttribute('multiple', '');
                picker.click();
            },
            async addPhotos(event) {
                this.photoError = '';
                const chosen = Array.from(event.target.files);
                event.target.value = '';
                const room = this.maxPhotos - this.photos.length;
                if (chosen.length > room) this.photoError = `Only ${this.maxPhotos} photos allowed; extra photos were skipped.`;

                this.compressing = true;
                for (let file of chosen.slice(0, room)) {
                    if (!file.type.startsWith('image/')) { this.photoError = 'Only photos (JPG, PNG or WebP) can be added.'; continue; }
                    if (file.size > SHRINK_ABOVE_BYTES) {
                        try { file = await this.shrink(file); } catch (e) { /* keep the original */ }
                    }
                    if (file.size > MAX_BYTES) { this.photoError = 'A photo is larger than 5 MB and was skipped.'; continue; }
                    this.photos.push({ file, url: URL.createObjectURL(file), size: (file.size / 1024 / 1024).toFixed(1) + ' MB' });
                }
                this.compressing = false;
                this.syncInput();
            },
            removePhoto(index) {
                URL.revokeObjectURL(this.photos[index].url);
                this.photos.splice(index, 1);
                this.syncInput();
            },
            syncInput() {
                const transfer = new DataTransfer();
                this.photos.forEach(photo => transfer.items.add(photo.file));
                this.$refs.photosInput.files = transfer.files;
            },
            shrink(file) {
                return new Promise((resolve, reject) => {
                    const image = new Image();
                    const source = URL.createObjectURL(file);
                    image.onload = () => {
                        URL.revokeObjectURL(source);
                        const scale = Math.min(1, MAX_EDGE_PX / Math.max(image.naturalWidth, image.naturalHeight));
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.round(image.naturalWidth * scale);
                        canvas.height = Math.round(image.naturalHeight * scale);
                        canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
                        canvas.toBlob(blob => blob
                            ? resolve(new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }))
                            : reject(new Error('Could not compress photo')), 'image/jpeg', 0.82);
                    };
                    image.onerror = () => { URL.revokeObjectURL(source); reject(new Error('Unreadable photo')); };
                    image.src = source;
                });
            },
        };
    }
</script>
@endpush
