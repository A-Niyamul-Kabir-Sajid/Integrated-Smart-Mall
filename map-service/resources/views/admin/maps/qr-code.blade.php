@php
    $checkpoint = $row['checkpoint'];
    $code = $row['anchor']->checkpoint_code;
    $printable = $row['url'] !== null && $checkpoint->isActive();
@endphp
@extends('layouts.app', ['title' => 'QR code '.$code.' · '.$map->name])

@section('content')
@include('admin.maps.partials.qr-style')
<h1>QR code {{ $code }}{{ $row['label'] ? ': '.$row['label'] : '' }}</h1>
<p class="lead"><a href="{{ route('admin.maps.qr-codes', $map) }}#qr-{{ $code }}">All QR codes of {{ $map->name }}</a> · <a href="{{ route('admin.maps.show', $map) }}">Open the 3D editor</a></p>

<div class="card" id="qr-item" @if ($printable) data-qr-item data-url="{{ $row['url'] }}" data-background="{{ $row['background'] }}" data-code="{{ $code }}" data-mall="{{ $map->mall_ref }}" data-width-cm="{{ round($row['width_m'] * 100, 1) }}" @endif>
    @if ($printable)
        <div class="qr qr-big" data-qr-box data-margin="4" role="img" aria-label="QR code for {{ $code }}"></div>
        <p class="no-print" style="text-align:center; margin-bottom:0">
            <button type="button" data-qr-action="print" title="One A4 page, the black square {{ round($row['width_m'] * 100, 1) }} cm wide">Print sign at real size</button>
            <button type="button" data-qr-action="svg" title="The black square measures {{ round($row['width_m'] * 100, 1) }} cm in the file">Download SVG</button>
            <button type="button" data-qr-action="png">Download PNG</button>
        </p>
    @elseif ($checkpoint === null)
        <p class="muted" style="margin:0"><span class="badge off">no address</span> This code gets its printed address when the map has a mall: use <b>Set mall</b> on the <a href="{{ route('admin.maps.index') }}">Maps</a> page.</p>
    @else
        <p class="muted" style="margin:0"><span class="badge bad">retired</span> Scanning this code says it is no longer in use, so it is not printed or downloaded. <b>Reactivate</b> it below to print it again.</p>
    @endif
</div>

<div class="card">
    <h2>Where it hangs</h2>
    <dl class="facts">
        <dt>State</dt>
        <dd>
            @if ($checkpoint === null)
                <span class="badge off">no address</span>
            @else
                <span class="badge {{ $checkpoint->isActive() ? 'ok' : 'bad' }}">{{ $checkpoint->isActive() ? 'active' : 'retired' }}</span>
                @if ($checkpoint->isActive())
                    @include('admin.maps.partials.qr-placement', ['placement' => $row['placement'], 'floor' => $row['floor_code'], 'detail' => true])
                @endif
            @endif
        </dd>
        <dt>Place</dt>
        <dd>floor {{ $row['floor_code'] }}{{ $row['height_m'] === null ? '' : ', its centre '.number_format($row['height_m'], 2).' m above the floor' }}, facing {{ rtrim(rtrim(number_format($row['yaw_deg'], 1), '0'), '.') }}° (node <code>{{ $row['anchor']->node->node_code }}</code>)</dd>
        <dt>Printed size</dt>
        <dd>the black square {{ round($row['width_m'] * 100, 1) }} cm wide</dd>
        <dt>Address</dt>
        <dd>@if ($row['url'])<code data-copy title="Click to copy">{{ $row['url'] }}</code>@else — @endif</dd>
        @if ($checkpoint !== null)
            <dt>Colour</dt>
            <dd><span class="swatch" style="background: {{ $row['background'] }}"></span> {{ $row['background'] }}{{ $row['own_background'] !== null ? ' (its own colour)' : ($mallBackground !== null ? " (the mall's colour)" : ' (white)') }}</dd>
        @endif
    </dl>
    @if ($printable && $row['placement']['state'] !== 'checked')
        <form method="post" action="{{ route('admin.maps.qr-codes.check', [$map, $code]) }}" class="inline">@csrf<button type="submit">Mark checked</button></form>
        <span class="muted">after checking that the sign hangs there.</span>
    @endif
