<section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h3 class="font-semibold text-slate-900">Digital waybill</h3>
    @if($trip->waybill)
        <p class="mt-2 text-sm">Reference: <strong>{{ $trip->waybill['reference'] }}</strong></p>
        @if($trip->status === 'Cancelled')
            <p class="mt-3 text-sm font-semibold text-red-700">Trip cancelled. This waybill is no longer valid.</p>
        @else
            <div class="mt-4 flex flex-wrap items-center gap-3">
                @if($waybillAvailable)
                    <a href="{{ route('trips.waybill.download', $trip) }}" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Download challan PDF</a>
                @else
                    <p class="text-sm text-amber-800">Waybill PDF unavailable. Contact the Fleet Manager.</p>
                @endif
            </div>
        @endif
    @else
        <p class="mt-2 text-sm text-slate-500">This trip predates the waybill feature. A waybill is created automatically when a new trip is dispatched.</p>
    @endif
</section>
