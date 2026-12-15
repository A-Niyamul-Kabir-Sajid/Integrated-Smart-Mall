<?php

namespace App\Modules\MapsNavigation\Services;

use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;

/**
 * How far places are from where the visitor said they are (ISM-206): the
 * QR code they set with Set My Location, measured by the map service along
 * the same walkways, closures and hidden floors as the directions on the
 * map. Nothing is estimated here and no graph is kept in this app: a place
 * the map service cannot measure gets a status, never a guess.
 */
class VisitorDistanceService
{
    /** The map service answers at most this many places per call. */
    private const BATCH = 50;

    public const OK = 'ok';

    public const NO_LOCATION = 'no_location';

    public const STALE_LOCATION = 'stale_location';

    public const UNAVAILABLE = 'unavailable';

    public function __construct(
        private MapServiceGateway $maps,
        private VisitorLocationService $locations,
        private MapFloorVisibilityService $floorVisibility,
    ) {}

    /**
     * Distances from the visitor's place to each of $places (map places such
     * as unit:G-101 or facility-id:<id>).
     *
     * status is ok, no_location (nothing set), stale_location (the place is
     * no longer on the map; it is cleared) or unavailable (the map service
     * did not answer). With ok, results holds one entry per place: status
     * (ok, unreachable, closed, floor_hidden, unknown_place), and with ok
     * length_m, seconds, minutes and floor_code.
     *
     * @param  list<string>  $places
     * @return array{status: string, location: array<string, mixed>|null, results: array<string, array{status: string, length_m: float|null, seconds: float|null, minutes: int|null, floor_code: string|null}>, computed_at: string|null}
     */
    public function fromVisitor(Mall $mall, array $places): array
    {
        $location = $this->locations->current($mall);
        $presented = $this->locations->present($mall, $location);

        if ($location === null) {
            return ['status' => self::NO_LOCATION, 'location' => null, 'results' => [], 'computed_at' => null];
        }

        $places = array_values(array_unique($places));
        $hiddenFloors = $this->floorVisibility->hiddenFloorCodes($mall->getKey(), $location['map_id'] ?? null);
        $results = [];
        $computedAt = null;

        try {
            foreach (array_chunk($places, self::BATCH) as $chunk) {
                $answer = $this->maps->forMall($mall->getKey())->distances($mall->slug, $location['start'], $chunk, false, $hiddenFloors);
                $computedAt ??= is_string($answer['computed_at'] ?? null) ? $answer['computed_at'] : null;

                foreach ($answer['results'] ?? [] as $result) {
                    if (is_array($result) && is_string($result['place'] ?? null) && in_array($result['place'], $chunk, true)) {
                        $results[$result['place']] = $this->result($result);
                    }
                }
            }
        } catch (MapServiceUnavailable $error) {
            if (in_array($error->reason, ['unknown_place', 'floor_hidden'], true)) {
                if ($error->reason === 'unknown_place') {
                    $this->locations->clear($mall);
                }

                return ['status' => self::STALE_LOCATION, 'location' => $presented, 'results' => [], 'computed_at' => null];
            }

            report($error);

            return ['status' => self::UNAVAILABLE, 'location' => $presented, 'results' => [], 'computed_at' => null];
        }

        return ['status' => self::OK, 'location' => $presented, 'results' => $results, 'computed_at' => $computedAt];
    }

    /**
     * Only figures the map service measured are kept; an ok answer without
     * them is treated as not measured.
     *
     * @param  array<string, mixed>  $result
     * @return array{status: string, length_m: float|null, seconds: float|null, minutes: int|null, floor_code: string|null}
     */
    private function result(array $result): array
    {
        $status = is_string($result['status'] ?? null) ? $result['status'] : 'unknown_place';
        $measured = $status === 'ok' && is_numeric($result['length_m'] ?? null) && is_numeric($result['seconds'] ?? null);

        return [
            'status' => $status === 'ok' && ! $measured ? 'unknown_place' : $status,
            'length_m' => $measured ? (float) $result['length_m'] : null,
            'seconds' => $measured ? (float) $result['seconds'] : null,
            'minutes' => $measured ? max(1, (int) ($result['minutes'] ?? ceil((float) $result['seconds'] / 60))) : null,
            'floor_code' => $measured && is_string($result['floor_code'] ?? null) ? $result['floor_code'] : null,
        ];
    }
}
