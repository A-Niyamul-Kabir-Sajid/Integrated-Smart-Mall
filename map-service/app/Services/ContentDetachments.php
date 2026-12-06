<?php

namespace App\Services;

use App\Models\MallMap;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Records of the Smart Mall app taken off a map on purpose (D-033).
 *
 * Registering a shop, a facility or an ad or sign attaches it to every map
 * its mall edits, except a map it was detached from on purpose: an explicit
 * detach writes a row here, and only an explicit attach removes it. A new
 * version of a map keeps the rows of the version it is made from.
 */
class ContentDetachments
{
    public const SHOP = 'shop';

    public const FACILITY = 'facility';

    public const DISPLAY = 'display';

    /**
     * Remember that the record was taken off the map on purpose.
     */
    public function record(MallMap $map, string $mallId, string $kind, string $contentId): void
    {
        $now = now();
        DB::table('map_content_detachments')->insertOrIgnore([
            'mall_map_id' => $map->id,
            'mall_id' => $mallId,
            'kind' => $kind,
            'content_id' => $contentId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Forget it: an explicit attach puts the record back on the map.
     */
    public function clear(MallMap $map, string $mallId, string $kind, string $contentId): void
    {
        $this->rows($mallId, $kind, $contentId)->where('mall_map_id', $map->id)->delete();
    }

    /**
     * The maps the record was taken off on purpose.
     *
     * @return list<string>
     */
    public function mapIds(string $mallId, string $kind, string $contentId): array
    {
        return $this->rows($mallId, $kind, $contentId)->pluck('mall_map_id')->all();
    }

    /**
     * A new version of a map keeps what was taken off the version it is made from.
     */
    public function copyInto(MallMap $from, MallMap $to): void
    {
        $now = now();
        foreach (DB::table('map_content_detachments')->where('mall_map_id', $from->id)->get(['mall_id', 'kind', 'content_id']) as $row) {
            DB::table('map_content_detachments')->insertOrIgnore([
                'mall_map_id' => $to->id,
                'mall_id' => $row->mall_id,
                'kind' => $row->kind,
                'content_id' => $row->content_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function rows(string $mallId, string $kind, string $contentId): Builder
    {
        return DB::table('map_content_detachments')->where('mall_id', $mallId)->where('kind', $kind)->where('content_id', $contentId);
    }
}
