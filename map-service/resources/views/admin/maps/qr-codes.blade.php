@extends('layouts.app', ['title' => 'QR codes · '.$map->name])

@section('content')
<style>
    .qr { width:120px; height:120px; background:#fff; border-radius:6px; padding:4px; }
    .qr svg { width:100%; height:100%; display:block; }
    .print-only { display:none; }
    .signs { display:none; }
    @media print {
        @page { margin:8mm; }
        header, .actions, .no-print, .flash { display:none !important; }
        body, .card { background:#fff !important; color:#000 !important; border:0 !important; }
        .print-only { display:block; }
        tr { break-inside:avoid; }
        body.print-signs main > :not(.signs) { display:none !important; }
        body.print-signs .signs { display:block; }
        .sign { break-after:page; text-align:center; color:#000; font:16px/1.4 system-ui, sans-serif; }
        .sign:last-child { break-after:auto; }
        .sign-qr svg { display:block; margin:0 auto; }
        .sign-code { font-size:30px; font-weight:700; margin:10px 0 2px; }
        .sign-note { font-size:12px; margin-top:14px; }
    }
</style>
<h1>QR codes: {{ $map->name }}</h1>
<p class="lead">The QR codes placed in this map. A printed code holds only its random address; scanning it opens the Smart Mall app, which asks this service where the code hangs. <b>Retire</b> a code that was taken down, <b>New address</b> when a printed code must stop working (print it again). Add, move or remove codes in the <a href="{{ route('admin.maps.show', $map) }}">3D editor</a>. <a href="{{ route('admin.maps.index') }}">Back to maps</a></p>
<p class="lead">For AR directions, print the signs at real size: one code per A4 page, as wide as the map says (18 cm unless the map gives another width). Print at 100 % ("Actual size", no "Fit to page") and check the black square with a ruler: the phone measures its distance to a code by the code's size.</p>
@if ($map->mall_ref === null)
    <div class="card"><p class="muted" style="margin:0"><span class="badge warn">no mall</span> A code's printed address belongs to a mall. Give this map a mall with <b>Set mall</b> on the <a href="{{ route('admin.maps.index') }}">Maps</a> page; its codes then get addresses.</p></div>
@endif
<p class="no-print"><button type="button" onclick="window.print()">Print this page</button> <button type="button" id="print-signs">Print signs at real size</button></p>

<div class="card">
    @if ($rows->isEmpty())
        <p class="muted">No QR codes in this map yet. Place one in the <a href="{{ route('admin.maps.show', $map) }}">3D editor</a> (Add a point, kind QR code).</p>
    @else
        <x-scroll-table label="QR checkpoints">
            <thead><tr><th>Code</th><th>Where</th><th>QR</th><th></th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                @php($checkpoint = $row['checkpoint'])
                <tr id="qr-{{ $row['anchor']->checkpoint_code }}">
                    <td>
                        <div><b>{{ $row['anchor']->checkpoint_code }}</b></div>
                        <div>
                            @if ($checkpoint === null)
                                <span class="badge off">no address</span>
                            @else
                                <span class="badge {{ $checkpoint->isActive() ? 'ok' : 'bad' }}">{{ $checkpoint->isActive() ? 'active' : 'retired' }}</span>
                            @endif
                            <span class="badge off">floor {{ $row['floor_code'] }}</span>
                        </div>
                    </td>
                    <td>
                        <div>{{ $row['label'] ?? '—' }}</div>
                        @if ($row['url'])<div class="muted" style="font-size:12px"><code>{{ $row['url'] }}</code></div>@endif
                    </td>
                    <td>
                        @if ($row['url'])
                            <div class="qr" data-qr="{{ $row['url'] }}" role="img" aria-label="QR code for {{ $row['anchor']->checkpoint_code }}"></div>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td class="actions">
                        @if ($checkpoint !== null)
                            @if ($checkpoint->isActive())
                                <form method="post" action="{{ route('admin.checkpoints.retire', $checkpoint) }}" class="inline">@csrf<button type="submit">Retire</button></form>
                            @else
                                <form method="post" action="{{ route('admin.checkpoints.reactivate', $checkpoint) }}" class="inline">@csrf<button type="submit">Reactivate</button></form>
                            @endif
                            <form method="post" action="{{ route('admin.checkpoints.replace', $checkpoint) }}" class="inline" onsubmit="return confirm('Give {{ $checkpoint->checkpoint_code }} a new address? Codes printed with the old one stop working.')">@csrf<button class="danger" type="submit">New address</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </x-scroll-table>
    @endif
</div>

<div class="signs" aria-hidden="true">
    @foreach ($rows as $row)
        @if ($row['url'] && $row['checkpoint']->isActive())
            <section class="sign">
                <div class="sign-qr" data-sign-qr="{{ $row['url'] }}" data-width-cm="{{ round($row['width_m'] * 100, 1) }}"></div>
                <p class="sign-code">{{ $row['anchor']->checkpoint_code }}</p>
                <p>{{ $row['label'] }}</p>
                <p class="sign-note">Printed at 100 %, the black square is {{ round($row['width_m'] * 100, 1) }} cm wide. Hang it upright on floor {{ $row['floor_code'] }}{{ $row['height_m'] === null ? '' : ' with its centre '.number_format($row['height_m'], 2).' m above the floor' }}, at the place and facing given in the map.</p>
            </section>
        @endif
    @endforeach
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script>
    document.querySelectorAll('[data-qr]').forEach(function (box) {
        if (typeof qrcode !== 'function') {
            box.textContent = 'QR library not loaded';
            return;
        }
        var qr = qrcode(0, 'M');
        qr.addData(box.dataset.qr);
        qr.make();
        box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    });
    // Signs at real size: the dark modules span exactly the code's width, with one module of white around them.
    document.querySelectorAll('[data-sign-qr]').forEach(function (box) {
        if (typeof qrcode !== 'function') {
            return;
        }
        var qr = qrcode(0, 'M');
        qr.addData(box.dataset.signQr);
        qr.make();
        var modules = qr.getModuleCount();
        box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 1, scalable: true });
        var size = (Number(box.dataset.widthCm) * (modules + 2) / modules).toFixed(3) + 'cm';
        box.firstElementChild.style.width = size;
        box.firstElementChild.style.height = size;
    });
    document.getElementById('print-signs').addEventListener('click', function () {
        document.body.classList.add('print-signs');
        window.print();
        document.body.classList.remove('print-signs');
    });
</script>
@endsection
