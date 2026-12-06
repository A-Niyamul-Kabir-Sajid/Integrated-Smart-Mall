<?php

namespace App\Services;

use App\Exceptions\ShopSyncRefused;
use App\Models\MallMap;
use App\Models\MapFacility;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Smart Mall app's facilities on the maps (ISM-94, D-033).
 *
 * The app owns a facility: its stable ids, name, type, floor code,
 * accessibility, status and location note, sent with facilities:sync. The
 * map service keeps one copy per facility of a mall, lists it on the maps
 * its mall edits (the editor mall of the map's directory, as for shops), and
 * owns the node it stands on in each map, set only in the 3D editor.
 *
 * A facility is a visitor destination (facility-id:<id>, and in facility:
 * and facility-type:) only while it is placed: linked to a node of the map
 * on the floor the app gives it. One moved to another floor in the app is
 * "moved" until it is placed again; an archived one is no destination but
 * keeps its link. Versions only grow, as for shops.
 */
class FacilityDirectory
{
    public const PLACED = 'placed';

    public const NOT_PLACED = 'not_placed';

    public const MOVED = 'moved';

    public function __construct(private ShopDirectory $shops, private ContentDetachments $detachments) {}

    /**
     * Register a mall's facility: take its details (versioned) and list it
     * on every map the mall edits among $mapIds, except the maps it was
     * detached from on purpose. Safe to repeat; a stale update lists it nowhere.
     *
     * @param  array{name: string, facility_type: string, floor_code: string, is_accessible: bool, status: string, location_note: string|null}  $details
     * @param  list<string>|null  $mapIds  the maps the key reaches; null for every map
     * @return array{facility: MapFacility, details: 'created'|'updated'|'unchanged'|'stale', maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}
     */
    public function register(string $mallId, string $facilityId, array $details, int $version, ?array $mapIds): array
    {
        return DB::transaction(function () use ($mallId, $facilityId, $details, $version, $mapIds): array {
            [$facility, $status] = $this->take($mallId, $facilityId, $details, $version);
            $attached = [];
            $skipped = [];
            if ($status !== 'stale') {
                $detached = $this->detachments->mapIds($mallId, ContentDetachments::FACILITY, $facilityId);
                foreach ($this->shops->designatedMapIds($mallId, $mapIds) as $mapId) {
                    if (in_array($mapId, $detached, true)) {
                        $skipped[] = ['map_id' => $mapId, 'reason' => 'detached'];

                        continue;
                    }
                    if ($this->insertAttachment($mapId, $facility)) {
                        $attached[] = $mapId;
                    }
                }
            }

            return ['facility' => $facility, 'details' => $status, 'maps' => $this->attachedMapIds($facility, $mapIds), 'attached' => $attached, 'skipped' => $skipped];
        });
    }

    /**
     * List a mall's facility on one map explicitly (safe to repeat). It also
     * undoes an earlier detach from that map.
     *
     * @param  array{name: string, facility_type: string, floor_code: string, is_accessible: bool, status: string, location_note: string|null}  $details
     * @return array{facility: MapFacility, attached: bool, details: 'created'|'updated'|'unchanged'|'stale'}
     *
     * @throws ShopSyncRefused not_editor when another mall edits the map's directory
     */
    public function attach(MallMap $map, string $mallId, string $facilityId, array $details, int $version): array
    {
        return DB::transaction(function () use ($map, $mallId, $facilityId, $details, $version): array {
            $this->shops->takeEditor($map, $mallId);
            [$facility, $status] = $this->take($mallId, $facilityId, $details, $version);
            $this->detachments->clear($map, $mallId, ContentDetachments::FACILITY, $facilityId);

            return ['facility' => $facility, 'attached' => $this->insertAttachment($map->id, $facility), 'details' => $status];
        });
    }

    /**
     * Take a facility off a map; refused while it is linked to a node there.
     * It stays off: registering it skips the map until it is attached again.
     *
     * @throws ShopSyncRefused still_linked
     */
    public function detach(MallMap $map, MapFacility $facility): bool
    {
        return DB::transaction(function () use ($map, $facility): bool {
            $nodeCode = $this->linkedNodeCode($map, $facility);
            if ($nodeCode !== null) {
                throw new ShopSyncRefused('still_linked', "Unlink “{$facility->name}” from node {$nodeCode} in the 3D editor first.");
            }
            $this->keepOff($map, $facility->mall_id, $facility->facility_id);

            return DB::table('map_facility_attachments')->where('mall_map_id', $map->id)->where('map_facility_id', $facility->id)->delete() > 0;
        });
    }

    /**
     * Keep a facility off the map, also one not listed there yet.
     */
    public function keepOff(MallMap $map, string $mallId, string $facilityId): void
    {
        $this->detachments->record($map, $mallId, ContentDetachments::FACILITY, $facilityId);
    }

    /**
     * Place a listed facility on a node of the map (3D editor). The node must
     * be on the facility's floor. Its walkways do not change.
     *
     * @throws ShopSyncRefused not_a_node or wrong_floor
     */
    public function link(MallMap $map, MapFacility $facility, string $nodeCode): void
    {
        $node = DB::table('map_nodes')->where('mall_map_id', $map->id)->where('node_code', $nodeCode)->first(['id', 'floor_code']);
        if ($node === null) {
            throw new ShopSyncRefused('not_a_node', "Node {$nodeCode} is not on this map.");
        }
        if ($node->floor_code !== $facility->floor_code) {
            throw new ShopSyncRefused('wrong_floor', "“{$facility->name}” is on floor {$facility->floor_code} in the Smart Mall app; node {$nodeCode} is on floor {$node->floor_code}. Choose a node on floor {$facility->floor_code}.");
        }
        DB::table('map_facility_links')->updateOrInsert(
            ['mall_map_id' => $map->id, 'map_facility_id' => $facility->id],
            ['node_code' => $nodeCode, 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /**
     * Unlink a facility from its node. Only the link goes: the node, its
     * walkways and any facility imported with the map stay.
     */
    public function unlink(MallMap $map, MapFacility $facility): bool
    {
        return DB::table('map_facility_links')->where('mall_map_id', $map->id)->where('map_facility_id', $facility->id)->delete() > 0;
    }

    /**
     * A mall's facility by the app's ids.
     */
    public function find(string $mallId, string $facilityId, bool $lock = false): ?MapFacility
    {
        return MapFacility::query()->where('mall_id', $mallId)->where('facility_id', $facilityId)->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    /**
     * A facility listed on the map, by the app's facility id.
     */
    public function attachedFacility(MallMap $map, string $facilityId): ?MapFacility
    {
        return MapFacility::query()->where('facility_id', $facilityId)
            ->whereIn('id', DB::table('map_facility_attachments')->where('mall_map_id', $map->id)->select('map_facility_id'))
            ->orderBy('id')->first();
    }

    /**
     * The facilities listed on the map with where each stands, by name.
     *
     * @return list<array<string, mixed>>
     */
    public function list(MallMap $map): array
    {
        $nodes = $this->nodesByCode($map);
        $links = $this->links($map);

        return $this->listed($map)->map(fn (MapFacility $facility): array => $this->present($facility, $links[$facility->id] ?? null, $nodes))->values()->all();
    }

    /**
     * Every placed facility of the map that is not archived, with the node
     * it stands on: the visitor destinations.
     *
     * @return list<array{facility: MapFacility, node_id: int, node_code: string, floor_code: string}>
     */
    public function placed(MallMap $map): array
    {
        $nodes = $this->nodesByCode($map);
        $links = $this->links($map);
        $placed = [];
        foreach ($this->listed($map) as $facility) {
            $node = $this->placedNode($facility, $links[$facility->id] ?? null, $nodes);
            if ($node !== null && $facility->status !== 'archived') {
                $placed[] = ['facility' => $facility, 'node_id' => (int) $node->id, 'node_code' => $node->node_code, 'floor_code' => $node->floor_code];
            }
        }

        return $placed;
    }

    /**
     * A facility as the API and the editor show it.
     *
     * @param  array<string, object{id: int, node_code: string, floor_code: string}>|null  $nodes  the map's nodes by code
     * @return array<string, mixed>
     */
    public function present(MapFacility $facility, ?string $nodeCode = null, ?array $nodes = null): array
    {
        $node = $nodeCode === null ? null : ($nodes[$nodeCode] ?? null);
        $placement = match (true) {
            $node === null => self::NOT_PLACED,
            $node->floor_code !== $facility->floor_code => self::MOVED,
            default => self::PLACED,
        };

        return [
            'facility_id' => $facility->facility_id,
            'name' => $facility->name,
            'facility_type' => $facility->facility_type,
            'floor_code' => $facility->floor_code,
            'is_accessible' => $facility->is_accessible,
            'status' => $facility->status,
            'location_note' => $facility->location_note,
            'version' => $facility->synced_version,
            'synced_at' => $facility->synced_at?->toIso8601String(),
            'node_code' => $node === null ? null : $nodeCode,
            'node_floor_code' => $node?->floor_code,
            'placement' => $placement,
            'place' => 'facility-id:'.$facility->facility_id,
        ];
    }

    /**
     * The node code each facility of the map is linked to, by facility row id.
     *
     * @return array<int, string>
     */
    public function links(MallMap $map): array
    {
        return DB::table('map_facility_links')->where('mall_map_id', $map->id)->pluck('node_code', 'map_facility_id')->mapWithKeys(fn ($code, $id): array => [(int) $id => (string) $code])->all();
    }

    public function linkedNodeCode(MallMap $map, MapFacility $facility): ?string
    {
        $code = DB::table('map_facility_links')->where('mall_map_id', $map->id)->where('map_facility_id', $facility->id)->value('node_code');

        return $code === null ? null : (string) $code;
    }

    /**
     * The map ids among $mapIds (null: every map) the facility is listed on.
     *
     * @param  list<string>|null  $mapIds
     * @return list<string>
     */
    public function attachedMapIds(MapFacility $facility, ?array $mapIds): array
    {
        return DB::table('map_facility_attachments')->where('map_facility_id', $facility->id)
            ->when($mapIds !== null, fn ($query) => $query->whereIn('mall_map_id', $mapIds))
            ->orderBy('created_at')->orderBy('id')->pluck('mall_map_id')->all();
    }

    /**
     * A new version of a map keeps the facilities listed on the version it is
     * made from and their links to the nodes it still has.
     */
    public function copyInto(MallMap $from, MallMap $to): void
    {
        $now = now();
        foreach (DB::table('map_facility_attachments')->where('mall_map_id', $from->id)->pluck('map_facility_id') as $facilityId) {
            DB::table('map_facility_attachments')->insertOrIgnore(['mall_map_id' => $to->id, 'map_facility_id' => $facilityId, 'created_at' => $now, 'updated_at' => $now]);
        }
        $nodes = DB::table('map_nodes')->where('mall_map_id', $to->id)->pluck('node_code')->flip();
        foreach (DB::table('map_facility_links')->where('mall_map_id', $from->id)->get() as $link) {
            if (isset($nodes[$link->node_code])) {
                DB::table('map_facility_links')->insertOrIgnore(['mall_map_id' => $to->id, 'map_facility_id' => $link->map_facility_id, 'node_code' => $link->node_code, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    /**
     * @return Collection<int, MapFacility>
     */
    private function listed(MallMap $map): Collection
    {
        return MapFacility::query()
            ->whereIn('id', DB::table('map_facility_attachments')->where('mall_map_id', $map->id)->select('map_facility_id'))
            ->orderBy('name')->orderBy('id')->get();
    }

    /**
     * The node a facility stands on now, when it is placed on its own floor.
     *
     * @param  array<string, object>  $nodes
     */
    private function placedNode(MapFacility $facility, ?string $nodeCode, array $nodes): ?object
    {
        $node = $nodeCode === null ? null : ($nodes[$nodeCode] ?? null);

        return $node !== null && $node->floor_code === $facility->floor_code ? $node : null;
    }

    /**
     * @return array<string, object{id: int, node_code: string, floor_code: string}>
     */
    private function nodesByCode(MallMap $map): array
    {
        return DB::table('map_nodes')->where('mall_map_id', $map->id)->get(['id', 'node_code', 'floor_code'])->keyBy('node_code')->all();
    }

    private function insertAttachment(string $mapId, MapFacility $facility): bool
    {
        $now = now();

        return DB::table('map_facility_attachments')->insertOrIgnore(['mall_map_id' => $mapId, 'map_facility_id' => $facility->id, 'created_at' => $now, 'updated_at' => $now]) > 0;
    }

    /**
     * Create the local copy, or take the details when $version is newer.
     *
     * @param  array<string, mixed>  $details
     * @return array{0: MapFacility, 1: 'created'|'updated'|'unchanged'|'stale'}
     */
    private function take(string $mallId, string $facilityId, array $details, int $version): array
    {
        $facility = $this->find($mallId, $facilityId, lock: true);
        if ($facility === null) {
            try {
                return [MapFacility::query()->create($details + ['mall_id' => $mallId, 'facility_id' => $facilityId, 'synced_version' => $version, 'synced_at' => now()]), 'created'];
            } catch (UniqueConstraintViolationException) {
                $facility = $this->find($mallId, $facilityId, lock: true);
            }
        }
        if ($version < $facility->synced_version) {
            return [$facility, 'stale'];
        }
        if ($version === $facility->synced_version) {
            return [$facility, 'unchanged'];
        }
        $facility->forceFill($details + ['synced_version' => $version, 'synced_at' => now()])->save();

        return [$facility, 'updated'];
    }
}
