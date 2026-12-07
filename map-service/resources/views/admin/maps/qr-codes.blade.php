@extends('layouts.app', ['title' => 'QR codes · '.$map->name])

@section('content')
@include('admin.maps.partials.qr-style')
<h1>QR codes: {{ $map->name }}</h1>
<p class="lead">The QR codes placed in this map. A printed code holds only its random address; scanning it opens the Smart Mall app, which asks this service where the code hangs. A code is <b>new</b> until someone checks that its sign hangs where the map places it, and <b>moved</b> when the map places it elsewhere since: check the sign, then <b>Mark checked</b>. <b>Retire</b> a code that was taken down, <b>New address</b> when a printed code must stop working (print it again). Names and colours never change a code's address. Add, move or remove codes in the <a href="{{ route('admin.maps.show', $map) }}">3D editor</a>. <a href="{{ route('admin.maps.index') }}">Back to maps</a></p>
<p class="lead">For AR directions, print the signs at real size: one code per A4 page, as wide as the map says (18 cm unless the map gives another width). Print at 100 % ("Actual size", no "Fit to page") and check the black square with a ruler: the phone measures its distance to a code by the code's size.</p>
@if ($map->mall_ref === null)
    <div class="card"><p class="muted" style="margin:0"><span class="badge warn">no mall</span> A code's printed address belongs to a mall. Give this map a mall with <b>Set mall</b> on the <a href="{{ route('admin.maps.index') }}">Maps</a> page; its codes then get addresses.</p></div>
