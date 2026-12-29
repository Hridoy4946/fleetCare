<section id="trip-telematics"
         data-feed="{{ route('trips.telematics', $trip) }}"
         data-demo-interval="{{ \App\Services\TelematicsFeedService::DEMO_INTERVAL_MS }}"
         data-demo-max-step="{{ \App\Services\TelematicsFeedService::DEMO_MAX_STEP }}"
         @if($canSimulateGps && $trip->status === 'In Progress')
         data-simulator="{{ route('trips.telematics.simulate', $trip) }}"
         data-csrf="{{ csrf_token() }}"
         @endif
         class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h3 class="font-semibold text-slate-900">Live GPS telemetry</h3>
            <div class="mt-2 flex flex-wrap items-center gap-3" aria-live="polite">
                <span data-gps-speed class="text-2xl font-bold tabular-nums">— km/h</span>
                <span data-gps-alert hidden class="rounded-full bg-red-100 px-3 py-1 text-sm font-semibold text-red-800">
                    Harsh braking
                </span>
            </div>
            <p data-gps-time class="mt-1 text-sm text-slate-500">Waiting for GPS readings…</p>
        </div>
        @if($canSimulateGps && $trip->status === 'In Progress')
            <button type="button" data-gps-toggle class="rounded-lg bg-fleet-700 px-4 py-2 text-sm font-semibold text-white hover:bg-fleet-800 disabled:opacity-50" disabled>
                Start GPS demo
            </button>
        @elseif($canSimulateGps && $trip->status === 'Scheduled')
            <p class="text-sm text-slate-500">Set the trip to In Progress to run the GPS demo.</p>
        @endif
    </div>
    <p data-gps-message class="mt-2 text-sm text-slate-600 empty:hidden" role="status"></p>

    <div class="mt-5 grid gap-5 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h4 class="font-semibold">Vehicle location</h4>
                <a data-gps-map-link hidden target="_blank" rel="noopener noreferrer"
                   class="text-sm font-semibold text-blue-700 underline">Open map</a>
            </div>
            <p class="mt-2 text-sm text-slate-700"><strong>Dispatch origin:</strong> {{ $trip->route_details['origin'] ?? 'Not set' }}</p>
            <p data-gps-origin class="mt-1 text-sm text-slate-600 empty:hidden"></p>
            <p data-gps-coordinates class="mt-1 text-sm tabular-nums text-slate-600">No location received yet.</p>
            <div id="trip-gps-map" hidden aria-label="Vehicle location map"
                 class="relative z-0 mt-2 rounded-lg bg-slate-100" style="height: 260px"></div>
            <p data-gps-map-status class="mt-2 text-xs text-slate-500 empty:hidden"></p>
        </div>
        <div>
            <h4 class="font-semibold">Safety events <span data-gps-safety-count>(0)</span></h4>
            <ul data-gps-safety-list class="mt-2 divide-y divide-slate-100 text-sm">
                <li class="py-2 text-slate-500">No safety events recorded.</li>
            </ul>
        </div>
    </div>
    <div class="mt-5 border-t border-slate-100 pt-4">
        <h4 class="font-semibold">Recent GPS readings</h4>
        <ul data-gps-history class="mt-2 divide-y divide-slate-100 text-sm text-slate-600"></ul>
    </div>
</section>

