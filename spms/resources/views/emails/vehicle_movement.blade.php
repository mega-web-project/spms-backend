<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $movement->chit_number }}</title>
</head>
<body>
    <p>Hello {{ $fullName }},</p>

    <p>
        @switch($event)
            @case('requested')
                <strong>{{ $movement->requester_name }}</strong>@if ($movement->department) ({{ $movement->department }})@endif has requested a vehicle.
                @break
            @case('approved')
                Your vehicle request is approved. The driver signs the chit at the gate before leaving.
                @break
            @case('declined')
                Your vehicle request was declined.
                @break
            @case('cancelled')
                This vehicle trip has been cancelled.
                @break
        @endswitch
    </p>

    <p>
        Chit: <strong>{{ $movement->chit_number }}</strong><br>
        Destination: {{ $movement->destination }}<br>
        Purpose: {{ $movement->purpose }}<br>
        Leaving: {{ $leaves }}<br>
        Back by: {{ $returns }}
        @if ($event === 'approved')
            <br>Vehicle: <strong>{{ $movement->vehicle?->plate_number }}</strong>
            <br>Driver: {{ $movement->driver?->full_name }}, {{ $movement->driver?->phone }}
        @endif
    </p>

    @if ($event === 'requested' && $movement->trip_type)
        <p>
            Type of purpose: {{ $movement->purpose_labels }}<br>
            Trip type: {{ $movement::TRIP_TYPES[$movement->trip_type] ?? $movement->trip_type }}<br>
            Vehicle wanted: {{ $movement::VEHICLE_TYPES[$movement->vehicle_type_requested] ?? 'No preference' }}<br>
            Passengers: {{ count($movement->passengers ?? []) }}<br>
            Goods to carry: {{ $movement->goods_to_carry ?: 'None' }}<br>
            Driver: {{ $movement->driver_type === 'staff' ? "{$movement->staff_driver_name} (staff, licence {$movement->staff_driver_license})" : 'Company driver' }}<br>
            Contact: {{ $movement->contact_phone }}, {{ $movement->requester_email }}
        </p>
    @endif

    @if ($movement->notes && $event === 'requested')
        <p>Notes: {{ $movement->notes }}</p>
    @endif

    @if ($movement->decision_note && in_array($event, ['approved', 'declined'], true))
        <p>{{ $event === 'declined' ? 'Reason' : 'Note from logistics' }}: {{ $movement->decision_note }}</p>
    @endif

    @if (! $readerHasAccount && $event === 'approved')
        <p>To change or cancel this trip, contact logistics and give them the chit number.</p>
    @endif

    @if ($url)
        <p>
            <a href="{{ $url }}"
               style="display:inline-block;padding:10px 20px;
               background:#f59f0a;color:#080c16;font-weight:bold;text-decoration:none;
               border-radius:5px;">
                Open in SPMS
            </a>
        </p>
    @endif

    <p>Regards,<br>SPMS Team</p>
</body>
</html>
