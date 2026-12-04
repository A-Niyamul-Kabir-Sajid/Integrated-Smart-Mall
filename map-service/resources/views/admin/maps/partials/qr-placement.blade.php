{{-- Whether a printed QR code hangs where the map places it (ISM-196): $placement from CheckpointRegistry::placement(), $floor where the map places it, $timezone for dates, $detail to say why, $badge false for the sentence alone. --}}
@php
    $when = $placement === null || $placement['checked_at'] === null ? '' : $placement['checked_at']->timezone($timezone)->format('j M Y, H:i');
    $why = match ($placement['state'] ?? null) {
        'checked' => "Checked on {$when}.",
        'moved' => $placement['checked_floor'] !== $floor
            ? "Checked on {$when} on floor {$placement['checked_floor']}; the map now places it on floor {$floor}. Check the sign, then mark it checked."
            : "Checked on {$when}; the map now places it ".number_format($placement['moved_m'], 2).' m away'.($placement['turned_deg'] > 0 ? ', turned '.rtrim(rtrim(number_format($placement['turned_deg'], 1), '0'), '.').'°' : '').'. Check the sign, then mark it checked.',
        'new' => 'Not checked yet: hang it where the map places it, then mark it checked.',
        default => '',
    };
@endphp
@if ($placement === null)
    <span class="badge off">no address</span>
@else
    @if ($badge ?? true)<span @class(['badge', 'ok' => $placement['state'] === 'checked', 'warn' => $placement['state'] !== 'checked']) data-placement="{{ $placement['state'] }}" title="{{ $why }}">{{ $placement['state'] }}</span>@endif
    @if ($detail ?? false)<span class="muted">{{ $why }}</span>@endif
@endif
