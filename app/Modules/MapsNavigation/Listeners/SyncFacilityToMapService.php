<?php

namespace App\Modules\MapsNavigation\Listeners;

use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Events\FacilityDirectoryChanged;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * After a facility is created or changed and committed, registers it with
 * the map service (ISM-94, D-033): its id, name, type, floor code,
 * accessibility, status, location note and directory version. The map
 * service lists it on the maps the mall edits; an administrator places it
 * there in the 3D editor. An archived facility is sent as archived, so it
 * stops being a destination and keeps its placement.
 *
 * Queued and retried with growing waits while the map service is
 * unreachable or busy. Safe to repeat: the details are read when the job
 * runs, and a job for a version older than the facility's does nothing.
 * Only malls with their own key in MAP_SERVICE_KEYS are synced; a key
 * without facilities:sync (missing_ability) sends nothing and is not a failure.
 */
class SyncFacilityToMapService implements ShouldQueue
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
    public function shouldQueue(FacilityDirectoryChanged $event): bool
    {
        return $this->maps->hasMallKey($event->mallId);
    }

    public function handle(FacilityDirectoryChanged $event): void
    {
        $details = $this->directory->facilityMapDetails($event->facilityId);

        if ($details === null || $details['version'] > $event->version || ! $this->maps->hasMallKey($details['mall_id'])) {
            return;
        }

        $mallId = $details['mall_id'];
        unset($details['mall_id']);

        try {
            $this->maps->registerFacility($mallId, $event->facilityId, $details);
        } catch (MapServiceUnavailable $error) {
            // Disconnected or the mall's key only views its map: nothing to keep in step.
            if (in_array($error->reason, ['missing_ability', 'disconnected', 'no_mall_key'], true)) {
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
