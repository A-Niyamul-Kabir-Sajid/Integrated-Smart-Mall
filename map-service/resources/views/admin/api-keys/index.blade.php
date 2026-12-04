@extends('layouts.app', ['title' => 'API keys'])

@section('content')
<style>
    form.origins, form.abilities { margin-top:8px; display:grid; gap:6px; max-width:320px; }
    .map-picks { display:grid; gap:4px; max-height:220px; overflow:auto; padding:8px 10px; border:1px solid var(--in-line); border-radius:10px; background:var(--in-surface-2); }
    .map-picks label.check { font-weight:500; }
    .key-maps { margin:0; padding:0; list-style:none; display:grid; gap:4px; }
    .key-maps li { display:flex; gap:6px; align-items:center; flex-wrap:wrap; }
    .inline-name { display:flex; gap:6px; max-width:320px; } .inline-name[hidden] { display:none; }
    .extend { display:flex; gap:6px; margin-top:8px; } .extend select { padding:5px 8px; }
    details.change-maps { margin-top:8px; } details.change-maps summary { cursor:pointer; color:var(--in-primary-strong); }
    details.change-maps form { display:grid; gap:6px; margin-top:6px; }
    td.actions button { white-space:nowrap; }
    .new-key { display:flex; gap:8px; align-items:center; flex-wrap:wrap; } .new-key .key { flex:1 1 360px; margin:0; }
</style>
<h1>API keys</h1>
<p class="lead">Each key is given to one mall (or app) and may use the maps chosen for it. Several keys can use the same map, and they all see the same map, navigation, nodes, QR codes and signs. The app sends the key in the header <code>Authorization: Bearer &lt;key&gt;</code> to <code>{{ url('/api/v1') }}</code>. Only a fingerprint of each key is stored, so the whole key can be copied only right after it is created.</p>

@if (session('new_key'))
    <div class="card" style="border-color:var(--accent)">
        <h2>Your new key</h2>
        <div class="new-key">
            <span class="key copy" data-copy title="Click to copy">{{ session('new_key') }}</span>
            <button type="button" data-copy="{{ session('new_key') }}"><x-icon name="copy" />Copy</button>
        </div>
        <p class="muted">Click the key to copy it. Put it in the other app's <code>.env</code>, for example <code>MAP_SERVICE_KEY={{ session('new_key') }}</code>. It will not be shown again.</p>
    </div>
@endif

