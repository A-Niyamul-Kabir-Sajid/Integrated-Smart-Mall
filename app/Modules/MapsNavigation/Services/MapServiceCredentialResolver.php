<?php

namespace App\Modules\MapsNavigation\Services;

use App\Modules\MapsNavigation\DTOs\ResolvedMapCredentialData;
use App\Modules\MapsNavigation\Enums\MapCredentialSource;
use App\Modules\MapsNavigation\Models\MallMapServiceConnection;

/**
 * Single source of truth for resolving a mall's map-service API credential at
 * operation time. Reads live database state and configuration on every call so
 * key connections, replacements and disconnects take effect on the next map
 * request and the next queued sync attempt without restarting workers or
 * clearing config.
 *
 * Precedence for a mall:
 * 1. Saved UI connection (status = connected) overrides env keys.
 * 2. Explicit UI disconnect (status = disconnected) disables the connection
 *    completely for that mall, including legacy per-mall and shared fallbacks.
 * 3. No UI row: preserves legacy env behaviour (MAP_SERVICE_KEYS[mall_id],
 *    and MAP_SERVICE_KEY for visitor viewing only — never for sync).
 */
class MapServiceCredentialResolver
{
    /** @var array<string, MallMapServiceConnection|null> */
    private array $scopedRecordCache = [];

    public function serviceUrl(): ?string
    {
        $url = trim((string) config('services.map_service.url', ''));

        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }

        return rtrim($url, '/');
    }

    public function timeout(): int
    {
        return max(1, (int) config('services.map_service.timeout', 10));
    }

    public function sharedKey(): ?string
    {
        $key = trim((string) config('services.map_service.key', ''));

        return $key !== '' ? $key : null;
    }

    public function envMallKey(string $mallId): ?string
    {
        $mallKeys = config('services.map_service.mall_keys', []);

        if (! is_array($mallKeys)) {
            return null;
        }

        $key = trim((string) ($mallKeys[$mallId] ?? ''));

        return $key !== '' ? $key : null;
    }

    public function connectionRecord(string $mallId): ?MallMapServiceConnection
    {
        if (array_key_exists($mallId, $this->scopedRecordCache)) {
            return $this->scopedRecordCache[$mallId];
        }

        return MallMapServiceConnection::query()
            ->where('mall_id', $mallId)
            ->first();
    }

    /**
     * Reuse one live database lookup of $mallId's connection strictly for the
     * duration of a single batch sync operation, then clear it immediately.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withLiveRecordCache(string $mallId, callable $callback): mixed
    {
        $this->scopedRecordCache[$mallId] = MallMapServiceConnection::query()
            ->where('mall_id', $mallId)
            ->first();

        try {
            return $callback();
        } finally {
            unset($this->scopedRecordCache[$mallId]);
        }
    }

    /**
     * Resolve the credential used for visitor-facing reads (embed links, QR
     * checkpoints, routes) for one mall.
     */
    public function resolveForViewer(string $mallId): ResolvedMapCredentialData
    {
        $record = $this->connectionRecord($mallId);

        if ($record !== null) {
            if ($record->isDisconnected()) {
                return new ResolvedMapCredentialData(
                    source: MapCredentialSource::Disconnected,
                    key: null,
                    canSync: false,
                    disconnected: true,
                );
            }

            if ($record->isConnected()) {
                return new ResolvedMapCredentialData(
                    source: MapCredentialSource::Database,
                    key: (string) $record->api_key_encrypted,
                    canSync: true,
                    disconnected: false,
                );
            }

            return new ResolvedMapCredentialData(
                source: MapCredentialSource::None,
                key: null,
                canSync: false,
                disconnected: false,
            );
        }

        $envMallKey = $this->envMallKey($mallId);
        if ($envMallKey !== null) {
            return new ResolvedMapCredentialData(
                source: MapCredentialSource::EnvironmentMall,
                key: $envMallKey,
                canSync: true,
                disconnected: false,
            );
        }

        $sharedKey = $this->sharedKey();
        if ($sharedKey !== null) {
            return new ResolvedMapCredentialData(
                source: MapCredentialSource::EnvironmentShared,
                key: $sharedKey,
                canSync: false,
                disconnected: false,
            );
        }

        return new ResolvedMapCredentialData(
            source: MapCredentialSource::None,
            key: null,
            canSync: false,
            disconnected: false,
        );
    }

    /**
     * Resolve the credential used for mall-owned sync operations (shops,
     * facilities, displays). The shared fallback key never acquires authority
     * to sync mall-owned content.
     */
    public function resolveForSync(string $mallId): ResolvedMapCredentialData
    {
        $record = $this->connectionRecord($mallId);

        if ($record !== null) {
            if ($record->isDisconnected()) {
                return new ResolvedMapCredentialData(
                    source: MapCredentialSource::Disconnected,
                    key: null,
                    canSync: false,
                    disconnected: true,
                );
            }

            if ($record->isConnected()) {
                return new ResolvedMapCredentialData(
                    source: MapCredentialSource::Database,
                    key: (string) $record->api_key_encrypted,
                    canSync: true,
                    disconnected: false,
                );
            }

            return new ResolvedMapCredentialData(
                source: MapCredentialSource::None,
                key: null,
                canSync: false,
                disconnected: false,
            );
        }

        $envMallKey = $this->envMallKey($mallId);
        if ($envMallKey !== null) {
            return new ResolvedMapCredentialData(
                source: MapCredentialSource::EnvironmentMall,
                key: $envMallKey,
                canSync: true,
                disconnected: false,
            );
        }

        return new ResolvedMapCredentialData(
            source: MapCredentialSource::None,
            key: null,
            canSync: false,
            disconnected: false,
        );
    }

    public function hasSyncKey(string $mallId): bool
    {
        return $this->resolveForSync($mallId)->hasKey();
    }

    /**
     * Safe display identifier: reveals at most the map service's public prefix
     * (never the secret portion of the key).
     */
    public function maskKey(string $plainKey, ?string $remotePrefix = null): string
    {
        $prefix = trim((string) $remotePrefix);

        if ($prefix !== '' && strlen($prefix) <= 16) {
            return $prefix.'••••';
        }

        if (str_starts_with($plainKey, 'ism_') && strlen($plainKey) >= 12) {
            return substr($plainKey, 0, 12).'••••';
        }

        return substr($plainKey, 0, min(4, strlen($plainKey))).'••••';
    }

    public function normalizeOrigin(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $isDefaultPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);

        return $scheme.'://'.$host.($port !== null && ! $isDefaultPort ? ':'.$port : '');
    }
}
