{{-- Feature 17 — Fleet cost-per-kilometre dashboard (fleet managers). Data: TripCostService::fleetCostAnalytics(). --}}
@extends('layouts.app')

@section('title', 'Fleet Cost Analytics')
@section('page-title', 'Fleet Cost & CPK Analytics')

@push('head')
<style>
    /* Chart roles. Categorical slots follow the validated order: blue, orange, aqua, yellow, magenta, green, violet, red. */
    .viz-root {
        --surface-1: #ffffff;
        --text-primary: #1e293b;
        --text-secondary: #64748b;
        --grid: #e2e8f0;
        --series-1: #257de0;
        --series-2: #f47230;
        --series-3: #00b894;
        --series-4: #f2a600;
        --series-5: #ee7fac;
        --series-6: #008a17;
        --series-7: #6a4ce2;
        --series-8: #ec4647;
        --series-other: #94a3b8;
    }
    html.dark .viz-root {
        --surface-1: #1e293b;
        --text-primary: #e2e8f0;
        --text-secondary: #94a3b8;
        --grid: #334155;
    }
    @media print {
        #sidebar, header, .fc-no-print { display: none !important; }
        .h-screen { height: auto !important; }
        .overflow-hidden, .overflow-y-auto { overflow: visible !important; }
        .fc-card { break-inside: avoid; box-shadow: none !important; }
    }
</style>
@endpush

@section('content')
@php
    $totals      = $analytics['totals'];
    $hasCost     = $totals['total_cost'] > 0;
    $money       = fn (float $v, int $decimals = 0) => 'BDT '.number_format($v, $decimals);
    $exportQuery = array_filter($filters, fn ($v) => $v !== null && $v !== '');
    $inputClass  = 'mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-fleet-500';

    $largestCategory = collect($categories)->keys()->sortByDesc(fn ($key) => $totals[$key])->first();

    // Department colours follow the department (its place in the full, alphabetical list),
    // never its rank, so filtering does not repaint the survivors. Past eight, departments share "Other".
    $departmentSlot = array_flip($options['departments']);

    $chartData = [
        'categories' => collect($categories)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'total' => $totals[$key]])->values(),
        'monthly'    => collect($analytics['monthly'])->map(fn ($m) => [
            'label' => $m['label'],
            'cpk'   => $m['total_km'] > 0 ? $m['cpk'] : null,
            'cost'  => $m['total_cost'],
            'km'    => $m['total_km'],
        ])->values(),
        'vehicles'    => collect($analytics['vehicles'])->where('total_cost', '>', 0)->take(15)->map(fn ($v) => [
            'label' => $v['plate'],
            'department' => $v['department'],
            'total' => $v['total_cost'],
            'cpk'   => $v['cpk'],
            'km'    => $v['total_km'],
        ] + array_intersect_key($v, $categories))->values(),
        'departments' => collect($analytics['departments'])->where('total_cost', '>', 0)->map(fn ($d) => [
            'label' => $d['department'],
            'total' => $d['total_cost'],
            'slot'  => $departmentSlot[$d['department']] ?? 99,
        ])->values(),
    ];
@endphp

