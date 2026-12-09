@extends('layouts.app', ['title' => 'API keys'])

@section('content')
@php
    $hasCreateOld = old('_create_key') === '1';
    $editingKeyId = (string) (old('_editing_key') ?? '');

    $selectedMaps = $hasCreateOld
        ? array_values(array_map('strval', (array) old('maps', [])))
        : ($maps->count() === 1 ? [$maps->first()->id] : []);
    $selectedAbilities = $hasCreateOld
        ? array_values(array_map('strval', (array) old('abilities', [])))
        : ['maps:read'];
    $nameValue = $hasCreateOld ? (string) (old('name') ?? '') : '';
    $expiresValue = $hasCreateOld ? (string) (old('expires_in_days') ?? '') : '';
    $mallIdValue = $hasCreateOld ? (string) (old('mall_id') ?? '') : '';
    $originsValue = $hasCreateOld ? (string) (old('allowed_origins') ?? '') : 'http://127.0.0.1:8000';

    $selectedMallAbilities = array_values(array_intersect($mallAbilities, $selectedAbilities));
    $mallIdRequired = $selectedMallAbilities !== [];

    $nameError = $hasCreateOld ? $errors->first('name') : null;
    $expiresError = $hasCreateOld ? $errors->first('expires_in_days') : null;
    $mapsError = $hasCreateOld ? ($errors->first('maps') ?: $errors->first('maps.*')) : null;
    $abilitiesError = $hasCreateOld ? ($errors->first('abilities') ?: $errors->first('abilities.*')) : null;
    $mallIdError = $hasCreateOld ? $errors->first('mall_id') : null;
    $originsError = $hasCreateOld ? $errors->first('allowed_origins') : null;
