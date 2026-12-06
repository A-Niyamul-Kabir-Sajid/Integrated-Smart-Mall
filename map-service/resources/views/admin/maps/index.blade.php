@extends('layouts.app', ['title' => 'Maps'])

@section('content')
<style>.inline-mall { display:flex; gap:6px; margin-top:6px; max-width:260px; } .inline-mall input { padding:4px 8px; } .contents b { color:var(--text); font-weight:600; } .inline-name { display:flex; gap:6px; max-width:320px; } .inline-name[hidden] { display:none; }</style>
<h1>Maps</h1>
<p class="lead">Import a 3D scan as a map, then open it in the 3D editor to draw walkways, place points, QR codes, shop signs and advertisements. Only <b>published</b> maps are visible through the API, and only to the API keys given that map; a mall has one published map at a time.</p>

<div class="card">
    <h2>Import a map</h2>
    <form method="post" action="{{ route('admin.maps.import') }}" enctype="multipart/form-data" class="grid" id="import-form">
        @csrf
        <label class="file-pick">3D scan (.glb, up to {{ $maxUploadMb }} MB)
            <input type="file" name="model" accept=".glb,model/gltf-binary" required>
        </label>
        <label>Map name <input type="text" name="name" value="{{ old('name') }}" maxlength="120" required placeholder="Filled in from the file name"></label>
        <div><button class="primary" type="submit">Import</button></div>
    </form>
    <p class="muted" style="margin-bottom:0">The map starts as a draft with one floor (G) and no walkways. Map names are unique.</p>
</div>

