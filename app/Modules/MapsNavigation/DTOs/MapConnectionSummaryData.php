<?php

namespace App\Modules\MapsNavigation\DTOs;

use App\Modules\MapsNavigation\Enums\MapCredentialSource;
use Illuminate\Support\Carbon;

final readonly class MapConnectionSummaryData
{
    /**
     * @param  list<string>  $verifiedAbilities
     * @param  list<string>  $allowedOrigins
     * @param  list<array{id: string, name: string, status: string, mall_ref: string|null, floor_codes: list<string>, is_shop_editor: bool, can_configure: bool}>  $accessibleMaps
     */
    public function __construct(
        public MapCredentialSource $source,
        public bool $isConnected,
        public bool $isDisconnected,
        public bool $isDatabaseKey,
        public bool $isLegacyEnv,
        public bool $isSharedFallback,
        public bool $canSync,
        public ?string $keyIdentifier,
        public ?string $keyLabel,
        public array $verifiedAbilities,
        public ?string $remoteMallId,
        public bool $mallBoundVerified,
        public array $allowedOrigins,
        public ?Carbon $keyExpiresAt,
        public ?Carbon $lastVerifiedAt,
        public ?string $lastCheckStatus,
        public ?string $lastCheckMessage,
        public ?string $publishedMapName,
        public int $version,
        public ?Carbon $disconnectedAt,
        public ?string $serviceUrl,
        public bool $serviceConfigured,
        public ?string $expectedOrigin,
        public bool $canConfigureViewer = false,
        public bool $canManageDisplays = false,
        public bool $canManageFloorVisibility = false,
        public array $accessibleMaps = [],
        public bool $canSyncContent = false,
    ) {}
}
