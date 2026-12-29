{{-- Feature 8 — Add a toll or parking expense. Mobile-first: one hand, at the toll plaza or car park. --}}
@extends('layouts.app')

@section('title', 'Add Toll or Parking')
@section('page-title', 'Add Toll or Parking Expense')

@push('head')
    {{-- The shared sidebar is fixed at 16rem wide; hide it on phones so the form gets the full screen. --}}
    <style>
        @media (max-width: 767px) { #sidebar { display: none; } }
        [x-cloak] { display: none !important; }
    </style>
@endpush

@section('content')
@php
    $suggestions = [
        'toll' => [
            'Padma Bridge Toll Plaza (Mawa)',
            'Padma Bridge Toll Plaza (Jajira)',
            'Dhaka–Mawa Expressway Toll Plaza',
            'Dhaka Elevated Expressway',
            'Meghna Bridge Toll Plaza',
            'Gumti Bridge Toll Plaza',
            'Jamuna Bridge Toll Plaza',
            'Karnaphuli Tunnel Toll Plaza',
            'Kanchpur Bridge Toll Plaza',
        ],
        'parking' => [
            'Karwan Bazar Parking',
            'Hazrat Shahjalal Airport Car Park',
            'Gulshan-1 DNCC Parking',
            'Motijheel Commercial Area Parking',
            'Chattogram Port Truck Terminal',
            'Bashundhara City Parking',
        ],
    ];

    $field = 'block w-full h-14 rounded-xl border border-slate-300 bg-white px-4 text-lg text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-fleet-500';
    $label = 'block text-sm font-semibold text-slate-700 mb-1.5';
@endphp

<div class="mx-auto max-w-lg pb-4">
    <a href="{{ route('fleet.toll-expenses.index') }}"
       class="mb-4 inline-flex items-center gap-1 py-2 text-sm font-medium text-fleet-700 hover:underline">
        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        {{ $isManager ? 'Back to expenses' : 'My toll claims' }}
    </a>

    @if ($trips->isEmpty())
        <div class="rounded-xl bg-white p-6 text-center shadow-sm ring-1 ring-slate-200">
            <p class="font-semibold text-slate-800">No trips to charge this to</p>
            <p class="mt-1 text-sm text-slate-500">
                Expenses can be added to trips that are in progress or were completed in the last {{ $recentDays }} days.
                @unless ($isManager) For older trips, ask a fleet manager. @endunless
            </p>
        </div>
    @else
        @php $formConfig = ['type' => old('type', 'toll'), 'location' => old('location_name', '')]; @endphp
        <form method="POST" action="{{ route('fleet.toll-expenses.store') }}" enctype="multipart/form-data"
              x-data="tollExpenseForm(@js($formConfig))" @submit="onSubmit($event)" class="space-y-6">
            @csrf

            {{-- Trip --}}
            <fieldset>
                <legend class="{{ $label }}">Trip</legend>
                <div class="space-y-2">
                    @foreach ($trips as $trip)
                        @php $id = (string) $trip->getKey(); @endphp
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200
                                      has-[:checked]:ring-2 has-[:checked]:ring-fleet-500 has-[:checked]:bg-fleet-50">
                            <input type="radio" name="trip_id" value="{{ $id }}" required
                                   @checked($selectedTrip === $id)
                                   class="mt-1 h-5 w-5 flex-shrink-0 border-slate-300 text-fleet-600 focus:ring-fleet-500">
                            <span class="min-w-0">
                                <span class="block font-semibold text-slate-800">
                                    {{ $trip->route_details['origin'] ?? 'Start' }} → {{ $trip->route_details['destination'] ?? 'Destination' }}
                                </span>
                                <span class="block text-sm text-slate-500">
                                    {{ $vehicles->get((string) $trip->vehicle_id)?->plate_number ?? 'Unknown vehicle' }}
                                    @if ($isManager) · {{ $driverLabels[(string) $trip->driver_id] ?? 'Unknown driver' }} @endif
                                </span>
                                @php $onTrip = $trip->status === \App\Models\Trip::STATUS_IN_PROGRESS; @endphp
                                <span class="mt-1 inline-flex items-center gap-1.5 text-xs font-medium {{ $onTrip ? 'text-emerald-700' : 'text-slate-500' }}">
                                    @if ($onTrip)
                                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span> On the road now
                                    @else
                                        Completed {{ $trip->actual_end_time?->format('d M, H:i') }}
                                    @endif
                                </span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('trip_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </fieldset>

            {{-- Type --}}
            <fieldset>
                <legend class="{{ $label }}">Expense type</legend>
                <div class="grid grid-cols-2 gap-3">
                    @foreach (\App\Models\TollExpense::TYPES as $value => $text)
                        <label class="flex h-14 cursor-pointer items-center justify-center rounded-xl text-lg font-semibold shadow-sm ring-1"
                               :class="type === @js($value) ? 'bg-fleet-600 text-white ring-fleet-600' : 'bg-white text-slate-700 ring-slate-300'">
                            <input type="radio" name="type" value="{{ $value }}" x-model="type" class="sr-only" required>
                            {{ $text }}
                        </label>
                    @endforeach
                </div>
                @error('type')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </fieldset>

            {{-- Location --}}
            <div>
                <label for="location_name" class="{{ $label }}" x-text="type === 'parking' ? 'Parking location' : 'Toll plaza'">Toll plaza</label>
                <input id="location_name" name="location_name" type="text" required minlength="2" maxlength="120"
                       x-model="location" :list="'locations-' + type" autocomplete="off" enterkeyhint="next"
                       :placeholder="type === 'parking' ? 'e.g. Karwan Bazar Parking' : 'e.g. Padma Bridge Toll Plaza (Mawa)'"
                       class="{{ $field }} @error('location_name') border-red-400 @enderror">
                @foreach ($suggestions as $type => $places)
                    <datalist id="locations-{{ $type }}">
                        @foreach ($places as $place)<option value="{{ $place }}"></option>@endforeach
                    </datalist>
                @endforeach
                @error('location_name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            {{-- Amount --}}
            <div>
                <label for="amount" class="{{ $label }}">Amount paid (BDT)</label>
                <input id="amount" name="amount" type="number" inputmode="decimal" step="0.01" min="0.01" max="100000" required
                       value="{{ old('amount') }}" autocomplete="off" enterkeyhint="done" placeholder="0.00"
                       class="{{ $field }} tabular-nums @error('amount') border-red-400 @enderror">
                @error('amount')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            {{-- Receipt: camera or file --}}
            <div>
                <span class="{{ $label }}">Receipt <span class="font-normal text-slate-400">(optional, photo or PDF up to 4 MB)</span></span>
                <input x-ref="receipt" id="receipt" name="receipt" type="file" accept="image/jpeg,image/png,application/pdf"
                       class="sr-only" @change="receiptChosen($event)">

                <div x-show="!fileName" class="grid grid-cols-2 gap-3">
                    <button type="button" @click="pickReceipt(true)"
                            class="flex h-14 items-center justify-center gap-2 rounded-xl bg-white text-base font-semibold text-slate-700 shadow-sm ring-1 ring-slate-300 active:bg-slate-50">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Take photo
                    </button>
                    <button type="button" @click="pickReceipt(false)"
                            class="flex h-14 items-center justify-center gap-2 rounded-xl bg-white text-base font-semibold text-slate-700 shadow-sm ring-1 ring-slate-300 active:bg-slate-50">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                        Choose file
                    </button>
                </div>

                <div x-show="fileName" x-cloak class="flex items-center gap-3 rounded-xl bg-white p-3 shadow-sm ring-1 ring-slate-200">
                    <template x-if="preview">
                        <img :src="preview" alt="Receipt preview" class="h-16 w-16 flex-shrink-0 rounded-lg object-cover">
                    </template>
                    <template x-if="!preview">
                        <span class="flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-lg bg-red-50 text-xs font-bold text-red-700">PDF</span>
                    </template>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-800" x-text="fileName"></p>
                        <p class="text-xs text-slate-500" x-text="compressing ? 'Shrinking photo…' : fileSize"></p>
                    </div>
                    <button type="button" @click="clearReceipt()" class="min-h-[44px] px-3 text-sm font-semibold text-red-600">Remove</button>
                </div>
                <p x-show="fileError" x-cloak class="mt-1 text-sm text-red-600" x-text="fileError"></p>
                @error('receipt')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            @if ($isManager)
                <div>
                    <label for="logged_at" class="{{ $label }}">Date &amp; time paid</label>
                    <input id="logged_at" name="logged_at" type="datetime-local"
                           value="{{ old('logged_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->format('Y-m-d\TH:i') }}"
                           class="{{ $field }} @error('logged_at') border-red-400 @enderror">
                    @error('logged_at')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            @endif

            {{-- Submit stays reachable above the phone keyboard --}}
            <div class="sticky bottom-0 -mx-1 bg-slate-100/95 px-1 pb-2 pt-3 backdrop-blur">
                <button type="submit" :disabled="submitting || compressing"
                        class="flex h-14 w-full items-center justify-center rounded-xl bg-emerald-600 text-lg font-semibold text-white shadow-md
                               hover:bg-emerald-700 active:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-60">
                    <span x-text="submitting ? 'Saving…' : 'Save expense'">Save expense</span>
                </button>
            </div>
        </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
    function tollExpenseForm(config) {
        // Phone photos are often 3–8 MB; shrink them below the 4 MB limit before upload.
        const MAX_BYTES = 4 * 1024 * 1024;
        const SHRINK_ABOVE_BYTES = 1.5 * 1024 * 1024;
        const MAX_EDGE_PX = 1800;

        return {
            ...config,
            fileName: '',
            fileSize: '',
            preview: '',
            fileError: '',
            compressing: false,
            submitting: false,

            onSubmit(event) {
                // Enter key can submit while a photo is still being shrunk.
                if (this.compressing) {
                    event.preventDefault();
                    return;
                }
                this.submitting = true;
            },

            pickReceipt(useCamera) {
                const input = this.$refs.receipt;
                useCamera ? input.setAttribute('capture', 'environment') : input.removeAttribute('capture');
                input.click();
            },

            async receiptChosen(event) {
                const input = event.target;
                let file = input.files[0];
                this.fileError = '';
                if (!file) return;

                if (file.type.startsWith('image/') && file.size > SHRINK_ABOVE_BYTES) {
                    this.compressing = true;
                    this.fileName = file.name;
                    try {
                        file = await this.shrink(file);
                        const transfer = new DataTransfer();
                        transfer.items.add(file);
                        input.files = transfer.files;
                    } catch (error) {
                        // Older browsers: upload the original and let the server validate it.
                    } finally {
                        this.compressing = false;
                    }
                }

                if (file.size > MAX_BYTES) {
                    this.clearReceipt();
                    this.fileError = 'That file is larger than 4 MB. Take the photo again or choose a smaller file.';
                    return;
                }

                this.setPreview(file);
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
                            : reject(new Error('Could not compress image')), 'image/jpeg', 0.8);
                    };
                    image.onerror = () => { URL.revokeObjectURL(source); reject(new Error('Unreadable image')); };
                    image.src = source;
                });
            },

            setPreview(file) {
                if (this.preview) URL.revokeObjectURL(this.preview);
                this.fileName = file.name;
                this.fileSize = (file.size / 1024 / 1024).toFixed(1) + ' MB';
                this.preview = file.type.startsWith('image/') ? URL.createObjectURL(file) : '';
            },

            clearReceipt() {
                if (this.preview) URL.revokeObjectURL(this.preview);
                this.$refs.receipt.value = '';
                this.fileName = this.fileSize = this.preview = '';
            },
        };
    }
</script>
@endpush
