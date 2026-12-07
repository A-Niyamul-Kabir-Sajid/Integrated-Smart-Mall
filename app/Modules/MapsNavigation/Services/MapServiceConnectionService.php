<?php

namespace App\Modules\MapsNavigation\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\DTOs\MapConnectionSummaryData;
use App\Modules\MapsNavigation\DTOs\MapKeyInspectionData;
use App\Modules\MapsNavigation\Enums\MapCredentialSource;
use App\Modules\MapsNavigation\Enums\MapServiceConnectionStatus;
use App\Modules\MapsNavigation\Models\MallMapServiceConnection;
use App\Modules\SharedPlatform\Enums\Ability;
use App\Modules\SharedPlatform\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Manages per-mall map-service API key connections: read-only server-side
 * verification, atomic connect/replace with optimistic concurrency protection,
 * explicit disconnect, and safe status reporting.
 */
class MapServiceConnectionService
{
    /** Abilities in the map service that require binding to a specific Smart Mall mall ID. */
    private const SYNC_ABILITIES = ['shops:sync', 'facilities:sync', 'displays:sync'];

    /** Abilities that permit a mall-bound API key to open and configure a map in ISM Map Viewer. */
    private const CONFIGURE_ABILITIES = ['annotations:write', 'graph:write', 'shops:sync', 'facilities:sync', 'displays:sync'];

    public function __construct(
        private MapServiceGateway $maps,
        private MapServiceCredentialResolver $credentials,
        private AuditLogger $audit,
    ) {}

    /**
     * Current local connection summary for the mall admin UI (no outbound HTTP call).
     */
    public function summary(User $actor, Mall $mall, ?string $expectedOrigin = null): MapConnectionSummaryData
    {
        $this->authorize($actor, $mall);

        $record = $this->credentials->connectionRecord($mall->getKey());
        $resolved = $this->credentials->resolveForViewer($mall->getKey());
        $serviceUrl = $this->credentials->serviceUrl();
        $normalizedOrigin = $this->credentials->normalizeOrigin($expectedOrigin ?? config('app.url'));

        $verifiedAbilities = $record?->isConnected() ? array_values($record->verified_abilities ?? []) : [];
        $mallBoundVerified = $record?->isConnected() && $record->remote_mall_id === $mall->getKey();
        $canConfigureViewer = $serviceUrl !== null && match ($resolved->source) {
            MapCredentialSource::Database => $mallBoundVerified && array_intersect($verifiedAbilities, self::CONFIGURE_ABILITIES) !== [],
            MapCredentialSource::EnvironmentMall => true,
            default => false,
        };
        $canManageDisplays = match ($resolved->source) {
            MapCredentialSource::Database => $mallBoundVerified && in_array('displays:sync', $verifiedAbilities, true),
            MapCredentialSource::EnvironmentMall => true,
            default => false,
        };
        $canSyncContent = $serviceUrl !== null && match ($resolved->source) {
            MapCredentialSource::Database => $mallBoundVerified && array_intersect($verifiedAbilities, ['shops:sync', 'facilities:sync', 'displays:sync']) !== [],
            MapCredentialSource::EnvironmentMall => true,
            default => false,
        };
        $canManageFloorVisibility = in_array($resolved->source, [
            MapCredentialSource::Database,
            MapCredentialSource::EnvironmentMall,
        ], true);
        $accessibleMaps = $record?->isConnected() && is_array($record->accessible_maps)
            ? array_values($record->accessible_maps)
            : [];

        return new MapConnectionSummaryData(
            source: $resolved->source,
            isConnected: $resolved->hasKey(),
            isDisconnected: $resolved->disconnected,
            isDatabaseKey: $resolved->source === MapCredentialSource::Database,
            isLegacyEnv: $resolved->source === MapCredentialSource::EnvironmentMall,
            isSharedFallback: $resolved->source === MapCredentialSource::EnvironmentShared,
            canSync: $resolved->canSync,
            keyIdentifier: $record?->isConnected() ? $record->key_identifier : null,
            keyLabel: $record?->isConnected() ? $record->key_label : null,
            verifiedAbilities: $verifiedAbilities,
            remoteMallId: $record?->isConnected() ? $record->remote_mall_id : null,
            mallBoundVerified: $mallBoundVerified,
            allowedOrigins: $record?->isConnected() ? array_values($record->allowed_origins ?? []) : [],
            keyExpiresAt: $record?->isConnected() ? $record->key_expires_at : null,
            lastVerifiedAt: $record?->isConnected() ? $record->last_verified_at : null,
            lastCheckStatus: $record?->isConnected() ? $record->last_check_status : null,
            lastCheckMessage: $record?->isConnected() ? $record->last_check_message : null,
            publishedMapName: $record?->isConnected() ? $record->published_map_name : null,
            version: $record?->version ?? 0,
            disconnectedAt: $record?->isDisconnected() ? $record->disconnected_at : null,
            serviceUrl: $serviceUrl,
            serviceConfigured: $serviceUrl !== null,
            expectedOrigin: $normalizedOrigin,
            canConfigureViewer: $canConfigureViewer,
            canManageDisplays: $canManageDisplays,
            canManageFloorVisibility: $canManageFloorVisibility,
            accessibleMaps: $accessibleMaps,
            canSyncContent: $canSyncContent,
        );
    }

