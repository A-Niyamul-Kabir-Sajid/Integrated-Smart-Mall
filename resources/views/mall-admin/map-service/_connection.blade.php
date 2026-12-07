@php
    $returnTo ??= null;
    $compact ??= false;
    $check = session('map_service_check');

    $visitorStatus = is_array($check) ? ($check['visitor_status'] ?? null) : $summary->lastCheckStatus;
    $publishedMapName = is_array($check) ? ($check['published_map_name'] ?? null) : $summary->publishedMapName;
    $verifiedAbilities = is_array($check) ? ($check['abilities'] ?? []) : $summary->verifiedAbilities;
    $mallBoundVerified = is_array($check) ? (bool) ($check['mall_bound'] ?? false) : $summary->mallBoundVerified;
    $expectedOrigin = is_array($check) ? ($check['expected_origin'] ?? $summary->expectedOrigin) : $summary->expectedOrigin;
    $allowedOrigins = is_array($check) ? ($check['allowed_origins'] ?? []) : $summary->allowedOrigins;
    $editableMapsCount = is_array($check) ? ($check['editable_maps_count'] ?? null) : null;

    $abilityLabels = [
        'maps:read' => __('View published maps (maps:read)'),
        'shops:sync' => __('Sync shops (shops:sync)'),
        'facilities:sync' => __('Sync facilities (facilities:sync)'),
        'displays:sync' => __('Sync ads & signs (displays:sync)'),
        'annotations:write' => __('Edit map signs & ads (annotations:write)'),
        'graph:write' => __('Update walkway closures (graph:write)'),
    ];

    [$statusLabel, $statusTone] = match (true) {
        $summary->isDatabaseKey => [__('Connected'), 'success'],
        $summary->isLegacyEnv => [__('Configured on server'), 'info'],
        $summary->isSharedFallback => [__('Shared fallback (view only)'), 'warning'],
        $summary->isDisconnected => [__('Disconnected'), 'neutral'],
        default => [__('Not connected'), 'neutral'],
    };

    $connectError = $errors->getBag('mapServiceConnect')->first('api_key');
    $replaceError = $errors->getBag('mapServiceReplace')->first('api_key');
    $testError = $errors->getBag('mapServiceTest')->first('map_service');
    $disconnectError = $errors->getBag('mapServiceDisconnect')->first('map_service');
    $viewerError = $errors->getBag('mapViewerLaunch')->first('viewer');
    $syncError = $errors->getBag('mapContentSync')->first('sync');
@endphp