<div class="card">
    <h2>Create a key</h2>
    @if ($maps->isEmpty())
        <p class="muted">Import a map on <a href="{{ route('admin.maps.index') }}">Maps</a> first: a key is created for one or more maps.</p>
    @else
        <form method="post" action="{{ route('admin.api-keys.store') }}" class="grid" id="create-key">
            @csrf
            <fieldset style="border:0;padding:0;margin:0;grid-column:1/-1">
                <legend>Maps this key may use</legend>
                <input type="search" placeholder="Search maps" aria-label="Search maps for the new key" data-filter="#new-key-maps" style="margin:6px 0">
                <div class="map-picks" id="new-key-maps">
                    @foreach ($maps as $map)
                        <label class="check" data-search="{{ $map->name }} {{ $map->mall_ref }}"><input type="checkbox" name="maps[]" value="{{ $map->id }}" @checked(in_array($map->id, old('maps', $maps->count() === 1 ? [$map->id] : []), true))> {{ $map->name }} <span class="muted">· {{ $map->isPublished() ? 'published' : 'draft' }}{{ $map->mall_ref ? ' · '.$map->mall_ref : '' }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <label>Mall name (who gets the key) <input type="text" name="name" value="{{ old('name') }}" maxlength="80" required placeholder="e.g. Niagara City Mall"></label>
            <label>Smart Mall app mall id (needed for <code>shops:sync</code>) <input type="text" name="mall_id" value="{{ old('mall_id') }}" maxlength="64" pattern="{{ \App\Models\ApiKey::ID_PATTERN }}" placeholder="e.g. 9b0d6f4e-…: php artisan maps:shops list prints it in the Smart Mall app"></label>
            <div>
                <span class="muted" style="display:block;margin-bottom:4px">Abilities</span>
                @foreach ($abilities as $ability => $description)
                    <label class="check" title="{{ $description }}"><input type="checkbox" name="abilities[]" value="{{ $ability }}" @checked(in_array($ability, old('abilities', ['maps:read']), true))> <code>{{ $ability }}</code></label>
                @endforeach
            </div>
            <label>Expires after (days, empty = never) <input type="number" name="expires_in_days" value="{{ old('expires_in_days') }}" min="1" max="3650"></label>
            <label>Sites that may show the embedded map (one origin per line) <textarea name="allowed_origins" rows="2" placeholder="http://127.0.0.1:8000">{{ old('allowed_origins', 'http://127.0.0.1:8000') }}</textarea></label>
            <div><button class="primary" type="submit">Create key</button></div>
        </form>
        <p class="muted" style="margin-bottom:0">@foreach ($abilities as $ability => $description)<code>{{ $ability }}</code> {{ $description }}. @endforeach The sites only decide where a browser may show the embedded map; they do not protect the API. The mall id is the Smart Mall app's own id of the mall: it stays when the mall is renamed, and a key with <code>shops:sync</code> changes only that mall's shops on its own maps.</p>
    @endif
</div>

<div class="card">
    <h2>Keys</h2>
    @if ($keys->isEmpty())
        <p class="muted">None yet.</p>
    @else
        <input type="search" placeholder="Search by mall name, map or key start" aria-label="Search keys" data-filter="#key-rows" style="margin:0 0 12px;max-width:420px">
        <x-scroll-table label="Issued API keys">
            <thead><tr><th>Mall name</th><th>Status</th><th>Maps</th><th>Abilities and sites</th><th>Actions</th></tr></thead>
            <tbody id="key-rows">
            @foreach ($keys as $key)
                <tr data-search="{{ $key->name }} {{ $key->mall_id }} {{ $key->prefix }} {{ $key->maps->pluck('name')->implode(' ') }}">
                    <td>
                        <button type="button" class="edit-name" data-edit="#key-name-{{ $key->id }}" title="Rename">{{ $key->name }}<x-icon name="pencil" /></button>
                        <form method="post" action="{{ route('admin.api-keys.rename', $key) }}" class="inline-name" id="key-name-{{ $key->id }}" hidden>
                            @csrf @method('patch')
                            <input type="text" name="name" value="{{ $key->name }}" maxlength="80" required aria-label="Mall name of the key {{ $key->prefix }}">
                            <button type="submit">Save</button>
                            <button type="button" data-cancel>Cancel</button>
                        </form>
                        <div class="muted" style="font-size:12px;margin-top:4px">
                            Mall id: @if ($key->mall_id)<code>{{ $key->mall_id }}</code>@else none @endif
                            @unless ($key->isRevoked())
                                <button type="button" class="edit-name" data-edit="#key-mall-{{ $key->id }}" title="Set the Smart Mall app mall id">change<x-icon name="pencil" /></button>
                            @endunless
                        </div>
                        <form method="post" action="{{ route('admin.api-keys.mall-id', $key) }}" class="inline-name" id="key-mall-{{ $key->id }}" hidden>
                            @csrf @method('patch')
                            <input type="text" name="mall_id" value="{{ $key->mall_id }}" maxlength="64" pattern="{{ \App\Models\ApiKey::ID_PATTERN }}" aria-label="Smart Mall app mall id of the key {{ $key->prefix }}">
                            <button type="submit">Save</button>
                            <button type="button" data-cancel>Cancel</button>
                        </form>
                        <div class="muted" style="font-size:12px;margin-top:4px">
                            <code class="copy" data-copy="{{ $key->prefix }}" title="Click to copy the start of the key (the whole key is shown only once)">{{ $key->prefix }}…</code>
                            · created {{ $key->created_at->format('Y-m-d') }} · last used {{ $key->last_used_at?->diffForHumans() ?? 'never' }}
                            @if ($key->reissuedFrom)<br>replaces <code>{{ $key->reissuedFrom->prefix }}…</code>@endif
                        </div>
                    </td>
                    <td>
                        @if ($key->isRevoked())
                            <span class="badge bad">revoked</span>
                            <div class="muted" style="font-size:12px">{{ $key->revoked_at->format('Y-m-d') }}</div>
                        @elseif ($key->isExpired())
                            <span class="badge bad">expired</span>
                            <div class="muted" style="font-size:12px">on {{ $key->expires_at->format('Y-m-d') }}</div>
                        @else
                            <span class="badge ok">active</span>
                            <div class="muted" style="font-size:12px">{{ $key->expires_at ? 'expires '.$key->expires_at->format('Y-m-d').' ('.$key->expires_at->diffForHumans().')' : 'never expires' }}</div>
                        @endif
                        @unless ($key->isRevoked())
                            <form method="post" action="{{ route('admin.api-keys.extend', $key) }}" class="extend">
                                @csrf @method('patch')
                                <select name="days" aria-label="Extend the key of {{ $key->name }}">
                                    @foreach ($extendDays as $days)
                                        <option value="{{ $days }}">+{{ $days }} days</option>
                                    @endforeach
                                    <option value="never">never expires</option>
                                </select>
                                <button type="submit">Extend</button>
                            </form>
                        @endunless
                    </td>
                    <td>
                        @if ($key->maps->isEmpty())
                            <span class="badge warn">all maps</span>
                            <div class="muted" style="font-size:12px">A key from before map grants. Choose its maps to limit it.</div>
                        @else
                            <ul class="key-maps">
                                @foreach ($key->maps as $map)
                                    <li><span>{{ $map->name }}</span> <span class="badge {{ $map->isPublished() ? 'ok' : 'off' }}">{{ $map->isPublished() ? 'published' : 'draft' }}</span> <a href="{{ route('admin.maps.show', $map) }}">Open map</a></li>
                                @endforeach
                            </ul>
                        @endif
                        @unless ($key->isRevoked())
                            <details class="change-maps">
                                <summary>Change maps</summary>
                                <form method="post" action="{{ route('admin.api-keys.maps', $key) }}">
                                    @csrf @method('patch')
                                    <div class="map-picks">
                                        @foreach ($maps as $map)
                                            <label class="check"><input type="checkbox" name="maps[]" value="{{ $map->id }}" @checked($key->maps->contains('id', $map->id))> {{ $map->name }}</label>
                                        @endforeach
                                    </div>
                                    <button type="submit">Save maps</button>
                                </form>
                            </details>
                        @endunless
                    </td>
                    <td>
                        @if ($key->isRevoked())
                            @foreach ($key->abilities as $ability)<code>{{ $ability }}</code> @endforeach
                        @else
                            <form method="post" action="{{ route('admin.api-keys.abilities', $key) }}" class="abilities">
                                @csrf @method('patch')
                                @foreach ($abilities as $ability => $description)
                                    <label class="check" title="{{ $description }}"><input type="checkbox" name="abilities[]" value="{{ $ability }}" @checked($key->can($ability))> <code>{{ $ability }}</code></label>
                                @endforeach
                                <button type="submit">Save abilities</button>
                            </form>
                            <form method="post" action="{{ route('admin.api-keys.origins', $key) }}" class="origins">
                                @csrf @method('patch')
                                <label>Embedded map allowed on
                                    <textarea name="allowed_origins" rows="2" aria-label="Embedded map origins of {{ $key->name }}">{{ implode(PHP_EOL, $key->origins()) }}</textarea>
                                </label>
                                <button type="submit">Save origins</button>
                            </form>
                        @endif
                    </td>
                    <td class="actions">
                        @unless ($key->isRevoked())
                            <form method="post" action="{{ route('admin.api-keys.revoke', $key) }}" class="inline" data-confirm="Revoke the key of {{ $key->name }}? Apps using it stop working.">
                                @csrf
                                <button class="danger" type="submit">Revoke</button>
                            </form>
                        @endunless
                        @unless ($key->isActive())
                            <form method="post" action="{{ route('admin.api-keys.reissue', $key) }}" class="inline" data-confirm="Create a new key for {{ $key->name }} with the same maps, abilities and sites? The old key stays refused.">
                                @csrf
                                <button type="submit">Re-issue</button>
                            </form>
                        @endunless
                    </td>
                </tr>
            @endforeach
            </tbody>
        </x-scroll-table>
    @endif
</div>
@endsection
