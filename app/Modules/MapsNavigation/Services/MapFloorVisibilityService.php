<?php

namespace App\Modules\MapsNavigation\Services;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Models\MallMapHiddenFloor;
use App\Modules\SharedPlatform\Enums\Ability;
use App\Modules\SharedPlatform\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Controls which floors of a mall's indoor map are visible to visitors vs
 * hidden (making 2D, 3D, routing, QR, and AR views unavailable for hidden floors).
 */
class MapFloorVisibilityService
{
    public const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9\-]{0,19}$/';

    public function __construct(
        private MapServiceGateway $maps,
        private MapServiceCredentialResolver $credentials,
        private AuditLogger $audit,
    ) {}

    /**
     * Normalized list of floor codes hidden from visitors for one mall
     * (optionally scoped to one specific map_id; falls back to mall-wide ''
     * rows when $mapId has no explicit rows yet or when $mapId is null).
     *
     * @return list<string>
     */
    public function hiddenFloorCodes(string $mallId, ?string $mapId = null): array
    {
        $mapKey = trim((string) ($mapId ?? ''));

        $query = MallMapHiddenFloor::query()->where('mall_id', $mallId);
        if ($mapKey !== '') {
            $query->whereIn('map_id', [$mapKey, '']);
        } else {
            $query->where('map_id', '');
        }

        return $query
            ->orderBy('floor_code')
            ->pluck('floor_code')
            ->map(fn (mixed $code): string => trim((string) $code))
            ->filter(fn (string $code): bool => $code !== '')
            ->unique(fn (string $code): string => strtolower($code))
            ->values()
            ->all();
    }

    /**
     * Floor codes hidden strictly for one map_id (used by per-map admin cards
     * so hiding a floor on Map 2 never marks the same code hidden on Map 1).
     *
     * @return list<string>
     */
    public function hiddenFloorCodesForMapOnly(string $mallId, string $mapId): array
    {
        $mapKey = trim($mapId);

        return MallMapHiddenFloor::query()
            ->where('mall_id', $mallId)
            ->where('map_id', $mapKey)
            ->orderBy('floor_code')
            ->pluck('floor_code')
            ->map(fn (mixed $code): string => trim((string) $code))
            ->filter(fn (string $code): bool => $code !== '')
            ->values()
            ->all();
    }

    /**
     * Whether a floor code is hidden from visitors for one mall/map (case-insensitive).
     */
    public function isFloorHidden(string $mallId, string $floorCode, ?string $mapId = null): bool
    {
        $needle = strtolower(trim($floorCode));
        if ($needle === '') {
            return false;
        }

        foreach ($this->hiddenFloorCodes($mallId, $mapId) as $hidden) {
            if (strtolower($hidden) === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build per-map floor visibility rows for each connected map/building,
     * using the actual floor names reported by each map in map-service.
     *
     * @param  list<array{id: string, name: string, status: string, mall_ref: string|null, floor_codes: list<string>, floors?: list<array{floor_code: string, name: string}>, is_shop_editor: bool, can_configure: bool}>  $accessibleMaps
     * @return array<string, list<array{code: string, name: string, visible: bool}>>
     */
    public function floorsByMapForAdmin(User $actor, Mall $mall, array $accessibleMaps): array
    {
        $this->authorize($actor, $mall);

        $smartMallNames = Floor::query()
            ->where('mall_id', $mall->getKey())
            ->active()
            ->pluck('name', 'code')
            ->mapWithKeys(fn (string $name, string $code): array => [strtolower(trim($code)) => $name])
            ->all();

        $mallWideHidden = array_flip(array_map('strtolower', $this->hiddenFloorCodesForMapOnly($mall->getKey(), '')));
        $result = [];

        foreach ($accessibleMaps as $map) {
            $mapId = (string) ($map['id'] ?? '');
            if ($mapId === '') {
                continue;
            }

            $mapHidden = array_flip(array_map('strtolower', $this->hiddenFloorCodesForMapOnly($mall->getKey(), $mapId)));
            $floors = is_array($map['floors'] ?? null) && $map['floors'] !== []
                ? $map['floors']
                : array_map(fn (string $code): array => ['floor_code' => $code, 'name' => $code], $map['floor_codes'] ?? []);

            $rows = [];
            foreach ($floors as $floor) {
                $code = trim((string) ($floor['floor_code'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $lower = strtolower($code);
                $mapName = trim((string) ($floor['name'] ?? ''));
                $displayName = ($mapName !== '' && $mapName !== $code)
                    ? $mapName
                    : ($smartMallNames[$lower] ?? $code);

                $rows[] = [
                    'code' => $code,
                    'name' => $displayName,
                    'visible' => ! isset($mapHidden[$lower]) && ! isset($mallWideHidden[$lower]),
                ];
            }

            $result[$mapId] = $rows;
        }

        return $result;
    }

    /**
     * Floors shown on the mall admin Map ads & signs page so the admin can
     * choose which floors visitors may view in 2D, 3D, and AR.
     *
     * Uses active Smart Mall floors (plus any already-hidden floor codes) with
     * no outbound HTTP calls by default; set $includeRemote = true to also merge
     * floors from the published map on the map service.
     *
     * @return list<array{code: string, name: string, visible: bool, on_smart_mall: bool, on_published_map: bool|null}>
     */
    public function floorsForAdmin(User $actor, Mall $mall, bool $includeRemote = false): array
    {
        $this->authorize($actor, $mall);

        $hidden = $this->hiddenFloorCodes($mall->getKey());
        $hiddenLower = array_flip(array_map('strtolower', $hidden));

        $smartMallFloors = Floor::query()
            ->where('mall_id', $mall->getKey())
            ->active()
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get(['code', 'name', 'sort_order']);

        $remoteFloors = $includeRemote ? $this->fetchPublishedMapFloors($mall) : $this->cachedConnectionMapFloors($mall);
        $remoteKnown = $remoteFloors !== null;
        $remoteByLower = [];
        foreach ($remoteFloors ?? [] as $remoteFloor) {
            $remoteByLower[strtolower($remoteFloor['code'])] = $remoteFloor;
        }

        $rows = [];
        $seenLower = [];

        foreach ($smartMallFloors as $floor) {
            $code = trim($floor->code);
            $lower = strtolower($code);
            $seenLower[$lower] = true;

            $rows[] = [
                'code' => $code,
                'name' => $floor->name,
                'visible' => ! isset($hiddenLower[$lower]),
                'on_smart_mall' => true,
                'on_published_map' => $remoteKnown ? isset($remoteByLower[$lower]) : null,
            ];
        }

        foreach ($remoteFloors ?? [] as $remoteFloor) {
            $lower = strtolower($remoteFloor['code']);
            if (isset($seenLower[$lower])) {
                continue;
            }
            $seenLower[$lower] = true;

            $rows[] = [
                'code' => $remoteFloor['code'],
                'name' => $remoteFloor['name'],
                'visible' => ! isset($hiddenLower[$lower]),
                'on_smart_mall' => false,
                'on_published_map' => true,
            ];
        }

        foreach ($hidden as $hiddenCode) {
            $lower = strtolower($hiddenCode);
            if (isset($seenLower[$lower])) {
                continue;
            }
            $seenLower[$lower] = true;

            $rows[] = [
                'code' => $hiddenCode,
                'name' => $hiddenCode,
                'visible' => false,
                'on_smart_mall' => false,
                'on_published_map' => $remoteKnown ? false : null,
            ];
        }

        return $rows;
    }

    /**
     * Save which floors of $mall (or one specific $mapId of $mall) are visible
     * to visitors vs hidden.
     *
     * @param  list<string>  $allFloorCodes  every floor code presented on the form
     * @param  list<string>  $visibleFloorCodes  subset checked as visible to visitors
     * @return array{hidden_floors: list<string>, visible_floors: list<string>, map_id: string}
     */
    public function updateVisibility(User $actor, Mall $mall, array $allFloorCodes, array $visibleFloorCodes, ?string $mapId = null): array
    {
        $this->authorize($actor, $mall);

        $mapKey = trim((string) ($mapId ?? ''));
        $all = $this->normaliseCodes($allFloorCodes);
        $visible = $this->normaliseCodes($visibleFloorCodes);
        $visibleLower = array_flip(array_map('strtolower', $visible));

        $hiddenToSave = [];
        $visibleSaved = [];
        foreach ($all as $code) {
            if (isset($visibleLower[strtolower($code)])) {
                $visibleSaved[] = $code;
            } else {
                $hiddenToSave[] = $code;
            }
        }

        DB::transaction(function () use ($actor, $mall, $mapKey, $all, $hiddenToSave, $visibleSaved): void {
            Mall::query()->whereKey($mall->getKey())->lockForUpdate()->firstOrFail();

            $managedLower = array_flip(array_map('strtolower', $all));
            $existingRows = MallMapHiddenFloor::query()
                ->where('mall_id', $mall->getKey())
                ->where('map_id', $mapKey)
                ->get();

            $existingHiddenLower = [];
            foreach ($existingRows as $row) {
                $lower = strtolower($row->floor_code);
                if (isset($managedLower[$lower])) {
                    $existingHiddenLower[$lower] = $row;
                }
            }

            $desiredHiddenLower = [];
            foreach ($hiddenToSave as $code) {
                $desiredHiddenLower[strtolower($code)] = $code;
            }

            foreach ($existingHiddenLower as $lower => $row) {
                if (! isset($desiredHiddenLower[$lower])) {
                    $row->delete();
                }
            }

            // If a mall-wide '' hidden row existed for a floor that was just re-enabled on this map, clear it so the floor becomes visible.
            if ($mapKey !== '' && $visibleSaved !== []) {
                $visibleLowerList = array_map('strtolower', $visibleSaved);
                MallMapHiddenFloor::query()
                    ->where('mall_id', $mall->getKey())
                    ->where('map_id', '')
                    ->get()
                    ->filter(fn (MallMapHiddenFloor $row): bool => in_array(strtolower($row->floor_code), $visibleLowerList, true))
                    ->each->delete();
            }

            foreach ($desiredHiddenLower as $lower => $code) {
                if (! isset($existingHiddenLower[$lower])) {
                    MallMapHiddenFloor::query()->create([
                        'mall_id' => $mall->getKey(),
                        'map_id' => $mapKey,
                        'floor_code' => $code,
                        'updated_by_user_id' => $actor->getKey(),
                    ]);
                }
            }

            $this->audit->record(
                'map_service.floor_visibility_updated',
                $mall,
                [
                    'map_id' => $mapKey !== '' ? $mapKey : null,
                    'hidden_floors' => $hiddenToSave,
                    'visible_floors' => $visibleSaved,
                ],
                $mall->getKey(),
            );
        });

        return [
            'hidden_floors' => $this->hiddenFloorCodesForMapOnly($mall->getKey(), $mapKey),
            'visible_floors' => $visibleSaved,
            'map_id' => $mapKey,
        ];
    }

    /**
     * Floor codes cached on the mall's saved UI connection (no outbound HTTP call).
     *
     * @return list<array{code: string, name: string}>|null
     */
    private function cachedConnectionMapFloors(Mall $mall): ?array
    {
        $record = $this->credentials->connectionRecord($mall->getKey());
        if ($record === null || ! $record->isConnected() || ! is_array($record->accessible_maps) || $record->accessible_maps === []) {
            return null;
        }

        $floors = [];
        $seen = [];
        foreach ($record->accessible_maps as $map) {
            if (! is_array($map) || ! is_array($map['floor_codes'] ?? null)) {
                continue;
            }
            foreach ($map['floor_codes'] as $code) {
                if (! is_string($code) || trim($code) === '') {
                    continue;
                }
                $clean = trim($code);
                $lower = strtolower($clean);
                if (isset($seen[$lower])) {
                    continue;
                }
                $seen[$lower] = true;
                $floors[] = ['code' => $clean, 'name' => $clean];
            }
        }

        return $floors === [] ? null : $floors;
    }

    /**
     * @return list<array{code: string, name: string}>|null
     */
    private function fetchPublishedMapFloors(Mall $mall): ?array
    {
        if ($this->credentials->serviceUrl() === null) {
            return null;
        }

        $resolved = $this->credentials->resolveForViewer($mall->getKey());
        if (! $resolved->hasKey()) {
            return null;
        }

        try {
            $remote = $this->maps->forMall($mall->getKey())->mall($mall->slug);
        } catch (MapServiceUnavailable) {
            return null;
        }

        $floors = [];
        $placesFloors = $remote['places']['floors'] ?? null;
        if (is_array($placesFloors) && $placesFloors !== []) {
            foreach ($placesFloors as $floor) {
                if (! is_array($floor) || ! is_string($floor['floor_code'] ?? null)) {
                    continue;
                }
                $code = trim($floor['floor_code']);
                if ($code === '') {
                    continue;
                }
                $name = is_string($floor['name'] ?? null) && trim($floor['name']) !== ''
                    ? trim($floor['name'])
                    : $code;
                $floors[] = ['code' => $code, 'name' => $name];
            }

            return $floors;
        }

        foreach (is_array($remote['floor_codes'] ?? null) ? $remote['floor_codes'] : [] as $code) {
            if (is_string($code) && trim($code) !== '') {
                $clean = trim($code);
                $floors[] = ['code' => $clean, 'name' => $clean];
            }
        }

        return $floors;
    }

    /**
     * @param  array<mixed>  $codes
     * @return list<string>
     */
    private function normaliseCodes(array $codes): array
    {
        $clean = [];
        foreach ($codes as $code) {
            if (! is_string($code) && ! is_numeric($code)) {
                continue;
            }
            $value = trim((string) $code);
            if ($value !== '' && preg_match(self::CODE_PATTERN, $value) === 1) {
                $clean[strtolower($value)] = $value;
            }
        }

        return array_values($clean);
    }

    private function authorize(User $actor, Mall $mall): void
    {
        Gate::forUser($actor)->authorize(Ability::AdministerMall->value, $mall);
    }
}
