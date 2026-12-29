<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $document['reference'] }}</title>
    <style>
        @page { margin: 36px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #172033; }
        h1 { color: #174b6c; font-size: 22px; margin: 0 0 6px; }
        h2 { font-size: 13px; margin: 24px 0 8px; }
        .muted { color: #64748b; }
        .header { border-bottom: 3px solid #174b6c; padding-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #cbd5e1; padding: 8px; word-wrap: break-word; vertical-align: top; }
        th { background: #edf4f8; text-align: left; }
        .right { text-align: right; }
        .signatures { margin-top: 65px; }
        .signatures td { border: 0; text-align: center; }
        .notes { white-space: pre-wrap; }
    </style>
</head>
<body>
<div class="header">
    <h1>FleetCare</h1>
    <strong>DIGITAL WAYBILL / DELIVERY CHALLAN</strong>
    <p>Reference: <strong>{{ $document['reference'] }}</strong></p>
    <span class="muted">Issued: {{ $document['issued_at'] }} | Issued by: {{ $document['issued_by'] }}</span>
</div>
<h2>Trip and assignment</h2>
<table>
    <tr><th>Vehicle</th><td>{{ $document['vehicle'] }}<br>{{ $document['vehicle_description'] }}</td><th>Driver</th><td>{{ $document['driver'] }}<br>License: {{ $document['license'] }}</td></tr>
    <tr><th>Origin</th><td>{{ $document['origin'] }}</td><th>Destination</th><td>{{ $document['destination'] }}</td></tr>
    <tr><th>Departure</th><td>{{ $document['departure'] }}</td><th>Planned arrival</th><td>{{ $document['arrival'] }}</td></tr>
    <tr><th>Purpose</th><td colspan="3">{{ $document['purpose'] }}</td></tr>
    <tr><th>Trip ID</th><td colspan="3">{{ $document['trip_id'] }}</td></tr>
</table>
<p class="muted">Schedule timezone: {{ $document['timezone'] }}. Estimated distance: {{ $document['distance_km'] === null ? 'Not recorded' : $document['distance_km'].' km' }}.</p>
<h2>Load details</h2>
<p>{{ $document['load_details'] ?? 'Not recorded' }}</p>
@if($document['notes'])<h2>Instructions</h2><p class="notes">{{ $document['notes'] }}</p>@endif
<table class="signatures"><tr><td>______________________<br>Authorized by</td><td>______________________<br>Driver signature</td><td>______________________<br>Recipient signature</td></tr></table>
<p class="muted">This document records details at dispatch. Check the trip record for its current status or cancellation.</p>
</body>
</html>