    /**
     * Verify a candidate API key against the configured map service and, only
     * when valid for this mall, atomically save it as the mall's active key.
     *
     * @return array{connection: MallMapServiceConnection, inspection: MapKeyInspectionData, message: string, replaced: bool}
     */
    public function connect(
        User $actor,
        Mall $mall,
        string $candidateKey,
        ?int $expectedVersion = null,
        ?string $expectedOrigin = null,
    ): array {
        $this->authorize($actor, $mall);

        $candidateKey = trim($candidateKey);
        if ($candidateKey === '') {
            throw new BusinessRuleViolation('map_service.empty_key', __('Enter an API key from the map service.'));
        }

        if (str_starts_with($candidateKey, 'ism_') && strlen($candidateKey) <= 16) {
            throw new BusinessRuleViolation(
                'map_service.key_prefix_not_full_key',
                __('That looks like a shortened key prefix (:length characters), not the full 44-character API key. Existing rows on the map service only show the prefix—paste the full key copied when it was created, or create a new API key on the map service.', ['length' => strlen($candidateKey)]),
            );
        }

        $existingBefore = $this->credentials->connectionRecord($mall->getKey());
        $currentVersion = $existingBefore?->version ?? 0;

        if ($expectedVersion !== null && $currentVersion !== $expectedVersion) {
            throw new BusinessRuleViolation(
                'map_service.stale_connection_update',
                __('The map service connection for this mall changed while you were working. Refresh the page and try again.'),
            );
        }

        $versionToMatch = $expectedVersion ?? $currentVersion;
        $inspection = $this->verifyCandidate($mall, $candidateKey, $expectedOrigin);
        $message = $this->readinessMessage($inspection);
        $keyIdentifier = $this->credentials->maskKey($candidateKey, $inspection->prefix);
        $wasConnected = false;

        $connection = DB::transaction(function () use (
            $actor,
            $mall,
            $candidateKey,
            $versionToMatch,
            $inspection,
            $message,
            $keyIdentifier,
            &$wasConnected,
        ): MallMapServiceConnection {
            // Lock the mall row to serialize first-time inserts as well as updates/disconnects.
            Mall::query()->whereKey($mall->getKey())->lockForUpdate()->firstOrFail();

            $existing = MallMapServiceConnection::query()
                ->where('mall_id', $mall->getKey())
                ->first();

            $latestVersion = $existing?->version ?? 0;
            if ($latestVersion !== $versionToMatch) {
                throw new BusinessRuleViolation(
                    'map_service.stale_connection_update',
                    __('The map service connection for this mall changed before this check finished. Refresh the page and try again.'),
                );
            }

            $wasConnected = $existing !== null && $existing->isConnected();

            $attributes = [
                'status' => MapServiceConnectionStatus::Connected,
                'api_key_encrypted' => $candidateKey,
                'key_identifier' => $keyIdentifier,
                'key_label' => $inspection->name,
                'verified_abilities' => $inspection->abilities,
                'remote_mall_id' => $inspection->remoteMallId,
                'allowed_origins' => $inspection->allowedOrigins,
                'key_expires_at' => $inspection->expiresAt,
                'last_verified_at' => now(),
                'last_check_status' => $inspection->visitorStatus,
                'last_check_message' => $message,
                'published_map_name' => $inspection->publishedMapName,
                'accessible_maps' => $inspection->accessibleMaps,
                'version' => $latestVersion + 1,
                'disconnected_at' => null,
                'updated_by_user_id' => $actor->getKey(),
            ];

            if ($existing === null) {
                $connection = MallMapServiceConnection::query()->create([
                    'mall_id' => $mall->getKey(),
                    ...$attributes,
                ]);
            } else {
                $existing->forceFill($attributes)->save();
                $connection = $existing;
            }

            $this->audit->record(
                $wasConnected ? 'map_service.key_replaced' : 'map_service.key_connected',
                $connection,
                [
                    'key_identifier' => $keyIdentifier,
                    'verified_abilities' => $inspection->abilities,
                    'mall_bound' => $inspection->remoteMallId === $mall->getKey(),
                    'visitor_status' => $inspection->visitorStatus,
                    'version' => $connection->version,
                ],
                $mall->getKey(),
            );

            return $connection;
        });

        return [
            'connection' => $connection,
            'inspection' => $inspection,
            'message' => $message,
            'replaced' => $wasConnected,
        ];
    }

