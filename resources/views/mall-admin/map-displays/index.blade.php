@php
    $canManageDisplays = isset($mapServiceSummary) ? $mapServiceSummary->canManageDisplays : true;
    $canConfigureViewer = isset($mapServiceSummary) ? $mapServiceSummary->canConfigureViewer : false;
    $canManageFloors = isset($mapServiceSummary) ? $mapServiceSummary->canManageFloorVisibility : true;
    $connectedMaps = isset($mapServiceSummary) ? $mapServiceSummary->accessibleMaps : [];
    $floorsByLower = [];
    foreach ($floorVisibility ?? [] as $floorRow) {
        $floorsByLower[strtolower($floorRow['code'])] = $floorRow;
    }
@endphp

<x-layouts.staff :title="__('Map ads and signs')" :mall="$mall">
    <div class="mx-auto max-w-5xl px-4 py-8">
        <p class="text-sm text-slate-500">{{ __('Mall administration') }}</p>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ $mall->name }} · {{ __('Map ads and signs') }}</h1>
            @if ($canManageDisplays)
                <a href="{{ route('mall-admin.map-displays.create', $mall) }}" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">{{ __('Add ad or sign') }}</a>
            @else
                <button type="button" disabled title="{{ __('Connect this mall’s map service API key with displays:sync first.') }}" class="cursor-not-allowed rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-500">{{ __('Add ad or sign') }}</button>
            @endif
        </div>
        <p class="mt-1 text-sm text-slate-600">{{ __('Ads and signs shown on the mall\'s indoor map. Their text, picture and hours are kept here; an administrator places each one in the map service\'s 3D editor. Visitors see only placed ones that are not hidden, and only within their hours.') }}</p>

        @error('business') <p class="mt-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $message }}</p> @enderror
        @if ($errors->getBag('mapViewerLaunch')->has('viewer'))
            <p class="mt-4 rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $errors->getBag('mapViewerLaunch')->first('viewer') }}</p>
        @endif

        @isset($mapServiceSummary)
            <div class="mt-6">
                @include('mall-admin.map-service._connection', ['mall' => $mall, 'summary' => $mapServiceSummary, 'returnTo' => 'map-displays', 'compact' => true])
            </div>

            @if ($connectedMaps !== [])
                <section class="mt-6 space-y-4" aria-labelledby="connected-maps-heading">
                    <div>
                        <h2 id="connected-maps-heading" class="text-lg font-semibold">{{ __('Connected maps & buildings') }}</h2>
                        <p class="mt-0.5 text-sm text-slate-600">{{ __('Each map or building granted to this mall’s API key. Configure a map in 3D, add ads and signs for it, or hide specific floors from visitors (making 3D and AR unavailable for hidden floors).') }}</p>
                    </div>

                    @foreach ($connectedMaps as $remoteMap)
                        @php
                            $mapFloorRows = $floorsByMap[$remoteMap['id']] ?? [];
                            if ($mapFloorRows === [] && ($remoteMap['floor_codes'] ?? []) !== []) {
                                foreach ($remoteMap['floor_codes'] as $code) {
                                    $lower = strtolower($code);
                                    $mapFloorRows[] = $floorsByLower[$lower] ?? [
                                        'code' => $code,
                                        'name' => $code,
                                        'visible' => true,
                                    ];
                                }
                            }
                        @endphp
                        <article class="rounded-2xl border border-slate-200 bg-white p-6">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-base font-semibold text-slate-900">{{ $remoteMap['name'] }}</h3>
                                        <x-badge :tone="$remoteMap['status'] === 'published' ? 'success' : 'neutral'">{{ __($remoteMap['status']) }}</x-badge>
                                    </div>
                                    @if ($mapFloorRows !== [])
                                        <p class="text-xs text-slate-500">
                                            {{ trans_choice(':count floor|:count floors', count($mapFloorRows), ['count' => count($mapFloorRows)]) }}: {{ implode(', ', array_column($mapFloorRows, 'name')) }}
                                        </p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($canConfigureViewer && $remoteMap['can_configure'])
                                        <form method="POST" action="{{ route('mall-admin.map-displays.viewer', $mall) }}" target="_blank" rel="noopener">
                                            @csrf
                                            <input type="hidden" name="map_id" value="{{ $remoteMap['id'] }}">
                                            <input type="hidden" name="return_to" value="map-displays">
                                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                                                {{ __('Configure map in 3D Viewer') }}
                                                <x-icon name="external" class="size-4" />
                                            </button>
                                        </form>
                                    @else
                                        <button type="button" disabled title="{{ __('Requires editor or sync permissions for this map.') }}" class="inline-flex cursor-not-allowed items-center gap-1.5 rounded-lg bg-slate-200 px-3.5 py-2 text-sm font-medium text-slate-500">
                                            {{ __('Configure map in 3D Viewer') }}
                                        </button>
                                    @endif

                                    @if ($canManageDisplays)
                                        <a href="{{ route('mall-admin.map-displays.create', $mall) }}" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50">{{ __('Add ad or sign') }}</a>
                                    @else
                                        <button type="button" disabled title="{{ __('Requires displays:sync permission.') }}" class="cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 px-3.5 py-2 text-sm font-medium text-slate-400">{{ __('Add ad or sign') }}</button>
                                    @endif

                                    @unless ($canConfigureViewer && $remoteMap['can_configure'])
                                        <button type="button" disabled title="{{ __('Requires editor or sync permissions for this map.') }}" class="cursor-not-allowed rounded-lg border border-slate-200 bg-slate-100 px-3.5 py-2 text-sm font-medium text-slate-400">{{ __('Rename map') }}</button>
                                    @endunless
                                </div>
                            </div>

                            @if ($canConfigureViewer && $remoteMap['can_configure'])
                                @php($isRenamingThis = old('_renaming_map') === $remoteMap['id'])
                                <details class="mt-4 rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3" @if ($isRenamingThis) open @endif>
                                    <summary class="cursor-pointer text-sm font-medium text-slate-700 hover:text-slate-900">{{ __('Rename map') }}</summary>
                                    <form method="POST" action="{{ route('mall-admin.map-displays.maps.rename', [$mall, $remoteMap['id']]) }}" class="mt-3 flex flex-wrap items-end gap-3">
                                        @csrf
                                        @method('PATCH')
                                        <div class="min-w-[220px] flex-1">
                                            <label for="map-name-{{ $remoteMap['id'] }}" class="block text-xs font-medium text-slate-600">{{ __('Map name') }}</label>
                                            <input
                                                id="map-name-{{ $remoteMap['id'] }}"
                                                type="text"
                                                name="name"
                                                maxlength="120"
                                                required
                                                value="{{ $isRenamingThis ? old('name', $remoteMap['name']) : $remoteMap['name'] }}"
                                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-500/20"
                                            >
                                        </div>
                                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">{{ __('Save name') }}</button>
                                    </form>
                                    @if ($isRenamingThis && $errors->getBag('mapRename')->has('name'))
                                        <p class="mt-2 text-sm text-rose-700" role="alert">{{ $errors->getBag('mapRename')->first('name') }}</p>
                                    @endif
                                </details>
                            @endif

                            @if ($mapFloorRows !== [])
                                <form method="POST" action="{{ route('mall-admin.map-displays.floors.update', $mall) }}" class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="map_id" value="{{ $remoteMap['id'] }}">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('Visitor map floor visibility') }}</p>
                                    <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200">
                                        @foreach ($mapFloorRows as $floor)
                                            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                                                <input type="hidden" name="floor_codes[]" value="{{ $floor['code'] }}">
                                                <label class="flex cursor-pointer items-center gap-3 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        name="visible_floors[]"
                                                        value="{{ $floor['code'] }}"
                                                        @checked($floor['visible'])
                                                        @disabled(! $canManageFloors)
                                                        class="size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 disabled:cursor-not-allowed disabled:opacity-50"
                                                    >
                                                    <span class="inline-flex min-w-10 items-center justify-center rounded-lg bg-brand-900 px-2.5 py-1 font-mono text-xs font-semibold text-white">{{ $floor['code'] }}</span>
                                                    <span class="font-medium text-slate-900">{{ __($floor['name']) }}</span>
                                                </label>
                                                <div class="flex flex-wrap items-center gap-2 text-xs">
                                                    @if ($floor['visible'])
                                                        <x-badge tone="success">{{ __('Visible to visitors (2D, 3D & AR)') }}</x-badge>
                                                    @else
                                                        <x-badge tone="warning">{{ __('Hidden · 3D & AR unavailable') }}</x-badge>
                                                    @endif
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <p class="text-xs text-slate-500">{{ __('Changes take effect on the next visitor map request without restarting any service.') }}</p>
                                        <button type="submit" @disabled(! $canManageFloors) @class([
                                            'rounded-lg px-4 py-2 text-sm font-semibold',
                                            'bg-brand-600 text-white hover:bg-brand-700' => $canManageFloors,
                                            'cursor-not-allowed bg-slate-200 text-slate-500' => ! $canManageFloors,
                                        ])>{{ __('Save floor visibility') }}</button>
                                    </div>
                                </form>
                            @endif
                        </article>
                    @endforeach
                </section>
            @else
                <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6" aria-labelledby="map-viewer-launch-heading">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="max-w-2xl space-y-1">
                            <h2 id="map-viewer-launch-heading" class="text-lg font-semibold">{{ __('3D map configuration (ISM Map Viewer)') }}</h2>
                            <p class="text-sm text-slate-600">
                                {{ __('Open the separate map service’s 3D ISM Map Viewer to place ads, signs, shop entrances, facilities, walkways, and closures for :mall. Access is granted strictly to maps this mall’s API key is permitted to configure.', ['mall' => $mall->name]) }}
                            </p>
                        </div>
                        @if ($canConfigureViewer)
                            <form method="POST" action="{{ route('mall-admin.map-displays.viewer', $mall) }}" target="_blank" rel="noopener" class="flex flex-wrap items-center gap-2.5">
                                @csrf
                                <input type="hidden" name="return_to" value="map-displays">
                                <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                                    {{ __('Configure map in 3D Viewer') }}
                                    <x-icon name="external" class="size-4" />
                                </button>
                            </form>
                        @else
                            <button type="button" disabled title="{{ __('Connect this mall’s map service API key with editor or sync permissions first.') }}" class="inline-flex cursor-not-allowed items-center gap-1.5 rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-500">
                                {{ __('Configure map in 3D Viewer') }}
                            </button>
                        @endif
                    </div>
                    @unless ($canConfigureViewer)
                        <p class="mt-3 rounded-xl bg-slate-50 px-4 py-3 text-sm text-slate-600">
                            {{ __('To configure this mall’s map in ISM Map Viewer, connect a mall-bound API key with editor or sync permissions (such as shops:sync, facilities:sync, displays:sync, annotations:write, or graph:write). View-only or shared keys cannot open the 3D editor.') }}
                        </p>
                    @endunless
                </section>

                @isset($floorVisibility)
                    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6" aria-labelledby="floor-visibility-heading">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="max-w-2xl space-y-1">
                                <h2 id="floor-visibility-heading" class="text-lg font-semibold">{{ __('Visitor map floor visibility') }}</h2>
                                <p class="text-sm text-slate-600">
                                    {{ __('Choose which floors visitors can see on the indoor map. Unchecking a floor hides it from the visitor map and makes its 3D view, routes, QR starting points, and AR directions unavailable immediately.') }}
                                </p>
                            </div>
                        </div>

                        @unless ($canManageFloors)
                            <p class="mt-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">
                                {{ __('Connect this mall’s map service API key above to manage connected maps, floor visibility, and map ads or signs.') }}
                            </p>
                        @endunless

                        @if ($floorVisibility === [])
                            <p class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-600">
                                {{ __('No floors found for this mall yet. Add floors in Floor management or connect a published map first.') }}
                            </p>
                        @else
                            <form method="POST" action="{{ route('mall-admin.map-displays.floors.update', $mall) }}" class="mt-4 space-y-4">
                                @csrf
                                @method('PUT')
                                <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200">
                                    @foreach ($floorVisibility as $floor)
                                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                                            <input type="hidden" name="floor_codes[]" value="{{ $floor['code'] }}">
                                            <label @class(['flex items-center gap-3 text-sm', 'cursor-pointer' => $canManageFloors, 'cursor-not-allowed opacity-60' => ! $canManageFloors])>
                                                <input
                                                    type="checkbox"
                                                    name="visible_floors[]"
                                                    value="{{ $floor['code'] }}"
                                                    @checked($floor['visible'])
                                                    @disabled(! $canManageFloors)
                                                    class="size-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500 disabled:cursor-not-allowed"
                                                >
                                                <span class="inline-flex min-w-10 items-center justify-center rounded-lg bg-brand-900 px-2.5 py-1 font-mono text-xs font-semibold text-white">{{ $floor['code'] }}</span>
                                                <span class="font-medium text-slate-900">{{ __($floor['name']) }}</span>
                                            </label>
                                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                                @if ($floor['visible'])
                                                    <x-badge tone="success">{{ __('Visible to visitors (2D, 3D & AR)') }}</x-badge>
                                                @else
                                                    <x-badge tone="warning">{{ __('Hidden · 3D & AR unavailable') }}</x-badge>
                                                @endif
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <p class="text-xs text-slate-500">{{ __('Changes take effect on the next visitor map request without restarting any service.') }}</p>
                                    <button type="submit" @disabled(! $canManageFloors) @class([
                                        'rounded-lg px-4 py-2 text-sm font-semibold',
                                        'bg-brand-600 text-white hover:bg-brand-700' => $canManageFloors,
                                        'cursor-not-allowed bg-slate-200 text-slate-500' => ! $canManageFloors,
                                    ])>{{ __('Save floor visibility') }}</button>
                                </div>
                            </form>
                        @endif
                    </section>
                @endisset
            @endif
        @endisset

        @if ($displays->isEmpty())
            <p class="mt-6 rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-slate-600">{{ __('No ads or signs yet.') }}</p>
        @else
            <div class="mt-6 overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-2">{{ __('Picture') }}</th>
                            <th scope="col" class="px-4 py-2">{{ __('Text') }}</th>
                            <th scope="col" class="px-4 py-2">{{ __('Kind') }}</th>
                            <th scope="col" class="px-4 py-2">{{ __('Shown') }}</th>
                            <th scope="col" class="px-4 py-2"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($displays as $display)
                            <tr @class(['opacity-60' => $display->isRemoved()])>
                                <td class="px-4 py-2">
                                    @if ($url = $service->pictureUrl($display))
                                        <img src="{{ $url }}" alt="" class="size-12 rounded object-cover">
                                    @else
                                        <span class="text-xs text-slate-400">{{ __('None') }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2">
                                    <span class="font-medium">{{ $display->text }}</span>
                                    @if ($display->subtitle !== '')
                                        <span class="block text-xs text-slate-500">{{ $display->subtitle }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2">
                                    @if ($display->kind->value === 'advertisement')
                                        @if ($display->shop)
                                            <span class="font-medium text-slate-900">{{ __('Shop advertisement') }}</span>
                                            <span class="block text-xs text-slate-500">{{ $display->shop->name }}</span>
                                        @else
                                            <span>{{ __('Mall advertisement') }}</span>
                                        @endif
                                    @else
                                        <span>{{ __($display->kind->label()) }}</span>
                                        @if ($display->shop)
                                            <span class="block text-xs text-slate-500">{{ $display->shop->name }}</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-4 py-2">
                                    <?php
                                        $scheduleLabel = match (true) {
                                            $display->schedule === null => __('All the time'),
                                            $display->schedule['type'] === 'daily' => __('Every day :opens–:closes', ['opens' => $display->schedule['opens'], 'closes' => $display->schedule['closes']]),
                                            default => __(':start to :end', ['start' => str_replace('T', ' ', $display->schedule['start']), 'end' => str_replace('T', ' ', $display->schedule['end'])]),
                                        };
                                    ?>
                                    @if ($display->isRemoved())
                                        <x-badge tone="neutral">{{ __('Removed :date', ['date' => $display->removed_at->timezone($mall->timezone)->format('d M Y')]) }}</x-badge>
                                    @elseif ($display->hidden)
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <x-badge tone="warning">{{ __('Hidden') }}</x-badge>
                                            <span class="text-xs text-slate-500">{{ $scheduleLabel }}</span>
                                        </div>
                                    @else
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <x-badge tone="success">{{ __('Visible') }}</x-badge>
                                            <span class="text-slate-700">{{ $scheduleLabel }}</span>
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-2 text-right whitespace-nowrap">
                                    @unless ($display->isRemoved())
                                        <div class="inline-flex items-center gap-3">
                                            <form method="POST" action="{{ route('mall-admin.map-displays.visibility', [$mall, $display]) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="font-medium text-slate-700 hover:text-brand-700 hover:underline">
                                                    {{ $display->hidden ? __('Show') : __('Hide') }}
                                                </button>
                                            </form>
                                            <a href="{{ route('mall-admin.map-displays.edit', [$mall, $display]) }}" class="font-medium text-brand-700 hover:underline" aria-label="{{ __('Edit :text', ['text' => $display->text]) }}">{{ __('Edit') }}</a>
                                        </div>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts.staff>