</div>

<div class="card no-print">
    <h2>Name</h2>
    <p class="muted">The name of the code's place, shown on its sign, in the 3D editor and, once this map is published, to visitors who scan it. Renaming keeps its address: printed codes keep working.</p>
    <form method="post" action="{{ route('admin.maps.qr-codes.rename', [$map, $code]) }}" class="inline">
        @csrf @method('PATCH')
        <input type="text" name="name" value="{{ old('name', $row['label']) }}" maxlength="{{ \App\Services\NodeCatalog::NAME_MAX }}" aria-label="Name of QR code {{ $code }}" style="min-width:320px">
        <button type="submit">Save name</button>
    </form>
    <p class="muted" style="font-size:12px; margin-bottom:0">Empty: the name the map package gave it (a code placed in the 3D editor always keeps a name).</p>
</div>

@if ($checkpoint !== null)
    <div class="card no-print">
        <h2>Background colour</h2>
        <p class="muted">This code's own colour; without one it prints on the mall's colour ({{ $mallBackground ?? 'white' }}), which the <a href="{{ route('admin.maps.qr-codes', $map) }}">QR codes page</a> sets. Trying a colour redraws the code above; prints and downloads use it once saved. Its address stays the same.</p>
        <form method="post" action="{{ route('admin.maps.qr-codes.background', [$map, $code]) }}" class="inline colour-form">
            @csrf @method('PATCH')
            <input type="color" name="qr_background" value="{{ old('qr_background', $row['background']) }}" data-qr-preview="#qr-item" aria-label="Background colour of QR code {{ $code }}">
            <button type="submit">Save colour</button>
            <span class="verdict" data-qr-verdict></span>
        </form>
        @if ($row['own_background'] !== null)
            <form method="post" action="{{ route('admin.maps.qr-codes.background', [$map, $code]) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="qr_background" value=""><button type="submit">Use the mall's colour</button></form>
        @endif
    </div>

    <div class="card no-print">
        <h2>Address</h2>
        <p class="muted"><b>Retire</b> a code that was taken down: scanning it then says it is no longer in use. <b>New address</b> when a printed code must stop working: print it again and mark it checked once it hangs. <b>Delete</b> removes this QR code from the map.</p>
        <div class="actions">
            @if ($checkpoint->isActive())
                <form method="post" action="{{ route('admin.checkpoints.retire', $checkpoint) }}" class="inline">@csrf<button type="submit">Retire</button></form>
            @else
                <form method="post" action="{{ route('admin.checkpoints.reactivate', $checkpoint) }}" class="inline">@csrf<button type="submit">Reactivate</button></form>
            @endif
            <form method="post" action="{{ route('admin.checkpoints.replace', $checkpoint) }}" class="inline" onsubmit="return confirm('Give {{ $code }} a new address? Codes printed with the old one stop working.')">@csrf<button class="danger" type="submit">New address</button></form>
            <form method="post" action="{{ route('admin.maps.qr-codes.destroy', [$map, $code]) }}" class="inline" onsubmit="return confirm('Delete QR code {{ $code }} from this map? Scanning it will stop working.')">@csrf @method('DELETE')<button class="danger" type="submit">Delete</button></form>
        </div>
    </div>
@else
    <div class="card no-print">
        <h2>Remove from map</h2>
        <p class="muted">Remove this QR code from the map permanently.</p>
        <div class="actions">
            <form method="post" action="{{ route('admin.maps.qr-codes.destroy', [$map, $code]) }}" class="inline" onsubmit="return confirm('Delete QR code {{ $code }} from this map?')">@csrf @method('DELETE')<button class="danger" type="submit">Delete</button></form>
        </div>
    </div>
@endif

<div class="signs" aria-hidden="true">
    @if ($printable)
        @include('admin.maps.partials.qr-sign', ['row' => $row])
    @endif
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script type="module">
    import { mount } from '{{ asset('theme/qr.js') }}?v=1';
    mount(document, window.qrcode);
</script>
@endsection