<div class="viz-root space-y-6">

    {{-- ================= Filter bar ================= --}}
    <form method="GET" action="{{ route('fleet.analytics.index') }}"
          class="fc-no-print fc-card flex flex-wrap items-end gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
        <div class="min-w-[12rem] flex-1">
            <label for="vehicle_id" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Vehicle</label>
            <select id="vehicle_id" name="vehicle_id" class="{{ $inputClass }}">
                <option value="">All vehicles</option>
                @foreach ($options['vehicles'] as $vehicle)
                    <option value="{{ $vehicle['vehicle_id'] }}" @selected($filters['vehicle_id'] === $vehicle['vehicle_id'])>
                        {{ $vehicle['plate'] }}{{ $vehicle['retired'] ? ' (retired)' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="min-w-[12rem] flex-1">
            <label for="department" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Department</label>
            <select id="department" name="department" class="{{ $inputClass }}">
                <option value="">All departments</option>
                @foreach ($options['departments'] as $department)
                    <option value="{{ $department }}" @selected($filters['department'] === $department)>{{ $department }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="start_date" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Start date</label>
            <input type="date" id="start_date" name="start_date" value="{{ $filters['start_date'] }}" class="{{ $inputClass }}">
        </div>
        <div>
            <label for="end_date" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">End date</label>
            <input type="date" id="end_date" name="end_date" value="{{ $filters['end_date'] }}" class="{{ $inputClass }}">
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="rounded-lg bg-fleet-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-fleet-700">Apply</button>
            <a href="{{ route('fleet.analytics.index') }}" class="rounded-lg px-4 py-2 text-sm font-semibold text-slate-600 ring-1 ring-slate-300 hover:bg-slate-50">Reset</a>
            <a href="{{ route('fleet.analytics.export', $exportQuery) }}"
               class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                Export CSV
            </a>
            <button type="button" onclick="window.print()"
                    class="inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Print
            </button>
        </div>
    </form>

    <p class="text-sm text-slate-500">
        {{ $start->format('d M Y') }} – {{ $end->format('d M Y') }}
        · {{ count($analytics['vehicles']) }} {{ str('vehicle')->plural(count($analytics['vehicles'])) }}
        @if ($filters['department']) · {{ $filters['department'] }} @endif
    </p>

    {{-- ================= KPI cards ================= --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="fc-card rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Fleet cost per km</p>
            @if ($totals['total_km'] > 0)
                <p class="mt-1.5 text-3xl font-bold tabular-nums text-slate-900">{{ number_format($totals['cpk'], 2) }} <span class="text-base font-semibold text-slate-500">BDT/km</span></p>
                <p class="mt-1 text-xs text-slate-500">Total cost ÷ total distance</p>
            @else
                <p class="mt-1.5 text-3xl font-bold text-slate-400">—</p>
                <p class="mt-1 text-xs text-slate-500">No distance recorded in this range</p>
            @endif
        </div>

        <div class="fc-card rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Total operating expenditure</p>
            <p class="mt-1.5 text-3xl font-bold tabular-nums text-slate-900">{{ $money($totals['total_cost']) }}</p>
            <p class="mt-1 text-xs text-slate-500">
                @if ($hasCost)
                    {{ $categories[$largestCategory] }} is the largest share ({{ round($totals[$largestCategory] / $totals['total_cost'] * 100) }}%)
                @else
                    No costs recorded in this range
                @endif
            </p>
        </div>

        <div class="fc-card rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">Total distance driven</p>
            <p class="mt-1.5 text-3xl font-bold tabular-nums text-slate-900">{{ number_format($totals['total_km']) }} <span class="text-base font-semibold text-slate-500">km</span></p>
            <p class="mt-1 text-xs text-slate-500">From fuel-log odometer readings; completed trips fill months without them</p>
        </div>

        <div class="fc-card rounded-xl bg-white p-5 shadow-sm ring-1 {{ $analytics['highest_vehicle'] ? 'ring-amber-300' : 'ring-slate-200' }}">
            <p class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-widest {{ $analytics['highest_vehicle'] ? 'text-amber-700' : 'text-slate-500' }}">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                Highest cost
            </p>
            @if ($analytics['highest_vehicle'])
                @php $hv = $analytics['highest_vehicle']; $hd = $analytics['highest_department']; @endphp
                <dl class="mt-2 space-y-2 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Vehicle</dt>
                        <dd class="font-semibold text-slate-900">{{ $hv['plate'] }} · {{ $money($hv['total_cost']) }}</dd>
                        <dd class="text-xs text-slate-500">{{ $hv['total_km'] > 0 ? number_format($hv['cpk'], 2).' BDT/km' : 'No distance recorded' }} · {{ round($hv['total_cost'] / $totals['total_cost'] * 100) }}% of spend</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Department</dt>
                        <dd class="font-semibold text-slate-900">{{ $hd['department'] }} · {{ $money($hd['total_cost']) }}</dd>
                        <dd class="text-xs text-slate-500">{{ $hd['vehicle_count'] }} {{ str('vehicle')->plural($hd['vehicle_count']) }} · {{ round($hd['total_cost'] / $totals['total_cost'] * 100) }}% of spend</dd>
                    </div>
                </dl>
            @else
                <p class="mt-1.5 text-3xl font-bold text-slate-400">—</p>
                <p class="mt-1 text-xs text-slate-500">No costs recorded in this range</p>
            @endif
        </div>
    </div>

    @if (! $hasCost)
        <div class="fc-card rounded-xl bg-white px-6 py-14 text-center shadow-sm ring-1 ring-slate-200">
            <p class="text-sm font-semibold text-slate-700">No fuel, toll, maintenance or insurance costs in this range.</p>
            <p class="mt-1 text-sm text-slate-500">Widen the dates or clear the vehicle and department filters.</p>
        </div>
    @else
        {{-- ================= Charts ================= --}}
        <section class="fc-card rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-sm font-semibold text-slate-800">Monthly cost per km (BDT/km)</h2>
                <p class="text-xs text-slate-500">Months with no recorded distance are left blank</p>
            </div>
            <div class="relative mt-3 h-64">
                <canvas id="cpk-trend" role="img" aria-label="Line chart of monthly cost per kilometre. Values are in the table below."></canvas>
            </div>
        </section>

        <div class="grid gap-6 xl:grid-cols-5">
            <section class="fc-card rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 xl:col-span-3">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-sm font-semibold text-slate-800">Cost breakdown per vehicle</h2>
                    @if (collect($analytics['vehicles'])->where('total_cost', '>', 0)->count() > 15)
                        <p class="text-xs text-slate-500">Top 15 by total cost · all vehicles in the table</p>
                    @endif
                </div>
                <div class="relative mt-3" style="height: {{ max(180, count($chartData['vehicles']) * 34 + 70) }}px">
                    <canvas id="vehicle-breakdown" role="img" aria-label="Stacked bar chart of fuel, tolls and parking, maintenance and parts, and insurance cost per vehicle."></canvas>
                </div>
            </section>

            <section class="fc-card rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 xl:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-slate-800">Expense share</h2>
                    <div class="fc-no-print inline-flex rounded-lg bg-slate-100 p-1 text-xs font-semibold" role="group" aria-label="Group expense share by">
                        <button type="button" data-share="category" aria-pressed="true" class="rounded-md px-3 py-1 transition">By category</button>
                        <button type="button" data-share="department" aria-pressed="false" class="rounded-md px-3 py-1 transition">By department</button>
                    </div>
                </div>
                <div class="mt-4 flex flex-col items-center gap-5 sm:flex-row xl:flex-col 2xl:flex-row">
                    <div class="relative h-48 w-48 flex-shrink-0">
                        <canvas id="expense-share" role="img" aria-label="Doughnut chart of expense share. Values are listed beside it."></canvas>
                    </div>
                    <ul id="expense-share-list" class="w-full space-y-2 text-sm"></ul>
                </div>
            </section>
        </div>
    @endif

    {{-- ================= Per-vehicle table ================= --}}
    <section class="fc-card overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-200 px-5 py-3">
            <h2 class="text-sm font-semibold text-slate-800">Per-vehicle financial breakdown</h2>
            <p class="fc-no-print text-xs text-slate-500">Select a column heading to sort</p>
        </div>
        <div class="overflow-x-auto">
            <table id="vehicle-table" class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        @foreach ([
                            ['plate', 'Vehicle', 'text'],
                            ['department', 'Department', 'text'],
                            ['total_km', 'Total km', 'number'],
                            ['fuel_cost', 'Fuel', 'number'],
                            ['toll_parking_cost', 'Tolls & parking', 'number'],
                            ['maintenance_parts_cost', 'Maint. & parts', 'number'],
                            ['insurance_cost', 'Insurance', 'number'],
                            ['tire_cost', 'Tires', 'number'],
                            ['total_cost', 'Total cost', 'number'],
                            ['cpk', 'CPK', 'number'],
                        ] as [$key, $label, $type])
                            <th scope="col" class="px-4 py-3 {{ $type === 'number' ? 'text-right' : 'text-left' }}"
                                @if ($key === 'total_cost') aria-sort="descending" @endif>
                                <button type="button" data-sort-key="{{ $key }}" data-sort-type="{{ $type }}"
                                        class="inline-flex items-center gap-1 uppercase tracking-wide hover:text-slate-800">
                                    {{ $label }}<span class="sort-indicator text-slate-400" aria-hidden="true">{{ $key === 'total_cost' ? '↓' : '' }}</span>
                                </button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($analytics['vehicles'] as $row)
                        <tr class="hover:bg-slate-50"
                            data-plate="{{ $row['plate'] }}" data-department="{{ $row['department'] }}"
                            data-total_km="{{ $row['total_km'] }}" data-fuel_cost="{{ $row['fuel_cost'] }}"
                            data-toll_parking_cost="{{ $row['toll_parking_cost'] }}" data-maintenance_parts_cost="{{ $row['maintenance_parts_cost'] }}"
                            data-insurance_cost="{{ $row['insurance_cost'] }}" data-tire_cost="{{ $row['tire_cost'] }}" data-total_cost="{{ $row['total_cost'] }}"
                            data-cpk="{{ $row['total_km'] > 0 ? $row['cpk'] : -1 }}">
                            <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-slate-800">
                                {{ $row['plate'] }}
                                @if ($row['retired'])<span class="ml-1 font-sans text-xs font-normal text-slate-400">retired</span>@endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $row['department'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-700"
                                title="{{ ['fuel' => 'From fuel-log odometer readings', 'trips' => 'From completed trips', 'mixed' => 'Fuel logs, plus trips for months without them', 'none' => 'No distance recorded'][$row['km_source']] }}">
                                {{ number_format($row['total_km'], 1) }}@if ($row['km_source'] === 'trips' || $row['km_source'] === 'mixed')<span class="text-slate-400">*</span>@endif
                            </td>
                            @foreach (array_keys($categories) as $key)
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($row[$key], 2) }}</td>
                            @endforeach
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-slate-900">{{ number_format($row['total_cost'], 2) }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-900">{{ $row['total_km'] > 0 ? number_format($row['cpk'], 2) : '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-10 text-center text-sm text-slate-500">No vehicles match these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if (count($analytics['vehicles']) > 0)
                    <tfoot class="border-t-2 border-slate-200 bg-slate-50 font-semibold text-slate-900">
                        <tr>
                            <th scope="row" colspan="2" class="px-4 py-3 text-left">Fleet total</th>
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format($totals['total_km'], 1) }}</td>
                            @foreach (array_keys($categories) as $key)
                                <td class="px-4 py-3 text-right tabular-nums">{{ number_format($totals[$key], 2) }}</td>
                            @endforeach
                            <td class="px-4 py-3 text-right tabular-nums">{{ number_format($totals['total_cost'], 2) }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $totals['total_km'] > 0 ? number_format($totals['cpk'], 2) : '—' }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <p class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500">
            Amounts in BDT. Insurance premiums are spread evenly over each policy's term. Maintenance counts completed and closed work orders.
            <span class="text-slate-400">*</span> Distance includes completed trips for months without fuel-log odometer readings.
        </p>
    </section>
</div>

<script type="application/json" id="fleet-cost-data">@json($chartData)</script>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const root = document.querySelector('.viz-root');
    const css = (name) => getComputedStyle(root).getPropertyValue(name).trim();
    const money = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const whole = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
    const bdt = (v) => 'BDT ' + money.format(v);

    // ---------------- Sortable table (works without Chart.js) ----------------
    const table = document.getElementById('vehicle-table');
    if (table) {
        const tbody = table.tBodies[0];
        table.querySelectorAll('[data-sort-key]').forEach((button) => {
            button.addEventListener('click', () => {
                const key = button.dataset.sortKey;
                const numeric = button.dataset.sortType === 'number';
                const th = button.closest('th');
                const ascending = th.getAttribute('aria-sort') !== 'ascending' && !(th.getAttribute('aria-sort') === null && numeric);
                const rows = Array.from(tbody.querySelectorAll('tr[data-plate]'));

                rows.sort((a, b) => {
                    const x = a.dataset[key] ?? '';
                    const y = b.dataset[key] ?? '';
                    const order = numeric ? parseFloat(x) - parseFloat(y) : x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' });
                    return ascending ? order : -order;
                });
                rows.forEach((row) => tbody.appendChild(row));

                table.querySelectorAll('thead th').forEach((cell) => {
                    cell.removeAttribute('aria-sort');
                    const indicator = cell.querySelector('.sort-indicator');
                    if (indicator) indicator.textContent = '';
                });
                th.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
                button.querySelector('.sort-indicator').textContent = ascending ? '↑' : '↓';
            });
        });
    }

    const data = JSON.parse(document.getElementById('fleet-cost-data').textContent);
    if (typeof Chart === 'undefined' || !document.getElementById('cpk-trend')) {
        return; // Chart.js blocked or nothing to draw: the table still carries every figure.
    }

    // Charts read their colours once, so redraw the page when the theme is switched.
    const wasDark = document.documentElement.classList.contains('dark');
    new MutationObserver(() => {
        if (document.documentElement.classList.contains('dark') !== wasDark) location.reload();
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

    const series = [1, 2, 3, 4, 5, 6, 7, 8].map((i) => css('--series-' + i));
    const other = css('--series-other');
    const surface = css('--surface-1');

    Chart.defaults.font.family = 'Inter, ui-sans-serif, system-ui';
    Chart.defaults.font.size = 12;
    Chart.defaults.color = css('--text-secondary');
    Chart.defaults.plugins.tooltip.backgroundColor = '#1e293b';
    Chart.defaults.plugins.tooltip.padding = 10;
    Chart.defaults.plugins.tooltip.boxPadding = 4;
    Chart.defaults.plugins.legend.labels.boxWidth = 12;
    Chart.defaults.plugins.legend.labels.boxHeight = 12;
    Chart.defaults.plugins.legend.labels.color = css('--text-primary');

    const grid = { color: css('--grid'), drawTicks: false };

    // ---------------- Chart 1: monthly CPK line ----------------
    new Chart(document.getElementById('cpk-trend'), {
        type: 'line',
        data: {
            labels: data.monthly.map((m) => m.label),
            datasets: [{
                label: 'Cost per km',
                data: data.monthly.map((m) => m.cpk),
                borderColor: series[0],
                backgroundColor: series[0],
                borderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                pointBorderColor: surface,
                pointBorderWidth: 2,
                spanGaps: false,
                tension: 0,
            }],
        },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => ctx.parsed.y === null ? 'No distance recorded' : money.format(ctx.parsed.y) + ' BDT/km',
                        afterLabel: (ctx) => {
                            const m = data.monthly[ctx.dataIndex];
                            return [bdt(m.cost) + ' spent', whole.format(m.km) + ' km driven'];
                        },
                    },
                },
            },
            scales: {
                x: { grid: { display: false }, border: { color: css('--grid') } },
                y: {
                    beginAtZero: true,
                    grid,
                    border: { display: false },
                    ticks: { padding: 8, callback: (v) => money.format(v) },
                    title: { display: true, text: 'BDT per km' },
                },
            },
        },
    });

    // ---------------- Chart 2: stacked cost per vehicle ----------------
    // Draws each bar's total at its end: one direct label per vehicle, not per segment.
    const totalLabels = {
        id: 'totalLabels',
        afterDatasetsDraw(chart) {
            const { ctx } = chart;
            const last = chart.getSortedVisibleDatasetMetas().at(-1);
            if (!last) return;
            ctx.save();
            ctx.font = '600 11px Inter, ui-sans-serif, system-ui';
            ctx.fillStyle = css('--text-primary');
            ctx.textBaseline = 'middle';
            last.data.forEach((bar, i) => {
                const total = chart.data.datasets.reduce((sum, ds, d) => sum + (chart.isDatasetVisible(d) ? (ds.data[i] || 0) : 0), 0);
                if (total > 0) ctx.fillText(whole.format(total), bar.x + 6, bar.y);
            });
            ctx.restore();
        },
    };

    new Chart(document.getElementById('vehicle-breakdown'), {
        type: 'bar',
        data: {
            labels: data.vehicles.map((v) => v.label),
            datasets: data.categories.map((category, i) => ({
                label: category.label,
                data: data.vehicles.map((v) => v[category.key]),
                backgroundColor: series[i],
                borderColor: surface,
                borderWidth: { right: 2 },
                borderRadius: 4,
                borderSkipped: 'start',
                barThickness: 18,
            })),
        },
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            layout: { padding: { right: 64 } },
            interaction: { mode: 'index', intersect: false, axis: 'y' },
            plugins: {
                legend: { position: 'top', align: 'start' },
                tooltip: {
                    callbacks: {
                        label: (ctx) => ctx.dataset.label + ': ' + bdt(ctx.parsed.x),
                        footer: (items) => {
                            const v = data.vehicles[items[0].dataIndex];
                            return ['Total: ' + bdt(v.total), v.km > 0 ? 'CPK: ' + money.format(v.cpk) + ' BDT/km' : 'No distance recorded', v.department];
                        },
                    },
                },
            },
            scales: {
                x: { stacked: true, beginAtZero: true, grid, border: { display: false }, ticks: { callback: (v) => whole.format(v) }, title: { display: true, text: 'BDT' } },
                y: { stacked: true, grid: { display: false }, border: { color: css('--grid') }, ticks: { color: css('--text-primary'), font: { family: 'ui-monospace, monospace' } } },
            },
        },
        plugins: [totalLabels],
    });

    // ---------------- Chart 3: expense share doughnut ----------------
    const shares = {
        category: data.categories
            .filter((c) => c.total > 0)
            .map((c) => ({ label: c.label, total: c.total, color: series[data.categories.indexOf(c)] })),
        department: (() => {
            const named = data.departments.filter((d) => d.slot < series.length)
                .map((d) => ({ label: d.label, total: d.total, color: series[d.slot] }));
            const rest = data.departments.filter((d) => d.slot >= series.length).reduce((sum, d) => sum + d.total, 0);
            return rest > 0 ? [...named, { label: 'Other departments', total: rest, color: other }] : named;
        })(),
    };

    const shareList = document.getElementById('expense-share-list');
    const shareChart = new Chart(document.getElementById('expense-share'), {
        type: 'doughnut',
        data: { labels: [], datasets: [{ data: [], backgroundColor: [], borderColor: surface, borderWidth: 2, hoverOffset: 4 }] },
        options: {
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => {
                            const sum = ctx.dataset.data.reduce((a, b) => a + b, 0);
                            return ctx.label + ': ' + bdt(ctx.parsed) + ' (' + Math.round(ctx.parsed / sum * 100) + '%)';
                        },
                    },
                },
            },
        },
    });

    function showShare(mode) {
        const rows = shares[mode];
        const sum = rows.reduce((a, r) => a + r.total, 0);

        shareChart.data.labels = rows.map((r) => r.label);
        shareChart.data.datasets[0].data = rows.map((r) => r.total);
        shareChart.data.datasets[0].backgroundColor = rows.map((r) => r.color);
        shareChart.update();

        // The list is the readable companion to the doughnut: name, amount and share for every slice.
        shareList.replaceChildren(...rows.map((r) => {
            const li = document.createElement('li');
            li.className = 'flex items-center gap-2';
            const swatch = document.createElement('span');
            swatch.className = 'h-3 w-3 flex-shrink-0 rounded-sm';
            swatch.style.background = r.color;
            const name = document.createElement('span');
            name.className = 'flex-1 truncate text-slate-700';
            name.textContent = r.label;
            const value = document.createElement('span');
            value.className = 'tabular-nums text-slate-900';
            value.textContent = whole.format(r.total);
            const pct = document.createElement('span');
            pct.className = 'w-10 text-right tabular-nums text-slate-500';
            pct.textContent = Math.round(r.total / sum * 100) + '%';
            li.append(swatch, name, value, pct);
            return li;
        }));

        document.querySelectorAll('[data-share]').forEach((button) => {
            const active = button.dataset.share === mode;
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
            button.classList.toggle('bg-white', active);
            button.classList.toggle('shadow-sm', active);
            button.classList.toggle('text-slate-900', active);
            button.classList.toggle('text-slate-500', !active);
        });
    }

    document.querySelectorAll('[data-share]').forEach((button) => button.addEventListener('click', () => showShare(button.dataset.share)));
    showShare('category');
})();
</script>
@endpush
