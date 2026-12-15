@extends('layouts.app', ['title' => 'Maps'])

@section('content')
@php
    $editingMapId = old('_editing_map');
@endphp
<style>.contents b { color:var(--text); font-weight:600; }</style>
<h1>Maps</h1>
<p class="lead">Import a 3D scan as a map, then open it in the 3D editor to draw walkways, place points, QR codes, shop signs and advertisements. Only <b>published</b> maps are visible through the API, and only to the API keys given that map; a mall has one published map at a time.</p>

<div class="card">
    <h2>Import a map</h2>
    <form method="post" action="{{ route('admin.maps.import') }}" enctype="multipart/form-data" class="grid" id="import-form">
        @csrf
        <label class="file-pick">3D scan (.glb, up to {{ $maxUploadMb }} MB)
            <input type="file" name="model" accept=".glb,model/gltf-binary" required>
        </label>
        <label>Map name <input type="text" name="name" value="{{ $editingMapId ? '' : old('name') }}" maxlength="120" required placeholder="Filled in from the file name"></label>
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
        <x-scroll-table label="Imported maps" class="maps-table">
            <thead><tr><th>Name</th><th>Status</th><th>Contents</th><th>Actions</th></tr></thead>
            <tbody id="map-rows">
            @foreach ($maps as $map)
                @php
                    $isEditing = $editingMapId === $map->id;
                    $nameValue = $isEditing ? (string) (old('name') ?? '') : $map->name;
                    $mallRefValue = $isEditing ? (string) (old('mall_ref') ?? '') : (string) ($map->mall_ref ?? '');
                    $timezoneValue = $isEditing ? (string) (old('timezone') ?? '') : (string) ($map->timezone ?? '');
                    $shopEditorValue = $isEditing ? (string) (old('shop_editor_mall_id') ?? '') : (string) ($map->shop_editor_mall_id ?? '');
                @endphp
                <tr data-search="{{ $map->name }} {{ $map->mall_ref }} {{ $map->id }} {{ implode(' ', $recipients[$map->id] ?? []) }}"
                    class="map-summary-row{{ $isEditing ? ' is-expanded' : '' }}"
                    data-map-row="{{ $map->id }}"
                >
                    <td>
                        <div class="map-name">{{ $map->name }}</div>
                        <div class="map-id-wrap"><code class="map-id">{{ $map->id }}</code></div>
                    </td>
                    <td>
                        <span class="badge {{ $map->isPublished() ? 'ok' : 'off' }}">{{ $map->isPublished() ? 'published' : 'draft' }}</span>
                        <div class="muted" style="font-size:12px;margin-top:4px">
                            @if ($map->mall_ref === null)
                                <span class="warn">No mall</span>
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
                        <button
                            type="button"
                            class="map-edit-toggle{{ $isEditing ? ' active' : '' }}"
                            aria-expanded="{{ $isEditing ? 'true' : 'false' }}"
                            aria-controls="map-editor-{{ $map->id }}"
                            aria-label="Edit {{ $map->name }}"
                            data-map-edit-toggle="{{ $map->id }}"
                        >Edit</button>
                    </td>
                </tr>
                <tr
                    class="map-editor-row"
                    id="map-editor-{{ $map->id }}"
                    data-detail-for="{{ $map->id }}"
                    @if (! $isEditing) hidden @endif
                >
                    <td colspan="4">
                        <div class="map-editor-panel" role="region" aria-labelledby="map-editor-heading-{{ $map->id }}">
                            <div class="map-editor-head">
                                <h3 id="map-editor-heading-{{ $map->id }}" tabindex="-1">Edit {{ $map->name }}</h3>
                                <div class="map-editor-meta">Map ID <code class="map-id">{{ $map->id }}</code></div>
                            </div>

                            <form method="post" action="{{ route('admin.maps.update', $map) }}" class="map-settings-form" data-map-settings-form="{{ $map->id }}">
                                @csrf
                                @method('patch')
                                <input type="hidden" name="_editing_map" value="{{ $map->id }}">
                                <input type="hidden" name="q" value="{{ $search }}" data-sync-search>
                                <input type="hidden" name="original_shop_editor_mall_id" value="{{ $map->shop_editor_mall_id ?? '' }}">

                                <div class="map-settings-grid">
                                    <div class="map-field{{ $isEditing && $errors->has('name') ? ' has-error' : '' }}">
                                        <label for="map-name-{{ $map->id }}">Map name</label>
                                        <input
                                            type="text"
                                            id="map-name-{{ $map->id }}"
                                            name="name"
                                            value="{{ $nameValue }}"
                                            data-saved-value="{{ $map->name }}"
                                            maxlength="120"
                                            required
                                            @if ($isEditing && $errors->has('name')) aria-invalid="true" aria-describedby="map-name-error-{{ $map->id }}" @endif
                                        >
                                        @if ($isEditing && $errors->has('name'))
                                            <p class="field-error" id="map-name-error-{{ $map->id }}" role="alert">{{ $errors->first('name') }}</p>
                                        @endif
                                    </div>

                                    <div class="map-field{{ $isEditing && $errors->has('mall_ref') ? ' has-error' : '' }}">
                                        <label for="map-mall-{{ $map->id }}">Mall</label>
                                        <select
                                            id="map-mall-{{ $map->id }}"
                                            name="mall_ref"
                                            data-saved-value="{{ $map->mall_ref ?? '' }}"
                                            aria-describedby="map-mall-hint-{{ $map->id }}{{ $isEditing && $errors->has('mall_ref') ? ' map-mall-error-'.$map->id : '' }}"
                                            @if ($isEditing && $errors->has('mall_ref')) aria-invalid="true" @endif
                                        >
                                            <option value="" @selected($mallRefValue === '')>No mall</option>
                                            @foreach ($mallChoices + ($mallRefValue !== '' ? [$mallRefValue => $mallRefValue] : []) as $slug => $label)
                                                <option value="{{ $slug }}" @selected($mallRefValue === (string) $slug)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <p class="field-hint" id="map-mall-hint-{{ $map->id }}">Set by itself: when the Smart Mall app connects with a key, every map given to that key without a mall joins the app's mall. Choose here only to move a map to another mall or take it off one.</p>
                                        @if ($isEditing && $errors->has('mall_ref'))
                                            <p class="field-error" id="map-mall-error-{{ $map->id }}" role="alert">{{ $errors->first('mall_ref') }}</p>
                                        @endif
                                    </div>

                                    <div class="map-field{{ $isEditing && $errors->has('timezone') ? ' has-error' : '' }}">
                                        <label for="map-timezone-{{ $map->id }}">Time zone</label>
                                        <input
                                            type="text"
                                            id="map-timezone-{{ $map->id }}"
                                            name="timezone"
                                            value="{{ $timezoneValue }}"
                                            data-saved-value="{{ $map->timezone ?? '' }}"
                                            maxlength="64"
                                            placeholder="{{ $defaultTimezone }} (default)"
                                            list="timezones"
                                            aria-describedby="map-timezone-hint-{{ $map->id }}{{ $isEditing && $errors->has('timezone') ? ' map-timezone-error-'.$map->id : '' }}"
                                            @if ($isEditing && $errors->has('timezone')) aria-invalid="true" @endif
                                        >
                                        <p class="field-hint" id="map-timezone-hint-{{ $map->id }}">
                                            @if ($map->timezone === null)
                                                Inheriting service default (<code>{{ $defaultTimezone }} (default)</code>). Leave blank to keep inheriting it.
                                            @else
                                                Explicitly set to <code>{{ $map->timezone }}</code>. Leave blank to inherit the service default (<code>{{ $defaultTimezone }}</code>).
                                            @endif
                                            @if ($map->mall_ref !== null)
                                                Applies to every map of mall <code>{{ $map->mall_ref }}</code>.
                                            @endif
                                        </p>
                                        @if ($isEditing && $errors->has('timezone'))
                                            <p class="field-error" id="map-timezone-error-{{ $map->id }}" role="alert">{{ $errors->first('timezone') }}</p>
                                        @endif
                                    </div>

                                    <div class="map-field{{ $isEditing && $errors->has('shop_editor_mall_id') ? ' has-error' : '' }}">
                                        <label for="map-shop-editor-{{ $map->id }}">Shop editor mall ID</label>
                                        <input
                                            type="text"
                                            id="map-shop-editor-{{ $map->id }}"
                                            name="shop_editor_mall_id"
                                            class="mono-input"
                                            value="{{ $shopEditorValue }}"
                                            data-saved-value="{{ $map->shop_editor_mall_id ?? '' }}"
                                            maxlength="64"
                                            list="mall-ids"
                                            aria-describedby="map-shop-editor-hint-{{ $map->id }}{{ $isEditing && $errors->has('shop_editor_mall_id') ? ' map-shop-editor-error-'.$map->id : '' }}"
                                            @if ($isEditing && $errors->has('shop_editor_mall_id')) aria-invalid="true" @endif
                                        >
                                        <p class="field-hint" id="map-shop-editor-hint-{{ $map->id }}">
                                            Smart Mall database ID of the mall allowed to manage this map's shop list (distinct from the map ID shown above).
                                            @if ($map->shop_editor_mall_id === null)
                                                Currently unset: the first mall to attach a shop claims the list automatically.
                                            @else
                                                Shops edited by {{ implode(', ', $mallNames[$map->shop_editor_mall_id] ?? ['mall '.$map->shop_editor_mall_id]) }}; other malls view them. Handing over preserves existing shops and entrances.
                                            @endif
                                        </p>
                                        @if ($isEditing && $errors->has('shop_editor_mall_id'))
                                            <p class="field-error" id="map-shop-editor-error-{{ $map->id }}" role="alert">{{ $errors->first('shop_editor_mall_id') }}</p>
                                        @endif
                                    </div>
                                </div>

                                <div class="map-settings-actions">
                                    <button type="submit" class="primary">Save changes</button>
                                    <button type="button" data-map-edit-cancel="{{ $map->id }}">Cancel</button>
                                </div>
                            </form>

                            <div class="map-secondary-actions" aria-label="More actions for {{ $map->name }}">
                                <div class="map-secondary-links">
                                    <a class="button" href="{{ route('admin.maps.qr-codes', $map) }}">QR codes</a>
                                    <a class="button" href="{{ route('admin.maps.closures', $map) }}">Closures</a>
                                    <a class="button" href="{{ route('admin.maps.directions', $map) }}">Test directions</a>
                                </div>
                                <div class="map-lifecycle-actions">
                                    <form method="post" action="{{ route('admin.maps.status', $map) }}" class="inline"
                                        @if ($replaces[$map->id]) data-confirm="Publish {{ $map->name }} for mall {{ $map->mall_ref }}? {{ $replaces[$map->id] }} goes back to draft." @endif>
                                        @csrf @method('patch')
                                        <input type="hidden" name="q" value="{{ $search }}" data-sync-search>
                                        <input type="hidden" name="status" value="{{ $map->isPublished() ? 'draft' : 'published' }}">
                                        <button type="submit">{{ $map->isPublished() ? 'Unpublish' : 'Publish' }}</button>
                                    </form>
                                    <form method="post" action="{{ route('admin.maps.destroy', $map) }}" class="inline" data-confirm="Delete {{ $map->name }} and all its signs, advertisements, points and paths?">
                                        @csrf @method('delete')
                                        <input type="hidden" name="q" value="{{ $search }}" data-sync-search>
                                        <button class="danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </div>
                        </div>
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
