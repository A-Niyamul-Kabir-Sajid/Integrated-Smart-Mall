<?php

namespace App\Modules\MallOwnerAdmin\Services;

use App\Modules\MapsNavigation\Contracts\MapContentSource;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;

/**
 * The mall's ads and signs in maps:register (ISM-198, D-033): every display in use is
 * registered with its content, so displays made before the mall had a map reach it.
 */
class MapDisplaySource implements MapContentSource
{
    public function __construct(private MapDisplayService $displays, private MapServiceGateway $maps) {}

    public function kind(): string
    {
        return 'displays';
    }

    public function label(): string
    {
        return 'Ad or sign';
    }

    public function registrableIds(string $mallId): array
    {
        return $this->displays->activeIds($mallId);
    }

    public function register(string $mallId, string $id): ?array
    {
        $details = $this->displays->mapDetails($id);

        if ($details === null || $details['removed'] || $details['mall_id'] !== $mallId) {
            return null;
        }

        return ['name' => $details['content']['text'], 'answer' => $this->maps->registerDisplay($mallId, $id, $details['content'])];
    }
}
