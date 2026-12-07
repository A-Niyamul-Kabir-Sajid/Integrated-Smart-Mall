<?php

namespace App\Modules\MapsNavigation\DTOs;

use Illuminate\Support\Carbon;

final readonly class MapKeyInspectionData
{
    /**
     * @param  list<string>  $abilities
     * @param  list<string>  $allowedOrigins
     * @param  list<array{id: string, name: string, status: string, mall_ref: string|null, floor_codes: list<string>, is_shop_editor: bool, can_configure: bool}>  $accessibleMaps
     */
    public function __construct(
        public string $prefix,
        public ?string $name,
        public ?string $remoteMallId,
        public array $abilities,
        public array $allowedOrigins,
        public ?Carbon $expiresAt,
        public string $mapScope,
        public ?int $grantedMapsCount,
        public int $editableMapsCount,
        public string $visitorStatus,
        public bool $visitorReady,
        public ?string $publishedMapId,
        public ?string $publishedMapName,
        public bool $publishedMapIsShopEditor,
        public ?string $expectedOrigin,
        public array $accessibleMaps = [],
    ) {}

    public function hasAbility(string $ability): bool
    {
        return in_array($ability, $this->abilities, true);
    }

    /**
     * @return list<string>
     */
    public function syncAbilities(): array
    {
        return array_values(array_intersect($this->abilities, ['shops:sync', 'facilities:sync', 'displays:sync']));
    }
}
