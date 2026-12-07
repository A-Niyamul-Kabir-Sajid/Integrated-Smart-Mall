<?php

namespace App\Modules\MallOwnerAdmin\Listeners;

use App\Modules\MallOwnerAdmin\Events\MapDisplayChanged;
use App\Modules\MallOwnerAdmin\Services\MapDisplayService;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * After an ad or sign is created, changed or removed and committed, tells the map service
 * (ISM-198, D-033): a display in use is registered with its whole content, picture included;
 * a removed one is removed from every map. The map service lists it on the maps the mall
 * edits; an administrator places it there in the 3D editor.
 *
 * Queued and retried with growing waits while the map service is unreachable or busy. Safe to
 * repeat: the display is read when the job runs, and a job for a version older than the
 * display's does nothing. Only malls with their own key in MAP_SERVICE_KEYS are synced; a key
 * without displays:sync (missing_ability) sends nothing and is not a failure.
 */
class SyncMapDisplayToMapService implements ShouldQueue
{
    use InteractsWithQueue;

    /** Attempts before the job is recorded as failed (php artisan queue:failed). */
    public int $tries = 6;

    public function __construct(private MapServiceGateway $maps, private MapDisplayService $displays) {}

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
    public function shouldQueue(MapDisplayChanged $event): bool
    {
        return $this->maps->hasMallKey($event->mallId);
    }

    public function handle(MapDisplayChanged $event): void
    {
        $details = $this->displays->mapDetails($event->displayId);

        if ($details === null || $details['version'] > $event->version || ! $this->maps->hasMallKey($details['mall_id'])) {
            return;
        }

        try {
            if ($details['removed']) {
                $this->maps->removeDisplay($details['mall_id'], $event->displayId);
            } else {
                $this->maps->registerDisplay($details['mall_id'], $event->displayId, $details['content']);
            }
        } catch (MapServiceUnavailable $error) {
            // Disconnected, the mall's key only views its map, or the map service already removed the display.
            if (in_array($error->reason, ['missing_ability', 'removed', 'disconnected', 'no_mall_key'], true)) {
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
