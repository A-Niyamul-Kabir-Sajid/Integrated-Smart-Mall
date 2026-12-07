<?php

namespace App\Services;

use App\Exceptions\ShopSyncRefused;
use App\Models\MallMap;
use App\Models\MapEndPoint;
use App\Models\MapEntranceShop;
use App\Models\MapNodeName;
use App\Models\MapShop;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Smart Mall app's shops on the maps (ISM-197, D-032).
 *
 * The app owns a shop: its stable ids (mall id and shop id), its name, its
 * codes and its opening schedule, sent with the shops:sync ability. The map
 * service keeps one copy per shop of a mall and owns where the entrances
 * are, their walkways and which entrances are assigned to which shop.
 *
 * Attaching, updating, assigning and detaching are separate. Updates carry a
 * version that only grows: a repeat (same version) or an older update that
 * arrives late changes nothing. Updating never attaches a shop to a map.
 *
 * A map has one shop list, edited by one mall (mall_maps.shop_editor_mall_id):
 * the first mall to change it, until an administrator hands it to another.
 * Every other key granted the map only views it. The editor attaches its own
 * mall's shops and assigns, clears and detaches any shop of the list.
 */
class ShopDirectory
{
    public function __construct(private Availability $availability, private EntranceShops $entranceShops, private ContentDetachments $detachments) {}

    /**
     * Register a mall's shop (D-033): take its details (versioned) and attach
     * it to every map the mall edits among $mapIds, except the maps it was
     * detached from on purpose. Safe to repeat. A stale update (older than
     * the copy) attaches it nowhere, so a late registration of a shop that
     * was suspended since never puts it on a new map.
     *
     * @param  array{name: string, codes: list<string>|null, schedule: array<string, mixed>|null, timezone: string}  $details
     * @param  list<string>|null  $mapIds  the maps the key reaches; null for every map
     * @return array{shop: MapShop, details: 'created'|'updated'|'unchanged'|'stale', maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}
     */
    public function register(string $mallId, string $shopId, array $details, int $version, ?array $mapIds): array
    {
        return DB::transaction(function () use ($mallId, $shopId, $details, $version, $mapIds): array {
            [$shop, $status] = $this->take($mallId, $shopId, $details, $version);
            $attached = [];
            $skipped = [];
            if ($status !== 'stale') {
                $detached = $this->detachments->mapIds($mallId, ContentDetachments::SHOP, $shopId);
                foreach ($this->designatedMapIds($mallId, $mapIds) as $mapId) {
                    if (in_array($mapId, $detached, true)) {
                        $skipped[] = ['map_id' => $mapId, 'reason' => 'detached'];

                        continue;
                    }
                    $now = now();
                    if (DB::table('map_shop_attachments')->insertOrIgnore(['mall_map_id' => $mapId, 'map_shop_id' => $shop->id, 'created_at' => $now, 'updated_at' => $now]) > 0) {
                        $attached[] = $mapId;
                    }
                }
            }

            return ['shop' => $shop, 'details' => $status, 'maps' => $this->attachedMapIds($shop, $mapIds), 'attached' => $attached, 'skipped' => $skipped];
        });
    }

    /**
     * The maps among $mapIds (null: every map) whose directory the mall edits
     * (D-033): only those receive its registered shops, facilities and ads.
     * Being granted a map is not enough.
     *
     * @param  list<string>|null  $mapIds
     * @return list<string>
     */
    public function designatedMapIds(string $mallId, ?array $mapIds): array
    {
        return MallMap::query()->where('shop_editor_mall_id', $mallId)
            ->when($mapIds !== null, fn ($query) => $query->whereKey($mapIds))
            ->orderBy('created_at')->orderBy('id')->pluck('id')->all();
    }