    /**
     * Re-test the mall's currently active key (UI-saved or legacy env) with a
     * read-only API call. Never overwrites a newer replacement or disconnect.
     *
     * @return array{summary: MapConnectionSummaryData, inspection: MapKeyInspectionData, message: string}
     */
    public function testActiveConnection(User $actor, Mall $mall, ?string $expectedOrigin = null): array
    {
        $this->authorize($actor, $mall);

        $existingBefore = $this->credentials->connectionRecord($mall->getKey());
        $snapshotVersion = $existingBefore?->version ?? 0;
        $resolved = $this->credentials->resolveForViewer($mall->getKey());

        if ($resolved->disconnected) {
            throw new BusinessRuleViolation(
                'map_service.disconnected',
                __('The map service is disconnected for this mall. Paste a key and choose “Test and connect” to reconnect.'),
            );
        }

        if (! $resolved->hasKey()) {
            throw new BusinessRuleViolation(
                'map_service.not_configured',
                __('No map service API key is configured for this mall yet.'),
            );
        }

        try {
            $inspection = $this->verifyCandidate($mall, (string) $resolved->key, $expectedOrigin);
        } catch (BusinessRuleViolation $error) {
            if ($resolved->source === MapCredentialSource::Database) {
                $this->recordFailedCheckIfUnchanged($mall, $snapshotVersion, $error->rule, $error->getMessage());
            }

            throw $error;
        }

        $message = $this->readinessMessage($inspection);

        if ($resolved->source === MapCredentialSource::Database) {
            DB::transaction(function () use ($mall, $snapshotVersion, $inspection, $message): void {
                Mall::query()->whereKey($mall->getKey())->lockForUpdate()->firstOrFail();

                $latest = MallMapServiceConnection::query()
                    ->where('mall_id', $mall->getKey())
                    ->first();

                if ($latest === null || $latest->version !== $snapshotVersion || ! $latest->isConnected()) {
                    return;
                }

                $latest->forceFill([
                    'key_label' => $inspection->name,
                    'verified_abilities' => $inspection->abilities,
                    'remote_mall_id' => $inspection->remoteMallId,
                    'allowed_origins' => $inspection->allowedOrigins,
                    'key_expires_at' => $inspection->expiresAt,
                    'last_verified_at' => now(),
                    'last_check_status' => $inspection->visitorStatus,
                    'last_check_message' => $message,
                    'published_map_name' => $inspection->publishedMapName,
                    'accessible_maps' => $inspection->accessibleMaps,
                ])->save();
            });
        }

        $this->audit->record(
            'map_service.connection_tested',
            $existingBefore,
            [
                'source' => $resolved->source->value,
                'verified_abilities' => $inspection->abilities,
                'visitor_status' => $inspection->visitorStatus,
            ],
            $mall->getKey(),
        );

        return [
            'summary' => $this->summary($actor, $mall, $expectedOrigin),
            'inspection' => $inspection,
            'message' => $message,
        ];
    }