@endphp
<style>
    /* Scoped styles for the API keys page, Create a key form, and expandable key row editor. */
    .ak-form { display: flex; flex-direction: column; gap: 22px; }
    .ak-row-two { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr); gap: 16px 20px; align-items: start; }
    .ak-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
    .ak-field > label,
    .ak-label-row > label { color: var(--in-ink); font-size: 13px; font-weight: 600; flex-direction: row; align-items: center; }
    .ak-label-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 10px; }
    .ak-field input,
    .ak-field select,
    .ak-field textarea { min-width: 0; max-width: 100%; }
    .ak-mono-input { font-family: var(--in-mono) !important; font-size: 13px !important; }
    .ak-field.has-error input,
    .ak-field.has-error select,
    .ak-field.has-error textarea,
    .ak-section.has-error .ak-map-picks,
    .ak-section.has-error .ak-perm-list { border-color: var(--in-red); box-shadow: 0 0 0 2px rgba(196, 43, 43, .18); }
    .ak-hint { margin: 0; font-size: 12.5px; line-height: 1.45; color: var(--in-muted); overflow-wrap: anywhere; }
    .ak-error { margin: 0; font-size: 12.5px; font-weight: 600; color: var(--in-red); line-height: 1.35; }

    .ak-section { border: 0; padding: 18px 0 0; margin: 0; border-top: 1px solid var(--in-line); display: flex; flex-direction: column; gap: 12px; min-width: 0; }
    .ak-section > legend { float: left; width: 100%; padding: 0; margin: 0 0 2px; font-size: 14px; font-weight: 650; color: var(--in-ink); line-height: 1.3; }
    .ak-section > legend + * { clear: both; }

    .ak-map-search { margin: 0; }
    .ak-map-picks { display: flex; flex-direction: column; gap: 4px; max-height: 240px; overflow: auto; padding: 8px; border: 1px solid var(--in-line); border-radius: var(--in-radius-sm); background: var(--in-surface-2); }
    .ak-map-row {
        display: grid !important;
        grid-template-columns: auto minmax(0, 1.5fr) auto minmax(0, 1fr);
        align-items: center;
        gap: 8px 12px;
        padding: 8px 10px;
        border-radius: 8px;
        border: 1px solid transparent;
        color: var(--in-text);
        font-size: 13.5px;
        font-weight: 500;
        cursor: pointer;
        transition: background .15s, border-color .15s;
    }
    .ak-map-row:hover { background: var(--in-primary-soft); border-color: var(--in-primary-line); }
    .ak-map-row input[type=checkbox] { margin: 0; flex: none; }
    .ak-map-name { color: var(--in-ink); font-weight: 600; overflow-wrap: anywhere; }
    .ak-map-slug { color: var(--in-muted); font-family: var(--in-mono); font-size: 12px; text-align: right; overflow-wrap: anywhere; }
    .ak-map-empty { margin: 0; padding: 12px 10px; text-align: center; font-size: 13px; }

    .ak-perm-list { display: flex; flex-direction: column; gap: 8px; border: 1px solid var(--in-line); border-radius: var(--in-radius-sm); background: var(--in-surface-2); padding: 10px; }
    .ak-perm-row {
        display: flex !important;
        flex-direction: row !important;
        align-items: flex-start;
        gap: 11px;
        padding: 9px 10px;
        border-radius: 8px;
        border: 1px solid transparent;
        cursor: pointer;
        transition: background .15s, border-color .15s;
    }
    .ak-perm-row:hover { background: var(--in-primary-soft); border-color: var(--in-primary-line); }
    .ak-perm-row input[type=checkbox] { margin: 3px 0 0; flex: none; }
    .ak-perm-body { display: flex; flex-direction: column; gap: 3px; min-width: 0; flex: 1; }
    .ak-perm-head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .ak-perm-title { color: var(--in-ink); font-size: 13.5px; font-weight: 600; }
    .ak-perm-desc { color: var(--in-muted); font-size: 12.5px; line-height: 1.45; font-weight: 400; overflow-wrap: anywhere; }

    .ak-mall-id-box { margin-top: 6px; padding-top: 14px; border-top: 1px dashed var(--in-line); }
    .ak-footer { display: flex; justify-content: flex-end; align-items: center; gap: 12px; padding-top: 14px; border-top: 1px solid var(--in-line); }

    /* One-time full API key card & compact copy controls */
    .ak-new-key-card { border-color: var(--accent) !important; }
    .new-key { display: flex; gap: 8px; align-items: center; flex-wrap: nowrap; }
    .new-key .key { flex: 1 1 auto; min-width: 0; margin: 0; overflow-wrap: anywhere; }
    .ak-copy-status { margin: 8px 0 0; font-size: 13px; min-height: 1.4em; }
    .ak-copy-status.is-ok,
    .ak-prefix-status.is-ok { color: var(--in-green); }
    .ak-copy-status.is-fail,
    .ak-prefix-status.is-fail { color: var(--in-amber); }

    .ak-copy-group { display: inline-flex; align-items: center; gap: 4px; max-width: 100%; }
    .ak-copy-icon-btn {
        display: inline-grid !important;
        place-items: center;
        flex: none;
        width: 30px;
        height: 30px;
        padding: 0 !important;
        border-radius: 7px !important;
        border: 1px solid var(--in-line-strong);
        background: var(--in-surface-2);
        color: var(--in-muted);
    }
    .ak-copy-icon-btn .icon { width: 14px; height: 14px; }
    .ak-copy-icon-btn:hover,
    .ak-copy-icon-btn:focus-visible { color: var(--in-ink); border-color: var(--in-primary); background: var(--in-primary-soft); }
    .ak-copy-icon-btn--primary {
        width: 38px;
        height: 38px;
        background: var(--in-gradient) !important;
        border-color: transparent !important;
        color: #fff !important;
        box-shadow: var(--in-glow-accent);
    }
    .ak-copy-icon-btn--primary .icon { width: 16px; height: 16px; }
    .ak-copy-icon-btn--primary:hover,
    .ak-copy-icon-btn--primary:focus-visible { background: var(--in-gradient-hover) !important; color: #fff !important; }

    /* Existing Keys table styles */
    body.indoor .ak-keys-table th,
    body.indoor .ak-keys-table td { vertical-align: top; }
    .ak-key-meta { display: flex; flex-direction: column; gap: 6px; min-width: 220px; }
    .ak-key-name { font-size: 14.5px; font-weight: 650; color: var(--in-ink); line-height: 1.3; overflow-wrap: anywhere; }
    .ak-key-sub { font-size: 12px; color: var(--in-muted); line-height: 1.5; }
    .ak-key-sub code { font-size: 11.5px; }
    .ak-mall-id-line { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 6px; }
    .ak-mall-id-line code { word-break: break-all; }
    .ak-prefix-line { display: flex; flex-wrap: wrap; align-items: center; gap: 5px 7px; }
    .ak-prefix-label { color: var(--in-muted); font-weight: 500; }
    .ak-prefix-code { user-select: text; padding: 2px 7px !important; }
    .ak-prefix-code:hover,
    .ak-prefix-code:focus-visible { border-color: var(--in-primary); outline: none; box-shadow: var(--in-focus); }
    .ak-prefix-status { font-size: 12px; font-weight: 500; }

    .ak-status-col { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; min-width: 135px; }
    .ak-maps-col { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; min-width: 170px; }
    .key-maps { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 6px; width: 100%; }
    .ak-map-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        padding: 5px 10px;
        border-radius: 8px;
        border: 1px solid var(--in-line);
        background: var(--in-surface-2);
        color: var(--in-ink) !important;
        text-decoration: none !important;
        font-weight: 600;
        font-size: 13px;
        line-height: 1.3;
        transition: border-color .15s, background .15s, color .15s;
    }
    .ak-map-link:hover,
    .ak-map-link:focus-visible {
        border-color: var(--in-primary-line);
        background: var(--in-primary-soft);
        color: var(--in-primary-strong) !important;
    }
    .ak-map-link .badge { pointer-events: none; }

    .ak-perms-col { display: flex; flex-direction: column; gap: 8px; min-width: 220px; }
    .ak-ability-chips { display: flex; flex-wrap: wrap; gap: 5px; }
    .ak-ability-chips code { white-space: nowrap; font-size: 12px; }
    .ak-origins-summary { font-size: 12px; color: var(--in-muted); line-height: 1.5; }
    .ak-origins-summary code { white-space: nowrap; font-size: 11.5px; }

    td.actions { white-space: nowrap; }
    td.actions button { white-space: nowrap; }
    tr.ak-reissued-row td { padding-top: 0; border-top: 0; }
    tr.ak-reissued-row .flash { margin: 0; }

    /* Expandable inline row editor */
    tr.ak-summary-row.is-expanded { background: var(--in-primary-soft); }
    tr.ak-summary-row.is-expanded td { border-bottom-color: transparent; }
    tr.ak-editor-row:hover { background: transparent !important; }
    tr.ak-editor-row > td { padding: 4px 10px 18px; border-bottom: 1px solid var(--in-line-strong); }
    .ak-editor-panel {
        background: var(--in-surface-2);
        border: 1px solid var(--in-primary-line);
        border-radius: var(--in-radius-md);
        padding: 18px 20px;
        box-shadow: var(--in-shadow);
    }
    .ak-editor-head {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: baseline;
        gap: 8px 16px;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid var(--in-line);
    }
    .ak-editor-head h3 { margin: 0; font-size: 16px; font-weight: 650; color: var(--in-ink); line-height: 1.3; }
    .ak-editor-meta { font-size: 12.5px; color: var(--in-muted); }
    .ak-editor-form { display: flex; flex-direction: column; gap: 18px; }
    .ak-editor-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 20px; align-items: start; }
    .ak-scope-radios { display: flex; flex-wrap: wrap; gap: 10px 18px; padding: 8px 10px; border: 1px solid var(--in-line); border-radius: var(--in-radius-sm); background: var(--in-surface); }
    .ak-scope-radios label { flex-direction: row; align-items: center; gap: 8px; color: var(--in-text); font-weight: 500; cursor: pointer; }
    .ak-map-check-row {
        display: grid;
        grid-template-columns: auto minmax(0, 1.5fr) auto minmax(0, 1fr);
        align-items: center;
        gap: 8px 12px;
        padding: 7px 10px;
        border-radius: 8px;
        border: 1px solid transparent;
    }
    .ak-map-check-row:hover { background: var(--in-primary-soft); border-color: var(--in-primary-line); }
    .ak-map-check-row input[type=checkbox] { margin: 0; flex: none; cursor: pointer; }
    .ak-map-check-link { color: var(--in-ink) !important; font-weight: 600; font-size: 13px; text-decoration: none !important; line-height: 1.35; overflow-wrap: anywhere; }
    .ak-map-check-link:hover,
    .ak-map-check-link:focus-visible { color: var(--in-primary-strong) !important; text-decoration: underline !important; }
    .ak-editor-actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding-top: 14px; border-top: 1px solid var(--in-line); }
    .ak-editor-danger {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 10px 16px;
        margin-top: 16px;
        padding-top: 14px;
        border-top: 1px dashed var(--in-line-strong);
    }
    .ak-editor-danger form.inline { display: inline-flex; margin: 0; }

    @media (max-width: 720px) {
        .ak-row-two,
        .ak-editor-grid { grid-template-columns: minmax(0, 1fr); }
        .ak-map-row,
        .ak-map-check-row {
            grid-template-columns: auto minmax(0, 1fr);
            gap: 4px 10px;
            align-items: start;
        }
        .ak-map-row input[type=checkbox],
        .ak-map-check-row input[type=checkbox] { margin-top: 3px; grid-row: span 2; }
        .ak-map-row .badge,
        .ak-map-check-row .badge { justify-self: start; }
        .ak-map-slug { text-align: left; grid-column: 2; }
        .ak-footer { justify-content: stretch; }
        .ak-footer button { width: 100%; justify-content: center; }
        .ak-editor-panel { padding: 14px; }
        .ak-editor-danger { flex-direction: column; align-items: flex-start; }
    }
