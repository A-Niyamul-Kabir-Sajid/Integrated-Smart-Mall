<?php

namespace App\Modules\MapsNavigation\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Contracts\MapContentSource;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\SharedPlatform\Enums\Ability;
use App\Modules\SharedPlatform\Services\AuditLogger;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Gate;

/**
 * Pushes a mall's existing shops, facilities, and map ads/signs to the separate
 * map service on demand from the mall administration UI.
 *
 * Mirrors `maps:register` using the mall's resolved per-mall API key, and when
 * a granted map has no designated shop editor yet, claims editor ownership via
 * `attachShop` so newly connected maps receive the mall's directory right away.
 */
class MapContentSyncService
{
    public function __construct(
        private MapServiceGateway $maps,
        private DirectoryLookup $directory,
        private MapServiceCredentialResolver $credentials,
        private AuditLogger $audit,
        private Container $container,
    ) {}

    /**
     * @return array{
     *     shops_synced: int,
     *     facilities_synced: int,
     *     displays_synced: int,
     *     skipped_abilities: list<string>,
     *     no_editor_maps: bool,
     *     message: string
     * }
     */
    public function syncMallContent(User $actor, Mall $mall): array
    {
        Gate::forUser($actor)->authorize(Ability::AdministerMall->value, $mall);

        if (! app()->runningUnitTests()) {
            @set_time_limit(120);
        }

        $mallId = $mall->getKey();

        return $this->credentials->withLiveRecordCache($mallId, function () use ($mall, $mallId): array {
            if (! $this->maps->hasMallKey($mallId)) {
                if ($this->credentials->resolveForSync($mallId)->disconnected) {
                    throw new BusinessRuleViolation(
                        'map_service.disconnected',
                        __('The map service is disconnected for this mall. Reconnect an API key first.'),
                    );
                }

                throw new BusinessRuleViolation(
                    'map_service.no_mall_key',
                    __('Connect this mall’s own map service API key before pushing shops and facilities to the map.'),
                );
            }

            $shopsSynced = 0;
            $facilitiesSynced = 0;
            $displaysSynced = 0;
            $skippedAbilities = [];
            $anyAttachedOrPresent = false;
            $anySent = false;

            $activeShops = [];
            foreach ($this->directory->mapDetailsForMall($mallId) as $shopId => $details) {
                if (! $details['active']) {
                    continue;
                }
                unset($details['mall_id'], $details['active']);
                $activeShops[$shopId] = $details;
            }

            // If a connected map has no designated editor yet, attach the first shop to claim
            // editor ownership (map-service refuses with 403 not_editor if another mall owns it).
            $shopsMissingAbility = false;
            if ($activeShops !== []) {
                $firstShopId = array_key_first($activeShops);
                $firstShopDetails = $activeShops[$firstShopId];
                $connection = $this->credentials->connectionRecord($mallId);
                $accessibleMaps = $connection?->isConnected() && is_array($connection->accessible_maps)
                    ? $connection->accessible_maps
                    : [];

                foreach ($accessibleMaps as $remoteMap) {
                    if (! is_array($remoteMap) || empty($remoteMap['id'])) {
                        continue;
                    }
                    if (($remoteMap['can_configure'] ?? false) !== true || ($remoteMap['is_shop_editor'] ?? false) === true) {
                        continue;
                    }
                    try {
                        $this->maps->attachShop($mallId, (string) $remoteMap['id'], (string) $firstShopId, $firstShopDetails);
                    } catch (MapServiceUnavailable $error) {
                        if ($error->reason === 'missing_ability') {
                            $shopsMissingAbility = true;
                            $skippedAbilities[] = 'shops:sync';
                            break;
                        }
                        if ($error->reason === 'not_editor' || $error->reason === 'no_map') {
                            continue;
                        }

                        throw new BusinessRuleViolation('map_service.sync_failed', $error->getMessage());
                    }
                }
            }

            // 1. Sync active shops
            if (! $shopsMissingAbility) {
                foreach ($activeShops as $shopId => $details) {
                    try {
                        $answer = $this->maps->registerShop($mallId, (string) $shopId, $details);
                        $shopsSynced++;
                        $anySent = true;
                        if (($answer['maps'] ?? []) !== [] || ($answer['attached'] ?? []) !== []) {
                            $anyAttachedOrPresent = true;
                        }
                    } catch (MapServiceUnavailable $error) {
                        if ($error->reason === 'missing_ability') {
                            $skippedAbilities[] = 'shops:sync';
                            break;
                        }
                        if ($error->status === 422) {
                            continue;
                        }

                        throw new BusinessRuleViolation('map_service.sync_failed', $error->getMessage());
                    }
                }
            }

            // 2. Sync non-archived facilities (batch-loaded in 2 queries instead of 2*N)
            foreach ($this->directory->facilityMapDetailsForMall($mallId) as $facilityId => $details) {
                unset($details['mall_id']);

                try {
                    $answer = $this->maps->registerFacility($mallId, (string) $facilityId, $details);
                    $facilitiesSynced++;
                    $anySent = true;
                    if (($answer['maps'] ?? []) !== [] || ($answer['attached'] ?? []) !== []) {
                        $anyAttachedOrPresent = true;
                    }
                } catch (MapServiceUnavailable $error) {
                    if ($error->reason === 'missing_ability') {
                        $skippedAbilities[] = 'facilities:sync';
                        break;
                    }
                    if ($error->status === 422) {
                        continue;
                    }

                    throw new BusinessRuleViolation('map_service.sync_failed', $error->getMessage());
                }
            }

            // 3. Sync active ads and signs (MapContentSource)
            foreach ($this->container->tagged(MapContentSource::TAG) as $source) {
                if (! $source instanceof MapContentSource) {
                    continue;
                }
                foreach ($source->registrableIds($mallId) as $recordId) {
                    try {
                        $registered = $source->register($mallId, $recordId);
                        if ($registered !== null) {
                            $displaysSynced++;
                            $anySent = true;
                            $answer = $registered['answer'];
                            if (($answer['maps'] ?? []) !== [] || ($answer['attached'] ?? []) !== []) {
                                $anyAttachedOrPresent = true;
                            }
                        }
                    } catch (MapServiceUnavailable $error) {
                        if ($error->reason === 'missing_ability') {
                            $skippedAbilities[] = $source->kind().':sync';
                            break;
                        }
                        if ($error->status === 422 || $error->status === 409) {
                            continue;
                        }

                        throw new BusinessRuleViolation('map_service.sync_failed', $error->getMessage());
                    }
                }
            }

            $skippedAbilities = array_values(array_unique($skippedAbilities));
            $noEditorMaps = $anySent && ! $anyAttachedOrPresent;

            $this->audit->record('map_service.content_synced', $mall, [
                'shops_synced' => $shopsSynced,
                'facilities_synced' => $facilitiesSynced,
                'displays_synced' => $displaysSynced,
                'skipped_abilities' => $skippedAbilities,
                'no_editor_maps' => $noEditorMaps,
            ], $mallId);

            $parts = [];
            if ($shopsSynced > 0) {
                $parts[] = trans_choice(':count shop|:count shops', $shopsSynced, ['count' => $shopsSynced]);
            }
            if ($facilitiesSynced > 0) {
                $parts[] = trans_choice(':count facility|:count facilities', $facilitiesSynced, ['count' => $facilitiesSynced]);
            }
            if ($displaysSynced > 0) {
                $parts[] = trans_choice(':count ad/sign|:count ads/signs', $displaysSynced, ['count' => $displaysSynced]);
            }

            if ($parts !== []) {
                $message = __('Pushed :items to the map service.', ['items' => implode(', ', $parts)]);
            } elseif ($skippedAbilities !== []) {
                $message = __('Nothing pushed: this API key does not have :abilities permission.', ['abilities' => implode(', ', $skippedAbilities)]);
            } else {
                $message = __('No active shops, facilities, or ads to push for this mall yet.');
            }

            if ($noEditorMaps) {
                $message .= ' '.__('Note: no map currently lists this mall as its shop editor yet — check Shop editor mall ID on the map service’s Maps page.');
            } elseif ($parts !== [] && $skippedAbilities !== []) {
                $message .= ' '.__('Skipped without permission: :abilities.', ['abilities' => implode(', ', $skippedAbilities)]);
            }

            return [
                'shops_synced' => $shopsSynced,
                'facilities_synced' => $facilitiesSynced,
                'displays_synced' => $displaysSynced,
                'skipped_abilities' => $skippedAbilities,
                'no_editor_maps' => $noEditorMaps,
                'message' => $message,
            ];
        });
    }
}