    /**
     * Attach a mall's shop to a map so its entrances can be assigned to it,
     * creating the local copy the first time. Details newer than the copy
     * are taken. Safe to repeat. An explicit attach also undoes an earlier
     * detach, so registering the shop reaches this map again.
     *
     * @param  array{name: string, codes: list<string>|null, schedule: array<string, mixed>|null, timezone: string}  $details
     * @return array{shop: MapShop, attached: bool, details: 'created'|'updated'|'unchanged'|'stale'}
     *
     * @throws ShopSyncRefused not_editor when another mall edits the map's shop list
     */
    public function attach(MallMap $map, string $mallId, string $shopId, array $details, int $version): array
    {
        return DB::transaction(function () use ($map, $mallId, $shopId, $details, $version): array {
            $this->takeEditor($map, $mallId);
            [$shop, $status] = $this->take($mallId, $shopId, $details, $version);
            $this->detachments->clear($map, $mallId, ContentDetachments::SHOP, $shopId);
            $now = now();
            $attached = DB::table('map_shop_attachments')->insertOrIgnore([
                'mall_map_id' => $map->id,
                'map_shop_id' => $shop->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]) > 0;

            return ['shop' => $shop, 'attached' => $attached, 'details' => $status];
        });
    }

    /**
     * Take newer details of a shop attached to at least one of the maps a key
     * reaches. Every map it is attached to shows them; it is attached to no
     * new map.
     *
     * @param  array{name: string, codes: list<string>|null, schedule: array<string, mixed>|null, timezone: string}  $details
     * @param  list<string>|null  $mapIds  the maps the key reaches; null for every map
     * @return array{shop: MapShop, details: 'updated'|'unchanged'|'stale', map_ids: list<string>}|null null when it is attached to none of them
     */
    public function update(string $mallId, string $shopId, array $details, int $version, ?array $mapIds): ?array
    {
        return DB::transaction(function () use ($mallId, $shopId, $details, $version, $mapIds): ?array {
            $shop = $this->find($mallId, $shopId, lock: true);
            $reached = $shop === null ? [] : $this->attachedMapIds($shop, $mapIds);
            if ($reached === []) {
                return null;
            }
            [$shop, $status] = $this->take($mallId, $shopId, $details, $version);

            return ['shop' => $shop, 'details' => $status, 'map_ids' => $reached];
        });
    }

    /**
     * Assign a shop entrance to a shop attached to the map, or clear it with
     * null. The entrance, its position and its walkways stay. Safe to repeat.
     *
     * @throws ShopSyncRefused not_an_entrance or not_attached
     */
    public function assign(MallMap $map, string $nodeCode, ?MapShop $shop): void
    {
        $isEntrance = $this->entranceNodeId($map, $nodeCode) !== null;
        $link = MapEntranceShop::query()->where('mall_map_id', $map->id)->where('node_code', $nodeCode);
        if ($shop === null) {
            if (! $isEntrance && ! $link->exists()) {
                throw new ShopSyncRefused('not_an_entrance', "Node {$nodeCode} is not a shop entrance of this map.");
            }
            $link->delete();

            return;
        }
        if (! $isEntrance) {
            throw new ShopSyncRefused('not_an_entrance', "Node {$nodeCode} is not a shop entrance of this map.");
        }
        if (! $this->isAttached($map, $shop)) {
            throw new ShopSyncRefused('not_attached', "“{$shop->name}” is not attached to this map. Attach it first.");
        }
        MapEntranceShop::query()->updateOrCreate(['mall_map_id' => $map->id, 'node_code' => $nodeCode], ['map_shop_id' => $shop->id]);
    }

    /**
     * Detach a shop from a map. Refused while entrances are assigned to it.
     * It stays off: registering it again skips this map until it is
     * attached here explicitly.
     *
     * @return bool whether it was attached
     *
     * @throws ShopSyncRefused still_assigned, naming the entrances
     */
    public function detach(MallMap $map, MapShop $shop): bool
    {
        return DB::transaction(function () use ($map, $shop): bool {
            $entrances = array_values(array_filter($this->entrances($map), fn (array $entrance): bool => $entrance['shop_id'] === $shop->shop_id));
            if ($entrances !== []) {
                $codes = implode(', ', array_column($entrances, 'node_code'));

                throw new ShopSyncRefused('still_assigned', "Clear “{$shop->name}” from its entrances on this map first: {$codes}.", $entrances);
            }
            // Links of nodes that are no longer entrances go with it.
            MapEntranceShop::query()->where('mall_map_id', $map->id)->where('map_shop_id', $shop->id)->delete();
            $this->keepOff($map, $shop->mall_id, $shop->shop_id);

            return DB::table('map_shop_attachments')->where('mall_map_id', $map->id)->where('map_shop_id', $shop->id)->delete() > 0;
        });
    }