@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
      integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script id="trip-leaflet" async src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(() => {
    const panel = document.getElementById('trip-telematics');
    const field = name => panel.querySelector('[data-gps-' + name + ']');
    const toggle = field('toggle');
    const mapElement = document.getElementById('trip-gps-map');
    const mapScript = document.getElementById('trip-leaflet');
    let map, marker, point, timer;
    let step = 0;
    let running = false;
    let busy = false;
    let active = true;

    function drawMap(recenter = false) {
        if (!window.L || !point) return;
        field('map-status').textContent = '';
        if (!map) {
            mapElement.hidden = false;
            map = L.map(mapElement).setView(point, 17);
            const tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            });
            tiles.on('tileerror', () => {
                field('map-status').textContent = 'Map tiles could not load. The coordinates are still available above.';
            });
            tiles.addTo(map);
            marker = L.circleMarker(point, {
                radius: 8, color: '#fff', fillColor: '#1d4ed8', fillOpacity: 1,
            }).bindTooltip('Vehicle position').addTo(map);
        } else {
            marker.setLatLng(point);
            if (recenter) map.setView(point, 17);
            else map.panInside(point, { padding: [32, 32], animate: false });
        }
    }

    function describe(reading) {
        const type = (reading.event_type || 'position').replaceAll('_', ' ');
        const speed = reading.speed_kmh == null ? '' : ' · ' + reading.speed_kmh + ' km/h';
        const time = reading.recorded_at ? new Date(reading.recorded_at).toLocaleTimeString() + ' · ' : '';
        const source = reading.source === 'browser_demo' ? ' · Simulated' : '';
        return time + type[0].toUpperCase() + type.slice(1) + speed + source;
    }

    function renderList(fieldName, readings, emptyText) {
        const items = readings.map(reading => {
            const item = document.createElement('li');
            item.className = reading.event_type === 'harsh_braking'
                ? 'py-2 font-medium text-red-800'
                : 'py-2';
            item.textContent = describe(reading);
            return item;
        });
        if (!items.length) {
            const item = document.createElement('li');
            item.className = 'py-2 text-slate-500';
            item.textContent = emptyText;
            items.push(item);
        }
        field(fieldName).replaceChildren(...items);
    }

    function render(feed, recenter = false) {
        const latest = feed.latest;
        active = ['Scheduled', 'In Progress'].includes(feed.trip_status);
        if (!active) running = false;
        field('alert').hidden = latest?.event_type !== 'harsh_braking';

        if (latest) {
            field('speed').textContent = (latest.speed_kmh ?? '—') + ' km/h';
            const time = latest.recorded_at ? new Date(latest.recorded_at).toLocaleTimeString() : '';
            const source = latest.source === 'browser_demo' ? 'Simulated GPS' : 'Last GPS reading';
            field('time').textContent = time ? source + ' · ' + time : source;
            if (Number.isFinite(latest.latitude) && Number.isFinite(latest.longitude)) {
                point = [latest.latitude, latest.longitude];
                const [lat, lng] = point;
                const label = latest.source === 'browser_demo' ? 'Simulated location' : 'Last GPS location';
                field('coordinates').textContent = label + ' · ' + lat.toFixed(5) + ', ' + lng.toFixed(5);
                const link = field('map-link');
                link.href = 'https://www.openstreetmap.org/?mlat=' + lat + '&mlon=' + lng + '#map=16/' + lat + '/' + lng;
                link.hidden = false;
                drawMap(recenter);
            }
        } else {
            field('time').textContent = 'No GPS readings for this trip yet.';
        }

        if (feed.demo_origin) field('origin').textContent = 'Demo starts at ' + feed.demo_origin.label;
        field('safety-count').textContent = '(' + feed.safety.total + ')';
        renderList('safety-list', feed.safety.recent, 'No safety events recorded.');
        renderList('history', feed.recent, 'No readings recorded.');
    }

    async function tick() {
        if (busy) return;
        clearTimeout(timer);
        const simulate = running;
        busy = true;
        try {
            const response = await fetch(simulate ? panel.dataset.simulator : panel.dataset.feed, simulate ? {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': panel.dataset.csrf,
                },
                body: JSON.stringify({ step }),
            } : { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            const feed = await response.json();
            if (!response.ok) {
                if (response.status === 409) active = false;
                throw new Error(feed.message || 'Could not refresh GPS readings.');
            }
            const firstDemoReading = simulate && step === 0;
            if (simulate && ++step > Number(panel.dataset.demoMaxStep)) {
                running = false;
                field('message').textContent = 'GPS demo finished.';
            }
            render(feed, firstDemoReading);
        } catch (error) {
            running = false;
            field('message').textContent = error.message;
        } finally {
            busy = false;
            if (toggle) {
                toggle.textContent = running ? 'Stop GPS demo' : 'Start GPS demo';
                toggle.disabled = !active;
            }
            if (active) timer = setTimeout(tick, running ? Number(panel.dataset.demoInterval) : 10000);
        }
    }

    mapScript.addEventListener('load', () => drawMap());
    mapScript.addEventListener('error', () => {
        field('map-status').textContent = 'Map unavailable. Coordinates and the map link update when readings arrive.';
    });

    toggle?.addEventListener('click', () => {
        if (busy && !running) return;
        running = !running;
        if (running) {
            step = 0;
            field('origin').textContent = '';
        }
        toggle.textContent = running ? 'Stop GPS demo' : 'Start GPS demo';
        toggle.disabled = busy && !running;
        field('message').textContent = running ? 'GPS demo is running.' : 'GPS demo stopped.';
        tick();
    });
    tick();
})();
</script>
@endpush