</style>
<h1>API keys</h1>
<p class="lead">Each key is given to one mall (or app) and may use the maps chosen for it. Several keys can use the same map, and they all see the same map, navigation, nodes, QR codes and signs. The app sends the key in the header <code>Authorization: Bearer &lt;key&gt;</code> to <code>{{ url('/api/v1') }}</code>. Full keys are stored encrypted so signed-in administrators can copy them on demand; older hash-only keys show their prefix until you generate a new full key under Edit.</p>

@if (session('new_key'))
    <div class="card ak-new-key-card" id="new-key-card">
        <h2>Your new key</h2>
        <div class="new-key">
            <code
                class="key copy"
                id="new-key-value"
                role="button"
                tabindex="0"
                data-copy="{{ session('new_key') }}"
                data-copied="API key copied to clipboard."
                data-copy-fail="Select and copy manually"
                data-copy-status="#new-key-copy-status"
                data-copy-target="#new-key-value"
                title="Click to copy API key"
            >{{ session('new_key') }}</code>
            <button
                type="button"
                class="ak-copy-icon-btn ak-copy-icon-btn--primary"
                id="copy-new-key-button"
                aria-label="Copy API key"
                title="Copy API key"
                data-copy="{{ session('new_key') }}"
                data-copied="API key copied to clipboard."
                data-copy-fail="Select and copy manually"
                data-copy-status="#new-key-copy-status"
                data-copy-target="#new-key-value"
            ><x-icon name="copy" /></button>
        </div>
        <p class="ak-copy-status muted" id="new-key-copy-status" role="status" aria-live="polite"></p>
        <p class="muted" style="margin:6px 0 0">Paste this key in Smart Mall under <b>Administration → Map service</b> (or store it in <code>.env</code>). Signed-in administrators can also copy the full key again from the table below.</p>
    </div>
@endif