<div class="space-y-6">
    @if ($testError)
        <p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $testError }}</p>
    @endif
    @if ($disconnectError)
        <p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $disconnectError }}</p>
    @endif
    @if ($syncError)
        <p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $syncError }}</p>
    @endif
    @if (! $compact && $viewerError)
        <p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $viewerError }}</p>
    @endif

    <section class="rounded-2xl border border-slate-200 bg-white p-6" aria-labelledby="map-service-status-heading">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 id="map-service-status-heading" class="text-lg font-semibold">{{ __('Map service connection') }}</h2>
                    <x-badge :tone="$statusTone">{{ $statusLabel }}</x-badge>
                </div>
                <p class="text-sm text-slate-600">
                    {{ __('Mall') }}: <span class="font-medium text-slate-900">{{ $mall->name }}</span>
                    @if ($summary->serviceConfigured)
                        · <span class="text-slate-500">{{ __('Map service') }}: <code class="text-xs">{{ $summary->serviceUrl }}</code></span>
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @if (! $compact && $summary->canConfigureViewer && Route::has('mall-admin.map-displays.viewer'))
                    <form method="POST" action="{{ route('mall-admin.map-displays.viewer', $mall) }}">
                        @csrf
                        <input type="hidden" name="return_to" value="map-service">
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-brand-700">
                            {{ __('Configure in 3D Viewer') }}
                            <x-icon name="external" class="size-4" />
                        </button>
                    </form>
                @endif
                @if ($visitorStatus === 'ready' && Route::has('maps.show'))
                    <a href="{{ route('maps.show', ['publicMall' => $mall->slug]) }}" class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-emerald-700">
                        {{ __('Open mall map') }}
                        <x-icon name="external" class="size-4" />
                    </a>
                @endif
                @if ($summary->canSyncContent && Route::has('mall-admin.map-displays.sync'))
                    <form method="POST" action="{{ route('mall-admin.map-displays.sync', $mall) }}">
                        @csrf
                        @if ($returnTo)
                            <input type="hidden" name="return_to" value="{{ $returnTo }}">
                        @endif
                        <button type="submit" class="rounded-lg bg-brand-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-brand-700">{{ __('Push shops & facilities to map') }}</button>
                    </form>
                @elseif (Route::has('mall-admin.map-displays.sync'))
                    <button type="button" disabled title="{{ __('Connect this mall’s API key with shops:sync or facilities:sync to push shops and facilities to the map.') }}" class="cursor-not-allowed rounded-lg bg-slate-200 px-3.5 py-2 text-sm font-medium text-slate-500">{{ __('Push shops & facilities to map') }}</button>
                @endif
                @if ($summary->isConnected)
                    <form method="POST" action="{{ route('mall-admin.map-service.test', $mall) }}">
                        @csrf
                        @if ($returnTo)
                            <input type="hidden" name="return_to" value="{{ $returnTo }}">
                        @endif
                        <button type="submit" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50">{{ __('Test connection') }}</button>
                    </form>
                @endif
            </div>
        </div>

        @unless ($summary->serviceConfigured)
            <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
                {{ __('MAP_SERVICE_URL is not configured on this server. Ask a system operator to configure it before connecting a key.') }}
            </p>
        @endunless

        <div class="mt-4 space-y-4">
            @if ($summary->isDatabaseKey)
                <dl class="grid gap-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ __('Saved key') }}</dt>
                        <dd class="mt-1 font-mono text-sm font-semibold text-slate-900">{{ $summary->keyIdentifier }}</dd>
                        @if ($summary->keyLabel)
                            <dd class="mt-0.5 text-xs text-slate-600">{{ $summary->keyLabel }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ __('Mall identity') }}</dt>
                        <dd class="mt-1 font-medium text-slate-900">
                            @if ($mallBoundVerified)
                                {{ __('Verified for this mall') }}
                            @else
                                {{ __('Read-only key (not bound to a mall)') }}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ __('Last verified') }}</dt>
                        <dd class="mt-1 text-slate-900">
                            @if ($summary->lastVerifiedAt)
                                {{ $summary->lastVerifiedAt->timezone($mall->timezone)->format('d M Y, H:i') }}
                            @else
                                {{ __('Not tested yet') }}
                            @endif
                        </dd>
                        @if ($summary->keyExpiresAt)
                            <dd class="mt-0.5 text-xs text-slate-600">{{ __('Expires :date', ['date' => $summary->keyExpiresAt->timezone($mall->timezone)->format('d M Y')]) }}</dd>
                        @endif
                    </div>
                </dl>
            @elseif ($summary->isLegacyEnv)
                <p class="rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-900">
                    {{ __('This mall is currently using a per-mall API key configured in the server environment (MAP_SERVICE_KEYS). Connect a key below to manage it from Smart Mall without editing .env, or disconnect to disable map integration for this mall.') }}
                </p>
            @elseif ($summary->isSharedFallback)
                <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {{ __('This mall has no key of its own yet. Visitor maps currently fall back to the shared server key (MAP_SERVICE_KEY), which never syncs shops, facilities, or ads and signs. Connect this mall’s own key below to enable per-mall control and sync.') }}
                </p>
            @elseif ($summary->isDisconnected)
                <p class="rounded-xl bg-slate-100 px-4 py-3 text-sm text-slate-700">
                    {{ __('Map service integration is disconnected for :mall. Visitor maps and background sync are disabled, and server environment fallbacks are blocked until you reconnect a key.', ['mall' => $mall->name]) }}
                    @if ($summary->disconnectedAt)
                        <span class="block pt-1 text-xs text-slate-500">{{ __('Disconnected :date', ['date' => $summary->disconnectedAt->timezone($mall->timezone)->format('d M Y, H:i')]) }}</span>
                    @endif
                </p>
            @else
                <p class="text-sm text-slate-600">
                    {{ __('No map service API key is connected for :mall yet. Create a key in the separate map service, paste it below, and click “Test and connect”.', ['mall' => $mall->name]) }}
                </p>
            @endif

            @if ($verifiedAbilities !== [])
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Verified permissions') }}</h3>
                    <ul class="mt-2 flex flex-wrap gap-2">
                        @foreach ($verifiedAbilities as $ability)
                            <li class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-800">
                                {{ $abilityLabels[$ability] ?? $ability }}
                            </li>
                        @endforeach
                    </ul>
                    @if ($editableMapsCount !== null && array_intersect($verifiedAbilities, ['shops:sync', 'facilities:sync', 'displays:sync']) !== [])
                        <p class="mt-2 text-xs text-slate-600">
                            @if ($editableMapsCount > 0)
                                {{ trans_choice('This mall is designated as the editor for :count map in the map service.|This mall is designated as the editor for :count maps in the map service.', $editableMapsCount, ['count' => $editableMapsCount]) }}
                            @else
                                {{ __('Sync permissions are verified, but no map in the map service currently designates this mall as its shop editor yet.') }}
                            @endif
                        </p>
                    @endif
                </div>
            @endif

            @if ($visitorStatus !== null)
                <div class="rounded-xl border p-4 text-sm @if ($visitorStatus === 'ready') border-emerald-200 bg-emerald-50 text-emerald-950 @elseif (in_array($visitorStatus, ['invalid_key', 'unreachable', 'wrong_mall', 'failed'], true)) border-rose-200 bg-rose-50 text-rose-950 @else border-amber-200 bg-amber-50 text-amber-950 @endif">
                    <p class="font-semibold">{{ __('Visitor map readiness') }}</p>
                    @if ($visitorStatus === 'ready')
                        <p class="mt-1">
                            {{ __('Key accepted. Visitor map is ready.') }}
                            @if ($publishedMapName)
                                {{ __('Published map: :name.', ['name' => $publishedMapName]) }}
                            @endif
                        </p>
                    @elseif ($visitorStatus === 'draft_only')
                        <p class="mt-1">{{ __('Key accepted. A draft map exists for this mall (:slug), but no map is published yet. Publish the map in the map service when ready.', ['slug' => $mall->slug]) }}</p>
                    @elseif ($visitorStatus === 'no_published_map')
                        <p class="mt-1">{{ __('Key accepted. No published map is available for this mall.') }}</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                            <li>{{ __('Confirm a map is published for this mall’s public slug (:slug) in the map service.', ['slug' => $mall->slug]) }}</li>
                            <li>{{ __('Confirm the API key has the maps:read permission.') }}</li>
                            <li>{{ __('Confirm the API key has been granted access to that map.') }}</li>
                        </ul>
                    @elseif ($visitorStatus === 'missing_maps_read')
                        <p class="mt-1">{{ __('Key accepted, but it does not have the maps:read permission. Visitors cannot view the indoor map until maps:read is enabled on this key in the map service.') }}</p>
                    @elseif ($visitorStatus === 'no_origins' || $visitorStatus === 'origin_mismatch')
                        <p class="mt-1">
                            @if ($visitorStatus === 'no_origins')
                                {{ __('Key accepted and a published map was found, but this API key has no allowed embed sites configured.') }}
                            @else
                                {{ __('Key accepted and a published map was found, but this Smart Mall site (:origin) is not listed in the key’s allowed embed sites.', ['origin' => $expectedOrigin ?? '']) }}
                            @endif
                        </p>
                        <p class="mt-2 text-xs">
                            {{ __('Add :origin under Allowed embed sites on the map service API keys page so visitors’ browsers can display the embedded map.', ['origin' => $expectedOrigin ?: config('app.url')]) }}
                            @if ($allowedOrigins !== [])
                                {{ __('Currently allowed: :origins.', ['origins' => implode(', ', $allowedOrigins)]) }}
                            @endif
                        </p>
                    @elseif ($summary->lastCheckMessage)
                        <p class="mt-1">{{ $summary->lastCheckMessage }}</p>
                    @endif
                </div>
            @endif
        </div>
    </section>

    <section class="rounded-2xl border border-slate-200 bg-white p-6" aria-labelledby="map-service-key-form-heading">
        @if ($summary->isDatabaseKey)
            <h2 id="map-service-key-form-heading" class="text-lg font-semibold">{{ __('Replace key') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('Smart Mall verifies the new key on the server before switching. If the test fails, or if you leave this field blank, your current key stays active.') }}</p>

            <form method="POST" action="{{ route('mall-admin.map-service.replace', $mall) }}" class="mt-4 space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="expected_version" value="{{ $summary->version }}">
                @if ($returnTo)
                    <input type="hidden" name="return_to" value="{{ $returnTo }}">
                @endif

                <div>
                    <label for="replace_api_key" class="block text-sm font-medium">{{ __('New map service API key') }}</label>
                    <input id="replace_api_key" name="api_key" type="password" value="" autocomplete="off" spellcheck="false" placeholder="ism_..."
                        @if ($replaceError) aria-invalid="true" @endif
                        class="mt-1 w-full rounded-lg bg-white px-3 py-2 font-mono text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-brand-500">
                    <p class="mt-1 text-xs text-slate-500">{{ __('Paste the key issued in the map service. The key is tested from this server and encrypted before saving.') }}</p>
                    @if ($replaceError)
                        <p class="mt-1 text-sm text-rose-700" role="alert">{{ $replaceError }}</p>
                    @endif
                </div>

                <button type="submit" class="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Replace key') }}</button>
            </form>
        @else
            <h2 id="map-service-key-form-heading" class="text-lg font-semibold">{{ $summary->isDisconnected ? __('Reconnect map service') : __('Connect map service key') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('Paste an API key created for :mall in the map service. Smart Mall tests it from the server before saving, and changes take effect immediately on the next map request and queued sync.', ['mall' => $mall->name]) }}</p>

            <form method="POST" action="{{ route('mall-admin.map-service.connect', $mall) }}" class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="expected_version" value="{{ $summary->version }}">
                @if ($returnTo)
                    <input type="hidden" name="return_to" value="{{ $returnTo }}">
                @endif

                <div>
                    <label for="connect_api_key" class="block text-sm font-medium">{{ __('Map service API key') }}</label>
                    <input id="connect_api_key" name="api_key" type="password" value="" autocomplete="off" spellcheck="false" placeholder="ism_..."
                        @if ($connectError) aria-invalid="true" @endif
                        class="mt-1 w-full rounded-lg bg-white px-3 py-2 font-mono text-sm ring-1 ring-slate-300 focus:ring-2 focus:ring-brand-500">
                    <p class="mt-1 text-xs text-slate-500">{{ __('The key is sent only from the Smart Mall server to the configured map service and is never shown again after saving.') }}</p>
                    @if ($connectError)
                        <p class="mt-1 text-sm text-rose-700" role="alert">{{ $connectError }}</p>
                    @endif
                </div>

                <button type="submit" class="rounded-lg bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Test and connect') }}</button>
            </form>
        @endif
    </section>

    @if ($summary->isConnected)
        <section class="rounded-2xl border border-rose-200 bg-white p-6" aria-labelledby="map-service-disconnect-heading">
            <h2 id="map-service-disconnect-heading" class="text-lg font-semibold text-rose-900">{{ __('Disconnect') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('Disconnecting stops :mall from using the map service for visitor maps and background sync, including any server-level fallback. The API key remains active in the separate map service until you revoke it there.', ['mall' => $mall->name]) }}</p>

            <form method="POST" action="{{ route('mall-admin.map-service.disconnect', $mall) }}" class="mt-4">
                @csrf
                @method('DELETE')
                <input type="hidden" name="expected_version" value="{{ $summary->version }}">
                @if ($returnTo)
                    <input type="hidden" name="return_to" value="{{ $returnTo }}">
                @endif
                <button type="submit" class="rounded-lg border border-rose-300 px-4 py-2 text-sm font-medium text-rose-800 hover:bg-rose-50">{{ __('Disconnect') }}</button>
            </form>
        </section>
    @endif
</div>
