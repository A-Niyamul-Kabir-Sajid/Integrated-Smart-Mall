<?php

namespace App\Services;

use App\Models\ApiKey;
use App\Models\MallMap;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Publishes and unpublishes maps. A mall (mall_ref) has at most one published
 * map: publishing a new one unpublishes the previous one in the same
 * transaction, so the API never shows two or none in between. The keys
 * given the mall's other maps are given the published one too.
 */
class MapPublisher
{
    public const MALL_REF_PATTERN = '/^[a-z0-9][a-z0-9-]{0,99}$/';

    public const MALL_REF_MESSAGE = 'The mall must be the slug of a Smart Mall app mall: lower-case letters, digits and dashes.';

    public function __construct(private CheckpointRegistry $checkpoints) {}

    public function publish(MallMap $map): void
    {
        DB::transaction(function () use ($map): void {
            if ($map->mall_ref !== null) {
                MallMap::query()
                    ->where('mall_ref', $map->mall_ref)
                    ->where('status', 'published')
                    ->whereKeyNot($map->getKey())
                    ->lockForUpdate()
                    ->update(['status' => 'draft', 'updated_at' => now()]);
            }
            $this->writeStatus($map, 'published');
            $this->grantKeysOfTheMall($map);
            $this->checkpoints->syncFromMap($map);
        });
    }

    /**
     * The keys given another map of the same mall are given this map too,
     * so an app keeps its mall's map when a new version is published
     * (ISM-194, D-030).
     */
    private function grantKeysOfTheMall(MallMap $map): void
    {
        if ($map->mall_ref === null) {
            return;
        }
        $keyIds = DB::table('api_key_map')
            ->join('mall_maps', 'mall_maps.id', '=', 'api_key_map.mall_map_id')
            ->where('mall_maps.mall_ref', $map->mall_ref)
            ->where('mall_maps.id', '!=', $map->id)
            ->distinct()
            ->pluck('api_key_map.api_key_id')
            ->all();
        $map->apiKeys()->syncWithoutDetaching($keyIds);
    }

    public function unpublish(MallMap $map): void
    {
        $this->writeStatus($map, 'draft');
    }

    /**
     * Write the status even when the model in memory already shows it: another
     * publish may have changed the row since the model was loaded.
     */
    private function writeStatus(MallMap $map, string $status): void
    {
        $map->newQuery()->whereKey($map->getKey())->update(['status' => $status, 'updated_at' => now()]);
        $map->forceFill(['status' => $status])->syncOriginalAttribute('status');
    }

    /**
     * Link a map to a Smart Mall app mall (its slug), or unlink it with null.
     * A published map moves its publication with it.
     */
    public function assignMall(MallMap $map, ?string $mallRef): void
    {
        if ($mallRef !== null && ! preg_match(self::MALL_REF_PATTERN, $mallRef)) {
            throw new InvalidArgumentException(self::MALL_REF_MESSAGE);
        }

        DB::transaction(function () use ($map, $mallRef): void {
            $wasPublished = $map->isPublished();
            $map->forceFill(['mall_ref' => $mallRef, 'status' => 'draft'])->save();
            if ($wasPublished) {
                $this->publish($map);
            }
        });
    }

    /**
     * Remember the Smart Mall app mall slug a key serves, as the app sends it
     * when it checks the key, and link the key's maps without a mall to it
     * (D-041).
     *
     * @return list<string> the names of the maps linked now
     *
     * @throws InvalidArgumentException when it is not a mall slug
     */
    public function learnMallOfKey(ApiKey $key, string $mallRef): array
    {
        if (! preg_match(self::MALL_REF_PATTERN, $mallRef)) {
            throw new InvalidArgumentException(self::MALL_REF_MESSAGE);
        }
        if ($key->mall_ref !== $mallRef) {
            $key->forceFill(['mall_ref' => $mallRef])->save();
        }

        return $this->linkMapsOfKey($key);
    }

    /**
     * Link each map given to the key that has no mall yet to the key's mall,
     * so the administrator never types the slug (D-041). A published map stays
     * published and becomes the mall's published map, as when the slug is set
     * on the Maps page. Maps that already have a mall keep it, and a key from
     * before grants (it reaches every map) or without a known mall links none.
     *
     * @return list<string> the names of the maps linked now
     */
    public function linkMapsOfKey(ApiKey $key): array
    {
        if ($key->mall_ref === null || $key->reachesEveryMap()) {
            return [];
        }
        $linked = [];
        foreach ($key->maps()->whereNull('mall_maps.mall_ref')->get() as $map) {
            $this->assignMall($map, $key->mall_ref);
            $linked[] = $map->name;
        }

        return $linked;
    }
}