    /**
     * Explicitly disconnect this mall from the map service. Persists the
     * disconnected state so legacy environment keys and shared fallbacks are
     * also disabled for this mall. Does not revoke any key in the map service.
     */
    public function disconnect(User $actor, Mall $mall, ?int $expectedVersion = null): MallMapServiceConnection
    {
        $this->authorize($actor, $mall);

        return DB::transaction(function () use ($actor, $mall, $expectedVersion): MallMapServiceConnection {
            Mall::query()->whereKey($mall->getKey())->lockForUpdate()->firstOrFail();

            $existing = MallMapServiceConnection::query()
                ->where('mall_id', $mall->getKey())
                ->first();

            $latestVersion = $existing?->version ?? 0;
            if ($expectedVersion !== null && $latestVersion !== $expectedVersion) {
                throw new BusinessRuleViolation(
                    'map_service.stale_connection_update',
                    __('The map service connection for this mall changed while you were working. Refresh the page and try again.'),
                );
            }

            $previousSource = match (true) {
                $existing?->isConnected() => MapCredentialSource::Database->value,
                $existing?->isDisconnected() => MapCredentialSource::Disconnected->value,
                $this->credentials->envMallKey($mall->getKey()) !== null => MapCredentialSource::EnvironmentMall->value,
                $this->credentials->sharedKey() !== null => MapCredentialSource::EnvironmentShared->value,
                default => MapCredentialSource::None->value,
            };

            $attributes = [
                'status' => MapServiceConnectionStatus::Disconnected,
                'api_key_encrypted' => null,
                'key_identifier' => null,
                'key_label' => null,
                'verified_abilities' => null,
                'remote_mall_id' => null,
                'allowed_origins' => null,
                'key_expires_at' => null,
                'last_verified_at' => null,
                'last_check_status' => null,
                'last_check_message' => null,
                'published_map_name' => null,
                'accessible_maps' => null,
                'version' => $latestVersion + 1,
                'disconnected_at' => now(),
                'updated_by_user_id' => $actor->getKey(),
            ];

            if ($existing === null) {
                $connection = MallMapServiceConnection::query()->create([
                    'mall_id' => $mall->getKey(),
                    ...$attributes,
                ]);
            } else {
                $existing->forceFill($attributes)->save();
                $connection = $existing;
            }

            $this->audit->record(
                'map_service.disconnected',
                $connection,
                [
                    'previous_source' => $previousSource,
                    'version' => $connection->version,
                ],
                $mall->getKey(),
            );

            return $connection;
        });
    }