<div class="card">
    <h2>Imported maps</h2>
    <form method="get" action="{{ route('admin.maps.index') }}" class="search-form" role="search">
        <input type="search" name="q" value="{{ $search }}" placeholder="Search by name, mall or id" aria-label="Search imported maps" data-filter="#map-rows">
        <button type="submit"><x-icon name="search" />Search</button>
        @if ($search !== '')<a class="button" href="{{ route('admin.maps.index') }}">Clear</a>@endif
    </form>
    @if ($maps->isEmpty())
        <p class="muted">{{ $total === 0 ? 'None yet.' : 'No map matches “'.$search.'”.' }}</p>
    @else
        <x-scroll-table label="Imported maps">
            <thead><tr><th>Name</th><th>Status</th><th>Contents</th><th>Actions</th></tr></thead>
            <tbody id="map-rows">
            @foreach ($maps as $map)
                <tr data-search="{{ $map->name }} {{ $map->mall_ref }} {{ $map->id }} {{ implode(' ', $recipients[$map->id] ?? []) }}">
                    <td>
                        <button type="button" class="edit-name" data-edit="#rename-{{ $map->id }}" title="Rename">{{ $map->name }}<x-icon name="pencil" /></button>
                        <form method="post" action="{{ route('admin.maps.rename', $map) }}" class="inline-name" id="rename-{{ $map->id }}" hidden>
                            @csrf @method('patch')
                            <input type="text" name="name" value="{{ $map->name }}" maxlength="120" required aria-label="New name of {{ $map->name }}">
                            <button type="submit">Save</button>
                            <button type="button" data-cancel>Cancel</button>
                        </form>
                        <div class="muted" style="font-size:12px"><code>{{ $map->id }}</code></div>
                        <form method="post" action="{{ route('admin.maps.mall', $map) }}" class="inline-mall">
                            @csrf @method('patch')
                            <input type="text" name="mall_ref" value="{{ $map->mall_ref }}" maxlength="100" placeholder="mall slug" list="mall-refs" aria-label="Mall slug of {{ $map->name }}">
                            <button type="submit">Set mall</button>
                        </form>
                        <form method="post" action="{{ route('admin.maps.timezone', $map) }}" class="inline-mall">
                            @csrf @method('patch')
                            <input type="text" name="timezone" value="{{ $map->timezone }}" maxlength="64" placeholder="{{ config('mapservice.timezone') }} (default)" list="timezones" aria-label="Time zone of opening hours of {{ $map->name }}" title="Time zone that opening hours of signs, doors and facilities are read in ({{ $map->mall_ref === null ? 'this map' : 'every map of mall '.$map->mall_ref }})">
                            <button type="submit">Set time zone</button>
                        </form>
                        <form method="post" action="{{ route('admin.maps.shop-editor', $map) }}" class="inline-mall">
                            @csrf @method('patch')
                            <input type="text" name="shop_editor_mall_id" value="{{ $map->shop_editor_mall_id }}" maxlength="64" placeholder="first mall to attach a shop" list="mall-ids" aria-label="Mall that edits the shops of {{ $map->name }}" title="The Smart Mall app mall (its id) that edits this map's directory: its approved shops and its facilities are listed here when the mall registers them (D-033), and it attaches, assigns and detaches them. Every other key given this map only views them.">
                            <button type="submit">Set shop editor</button>
                        </form>
                        @if ($map->shop_editor_mall_id !== null)
                            <div class="muted" style="font-size:12px">Shops edited by {{ implode(', ', $mallNames[$map->shop_editor_mall_id] ?? ['mall '.$map->shop_editor_mall_id]) }}; other malls view them</div>
                        @endif
                    </td>
                    <td>
                        <span class="badge {{ $map->isPublished() ? 'ok' : 'off' }}">{{ $map->isPublished() ? 'published' : 'draft' }}</span>
                        <div class="muted" style="font-size:12px;margin-top:4px">
                            @if ($map->mall_ref === null)
                                <span class="warn">no mall</span>
                            @else
                                mall <code>{{ $map->mall_ref }}</code>
                            @endif
                        </div>
                        @if ($map->isPublished() && ($recipients[$map->id] ?? []) !== [])
                            <ol class="recipients" aria-label="Malls given this map">
                                @foreach ($recipients[$map->id] as $mallName)
                                    <li>{{ $mallName }}</li>
                                @endforeach
                            </ol>
                        @endif
                    </td>
                    <td class="muted contents">
                        floors <b>{{ implode(', ', $map->floor_codes) }}</b> · <b>{{ $map->nodes_count }}</b> nodes · <b>{{ $walkways[$map->id] ?? 0 }}</b> walkways · <b>{{ $map->checkpoint_anchors_count }}</b> QR codes<br>
                        <b>{{ $map->end_points_count }}</b> points · <b>{{ $map->paths_count }}</b> paths · <b>{{ $map->graph_edits_count }}</b> graph changes · <b>{{ $map->node_names_count }}</b> named nodes<br>
                        <b>{{ $map->annotations_count }}</b> signs and advertisements · exported {{ $map->package_generated_at?->format('Y-m-d H:i') ?? 'unknown' }}
                    </td>
                    <td class="actions">
                        <a class="button primary" href="{{ route('admin.maps.show', $map) }}">Open 3D editor</a>
                        <a class="button" href="{{ route('admin.maps.qr-codes', $map) }}">QR codes</a>
                        <a class="button" href="{{ route('admin.maps.closures', $map) }}">Closures</a>
                        <form method="post" action="{{ route('admin.maps.status', $map) }}" class="inline"
                            @if ($replaces[$map->id]) data-confirm="Publish {{ $map->name }} for mall {{ $map->mall_ref }}? {{ $replaces[$map->id] }} goes back to draft." @endif>
                            @csrf @method('patch')
                            <input type="hidden" name="status" value="{{ $map->isPublished() ? 'draft' : 'published' }}">
                            <button type="submit">{{ $map->isPublished() ? 'Unpublish' : 'Publish' }}</button>
                        </form>
                        <form method="post" action="{{ route('admin.maps.destroy', $map) }}" class="inline" data-confirm="Delete {{ $map->name }} and all its signs, advertisements, points and paths?">
                            @csrf @method('delete')
                            <button class="danger" type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </x-scroll-table>
    @endif
</div>
<datalist id="mall-ids">
    @foreach ($mallNames as $mallId => $names)<option value="{{ $mallId }}">{{ implode(', ', $names) }}</option>@endforeach
</datalist>
<datalist id="mall-refs">
    @foreach ($mallRefs as $mallRef)
        <option value="{{ $mallRef }}"></option>
    @endforeach
</datalist>
<datalist id="timezones">
    @foreach (timezone_identifiers_list() as $zone)<option value="{{ $zone }}">@endforeach
</datalist>
<script>
    (function () {
        // The map name follows the chosen file (without .glb) until the administrator types their own.
        var form = document.getElementById('import-form');
        var file = form.querySelector('[name=model]');
        var name = form.querySelector('[name=name]');
        var suggested = '';
        file.addEventListener('change', function () {
            var chosen = file.files && file.files[0] ? file.files[0].name : '';
            if (chosen && !/\.glb$/i.test(chosen)) {
                file.setCustomValidity('Choose a .glb file.');
                file.reportValidity();
                return;
            }
            file.setCustomValidity('');
            var next = chosen.replace(/\.glb$/i, '').trim().slice(0, 120);
            if (name.value === '' || name.value === suggested) {
                name.value = next;
            }
            suggested = next;
        });
    })();
</script>
@endsection