    /**
     * Keep a shop off the map: registering it skips this map until it is
     * attached here explicitly. Also for a shop not attached yet.
     */
    public function keepOff(MallMap $map, string $mallId, string $shopId): void
    {
        $this->detachments->record($map, $mallId, ContentDetachments::SHOP, $shopId);
    }

    /**
     * Let the mall change the map's shop list: it is the editor, or the map
     * has none yet and the mall becomes it.
     *
     * @throws ShopSyncRefused not_editor when another mall edits it
     */
    public function takeEditor(MallMap $map, string $mallId): void
    {
        // Of two malls changing a map with no editor at the same moment, only one takes it.
        MallMap::query()->whereKey($map->getKey())->whereNull('shop_editor_mall_id')->update(['shop_editor_mall_id' => $mallId]);
        $editor = MallMap::query()->whereKey($map->getKey())->value('shop_editor_mall_id');
        $map->forceFill(['shop_editor_mall_id' => $editor])->syncOriginalAttribute('shop_editor_mall_id');
        if ($editor !== $mallId) {
            throw new ShopSyncRefused('not_editor', "Mall {$editor} edits the shops of this map; this key may only view them. An administrator can hand the shop list to another mall on the Maps page of the map service.");
        }
    }

    /**
     * Hand the map's shop list to a mall, or to nobody (the next mall to
     * change it takes it). Its shops and their entrances stay.
     */
    public function setEditor(MallMap $map, ?string $mallId): void
    {
        $map->forceFill(['shop_editor_mall_id' => $mallId])->save();
    }