    /**
     * Server-side read-only check against the configured MAP_SERVICE_URL.
     */
    private function verifyCandidate(Mall $mall, string $candidateKey, ?string $expectedOrigin = null): MapKeyInspectionData
    {
        if ($this->credentials->serviceUrl() === null) {
            throw new BusinessRuleViolation(
                'map_service.url_not_configured',
                __('The map service address (MAP_SERVICE_URL) is not configured on this server.'),
            );
        }

        try {
            $raw = $this->maps->inspectKey($candidateKey, $mall->slug);
        } catch (MapServiceUnavailable $error) {
            throw $this->translateGatewayFailure($error);
        }

        if (! isset($raw['prefix'], $raw['abilities']) || ! is_string($raw['prefix']) || ! is_array($raw['abilities'])) {
            throw new BusinessRuleViolation(
                'map_service.unexpected_response',
                __('The map service returned an unexpected response while checking the key.'),
            );
        }

        $abilities = array_values(array_unique(array_filter(
            $raw['abilities'],
            fn (mixed $item): bool => is_string($item) && $item !== '',
        )));

        $remoteMallId = is_string($raw['mall_id'] ?? null) && trim($raw['mall_id']) !== ''
            ? trim($raw['mall_id'])
            : null;

        if ($remoteMallId !== null && $remoteMallId !== $mall->getKey()) {
            throw new BusinessRuleViolation(
                'map_service.wrong_mall',
                __('This API key is bound to another mall in the map service and cannot be connected to :mall.', ['mall' => $mall->name]),
            );
        }

        $syncAbilities = array_values(array_intersect($abilities, self::SYNC_ABILITIES));
        if ($remoteMallId === null && $syncAbilities !== []) {
            throw new BusinessRuleViolation(
                'map_service.missing_mall_binding',
                __('This sync key is not bound to :mall in the map service. Set the Smart Mall mall ID on the map service API keys page first.', ['mall' => $mall->name]),
            );
        }

        $allowedOrigins = array_values(array_unique(array_filter(array_map(
            fn (mixed $origin): ?string => is_string($origin) ? $this->credentials->normalizeOrigin($origin) : null,
            is_array($raw['allowed_origins'] ?? null) ? $raw['allowed_origins'] : [],
        ))));

        $normalizedExpectedOrigin = $this->credentials->normalizeOrigin($expectedOrigin ?? config('app.url'));
        $mallMap = is_array($raw['mall_map'] ?? null) ? $raw['mall_map'] : null;
        $publishedMap = is_array($mallMap['published_map'] ?? null) ? $mallMap['published_map'] : null;
        $hasMapsRead = in_array('maps:read', $abilities, true);

        if (! $hasMapsRead) {
            $visitorStatus = 'missing_maps_read';
            $visitorReady = false;
        } elseif ($mallMap !== null) {
            $apiStatus = (string) ($mallMap['status'] ?? 'no_published_map');
            if ($apiStatus === 'ready') {
                if ($normalizedExpectedOrigin !== null && ! in_array($normalizedExpectedOrigin, $allowedOrigins, true)) {
                    $visitorStatus = 'origin_mismatch';
                    $visitorReady = false;
                } else {
                    $visitorStatus = 'ready';
                    $visitorReady = true;
                }
            } elseif (in_array($apiStatus, ['no_origins', 'draft_only', 'no_published_map', 'missing_maps_read'], true)) {
                $visitorStatus = $apiStatus;
                $visitorReady = false;
            } else {
                $visitorStatus = 'no_published_map';
                $visitorReady = false;
            }
        } else {
            $visitorStatus = 'no_published_map';
            $visitorReady = false;
        }

        $expiresAt = null;
        if (is_string($raw['expires_at'] ?? null) && $raw['expires_at'] !== '') {
            try {
                $expiresAt = Carbon::parse($raw['expires_at']);
            } catch (\Throwable) {
                $expiresAt = null;
            }
        }

        $accessibleMaps = $this->normaliseAccessibleMaps($raw['accessible_maps'] ?? $raw['configurable_maps'] ?? []);

        return new MapKeyInspectionData(
            prefix: $raw['prefix'],
            name: is_string($raw['name'] ?? null) && trim($raw['name']) !== '' ? trim($raw['name']) : null,
            remoteMallId: $remoteMallId,
            abilities: $abilities,
            allowedOrigins: $allowedOrigins,
            expiresAt: $expiresAt,
            mapScope: ($raw['map_scope'] ?? 'granted') === 'all' ? 'all' : 'granted',
            grantedMapsCount: is_int($raw['granted_maps_count'] ?? null) ? $raw['granted_maps_count'] : null,
            editableMapsCount: max(0, (int) ($raw['editable_maps_count'] ?? 0)),
            visitorStatus: $visitorStatus,
            visitorReady: $visitorReady,
            publishedMapId: is_string($publishedMap['id'] ?? null) ? $publishedMap['id'] : null,
            publishedMapName: is_string($publishedMap['name'] ?? null) ? $publishedMap['name'] : null,
            publishedMapIsShopEditor: (bool) ($publishedMap['is_shop_editor'] ?? false),
            expectedOrigin: $normalizedExpectedOrigin,
            accessibleMaps: $accessibleMaps,
        );
    }

