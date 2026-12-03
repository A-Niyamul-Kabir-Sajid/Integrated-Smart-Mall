@extends('layouts.app', ['title' => 'Maps'])

@section('content')
<style>.inline-mall { display:flex; gap:6px; margin-top:6px; max-width:260px; } .inline-mall input { padding:4px 8px; } .contents b { color:var(--text); font-weight:600; }</style>
<h1>Maps</h1>
<p class="lead">Map packages exported by the Blender pipeline. Open one in the 3D editor to place shop signs and advertisements, name and edit its navigation graph, and add points and paths. Only <b>published</b> maps are visible through the API; a mall has one published map at a time.</p>

@if ($scans !== [])
    <div class="card">
        <h2>Raw scans</h2>
        <p class="muted">Scans waiting in private storage, before the Blender pipeline prepares them. Open one to look at it in 3D.</p>
        <ul class="scans">
            @foreach ($scans as $scan)
                <li><a href="{{ route('admin.scans.show', $scan) }}"><x-icon name="cube" />{{ $scan }}</a></li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card">
    <h2>Import a map package</h2>
    @if ($packages === [])
        <p class="muted">No packages found under <code>{{ $importRoot }}</code>. Export one with <code>tools/blender/ism_map.py export --out tools/blender/work/&lt;name&gt;/package</code>, or use <code>php artisan map:import &lt;folder&gt;</code>.</p>
    @else
        <form method="post" action="{{ route('admin.maps.import') }}" class="grid" id="import-form">
            @csrf
            <label>Package folder (under the Blender work folder)
                <select name="folder" required>
                    @foreach ($packages as $package)
                        <option value="{{ $package }}" @selected(old('folder') === $package)>{{ $package }}</option>
                    @endforeach
                </select>
            </label>
            <label>Name <input type="text" name="name" value="{{ old('name', $suggestedName) }}" maxlength="120" required></label>
            <label>Mall (the Smart Mall app's mall slug, optional) <input type="text" name="mall_ref" value="{{ old('mall_ref') }}" maxlength="100" placeholder="e.g. kuet-city-mall" list="mall-refs"></label>
            <label class="check"><input type="checkbox" name="publish" value="1" @checked(old('publish'))> Publish to the API now</label>
            <div><button class="primary" type="submit">Import</button></div>
        </form>
    @endif
</div>

<div class="card">
    <h2>Imported maps</h2>
    @if ($maps->isEmpty())
        <p class="muted">None yet.</p>
    @else
        <x-scroll-table label="Imported maps">
            <thead><tr><th>Name</th><th>Status</th><th>Contents</th><th></th></tr></thead>
            <tbody>
            @foreach ($maps as $map)
                <tr>
                    <td>
                        <div>{{ $map->name }}</div>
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
                    </td>
                    <td class="muted contents">
                        floors <b>{{ implode(', ', $map->floor_codes) }}</b> · <b>{{ $map->nodes_count }}</b> nodes · <b>{{ $walkways[$map->id] ?? 0 }}</b> walkways · <b>{{ $map->checkpoint_anchors_count }}</b> QR codes<br>
                        <b>{{ $map->end_points_count }}</b> points · <b>{{ $map->paths_count }}</b> paths · <b>{{ $map->graph_edits_count }}</b> graph changes · <b>{{ $map->node_names_count }}</b> named nodes<br>
                        <b>{{ $map->annotations_count }}</b> signs and advertisements · exported {{ $map->package_generated_at?->format('Y-m-d H:i') ?? 'unknown' }}
                    </td>
                    <td class="actions">
                        <a class="button primary" href="{{ route('admin.maps.show', $map) }}">Open 3D editor</a>
                        <a class="button" href="{{ route('admin.maps.closures', $map) }}">Closures</a>
                        <a class="button" href="{{ route('admin.maps.end-points', $map) }}">Points and paths</a>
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
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.dataset.confirm)) {
                    event.preventDefault();
                }
            });
        });
        var importForm = document.getElementById('import-form');
        if (importForm) {
            var folder = importForm.querySelector('[name=folder]');
            var name = importForm.querySelector('[name=name]');
            var suggest = function (value) {
                return value.split('/')[0].replace(/[-_]+/g, ' ').replace(/\b\w/g, function (letter) { return letter.toUpperCase(); });
            };
            var touched = name.value !== '' && name.value !== suggest(folder.value);
            name.addEventListener('input', function () { touched = true; });
            folder.addEventListener('change', function () {
                if (!touched) {
                    name.value = suggest(folder.value);
                }
            });
        }
    })();
</script>
@endsection