    /**
     * A mall's shop by the app's ids.
     */
    public function find(string $mallId, string $shopId, bool $lock = false): ?MapShop
    {
        return MapShop::query()->where('mall_id', $mallId)->where('shop_id', $shopId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    /**
     * A shop attached to the map, by the app's shop id.
     */
    public function attachedShop(MallMap $map, string $shopId): ?MapShop
    {
        return $map->shops()->where('map_shops.shop_id', $shopId)->first();
    }

    /**
     * One eligible synced shop of the map's designated shop-editor mall, by
     * the Smart Mall app's shop id. Returns null when the map has no
     * designated mall, when the shop belongs to another mall, or when it was
     * explicitly detached from this map.
     */
    public function directoryShop(MallMap $map, string $shopId): ?MapShop
    {
        if ($map->shop_editor_mall_id === null) {
            return null;
        }

        return MapShop::query()
            ->where('mall_id', $map->shop_editor_mall_id)
            ->where('shop_id', $shopId)
            ->whereNotIn('shop_id', DB::table('map_content_detachments')
                ->where('mall_map_id', $map->id)
                ->where('mall_id', $map->shop_editor_mall_id)
                ->where('kind', ContentDetachments::SHOP)
                ->select('content_id'))
            ->first();
    }

    /**
     * All eligible synced shops of the map's designated shop-editor mall,
     * including shops with no entrance placed yet and shops synced to the mall
     * before being attached to this map. Never mutates attachments or
     * detachments.
     *
     * @return Collection<int, MapShop>
     */
    public function directoryModels(MallMap $map): Collection
    {
        if ($map->shop_editor_mall_id === null) {
            return collect();
        }

        return MapShop::query()
            ->where('mall_id', $map->shop_editor_mall_id)
            ->whereNotIn('shop_id', DB::table('map_content_detachments')
                ->where('mall_map_id', $map->id)
                ->where('mall_id', $map->shop_editor_mall_id)
                ->where('kind', ContentDetachments::SHOP)
                ->select('content_id'))
            ->orderBy('name')
            ->orderBy('shop_id')
            ->get();
    }

    /**
     * The designated mall's eligible synced shops, presented for the editor's
     * shop-sign picker. Distinct from list(), which returns only shops
     * already attached to this map for entrance assignment.
     *
     * @return list<array<string, mixed>>
     */
    public function directory(MallMap $map): array
    {
        return $this->directoryModels($map)->map(fn (MapShop $shop): array => $this->present($shop))->values()->all();
    }

    public function isAttached(MallMap $map, MapShop $shop): bool
    {
        return DB::table('map_shop_attachments')->where('mall_map_id', $map->id)->where('map_shop_id', $shop->id)->exists();
    }

    /**
     * Every shop entrance of the map now, with the shop it is assigned to.
     * A shop may have several main doors (a route goes to whichever door is
     * nearest); a unit with no shop has one, its first entrance marked main
     * door. A coded entrance with no shop is shown as "unit G-07 (not linked)".
     *
     * @return list<array{node_code: string, floor_code: string, name: string|null, unit_code: string|null, main_door: bool, point_key: string|null, shop_id: string|null, shop_name: string|null, assignment: string}>
     */
    public function entrances(MallMap $map): array
    {
        $shops = $this->entranceShops->byNodeId($map);
        $points = MapEndPoint::query()->where('mall_map_id', $map->id)->whereNotNull('map_node_id')->get()->keyBy('map_node_id');
        $names = MapNodeName::query()->where('mall_map_id', $map->id)->pluck('name', 'node_code');
        $rows = DB::table('map_shop_entrances as e')->join('map_nodes as n', 'n.id', '=', 'e.map_node_id')
            ->where('e.mall_map_id', $map->id)
            ->orderByDesc('e.is_primary')->orderBy('n.node_code')
            ->get(['n.id as node_id', 'n.node_code', 'n.floor_code', 'e.unit_code', 'e.is_primary']);

        $mainDoorTaken = [];
        $entrances = [];
        foreach ($rows as $row) {
            $shop = $shops[(int) $row->node_id] ?? null;
            $point = $points[(int) $row->node_id] ?? null;
            $owner = $shop !== null ? 'shop:'.$shop->id : ($row->unit_code !== null ? 'unit:'.$row->unit_code : null);
            $mainDoor = (bool) $row->is_primary && $owner !== null && ($shop !== null || ! isset($mainDoorTaken[$owner]));
            if ($mainDoor) {
                $mainDoorTaken[$owner] = true;
            }
            $entrances[] = [
                'node_code' => $row->node_code,
                'floor_code' => $row->floor_code,
                'name' => $point?->name ?? ($names[$row->node_code] ?? null),
                'unit_code' => $row->unit_code,
                'main_door' => $mainDoor,
                'point_key' => $point?->key,
                'shop_id' => $shop?->shop_id,
                'shop_name' => $shop?->name,
                'assignment' => self::assignment($shop, $row->unit_code),
            ];
        }
        usort($entrances, fn (array $a, array $b): int => [$a['floor_code'], $a['node_code']] <=> [$b['floor_code'], $b['node_code']]);

        return $entrances;
    }

    /**
     * What an entrance is assigned to, in words.
     */
    public static function assignment(?MapShop $shop, ?string $unitCode): string
    {
        return match (true) {
            $shop !== null => $shop->label(),
            $unitCode !== null => "unit {$unitCode} (not linked)",
            default => 'Unassigned',
        };
    }

    /**
     * A shop as the API and the editor show it; with a map, its entrances there.
     *
     * @return array<string, mixed>
     */
    public function present(MapShop $shop, ?MallMap $map = null, ?array $entrances = null): array
    {
        $open = $shop->schedule !== null && Availability::isOpenAt($shop->schedule, CarbonImmutable::now(), $shop->timezone);
        $shown = [
            'shop_id' => $shop->shop_id,
            'name' => $shop->name,
            'codes' => array_values($shop->codes ?? []),
            'label' => $shop->label(),
            'schedule' => $shop->schedule,
            'timezone' => $shop->timezone,
            'hours' => Availability::describeShop($shop->schedule),
            'open_now' => $open,
            'version' => $shop->synced_version,
            'synced_at' => $shop->synced_at?->toIso8601String(),
        ];
        if ($map !== null) {
            $entrances ??= $this->entrances($map);
            $shown['entrances'] = array_values(array_map(
                fn (array $entrance): array => ['node_code' => $entrance['node_code'], 'floor_code' => $entrance['floor_code'], 'main_door' => $entrance['main_door']],
                array_filter($entrances, fn (array $entrance): bool => $entrance['shop_id'] === $shop->shop_id),
            ));
        }

        return $shown;
    }

    /**
     * The shops attached to the map, by name.
     *
     * @return list<array<string, mixed>>
     */
    public function list(MallMap $map): array
    {
        $entrances = $this->entrances($map);

        return $map->shops()->get()->map(fn (MapShop $shop): array => $this->present($shop, $map, $entrances))->values()->all();
    }

    /**
     * A new version of a mall's map keeps the shops attached to the version
     * it is made from, its shop editor (so it stays the mall's designated
     * map), what was detached on purpose, and the assignments of the
     * entrances it still has.
     */
    public function copyInto(MallMap $from, MallMap $to): void
    {
        if ($to->shop_editor_mall_id === null && $from->shop_editor_mall_id !== null) {
            $this->setEditor($to, $from->shop_editor_mall_id);
        }
        $this->detachments->copyInto($from, $to);
        $now = now();
        foreach (DB::table('map_shop_attachments')->where('mall_map_id', $from->id)->pluck('map_shop_id') as $shopId) {
            DB::table('map_shop_attachments')->insertOrIgnore(['mall_map_id' => $to->id, 'map_shop_id' => $shopId, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (MapEntranceShop::query()->where('mall_map_id', $from->id)->get() as $link) {
            MapEntranceShop::query()->firstOrCreate(['mall_map_id' => $to->id, 'node_code' => $link->node_code], ['map_shop_id' => $link->map_shop_id]);
        }
    }

    /**
     * The map ids among $mapIds (null: every map) that the shop is attached to.
     *
     * @param  list<string>|null  $mapIds
     * @return list<string>
     */
    public function attachedMapIds(MapShop $shop, ?array $mapIds): array
    {
        return DB::table('map_shop_attachments')->where('map_shop_id', $shop->id)
            ->when($mapIds !== null, fn ($query) => $query->whereIn('mall_map_id', $mapIds))
            ->orderBy('created_at')->orderBy('id')->pluck('mall_map_id')->all();
    }

    /**
     * Create the local copy, or take the details when $version is newer than
     * the copy's.
     *
     * @param  array{name: string, codes: list<string>|null, schedule: array<string, mixed>|null, timezone: string}  $details
     * @return array{0: MapShop, 1: 'created'|'updated'|'unchanged'|'stale'}
     */
    private function take(string $mallId, string $shopId, array $details, int $version): array
    {
        $shop = $this->find($mallId, $shopId, lock: true);
        if ($shop === null) {
            try {
                return [MapShop::query()->create($details + ['mall_id' => $mallId, 'shop_id' => $shopId, 'synced_version' => $version, 'synced_at' => now()]), 'created'];
            } catch (UniqueConstraintViolationException) {
                // Another request created it a moment ago; take this one as an update of it.
                $shop = $this->find($mallId, $shopId, lock: true);
            }
        }
        if ($version < $shop->synced_version) {
            return [$shop, 'stale'];
        }
        if ($version === $shop->synced_version) {
            return [$shop, 'unchanged'];
        }
        $shop->forceFill($details + ['synced_version' => $version, 'synced_at' => now()])->save();

        return [$shop, 'updated'];
    }

    private function entranceNodeId(MallMap $map, string $nodeCode): ?int
    {
        $id = DB::table('map_shop_entrances as e')->join('map_nodes as n', 'n.id', '=', 'e.map_node_id')
            ->where('e.mall_map_id', $map->id)->where('n.node_code', $nodeCode)->value('n.id');

        return $id === null ? null : (int) $id;
    }
}