    /**
     * @return list<array{id: string, name: string, status: string, mall_ref: string|null, floor_codes: list<string>, floors: list<array{floor_code: string, name: string}>, is_shop_editor: bool, can_configure: bool}>
     */
    private function normaliseAccessibleMaps(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $maps = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['id'] ?? null) || ! is_string($item['name'] ?? null)) {
                continue;
            }
            $floorCodes = is_array($item['floor_codes'] ?? null)
                ? array_values(array_filter($item['floor_codes'], fn (mixed $c): bool => is_string($c) && trim($c) !== ''))
                : [];
            $floors = [];
            if (is_array($item['floors'] ?? null)) {
                foreach ($item['floors'] as $floor) {
                    if (! is_array($floor) || ! is_string($floor['floor_code'] ?? null) || trim($floor['floor_code']) === '') {
                        continue;
                    }
                    $code = trim($floor['floor_code']);
                    $name = is_string($floor['name'] ?? null) && trim($floor['name']) !== '' ? trim($floor['name']) : $code;
                    $floors[] = ['floor_code' => $code, 'name' => $name];
                }
            }
            if ($floors === [] && $floorCodes !== []) {
                $floors = array_map(fn (string $code): array => ['floor_code' => $code, 'name' => $code], $floorCodes);
            }
            $maps[] = [
                'id' => $item['id'],
                'name' => $item['name'],
                'status' => is_string($item['status'] ?? null) ? $item['status'] : 'draft',
                'mall_ref' => is_string($item['mall_ref'] ?? null) ? $item['mall_ref'] : null,
                'floor_codes' => $floorCodes,
                'floors' => $floors,
                'is_shop_editor' => (bool) ($item['is_shop_editor'] ?? false),
                'can_configure' => (bool) ($item['can_configure'] ?? true),
            ];
        }

        return $maps;
    }

    private function translateGatewayFailure(MapServiceUnavailable $error): BusinessRuleViolation
    {
        if ($error->reason === 'redirect_refused') {
            return new BusinessRuleViolation(
                'map_service.redirect_refused',
                __('The map service returned an unexpected redirect, so the API key was not forwarded.'),
            );
        }

        if ($error->status === 401) {
            return new BusinessRuleViolation(
                'map_service.invalid_key',
                __('The map service rejected this API key. It may be invalid, expired, or revoked.'),
            );
        }

        if ($error->status === 429) {
            return new BusinessRuleViolation(
                'map_service.rate_limited',
                __('Too many requests to the map service. Wait a minute and try again.'),
            );
        }

        if ($error->status === null) {
            return new BusinessRuleViolation(
                'map_service.unreachable',
                __('The map service could not be reached or timed out. Check that it is running and try again.'),
            );
        }

        if ($error->status >= 500) {
            return new BusinessRuleViolation(
                'map_service.unavailable',
                __('The map service is temporarily unavailable (HTTP :status). Try again shortly.', ['status' => $error->status]),
            );
        }

        return new BusinessRuleViolation(
            'map_service.check_failed',
            __('The map service could not verify this API key (HTTP :status).', ['status' => $error->status]),
        );
    }

    private function readinessMessage(MapKeyInspectionData $inspection): string
    {
        return match ($inspection->visitorStatus) {
            'ready' => __('Key accepted. Visitor map is ready.'),
            'origin_mismatch' => __('Key accepted and a published map was found, but this site (:origin) is not in the key’s allowed embed sites.', ['origin' => $inspection->expectedOrigin ?? '']),
            'no_origins' => __('Key accepted and a published map was found, but the key has no allowed embed sites configured.'),
            'draft_only' => __('Key accepted. A draft map exists for this mall, but no map is published yet.'),
            'missing_maps_read' => __('Key accepted, but it does not have maps:read so visitors cannot view the indoor map.'),
            default => __('Key accepted. No published map is available for this mall.'),
        };
    }

    private function recordFailedCheckIfUnchanged(Mall $mall, int $snapshotVersion, string $code, string $message): void
    {
        DB::transaction(function () use ($mall, $snapshotVersion, $code, $message): void {
            Mall::query()->whereKey($mall->getKey())->lockForUpdate()->firstOrFail();

            $latest = MallMapServiceConnection::query()
                ->where('mall_id', $mall->getKey())
                ->first();

            if ($latest === null || $latest->version !== $snapshotVersion || ! $latest->isConnected()) {
                return;
            }

            $status = match ($code) {
                'map_service.invalid_key' => 'invalid_key',
                'map_service.unreachable', 'map_service.unavailable', 'map_service.rate_limited' => 'unreachable',
                'map_service.wrong_mall', 'map_service.missing_mall_binding' => 'wrong_mall',
                default => 'failed',
            };

            $latest->forceFill([
                'last_check_status' => $status,
                'last_check_message' => mb_substr($message, 0, 255),
            ])->save();
        });
    }

    /**
     * Best-effort list of maps this mall's connected key can open in ISM Map
     * Viewer. Returns an empty list if disconnected, read-only, or offline.
     *
     * @return list<array{id: string, name: string, status: string, floor_codes: list<string>, is_shop_editor: bool}>
     */
    public function configurableMaps(User $actor, Mall $mall): array
    {
        $this->authorize($actor, $mall);

        if ($this->credentials->serviceUrl() === null) {
            return [];
        }

        $resolved = $this->credentials->resolveForSync($mall->getKey());
        if (! $resolved->hasKey()) {
            return [];
        }

        try {
            $raw = $this->maps->inspectKey((string) $resolved->key, $mall->slug);
        } catch (MapServiceUnavailable) {
            return [];
        }

        if (! ($raw['can_configure_viewer'] ?? false) || ! is_array($raw['configurable_maps'] ?? null)) {
            return [];
        }

        $maps = [];
        foreach ($raw['configurable_maps'] as $item) {
            if (! is_array($item) || ! is_string($item['id'] ?? null) || ! is_string($item['name'] ?? null)) {
                continue;
            }
            $maps[] = [
                'id' => $item['id'],
                'name' => $item['name'],
                'status' => is_string($item['status'] ?? null) ? $item['status'] : 'draft',
                'floor_codes' => is_array($item['floor_codes'] ?? null) ? array_values(array_filter($item['floor_codes'], 'is_string')) : [],
                'is_shop_editor' => (bool) ($item['is_shop_editor'] ?? false),
            ];
        }

        return $maps;
    }

    /**
     * Request a short-lived signed ISM Map Viewer launch URL for this mall.
     * Enforces mall-admin authorization and verifies the returned URL points
     * strictly to the configured MAP_SERVICE_URL origin.
     *
     * @return array{url: string, map_id: string, map_name: string, status: string}
     */
    public function createViewerLaunchUrl(
        User $actor,
        Mall $mall,
        ?string $mapId = null,
        ?string $returnUrl = null,
    ): array {
        $this->authorize($actor, $mall);

        $serviceUrl = $this->credentials->serviceUrl();
        if ($serviceUrl === null) {
            throw new BusinessRuleViolation(
                'map_service.url_not_configured',
                __('The map service address (MAP_SERVICE_URL) is not configured on this server.'),
            );
        }

        try {
            $link = $this->maps->viewerLink($mall->getKey(), $mall->slug, $mapId, $returnUrl);
        } catch (MapServiceUnavailable $error) {
            throw $this->translateViewerFailure($error, $mall);
        }

        $launchUrl = is_string($link['url'] ?? null) ? $link['url'] : '';
        $trustedOrigin = $this->credentials->normalizeOrigin($serviceUrl);
        $launchOrigin = $this->credentials->normalizeOrigin($launchUrl);

        if ($launchUrl === '' || $trustedOrigin === null || $launchOrigin !== $trustedOrigin) {
            throw new BusinessRuleViolation(
                'map_service.invalid_viewer_url',
                __('The map service returned an invalid viewer link.'),
            );
        }

        $result = [
            'url' => $launchUrl,
            'map_id' => (string) ($link['map_id'] ?? ''),
            'map_name' => (string) ($link['map_name'] ?? ''),
            'status' => (string) ($link['status'] ?? ''),
        ];

        $this->audit->record(
            'map_service.viewer_opened',
            $mall,
            [
                'map_id' => $result['map_id'],
                'map_name' => $result['map_name'],
            ],
            $mall->getKey(),
        );

        return $result;
    }

    /**
     * Rename a map owned/configurable by this mall in the map service, keeping
     * the cached mall connection metadata synchronized.
     *
     * @return array{id: string, name: string, old_name: ?string, status: string}
     */
    public function renameMap(User $actor, Mall $mall, string $mapId, string $name): array
    {
        $this->authorize($actor, $mall);

        $mapId = trim($mapId);
        $name = trim($name);
        if ($mapId === '') {
            throw new BusinessRuleViolation('map_service.no_map', __('Choose a map to rename.'));
        }
        if ($name === '') {
            throw new BusinessRuleViolation('map_service.invalid_map_name', __('Enter a name for the map.'));
        }
        if (mb_strlen($name) > 120) {
            throw new BusinessRuleViolation('map_service.invalid_map_name', __('Map names may be at most 120 characters.'));
        }

        if ($this->credentials->serviceUrl() === null) {
            throw new BusinessRuleViolation(
                'map_service.url_not_configured',
                __('The map service address (MAP_SERVICE_URL) is not configured on this server.'),
            );
        }

        try {
            $updated = $this->maps->renameMap($mall->getKey(), $mapId, $name);
        } catch (MapServiceUnavailable $error) {
            if ($error->status === 422) {
                throw new BusinessRuleViolation('map_service.invalid_map_name', $error->getMessage());
            }

            throw $this->translateViewerFailure($error, $mall);
        }

        $updatedName = is_string($updated['name'] ?? null) && trim($updated['name']) !== ''
            ? trim($updated['name'])
            : $name;
        $status = is_string($updated['status'] ?? null) ? $updated['status'] : '';
        $oldName = null;

        $targetConnection = DB::transaction(function () use ($mall, $mapId, $updatedName, $status, &$oldName): ?MallMapServiceConnection {
            Mall::query()->whereKey($mall->getKey())->lockForUpdate()->firstOrFail();

            $connection = MallMapServiceConnection::query()
                ->where('mall_id', $mall->getKey())
                ->first();

            if ($connection === null || ! $connection->isConnected()) {
                return null;
            }

            $maps = is_array($connection->accessible_maps) ? $connection->accessible_maps : [];
            foreach ($maps as $idx => $item) {
                if (is_array($item) && ($item['id'] ?? null) === $mapId) {
                    $oldName = is_string($item['name'] ?? null) ? $item['name'] : null;
                    $maps[$idx]['name'] = $updatedName;
                    break;
                }
            }

            $attributes = ['accessible_maps' => $maps];
            if ($status === 'published' || ($oldName !== null && $connection->published_map_name === $oldName)) {
                $attributes['published_map_name'] = $updatedName;
            }
            $connection->forceFill($attributes)->save();

            return $connection;
        });

        $this->audit->record(
            'map_service.map_renamed',
            $targetConnection ?? $mall,
            [
                'map_id' => $mapId,
                'old_name' => $oldName,
                'new_name' => $updatedName,
            ],
            $mall->getKey(),
        );

        return [
            'id' => $mapId,
            'name' => $updatedName,
            'old_name' => $oldName,
            'status' => $status,
        ];
    }

    private function translateViewerFailure(MapServiceUnavailable $error, Mall $mall): BusinessRuleViolation
    {
        return match ($error->reason) {
            'disconnected' => new BusinessRuleViolation(
                'map_service.disconnected',
                __('The map service is disconnected for :mall. Connect a mall API key with editor access first.', ['mall' => $mall->name]),
            ),
            'no_mall_key' => new BusinessRuleViolation(
                'map_service.no_mall_key',
                __('Connect this mall’s own map service API key (bound to :mall with editor or sync permissions) before opening the 3D Map Viewer.', ['mall' => $mall->name]),
            ),
            'no_mall' => new BusinessRuleViolation(
                'map_service.missing_mall_binding',
                __('This API key is not bound to :mall in the map service. Set its Smart Mall mall ID on the map service API keys page first.', ['mall' => $mall->name]),
            ),
            'missing_ability' => new BusinessRuleViolation(
                'map_service.viewer_missing_ability',
                __('This API key is view-only and cannot configure maps in the 3D Map Viewer. Grant editor or sync permissions on the map service API keys page.', []),
            ),
            'not_editor' => new BusinessRuleViolation(
                'map_service.not_editor',
                __('Another mall is designated as the editor for this map in the map service.'),
            ),
            'no_map' => new BusinessRuleViolation(
                'map_service.no_map',
                __('No map granted to this mall’s API key was found in the map service.'),
            ),
            default => $this->translateGatewayFailure($error),
        };
    }

    private function authorize(User $actor, Mall $mall): void
    {
        Gate::forUser($actor)->authorize(Ability::AdministerMall->value, $mall);
    }
}
