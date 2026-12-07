<?php

namespace App\Modules\MapsNavigation\Listeners;

use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Events\ShopDirectoryChanged;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * After a shop's name, unit codes, hours or status change is committed, sends
 * the shop's current details to the map service (ISM-197, D-032): its id,
 * name, unit codes, full opening schedule, the mall's time zone and its
 * directory version. Queued and retried with growing waits while the map
 * service is unreachable or busy.
 *
 * An active shop is registered (D-033): the map service also attaches it to
 * the maps its mall edits, so an approved shop appears in the 3D editor
 * before it has an entrance. Any other shop (draft, closed, archived) is only
 * updated, with no hours, on the maps it is already on.
 *
 * Safe to repeat: the details are read when the job runs, and the map
 * service keeps the highest version, so a retry or a late job never undoes a
 * newer change. A job for an older version than the shop's current one does
 * nothing, as the newer change has a job of its own. A shop attached to no
 * map (not_attached) is not an error. Only malls with their own key in
 * MAP_SERVICE_KEYS are synced; when the map service gave that key no
 * shops:sync (missing_ability), the mall only views its map and nothing is
 * sent.
 */
class SyncShopToMapService implements ShouldQueue
{
    use InteractsWithQueue;

    /** Attempts before the job is recorded as failed (php artisan queue:failed). */
    public int $tries = 6;

    public function __construct(private MapServiceGateway $maps, private DirectoryLookup $directory) {}

    /**
     * Seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900, 3600];
    }

    /**
     * Only malls with their own key are synced.
     */
    public function shouldQueue(ShopDirectoryChanged $event): bool
    {
        return $this->maps->hasMallKey($event->mallId);
    }

    public function handle(ShopDirectoryChanged $event): void
    {
        $details = $this->directory->mapDetails($event->shopId);

        if ($details === null || $details['version'] > $event->version || ! $this->maps->hasMallKey($details['mall_id'])) {
            return;
        }

        $sent = [
            'name' => $details['name'],
            'codes' => $details['codes'],
            'schedule' => $details['schedule'],
            'timezone' => $details['timezone'],
            'version' => $details['version'],
        ];

        try {
            if ($details['active']) {
                $this->maps->registerShop($details['mall_id'], $event->shopId, $sent);
            } else {
                $this->maps->syncShop($details['mall_id'], $event->shopId, $sent);
            }
        } catch (MapServiceUnavailable $error) {
            // Attached to no map, disconnected, or the mall's key only views: there is nothing to keep in step.
            if (in_array($error->reason, ['not_attached', 'missing_ability', 'disconnected', 'no_mall_key'], true)) {
                return;
            }

            // A refused key or payload does not get better by waiting.
            if (in_array($error->status, [401, 403, 404, 422], true)) {
                $this->fail($error);

                return;
            }

            throw $error;
        }
    }
}