@else
    <div class="card no-print qr-settings">
        <div>
            <h2>Checked signs</h2>
            <p class="muted" id="qr-due">{{ $due === 0 ? 'Every working code of this map is checked.' : ($due === 1 ? '1 working code is new or moved.' : $due.' working codes are new or moved.') }}</p>
            <form method="post" action="{{ route('admin.maps.qr-codes.check-all', $map) }}" class="inline" onsubmit="return confirm('Mark every new or moved code of this map as checked? Do it only after checking that each sign hangs where the map places it.')">
                @csrf
                <button type="submit" @disabled($due === 0)>Mark all checked</button>
            </form>
        </div>
        <div>
            <h2>Background colour</h2>
            <p class="muted">Every code of mall <code>{{ $map->mall_ref }}</code> prints on this colour (all its maps share it), unless a code has its own. A light colour keeps codes readable.</p>
            <form method="post" action="{{ route('admin.maps.qr-background', $map) }}" class="inline colour-form">
                @csrf @method('PATCH')
                <input type="color" name="qr_background" value="{{ old('qr_background', $mallBackground ?? '#ffffff') }}" data-qr-preview aria-label="Background colour of the mall's QR codes">
                <button type="submit">Save colour</button>
                <span class="muted">now {{ $mallBackground ?? 'white' }}</span>
                <span class="verdict" data-qr-verdict></span>
            </form>
            @if ($mallBackground !== null)
                <form method="post" action="{{ route('admin.maps.qr-background', $map) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="qr_background" value=""><button type="submit">White again</button></form>
            @endif
        </div>
    </div>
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
                @php($code = $row['anchor']->checkpoint_code)
                @php($printable = $row['url'] !== null && $checkpoint->isActive())
                <tr id="qr-{{ $code }}" @if ($printable) data-qr-item data-url="{{ $row['url'] }}" data-background="{{ $row['background'] }}" data-code="{{ $code }}" data-mall="{{ $map->mall_ref }}" data-width-cm="{{ round($row['width_m'] * 100, 1) }}" @endif>
                    <td>
                        <div><a href="{{ route('admin.maps.qr-codes.show', [$map, $code]) }}"><b>{{ $code }}</b></a></div>
                        <div class="badges">
                            @if ($checkpoint === null)
                                <span class="badge off">no address</span>
                            @else
                                <span class="badge {{ $checkpoint->isActive() ? 'ok' : 'bad' }}">{{ $checkpoint->isActive() ? 'active' : 'retired' }}</span>
                                @if ($checkpoint->isActive())
                                    @include('admin.maps.partials.qr-placement', ['placement' => $row['placement'], 'floor' => $row['floor_code']])
                                @endif
                            @endif
                            <span class="badge off">floor {{ $row['floor_code'] }}</span>
                        </div>
                    </td>
                    <td>
                        <div>{{ $row['label'] ?? '—' }}</div>
                        @if ($checkpoint !== null && $checkpoint->isActive() && $row['placement']['state'] !== 'checked')
                            <div class="muted" style="font-size:12px">@include('admin.maps.partials.qr-placement', ['placement' => $row['placement'], 'floor' => $row['floor_code'], 'detail' => true, 'badge' => false])</div>
                        @endif
                        @if ($row['url'])<div class="muted" style="font-size:12px"><code>{{ $row['url'] }}</code></div>@endif
                        @if ($checkpoint !== null)<div class="muted" style="font-size:12px"><span class="swatch" style="background: {{ $row['background'] }}"></span> on {{ $row['background'] }}{{ $row['own_background'] !== null ? ' (its own colour)' : ($mallBackground !== null ? " (the mall's colour)" : '') }}</div>@endif
                    </td>
                    <td>
                        @if ($printable)
                            <div class="qr" data-qr-box role="img" aria-label="QR code for {{ $code }}"></div>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td class="actions">
                        <div class="qr-row-actions">
                            <a class="button" href="{{ route('admin.maps.qr-codes.show', [$map, $code]) }}">Open</a>
                            <details class="qr-menu" data-qr-menu>
                                <summary class="button" aria-label="More actions for {{ $code }}">Actions <span aria-hidden="true">▾</span></summary>
                                <div class="qr-menu-list" role="menu">
                                    @if ($printable)
                                        <button type="button" role="menuitem" data-qr-action="print" title="Print this code's sign at real size">Print</button>
                                        <button type="button" role="menuitem" data-qr-action="svg" title="Download the code as SVG, real size">Download SVG</button>
                                        <button type="button" role="menuitem" data-qr-action="png" title="Download the code as PNG">Download PNG</button>
                                        @if ($row['placement']['state'] !== 'checked')
                                            <form method="post" action="{{ route('admin.maps.qr-codes.check', [$map, $code]) }}">@csrf<button type="submit" role="menuitem">Mark checked</button></form>
                                        @endif
                                        <div class="qr-menu-sep" role="separator"></div>
                                    @endif
                                    @if ($checkpoint !== null)
                                        @if ($checkpoint->isActive())
                                            <form method="post" action="{{ route('admin.checkpoints.retire', $checkpoint) }}">@csrf<button type="submit" role="menuitem">Retire</button></form>
                                        @else
                                            <form method="post" action="{{ route('admin.checkpoints.reactivate', $checkpoint) }}">@csrf<button type="submit" role="menuitem">Reactivate</button></form>
                                        @endif
                                        <form method="post" action="{{ route('admin.checkpoints.replace', $checkpoint) }}" onsubmit="return confirm('Give {{ $code }} a new address? Codes printed with the old one stop working.')">@csrf<button class="danger" type="submit" role="menuitem">New address</button></form>
                                        <div class="qr-menu-sep" role="separator"></div>
                                    @endif
                                    <form method="post" action="{{ route('admin.maps.qr-codes.destroy', [$map, $code]) }}" onsubmit="return confirm('Delete QR code {{ $code }} from this map? Scanning it will stop working.')">
                                        @csrf @method('DELETE')
                                        <button class="danger" type="submit" role="menuitem">Delete</button>
                                    </form>
                                </div>
                            </details>
                        </div>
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
            @include('admin.maps.partials.qr-sign', ['row' => $row])
        @endif
    @endforeach
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script type="module">
    import { mount } from '{{ asset('theme/qr.js') }}?v=1';
    mount(document, window.qrcode);
    document.getElementById('print-signs').addEventListener('click', function () {
        document.body.classList.add('print-signs');
        window.print();
        document.body.classList.remove('print-signs');
    });

    const menus = [...document.querySelectorAll('details[data-qr-menu]')];
    menus.forEach((menu) => {
        menu.addEventListener('toggle', () => {
            if (!menu.open) return;
            menus.forEach((other) => { if (other !== menu) other.open = false; });
        });
        menu.querySelectorAll('[data-qr-action]').forEach((btn) => {
            btn.addEventListener('click', () => { menu.open = false; });
        });
    });
    document.addEventListener('click', (event) => {
        menus.forEach((menu) => {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        menus.forEach((menu) => {
            if (!menu.open) return;
            menu.open = false;
            menu.querySelector('summary')?.focus();
        });
    });
</script>
@endsection
