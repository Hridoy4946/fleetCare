{{-- Feature 11: Automated Maintenance Alert & Mileage Threshold Engine.
     Service schedule by mileage and by time, used for approaching / due /
     grace-exceeded alerts and dispatch blocking. Works for create and edit. --}}
@php($v = $vehicle ?? null)
<div class="bg-white p-6 rounded-xl shadow-sm ring-1 ring-slate-200 space-y-4">
    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-700 pb-2 border-b border-slate-100">
        4. Maintenance Service Schedule
    </h3>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Last Service Odometer (km)</label>
            <input type="number" name="last_service_km" min="0" step="0.1"
                   value="{{ old('last_service_km', $v?->last_service_km) }}"
                   class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Service Interval (km)</label>
            <input type="number" name="service_interval_km" min="1" step="1"
                   value="{{ old('service_interval_km', $v?->service_interval_km ?? 10000) }}"
                   class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Service Interval (days)</label>
            <input type="number" name="service_interval_days" min="1" max="3650"
                   value="{{ old('service_interval_days', $v?->service_interval_days ?? 180) }}"
                   class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Last Service Date</label>
            <input type="date" name="last_service_at"
                   value="{{ old('last_service_at', $v?->last_service_at?->format('Y-m-d')) }}"
                   class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Next Service Date</label>
            <input type="date" name="next_service_at"
                   value="{{ old('next_service_at', $v?->next_service_at?->format('Y-m-d')) }}"
                   class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-fleet-500 focus:outline-none" />
        </div>
    </div>
    <p class="text-[11px] text-slate-500">Warnings start at 90% of either interval; dispatch is blocked once the configured grace period is exceeded.</p>
</div>