<div class="card">
    <h2>Create a key</h2>
    @if ($maps->isEmpty())
        <p class="muted">Import a map on <a href="{{ route('admin.maps.index') }}">Maps</a> first: a key is created for one or more maps.</p>
    @else
        <form method="post" action="{{ route('admin.api-keys.store') }}" class="ak-form" id="create-key" data-mall-id-scope>
            @csrf
            <input type="hidden" name="_create_key" value="1">

            <div class="ak-row-two">
                <div class="ak-field{{ $nameError ? ' has-error' : '' }}">
                    <label for="create-key-name">Recipient name</label>
                    <input
                        type="text"
                        id="create-key-name"
                        name="name"
                        value="{{ $nameValue }}"
                        maxlength="{{ \App\Services\ApiKeyIssuer::NAME_MAX }}"
                        required
                        placeholder="e.g. Niagara City Mall"
                        @if ($nameError) aria-invalid="true" aria-describedby="create-key-name-error" @endif
                    >
                    @if ($nameError)
                        <p class="ak-error" id="create-key-name-error" role="alert">{{ $nameError }}</p>
                    @endif
                </div>

                <div class="ak-field{{ $expiresError ? ' has-error' : '' }}">
                    <label for="create-key-expires">Expires after (days)</label>
                    <input
                        type="number"
                        id="create-key-expires"
                        name="expires_in_days"
                        value="{{ $expiresValue }}"
                        min="1"
                        max="3650"
                        placeholder="Optional"
                        aria-describedby="create-key-expires-hint{{ $expiresError ? ' create-key-expires-error' : '' }}"
                        @if ($expiresError) aria-invalid="true" @endif
                    >
                    <p class="ak-hint" id="create-key-expires-hint">Leave empty to create a key with no expiry.</p>
                    @if ($expiresError)
                        <p class="ak-error" id="create-key-expires-error" role="alert">{{ $expiresError }}</p>
                    @endif
                </div>
            </div>

            <fieldset class="ak-section{{ $mapsError ? ' has-error' : '' }}" aria-describedby="{{ $mapsError ? 'create-key-maps-error' : '' }}">
                <legend>Maps this key can use</legend>
                <input
                    type="search"
                    class="ak-map-search"
                    placeholder="Search maps"
                    aria-label="Search maps this key can use"
                    data-filter="#new-key-maps"
                >
                <div class="ak-map-picks" id="new-key-maps">
                    @foreach ($maps as $map)
                        <label class="ak-map-row" data-search="{{ $map->name }} {{ $map->mall_ref }} {{ $map->id }}">
                            <input
                                type="checkbox"
                                name="maps[]"
                                value="{{ $map->id }}"
                                @checked(in_array($map->id, $selectedMaps, true))
                            >
                            <span class="ak-map-name">{{ $map->name }}</span>
                            <span class="badge {{ $map->isPublished() ? 'ok' : 'off' }}">{{ $map->isPublished() ? 'Published' : 'Draft' }}</span>
                            <span class="ak-map-slug">{{ $map->mall_ref ?: 'No mall' }}</span>
                        </label>
                    @endforeach
                    <p class="ak-map-empty muted" data-filter-empty hidden>No maps match your search.</p>
                </div>
                @if ($mapsError)
                    <p class="ak-error" id="create-key-maps-error" role="alert">{{ $mapsError }}</p>
                @endif
            </fieldset>

            <fieldset class="ak-section{{ $abilitiesError ? ' has-error' : '' }}" aria-describedby="{{ $abilitiesError ? 'create-key-abilities-error' : '' }}">
                <legend>Permissions</legend>
                <div class="ak-perm-list">
                    @foreach ($abilityDetails as $ability => $detail)
                        <label class="ak-perm-row">
                            <input
                                type="checkbox"
                                name="abilities[]"
                                value="{{ $ability }}"
                                data-create-ability="{{ $ability }}"
                                data-ability-box="{{ $ability }}"
                                @if ($detail['requires_mall_id']) data-requires-mall-id="true" @endif
                                @checked(in_array($ability, $selectedAbilities, true))
                            >
                            <span class="ak-perm-body">
                                <span class="ak-perm-head">
                                    <span class="ak-perm-title">{{ $detail['label'] }}</span>
                                    <code>{{ $ability }}</code>
                                </span>
                                <span class="ak-perm-desc">{{ $detail['summary'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @if ($abilitiesError)
                    <p class="ak-error" id="create-key-abilities-error" role="alert">{{ $abilitiesError }}</p>
                @endif

                <div class="ak-field ak-mall-id-box{{ $mallIdError ? ' has-error' : '' }}">
                    <div class="ak-label-row">
                        <label for="create-key-mall-id">Smart Mall mall ID</label>
                        <span
                            class="badge {{ $mallIdRequired ? 'warn' : 'off' }}"
                            id="create-key-mall-id-req"
                            data-mall-id-badge
                        >{{ $mallIdRequired ? 'Required for '.implode(', ', $selectedMallAbilities) : 'Optional for selected permissions' }}</span>
                    </div>
                    <input
                        type="text"
                        id="create-key-mall-id"
                        name="mall_id"
                        class="ak-mono-input"
                        data-mall-id-input
                        value="{{ $mallIdValue }}"
                        maxlength="64"
                        pattern="{{ \App\Models\ApiKey::ID_PATTERN }}"
                        placeholder="Full mall ID"
                        @if ($mallIdRequired) required aria-required="true" @endif
                        @if ($mallIdError) aria-invalid="true" @endif
                        aria-describedby="create-key-mall-id-req create-key-mall-id-hint{{ $mallIdError ? ' create-key-mall-id-error' : '' }}"
                    >
                    <p class="ak-hint" id="create-key-mall-id-hint">
                        Required when @foreach ($mallAbilities as $idx => $mallAbility)@if ($idx > 0){{ $idx === count($mallAbilities) - 1 ? ', or ' : ', ' }}@endif<code>{{ $mallAbility }}</code>@endforeach is selected.
                        In Smart Mall, open <b>Account → Malls you administer → Facilities</b>. Copy the ID between <code>/admin/malls/</code> and <code>/facilities</code> in the address bar.
                        The recipient name, map ID, mall slug, and mall ID are separate values.
                    </p>
                    @if ($mallIdError)
                        <p class="ak-error" id="create-key-mall-id-error" role="alert">{{ $mallIdError }}</p>
                    @endif
                </div>
            </fieldset>

            <div class="ak-section">
                <div class="ak-field{{ $originsError ? ' has-error' : '' }}">
                    <label for="create-key-origins">Allowed embed sites</label>
                    <textarea
                        id="create-key-origins"
                        name="allowed_origins"
                        rows="3"
                        placeholder="http://127.0.0.1:8000"
                        aria-describedby="create-key-origins-hint{{ $originsError ? ' create-key-origins-error' : '' }}"
                        @if ($originsError) aria-invalid="true" @endif
                    >{{ $originsValue }}</textarea>
                    <p class="ak-hint" id="create-key-origins-hint">Enter one origin per line (for example <code>http://127.0.0.1:8000</code>). These origins control where a browser may embed the map; they do not restrict API calls.</p>
                    @if ($originsError)
                        <p class="ak-error" id="create-key-origins-error" role="alert">{{ $originsError }}</p>
                    @endif
                </div>
            </div>

            <div class="ak-footer">
                <button class="primary" type="submit">Create key</button>
            </div>
        </form>
    @endif
</div>

<div class="card">
    <h2>Keys</h2>
    @if ($keys->isEmpty())
        <p class="muted">None yet.</p>
    @else
        <input type="search" placeholder="Search by mall name, map or key prefix" aria-label="Search keys" data-filter="#key-rows" style="margin:0 0 12px;max-width:420px">
        <x-scroll-table label="Issued API keys" class="ak-keys-table">
            <thead><tr><th>Mall name</th><th>Status</th><th>Maps</th><th>Abilities and sites</th><th>Actions</th></tr></thead>
            <tbody id="key-rows">
            @foreach ($keys as $key)
                @php
                    $isEditing = $editingKeyId !== '' && $editingKeyId === (string) $key->id;
                    $isLegacyAllMaps = $key->maps->isEmpty();
                    $savedMapIds = $key->maps->pluck('id')->map('strval')->all();
                    $savedOriginsText = implode(PHP_EOL, $key->origins());

                    $editName = $isEditing ? (string) (old('name') ?? '') : $key->name;
                    $editMallId = $isEditing ? (string) (old('mall_id') ?? '') : (string) ($key->mall_id ?? '');
                    $editAbilities = $isEditing ? array_values(array_map('strval', (array) old('abilities', []))) : $key->abilities;
                    $editMapScope = $isEditing ? (string) (old('map_scope') ?? ($isLegacyAllMaps ? 'all' : 'selected')) : ($isLegacyAllMaps ? 'all' : 'selected');
                    $editMaps = $isEditing ? array_values(array_map('strval', (array) old('maps', []))) : $savedMapIds;
                    $editExpiry = $isEditing ? (string) (old('expiry_action') ?? 'keep') : 'keep';
                    $editOrigins = $isEditing ? (string) (old('allowed_origins') ?? '') : $savedOriginsText;

                    $rowMallAbilities = array_values(array_intersect($mallAbilities, $editAbilities));
                    $rowMallIdRequired = $rowMallAbilities !== [];

                    $rowNameError = $isEditing ? $errors->first('name') : null;
                    $rowMallIdError = $isEditing ? $errors->first('mall_id') : null;
                    $rowMapsError = $isEditing ? ($errors->first('maps') ?: $errors->first('maps.*')) : null;
                    $rowAbilitiesError = $isEditing ? ($errors->first('abilities') ?: $errors->first('abilities.*')) : null;
                    $rowExpiryError = $isEditing ? $errors->first('expiry_action') : null;
                    $rowOriginsError = $isEditing ? $errors->first('allowed_origins') : null;

                    $currentExpiryLabel = match (true) {
                        $key->expires_at === null => 'Keep current (never expires)',
                        $key->isExpired() => 'Keep current (expired '.$key->expires_at->format('Y-m-d').')',
                        default => 'Keep current (expires '.$key->expires_at->format('Y-m-d').')',
                    };
                    $hasCopyableSecret = $key->plainKey() !== null;
                @endphp
                <tr
                    class="ak-summary-row{{ $isEditing ? ' is-expanded' : '' }}"
                    data-key-row="{{ $key->id }}"
                    data-search="{{ $key->name }} {{ $key->mall_id }} {{ $key->prefix }} {{ $key->maps->pluck('name')->implode(' ') }}"
                >
                    <td>
                        <div class="ak-key-meta">
                            <div class="ak-key-name">{{ $key->name }}</div>
                            <div class="ak-key-sub ak-mall-id-line">
                                <span>Mall ID:</span>
                                @if ($key->mall_id)<code>{{ $key->mall_id }}</code>@else<span>none</span>@endif
                            </div>
                            <div class="ak-key-sub ak-prefix-line">
                                @if ($hasCopyableSecret)
                                    <span class="ak-prefix-label">API key:</span>
                                    <span class="ak-copy-group">
                                        <code
                                            class="copy ak-prefix-code"
                                            id="key-prefix-{{ $key->id }}"
                                            role="button"
                                            tabindex="0"
                                            data-copy-url="{{ route('admin.api-keys.copy', $key) }}"
                                            data-copied="API key copied to clipboard."
                                            data-copy-fail="Could not copy API key. Try again."
                                            data-copy-status="#key-prefix-status-{{ $key->id }}"
                                            data-copy-target="#key-prefix-{{ $key->id }}"
                                            title="Click to copy full 44-character API key"
                                        >{{ $key->prefix }}…</code>
                                        <button
                                            type="button"
                                            class="ak-copy-icon-btn"
                                            aria-label="Copy API key for {{ $key->name }}"
                                            title="Copy full API key"
                                            data-copy-url="{{ route('admin.api-keys.copy', $key) }}"
                                            data-copied="API key copied to clipboard."
                                            data-copy-fail="Could not copy API key. Try again."
                                            data-copy-status="#key-prefix-status-{{ $key->id }}"
                                            data-copy-target="#key-prefix-{{ $key->id }}"
                                        ><x-icon name="copy" /></button>
                                    </span>
                                @else
                                    <span class="ak-prefix-label">Key prefix:</span>
                                    <span class="ak-copy-group">
                                        <code
                                            class="copy ak-prefix-code"
                                            id="key-prefix-{{ $key->id }}"
                                            role="button"
                                            tabindex="0"
                                            data-copy="{{ $key->prefix }}"
                                            data-copied="Prefix copied"
                                            data-copy-fail="Select and copy manually"
                                            data-copy-status="#key-prefix-status-{{ $key->id }}"
                                            data-copy-target="#key-prefix-{{ $key->id }}"
                                            title="Click to copy key prefix (open Edit to generate a copyable full key)"
                                        >{{ $key->prefix }}</code>
                                        <button
                                            type="button"
                                            class="ak-copy-icon-btn"
                                            aria-label="Copy key prefix for {{ $key->name }}"
                                            title="Copy key prefix"
                                            data-copy="{{ $key->prefix }}"
                                            data-copied="Prefix copied"
                                            data-copy-fail="Select and copy manually"
                                            data-copy-status="#key-prefix-status-{{ $key->id }}"
                                            data-copy-target="#key-prefix-{{ $key->id }}"
                                        ><x-icon name="copy" /></button>
                                    </span>
                                @endif
                                <span class="ak-prefix-status" id="key-prefix-status-{{ $key->id }}" role="status" aria-live="polite"></span>
                            </div>
                            <div class="ak-key-sub">
                                created {{ $key->created_at->format('Y-m-d') }} · last used {{ $key->last_used_at?->diffForHumans() ?? 'never' }}
                                @if ($key->reissuedFrom)<br>replaces <code>{{ $key->reissuedFrom->prefix }}</code>@endif
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="ak-status-col">
                            @if ($key->isRevoked())
                                <span class="badge bad">revoked</span>
                                <div class="ak-key-sub">{{ $key->revoked_at->format('Y-m-d') }}</div>
                            @elseif ($key->isExpired())
                                <span class="badge bad">expired</span>
                                <div class="ak-key-sub">on {{ $key->expires_at->format('Y-m-d') }}</div>
                            @else
                                <span class="badge ok">active</span>
                                <div class="ak-key-sub">{{ $key->expires_at ? 'expires '.$key->expires_at->format('Y-m-d').' ('.$key->expires_at->diffForHumans().')' : 'never expires' }}</div>
                            @endif
                        </div>
                    </td>
                    <td>
                        <div class="ak-maps-col">
                            @if ($isLegacyAllMaps)
                                <span class="badge warn">all maps</span>
                                <div class="ak-key-sub">Legacy key from before map grants.</div>
                            @else
                                <ul class="key-maps">
                                    @foreach ($key->maps as $map)
                                        <li>
                                            <a
                                                class="ak-map-link"
                                                href="{{ route('admin.maps.show', $map) }}"
                                                title="Open {{ $map->name }} in the 3D editor"
                                            >
                                                <span>{{ $map->name }}</span>
                                                <span class="badge {{ $map->isPublished() ? 'ok' : 'off' }}">{{ $map->isPublished() ? 'published' : 'draft' }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </td>
                    <td>
                        <div class="ak-perms-col">
                            <div class="ak-ability-chips">
                                @foreach ($key->abilities as $ability)
                                    <code>{{ $ability }}</code>
                                @endforeach
                            </div>
                            <div class="ak-origins-summary">
                                Embed:
                                @if ($key->origins() === [])
                                    <span>none</span>
                                @else
                                    @foreach ($key->origins() as $origin)
                                        <code>{{ $origin }}</code>
                                    @endforeach
                                @endif
                            </div>
                        </div>
                    </td>
                    <td class="actions">
                        <button
                            type="button"
                            class="ak-edit-toggle{{ $isEditing ? ' active' : '' }}"
                            aria-expanded="{{ $isEditing ? 'true' : 'false' }}"
                            aria-controls="key-editor-{{ $key->id }}"
                            aria-label="Edit {{ $key->name }}"
                            data-key-edit-toggle="{{ $key->id }}"
                        >Edit</button>
                        @unless ($key->isActive())
                            <form method="post" action="{{ route('admin.api-keys.reissue', $key) }}" class="inline" data-confirm="Re-issue the key for {{ $key->name }}? The previous API key will work again with the same maps, abilities and sites.">
                                @csrf
                                <button type="submit">Re-issue</button>
                            </form>
                            <form method="post" action="{{ route('admin.api-keys.destroy', $key) }}" class="inline" data-confirm="Delete the key of {{ $key->name }} ({{ $key->prefix }}…) for good? It can no longer be re-issued. Its maps are kept.">
                                @csrf
                                @method('delete')
                                <button class="danger" type="submit">Delete</button>
                            </form>
                        @endunless
                    </td>
                </tr>
                @if ((int) session('reissued_key_id') === (int) $key->id && session('reissued_status'))
                    <tr class="ak-reissued-row" id="reissued-key-row" data-key-detail="{{ $key->id }}" data-scroll-into-view>
                        <td colspan="5">
                            <div class="flash" role="status">{{ session('reissued_status') }}</div>
                        </td>
                    </tr>
                @endif
                <tr
                    class="ak-editor-row"
                    id="key-editor-{{ $key->id }}"
                    data-key-editor="{{ $key->id }}"
                    @if (! $isEditing) hidden @endif
                >
                    <td colspan="5">
                        <div class="ak-editor-panel" role="region" aria-labelledby="key-editor-heading-{{ $key->id }}">
                            <div class="ak-editor-head">
                                <h3 id="key-editor-heading-{{ $key->id }}" tabindex="-1">Edit {{ $key->name }}</h3>
                                <div class="ak-editor-meta">Key prefix <code>{{ $key->prefix }}</code></div>
                            </div>

                            <form
                                method="post"
                                action="{{ route('admin.api-keys.update', $key) }}"
                                class="ak-editor-form"
                                data-key-settings-form="{{ $key->id }}"
                                @unless ($key->isRevoked()) data-mall-id-scope @endunless
                            >
                                @csrf
                                @method('patch')
                                <input type="hidden" name="_editing_key" value="{{ $key->id }}">

                                @if ($key->isRevoked())
                                    <div class="ak-field{{ $rowNameError ? ' has-error' : '' }}">
                                        <label for="key-edit-name-{{ $key->id }}">Recipient name</label>
                                        <input
                                            type="text"
                                            id="key-edit-name-{{ $key->id }}"
                                            name="name"
                                            value="{{ $editName }}"
                                            data-saved-value="{{ $key->name }}"
                                            maxlength="{{ \App\Services\ApiKeyIssuer::NAME_MAX }}"
                                            required
                                            @if ($rowNameError) aria-invalid="true" aria-describedby="key-edit-name-error-{{ $key->id }}" @endif
                                        >
                                        <p class="ak-hint">This key is revoked. Only its recipient name can be updated here; re-issue the key to change its maps, permissions, expiry, or embed sites.</p>
                                        @if ($rowNameError)
                                            <p class="ak-error" id="key-edit-name-error-{{ $key->id }}" role="alert">{{ $rowNameError }}</p>
                                        @endif
                                    </div>
                                @else
                                    <div class="ak-editor-grid">
                                        <div class="ak-field{{ $rowNameError ? ' has-error' : '' }}">
                                            <label for="key-edit-name-{{ $key->id }}">Recipient name</label>
                                            <input
                                                type="text"
                                                id="key-edit-name-{{ $key->id }}"
                                                name="name"
                                                value="{{ $editName }}"
                                                data-saved-value="{{ $key->name }}"
                                                maxlength="{{ \App\Services\ApiKeyIssuer::NAME_MAX }}"
                                                required
                                                @if ($rowNameError) aria-invalid="true" aria-describedby="key-edit-name-error-{{ $key->id }}" @endif
                                            >
                                            @if ($rowNameError)
                                                <p class="ak-error" id="key-edit-name-error-{{ $key->id }}" role="alert">{{ $rowNameError }}</p>
                                            @endif
                                        </div>

                                        <div class="ak-field{{ $rowExpiryError ? ' has-error' : '' }}">
                                            <label for="key-edit-expiry-{{ $key->id }}">Expiry</label>
                                            <select
                                                id="key-edit-expiry-{{ $key->id }}"
                                                name="expiry_action"
                                                data-saved-value="keep"
                                                @if ($rowExpiryError) aria-invalid="true" aria-describedby="key-edit-expiry-error-{{ $key->id }}" @endif
                                            >
                                                <option value="keep" @selected($editExpiry === 'keep')>{{ $currentExpiryLabel }}</option>
                                                @foreach ($extendDays as $days)
                                                    <option value="{{ $days }}" @selected($editExpiry === (string) $days)>Extend +{{ $days }} days</option>
                                                @endforeach
                                                <option value="never" @selected($editExpiry === 'never')>No expiry (never expires)</option>
                                            </select>
                                            <p class="ak-hint">Keeping current leaves the expiry date unchanged. Saving settings never rotates or revokes the key.</p>
                                            @if ($rowExpiryError)
                                                <p class="ak-error" id="key-edit-expiry-error-{{ $key->id }}" role="alert">{{ $rowExpiryError }}</p>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="ak-field{{ $rowMallIdError ? ' has-error' : '' }}">
                                        <div class="ak-label-row">
                                            <label for="key-edit-mall-id-{{ $key->id }}">Smart Mall mall ID</label>
                                            <span
                                                class="badge {{ $rowMallIdRequired ? 'warn' : 'off' }}"
                                                id="key-edit-mall-id-req-{{ $key->id }}"
                                                data-mall-id-badge
                                            >{{ $rowMallIdRequired ? 'Required for '.implode(', ', $rowMallAbilities) : 'Optional for selected permissions' }}</span>
                                        </div>
                                        <input
                                            type="text"
                                            id="key-edit-mall-id-{{ $key->id }}"
                                            name="mall_id"
                                            class="ak-mono-input"
                                            data-mall-id-input
                                            value="{{ $editMallId }}"
                                            data-saved-value="{{ $key->mall_id ?? '' }}"
                                            maxlength="64"
                                            pattern="{{ \App\Models\ApiKey::ID_PATTERN }}"
                                            placeholder="Full mall ID"
                                            @if ($rowMallIdRequired) required aria-required="true" @endif
                                            @if ($rowMallIdError) aria-invalid="true" @endif
                                            aria-describedby="key-edit-mall-id-req-{{ $key->id }}{{ $rowMallIdError ? ' key-edit-mall-id-error-'.$key->id : '' }}"
                                        >
                                        @if ($rowMallIdError)
                                            <p class="ak-error" id="key-edit-mall-id-error-{{ $key->id }}" role="alert">{{ $rowMallIdError }}</p>
                                        @endif
                                    </div>

                                    <fieldset class="ak-section{{ $rowMapsError ? ' has-error' : '' }}">
                                        <legend>Maps this key can use</legend>
                                        @if ($isLegacyAllMaps)
                                            <div class="ak-scope-radios" data-map-scope-group>
                                                <label>
                                                    <input
                                                        type="radio"
                                                        name="map_scope"
                                                        value="all"
                                                        data-saved-checked="true"
                                                        @checked($editMapScope === 'all')
                                                    >
                                                    Keep access to all maps (legacy key)
                                                </label>
                                                <label>
                                                    <input
                                                        type="radio"
                                                        name="map_scope"
                                                        value="selected"
                                                        data-saved-checked="false"
                                                        @checked($editMapScope === 'selected')
                                                    >
                                                    Limit to selected maps below
                                                </label>
                                            </div>
                                        @else
                                            <input type="hidden" name="map_scope" value="selected">
                                        @endif
                                        <input
                                            type="search"
                                            class="ak-map-search"
                                            placeholder="Search maps"
                                            aria-label="Search maps for {{ $key->name }}"
                                            data-filter="#key-editor-maps-{{ $key->id }}"
                                            data-reset-on-cancel
                                        >
                                        <div class="ak-map-picks" id="key-editor-maps-{{ $key->id }}">
                                            @foreach ($maps as $map)
                                                @php($mapChecked = in_array($map->id, $editMaps, true))
                                                @php($mapSavedChecked = in_array($map->id, $savedMapIds, true))
                                                <div class="ak-map-check-row" data-search="{{ $map->name }} {{ $map->mall_ref }} {{ $map->id }}">
                                                    <input
                                                        type="checkbox"
                                                        name="maps[]"
                                                        value="{{ $map->id }}"
                                                        aria-label="Allow {{ $map->name }}"
                                                        data-map-checkbox
                                                        data-saved-checked="{{ $mapSavedChecked ? 'true' : 'false' }}"
                                                        @checked($mapChecked)
                                                    >
                                                    <a
                                                        class="ak-map-check-link"
                                                        href="{{ route('admin.maps.show', $map) }}"
                                                        title="Open {{ $map->name }} in the 3D editor"
                                                    >{{ $map->name }}</a>
                                                    <span class="badge {{ $map->isPublished() ? 'ok' : 'off' }}">{{ $map->isPublished() ? 'Published' : 'Draft' }}</span>
                                                    <span class="ak-map-slug">{{ $map->mall_ref ?: 'No mall' }}</span>
                                                </div>
                                            @endforeach
                                            <p class="ak-map-empty muted" data-filter-empty hidden>No maps match your search.</p>
                                        </div>
                                        @if ($rowMapsError)
                                            <p class="ak-error" id="key-edit-maps-error-{{ $key->id }}" role="alert">{{ $rowMapsError }}</p>
                                        @endif
                                    </fieldset>

                                    <fieldset class="ak-section{{ $rowAbilitiesError ? ' has-error' : '' }}">
                                        <legend>Permissions</legend>
                                        <div class="ak-perm-list">
                                            @foreach ($abilityDetails as $ability => $detail)
                                                @php($abChecked = in_array($ability, $editAbilities, true))
                                                @php($abSaved = $key->can($ability))
                                                <label class="ak-perm-row">
                                                    <input
                                                        type="checkbox"
                                                        name="abilities[]"
                                                        value="{{ $ability }}"
                                                        data-ability-box="{{ $ability }}"
                                                        data-saved-checked="{{ $abSaved ? 'true' : 'false' }}"
                                                        @if ($detail['requires_mall_id']) data-requires-mall-id="true" @endif
                                                        @checked($abChecked)
                                                    >
                                                    <span class="ak-perm-body">
                                                        <span class="ak-perm-head">
                                                            <span class="ak-perm-title">{{ $detail['label'] }}</span>
                                                            <code>{{ $ability }}</code>
                                                        </span>
                                                        <span class="ak-perm-desc">{{ $detail['summary'] }}</span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                        @if ($rowAbilitiesError)
                                            <p class="ak-error" id="key-edit-abilities-error-{{ $key->id }}" role="alert">{{ $rowAbilitiesError }}</p>
                                        @endif
                                    </fieldset>

                                    <div class="ak-section">
                                        <div class="ak-field{{ $rowOriginsError ? ' has-error' : '' }}">
                                            <label for="key-edit-origins-{{ $key->id }}">Allowed embed sites</label>
                                            <textarea
                                                id="key-edit-origins-{{ $key->id }}"
                                                name="allowed_origins"
                                                rows="3"
                                                placeholder="http://127.0.0.1:8000"
                                                data-saved-value="{{ $savedOriginsText }}"
                                                @if ($rowOriginsError) aria-invalid="true" aria-describedby="key-edit-origins-error-{{ $key->id }}" @endif
                                            >{{ $editOrigins }}</textarea>
                                            <p class="ak-hint">One origin per line (for example <code>http://127.0.0.1:8000</code>).</p>
                                            @if ($rowOriginsError)
                                                <p class="ak-error" id="key-edit-origins-error-{{ $key->id }}" role="alert">{{ $rowOriginsError }}</p>
                                            @endif
                                        </div>
                                    </div>
                                @endif

                                <div class="ak-editor-actions">
                                    <button type="submit" class="primary">Save changes</button>
                                    <button type="button" data-key-edit-cancel="{{ $key->id }}">Cancel</button>
                                </div>
                            </form>

                            @unless ($key->isRevoked())
                                <div class="ak-editor-danger" aria-label="Danger zone for {{ $key->name }}">
                                    <p class="ak-hint">Generate a new 44-character secret (replaces the old key while keeping all settings), or revoke to stop apps using this key immediately. A revoked key can then be deleted from its row.</p>
                                    <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center">
                                        <form method="post" action="{{ route('admin.api-keys.regenerate', $key) }}" class="inline" data-confirm="Generate a new full API key for {{ $key->name }}? Any app using the old secret must be updated.">
                                            @csrf
                                            <button type="submit">Generate new full key</button>
                                        </form>
                                        <form method="post" action="{{ route('admin.api-keys.revoke', $key) }}" class="inline" data-confirm="Revoke the key of {{ $key->name }}? Apps using it stop working.">
                                            @csrf
                                            <button class="danger" type="submit">Revoke</button>
                                        </form>
                                    </div>
                                </div>
                            @endunless
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </x-scroll-table>
    @endif
</div>
@endsection
