<?php

namespace App\Services;

use App\Models\Annotation;
use App\Models\Checkpoint;
use App\Models\MallMap;
use App\Models\MapCheckpointAnchor;
use App\Models\MapEndPoint;
use App\Models\MapNode;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Turns stored maps and annotations into API responses. Floor files and
 * images are linked with temporary signed URLs, so a browser can load them
 * without ever holding an API key.
 */
class PackagePresenter
{
    public function __construct(
        private AnnotationNodeTie $tie,
        private Availability $availability,
        private CheckpointRegistry $checkpoints,
        private EntranceShops $entranceShops,
        private FacilityDirectory $facilityDirectory,
        private DisplayDirectory $displayDirectory,
        private FloorPlanSync $planSync,
    ) {}

    /** Width in metres of a printed QR code (the code itself, without its white margin) when the package names none. */
    public const QR_PRINT_WIDTH_M = 0.18;

    /**
     * @return array<string, mixed>
     */
    public function summary(MallMap $map): array
    {
        return [
            'id' => $map->id,
            'name' => $map->name,
            'status' => $map->status,
            'mall_ref' => $map->mall_ref,
            'format_version' => $map->format_version,
            'package_generated_at' => $map->package_generated_at?->toIso8601String(),
            'floor_codes' => $map->floor_codes,
            'stats' => $map->stats,
            'annotations_count' => $map->annotations_count ?? $map->annotations()->count(),
            'updated_at' => $map->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The full map package with a signed URL for every floor file.
     *
     * @return array<string, mixed>
     */
    public function package(MallMap $map): array
    {
        $package = $this->planSync->ensureUpToDate($map, $map->package());
        $urls = [];
        foreach ($package['floors'] as $index => $floor) {
            $planVersion = isset($floor['plan']['model_fingerprint']) ? substr((string) $floor['plan']['model_fingerprint'], 0, 10) : null;
            foreach (['plan' => $floor['plan']['file'] ?? null, 'model' => $floor['model']['file'] ?? null] as $key => $file) {
                if ($file !== null) {
                    $package['floors'][$index][$key]['url'] = $urls[$file] = $this->fileUrl($map, $file, $key === 'plan' ? $planVersion : null);
                }
            }
            if (isset($floor['graph_preview_file'])) {
                $package['floors'][$index]['graph_preview_url'] = $urls[$floor['graph_preview_file']] = $this->fileUrl($map, $floor['graph_preview_file']);
            }
        }
        $package['file_urls'] = $urls;
        $package['urls_expire_at'] = now()->addMinutes($this->lifetime())->toIso8601String();
        $package['map'] = $this->summary($map);

        return $package;
    }

    /**
     * One annotation in the same shape as the viewer's annotations.json. One
     * placing a Smart Mall app ad or sign (ISM-198) names it and shows its picture.
     *
     * @return array<string, mixed>
     */
    public function annotation(Annotation $annotation): array
    {
        $display = $annotation->map_display_id === null ? null : $annotation->display;
        $shop = $annotation->map_shop_id === null ? null : $annotation->shop;

        return [
            'id' => $annotation->code,
            'display_id' => $display?->display_id,
            'shop_id' => $shop?->shop_id,
            'shop_name' => $shop?->name,
            'ad_scope' => $annotation->kind === 'advertisement' ? ($shop !== null ? 'shop' : 'mall') : null,
            'kind' => $annotation->kind,
            'floor_code' => $annotation->floor_code,
            'unit_code' => $annotation->unit_code,
            'node_code' => $this->tie->nodeFor($annotation->mallMap, $annotation->floor_code, $annotation->unit_code, ['x' => $annotation->x_m, 'y' => $annotation->y_m], $annotation->node_code),
            'text' => $annotation->text,
            'subtitle' => $annotation->subtitle,
            'background' => $annotation->background,
            'color' => $annotation->color,
            'image' => $display !== null ? $this->displayDirectory->pictureUrl($display) : ($annotation->image_path === null ? null : $this->fileUrl($annotation->mallMap, Str::after($annotation->image_path, $annotation->mallMap->storage_dir.'/'))),
            'width_m' => $annotation->width_m,
            'lift_m' => $annotation->lift_m,
            'mount' => $annotation->mount,
            'position' => ['x' => $annotation->x_m, 'y' => $annotation->y_m, 'z' => $annotation->z_m],
            'yaw_deg' => $annotation->yaw_deg,
            'hidden' => $annotation->hidden,
            'when_closed' => $annotation->when_closed,
            'schedule' => $annotation->schedule,
            'availability' => $this->availability->state($annotation->mallMap, $annotation->hidden, $annotation->when_closed, $annotation->schedule),
            'created_at' => $annotation->created_at?->toIso8601String(),
            'updated_at' => $annotation->updated_at?->toIso8601String(),
        ];
    }

    /**
     * A resolved QR checkpoint: the code, where it hangs and where the
     * visitor stands (the start node of a route).
     *
     * @return array<string, mixed>
     */
    public function checkpoint(Checkpoint $checkpoint, MapCheckpointAnchor $anchor, MallMap $map): array
    {
        return [
            'slug' => $checkpoint->public_slug,
            'checkpoint_code' => $checkpoint->checkpoint_code,
            'label' => $checkpoint->label,
            'mall_ref' => $checkpoint->mall_ref,
            'map_id' => $map->id,
            'floor_code' => $anchor->node->floor_code,
            'node' => $this->node($anchor->node),
            'qr' => $anchor->qr,
            'start' => 'checkpoint:'.$checkpoint->public_slug,
        ];
    }

    /**
     * Places a route can start or end at, each with its "kind:value" form.
     *
     * When $hideUnlinked is true (map's hide_unlinked_items setting enabled in
     * the 3D Viewer), map-only facilities and unlinked shop entrances/units not
     * in Smart Mall are omitted from visitor destinations.
     * When $includeUnplacedMallItems is true (visitor embed), synced Smart Mall
     * shops and facilities not yet placed on the map are also returned under
     * unplaced_shops and unplaced_facilities so visitors see them marked as
     * "Not on map yet · no direction yet".
     *
     * @param  list<string>  $hiddenFloors  floor codes hidden from visitors
     * @return array<string, mixed>
     */
    public function places(MallMap $map, array $hiddenFloors = [], bool $hideUnlinked = false, bool $includeUnplacedMallItems = false): array
    {
        $map->loadMissing(['floors', 'shopEntrances.node', 'facilityAnchors.node']);
        $states = $this->availability->nodeStates($map);
        $floorVisible = fn (string $floorCode): bool => ! EmbedService::isFloorHidden($floorCode, $hiddenFloors);
        $visible = fn ($anchor): bool => ($states[$anchor->node->node_code]['visible'] ?? true) && $floorVisible($anchor->node->floor_code);
        $openNow = fn ($anchor): bool => $states[$anchor->node->node_code]['open_now'] ?? true;
        $entrances = $map->shopEntrances->filter($visible);
        $facilities = $hideUnlinked ? collect() : $map->facilityAnchors->filter($visible);
        $appFacilities = collect($this->facilityDirectory->placed($map))->filter(fn (array $placed): bool => ($states[$placed['node_code']]['visible'] ?? true) && $floorVisible($placed['floor_code']));
        $checkpoints = $map->mall_ref === null ? collect() : Checkpoint::query()->where('mall_ref', $map->mall_ref)->where('status', 'active')->pluck('public_slug', 'checkpoint_code');
        $labels = $this->checkpoints->labels($map);
        $shops = $this->entranceShops->byNodeId($map);
        $shopOf = fn ($anchor) => $shops[$anchor->map_node_id] ?? null;

        $placedShops = $entrances->filter($shopOf)->groupBy(fn ($door): int => $shopOf($door)->id)->map(function ($doors) use ($shopOf, $openNow): array {
            $shop = $shopOf($doors->first());

            return [
                'shop_id' => $shop->shop_id,
                'name' => $shop->name,
                'codes' => array_values($shop->codes ?? []),
                'floor_codes' => $doors->map(fn ($door): string => $door->node->floor_code)->unique()->sort()->values()->all(),
                'entrances' => $doors->count(),
                'open_now' => $doors->contains($openNow),
                'hours' => Availability::describeShop($shop->schedule),
                'place' => 'shop:'.$shop->shop_id,
            ];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        // On the map is not the same as shown now: a shop or facility closed now and hidden while closed is
        // still placed, so it is never listed as "Not on map yet".
        $placedShopIds = $map->shopEntrances->filter(fn ($door): bool => $floorVisible($door->node->floor_code))
            ->map(fn ($door): ?string => $shopOf($door)?->shop_id)->filter()->unique()->values()->all();
        $placedFacilityIds = collect($this->facilityDirectory->placed($map))->filter(fn (array $placed): bool => $floorVisible($placed['floor_code']))
            ->map(fn (array $placed): string => $placed['facility']->facility_id)->all();

        $result = [
            'floors' => $map->floors
                ->filter(fn ($floor): bool => $floorVisible($floor->floor_code))
                ->map(fn ($floor): array => ['floor_code' => $floor->floor_code, 'name' => $floor->name, 'elevation_m' => $floor->elevation_m])
                ->values()->all(),
            // Entrances with a unit code (when hideUnlinked, only those linked to a Smart Mall shop).
            'units' => $entrances->whereNotNull('unit_code')
                ->when($hideUnlinked, fn ($doors) => $doors->filter($shopOf))
                ->groupBy('unit_code')->map(fn ($doors, $unit): array => [
                    'unit_code' => $unit,
                    'floor_code' => $doors->first()->node->floor_code,
                    'entrances' => $doors->count(),
                    'open_now' => $doors->contains($openNow),
                    'shop_id' => $doors->map($shopOf)->filter()->first()?->shop_id,
                    'place' => 'unit:'.$unit,
                ])->sortKeys()->values()->all(),
            // The Smart Mall app's shops with an entrance shown now, with their synced names and hours (ISM-197).
            'shops' => $placedShops,
            'facilities' => $facilities->sortBy('facility_name')->map(fn ($facility): array => [
                'name' => $facility->facility_name,
                'type' => $facility->facility_type,
                'floor_code' => $facility->node->floor_code,
                'open_now' => $openNow($facility),
                'place' => 'facility:'.$facility->facility_name,
            ])->concat($appFacilities->map(fn (array $placed): array => [
                // A Smart Mall app facility placed on its floor (ISM-94, D-033): routed to by its stable id.
                'name' => $placed['facility']->name,
                'type' => $placed['facility']->facility_type,
                'floor_code' => $placed['floor_code'],
                'open_now' => $placed['facility']->status === 'open' && ($states[$placed['node_code']]['open_now'] ?? true),
                'facility_id' => $placed['facility']->facility_id,
                'is_accessible' => $placed['facility']->is_accessible,
                'place' => 'facility-id:'.$placed['facility']->facility_id,
            ]))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'facility_types' => $facilities->pluck('facility_type')
                ->concat($appFacilities->filter(fn (array $placed): bool => $placed['facility']->status === 'open')->map(fn (array $placed): string => $placed['facility']->facility_type))
                ->countBy()->map(fn (int $count, string $type): array => [
                    'type' => $type,
                    'count' => $count,
                    'place' => 'facility-type:'.$type,
                ])->sortKeys()->values()->all(),
            'end_points' => $map->endPoints()->with('node')->whereNotNull('map_node_id')->whereNull('problem')->get()
                // An unassigned shop entrance without a unit code is no named destination (ISM-197).
                ->reject(fn (MapEndPoint $point): bool => $point->kind === 'shop_entrance' && $point->unit_code === null && ! isset($shops[$point->map_node_id]))
                ->when($hideUnlinked, fn ($points) => $points->reject(fn (MapEndPoint $point): bool => $point->kind === 'facility' || ($point->kind === 'shop_entrance' && ! isset($shops[$point->map_node_id]))))
                ->filter(fn (MapEndPoint $point): bool => $floorVisible($point->floor_code) && ($point->node === null || $visible($point)))
                ->map(fn (MapEndPoint $point): array => [
                    'key' => $point->key,
                    'kind' => $point->kind,
                    'name' => $point->name,
                    'floor_code' => $point->floor_code,
                    'open_now' => $point->node === null || $openNow($point),
                    'place' => $point->place(),
                ])->values()->all(),
            'checkpoints' => $map->checkpointAnchors()->with('node')->orderBy('checkpoint_code')->get()
                ->filter(fn (MapCheckpointAnchor $anchor): bool => isset($checkpoints[$anchor->checkpoint_code]) && $floorVisible($anchor->node->floor_code))
                ->map(fn (MapCheckpointAnchor $anchor): array => [
                    'checkpoint_code' => $anchor->checkpoint_code,
                    'label' => $labels[$anchor->checkpoint_code] ?? null,
                    'floor_code' => $anchor->node->floor_code,
                    'node_code' => $anchor->node->node_code,
                    'place' => 'checkpoint:'.$checkpoints[$anchor->checkpoint_code],
                ])->values()->all(),
        ];

        if ($includeUnplacedMallItems) {
            $result['unplaced_shops'] = $map->shops()->get()
                ->reject(fn ($shop): bool => in_array($shop->shop_id, $placedShopIds, true))
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(fn ($shop): array => [
                    'shop_id' => $shop->shop_id,
                    'name' => $shop->name,
                    'codes' => array_values($shop->codes ?? []),
                    'placed' => false,
                    'place' => 'unplaced-shop:'.$shop->shop_id,
                ])->values()->all();

            $result['unplaced_facilities'] = collect($this->facilityDirectory->list($map))
                ->filter(fn (array $item): bool => ($item['status'] ?? null) !== 'archived'
                    && ! in_array($item['facility_id'], $placedFacilityIds, true)
                    && (($item['floor_code'] ?? '') === '' || $floorVisible((string) $item['floor_code'])))
                ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                ->map(fn (array $item): array => [
                    'facility_id' => $item['facility_id'],
                    'name' => $item['name'],
                    'type' => $item['facility_type'],
                    'floor_code' => $item['floor_code'],
                    'placed' => false,
                    'place' => 'unplaced-facility:'.$item['facility_id'],
                ])->values()->all();
        }

        return $result;
    }

    /**
     * The mall's active QR codes on this map and where each hangs: the AR
     * directions page lines the camera up with them (ISM-65). A code without
     * a printed width in its package is taken as the default print size.
     *
     * @param  list<string>  $hiddenFloors
     * @return list<array{slug: string, checkpoint_code: string, label: string|null, floor_code: string, node_code: string, qr: array{x: float, y: float, z: float, yaw: float, height: float|null, width: float}}>
     */
    public function qrCodes(MallMap $map, array $hiddenFloors = []): array
    {
        $slugs = $map->mall_ref === null ? collect() : Checkpoint::query()->where('mall_ref', $map->mall_ref)->where('status', 'active')->pluck('public_slug', 'checkpoint_code');
        $labels = $this->checkpoints->labels($map);

        return $map->checkpointAnchors()->with('node')->orderBy('checkpoint_code')->get()
            ->filter(fn (MapCheckpointAnchor $anchor): bool => isset($slugs[$anchor->checkpoint_code]) && ! EmbedService::isFloorHidden($anchor->node->floor_code, $hiddenFloors))
            ->map(fn (MapCheckpointAnchor $anchor): array => [
                'slug' => $slugs[$anchor->checkpoint_code],
                'checkpoint_code' => $anchor->checkpoint_code,
                'label' => $labels[$anchor->checkpoint_code] ?? null,
                'floor_code' => $anchor->node->floor_code,
                'node_code' => $anchor->node->node_code,
                'qr' => [
                    'x' => (float) $anchor->qr['x_m'],
                    'y' => (float) $anchor->qr['y_m'],
                    'z' => (float) $anchor->qr['z_m'],
                    'yaw' => (float) $anchor->qr['yaw_deg'],
                    'height' => isset($anchor->qr['marker_height_m']) ? (float) $anchor->qr['marker_height_m'] : null,
                    'width' => (float) ($anchor->qr['physical_width_m'] ?? self::QR_PRINT_WIDTH_M),
                ],
            ])->values()->all();
    }

    /**
     * @return array{node_code: string, floor_code: string, node_type: string, position: array{x: float, y: float, z: float}}
     */
    public function node(MapNode $node): array
    {
        return [
            'node_code' => $node->node_code,
            'floor_code' => $node->floor_code,
            'node_type' => $node->node_type,
            'position' => ['x' => $node->x_m, 'y' => $node->y_m, 'z' => $node->z_m],
        ];
    }

    public function fileUrl(MallMap $map, string $file, ?string $version = null): string
    {
        $params = ['mallMap' => $map->id, 'path' => $file];
        if ($version !== null && $version !== '') {
            $params['v'] = $version;
        }

        return URL::temporarySignedRoute('files.show', now()->addMinutes($this->lifetime()), $params);
    }

    private function lifetime(): int
    {
        return (int) config('mapservice.signed_url_minutes', 120);
    }
}
