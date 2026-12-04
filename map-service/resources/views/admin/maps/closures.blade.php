@extends('layouts.app', ['title' => 'Closures · '.$map->name])

@section('content')
<h1>Closures: {{ $map->name }}</h1>
<p class="lead">Close a walkway, lift or escalator for a while (cleaning, repairs, a broken lift). Routes asked for afterwards go around it; the embedded map shows the new route the next time it asks. The map's geometry does not change. <a href="{{ route('admin.maps.show', $map) }}">Open the 3D editor</a> · <a href="{{ route('admin.maps.index') }}">Back to maps</a></p>

<div class="card">
    <h2>Close or reopen</h2>
    <form method="post" action="{{ route('admin.maps.closures.update', $map) }}" class="grid">
        @csrf
        <label>From node <input type="text" name="from" list="node-codes" value="{{ old('from') }}" required maxlength="80"></label>
        <label>To node <input type="text" name="to" list="node-codes" value="{{ old('to') }}" required maxlength="80"></label>
        <label>Reason (shown to administrators only) <input type="text" name="reason" value="{{ old('reason') }}" maxlength="200" placeholder="e.g. lift maintenance until 4 pm"></label>
        <label class="check"><input type="hidden" name="both_ways" value="0"><input type="checkbox" name="both_ways" value="1" checked> Both directions</label>
        <div style="display:flex; gap:6px">
            <button class="danger" type="submit" name="status" value="closed">Close</button>
            <button type="submit" name="status" value="open">Reopen</button>
        </div>
    </form>
    <datalist id="node-codes">
        @foreach ($nodes as $code => $node)
            <option value="{{ $code }}" label="{{ $node['label'] ? $node['label'].' · ' : '' }}{{ $node['what'] }}"></option>
        @endforeach
    </datalist>
    <p class="muted" style="margin-bottom:0">Node codes are those of the map package, for example <code>G-X-Central-Lift</code> and <code>1-X-Central-Lift</code> for a lift between two floors.</p>
</div>

<div class="card">
    <h2>Walkways of this map</h2>
    <p class="muted">Every walkway, lift and escalator by its start and end node ({{ $total }} in all). Close one here, or type its nodes in the form above to close only one direction.</p>
    <form method="get" action="{{ route('admin.maps.closures', $map) }}" class="search-form" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="Search by node code or name" aria-label="Search walkways" data-filter="#walkway-rows">
        <button type="submit">Search</button>
        @if ($search !== '')<a class="button" href="{{ route('admin.maps.closures', $map) }}">Clear</a>@endif
    </form>
    @if ($walkways->isEmpty())
        <p class="muted">{{ $search === '' ? 'This map has no walkways yet. Draw them in the 3D editor.' : 'No walkway matches “'.$search.'”.' }}</p>
    @else
        <x-scroll-table label="Walkways">
            <thead><tr><th>Start</th><th>End</th><th>Status</th><th></th></tr></thead>
            <tbody id="walkway-rows">
            @foreach ($walkways as $walkway)
                <tr data-search="{{ $walkway['from'] }} {{ $walkway['to'] }} {{ $walkway['from_label'] }} {{ $walkway['to_label'] }} {{ $walkway['connector'] }}">
                    <td><code>{{ $walkway['from'] }}</code>@if ($walkway['from_label'])<div class="muted" style="font-size:12px">{{ $walkway['from_label'] }}</div>@endif</td>
                    <td><code>{{ $walkway['to'] }}</code>@if ($walkway['to_label'])<div class="muted" style="font-size:12px">{{ $walkway['to_label'] }}</div>@endif</td>
                    <td>
                        <span class="badge {{ $walkway['closed'] ? 'bad' : 'ok' }}">{{ $walkway['closed'] ? 'closed' : 'open' }}</span>
                        <div class="muted" style="font-size:12px">{{ $walkway['connector'] ? $walkway['connector'].' · ' : '' }}{{ $walkway['from_floor'] === $walkway['to_floor'] ? 'floor '.$walkway['from_floor'] : 'floors '.$walkway['from_floor'].' → '.$walkway['to_floor'] }} · {{ number_format($walkway['length_m'], 1) }} m · {{ $walkway['directions'] === 1 ? 'one way' : 'both ways' }}</div>
                        @if ($walkway['reason'])<div class="muted" style="font-size:12px">{{ $walkway['reason'] }}</div>@endif
                    </td>
                    <td class="actions">
                        <form method="post" action="{{ route('admin.maps.closures.update', $map) }}" class="inline">
                            @csrf
                            <input type="hidden" name="from" value="{{ $walkway['from'] }}">
                            <input type="hidden" name="to" value="{{ $walkway['to'] }}">
                            <input type="hidden" name="both_ways" value="1">
                            @if ($walkway['closed'])
                                <button type="submit" name="status" value="open">Reopen</button>
                            @else
                                <button class="danger" type="submit" name="status" value="closed">Close</button>
                            @endif
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </x-scroll-table>
    @endif
</div>

<div class="card">
    <h2>Closed now</h2>
    @if ($closed->isEmpty())
        <p class="muted">Nothing is closed.</p>
    @else
        <x-scroll-table label="Closed walkways">
            <thead><tr><th>From</th><th>To</th><th>Reason</th><th></th></tr></thead>
            <tbody>
            @foreach ($closed as $edge)
                <tr>
                    <td><code>{{ $edge->fromNode->node_code }}</code></td>
                    <td><code>{{ $edge->toNode->node_code }}</code>@if ($edge->connector) <span class="muted">({{ $edge->connector->name }})</span>@endif</td>
                    <td class="muted">{{ $edge->closed_reason ?? '—' }}<br><span style="font-size:12px">since {{ $edge->status_changed_at?->format('Y-m-d H:i') }}</span></td>
                    <td class="actions">
                        <form method="post" action="{{ route('admin.maps.closures.update', $map) }}" class="inline">
                            @csrf
                            <input type="hidden" name="from" value="{{ $edge->fromNode->node_code }}">
                            <input type="hidden" name="to" value="{{ $edge->toNode->node_code }}">
                            <input type="hidden" name="both_ways" value="0">
                            <button type="submit" name="status" value="open">Reopen</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </x-scroll-table>
    @endif
</div>
@endsection
