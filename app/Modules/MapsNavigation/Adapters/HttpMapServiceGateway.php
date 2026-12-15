<?php

namespace App\Modules\MapsNavigation\Adapters;

use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Services\MapServiceCredentialResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Calls the map service's /api/v1 using credentials resolved live at request
 * time via MapServiceCredentialResolver (UI-saved per-mall key, explicit
 * disconnect, or legacy env fallback). Never caches credentials in memory and
 * never follows HTTP redirects that could forward a bearer key elsewhere.
 */
class HttpMapServiceGateway implements MapServiceGateway
{
    public function __construct(
        private MapServiceCredentialResolver $credentials,
        private ?string $scopedMallId = null,
    ) {}

    public function forMall(string $mallId): MapServiceGateway
    {
        return new self($this->credentials, $mallId);
    }

    public function inspectKey(string $apiKey, ?string $mallSlug = null): array
    {
        $query = $mallSlug !== null && $mallSlug !== '' ? ['mall_ref' => $mallSlug] : [];
        $answer = $this->send('get', '/api/v1/key', $query, $apiKey, retryOnConnectionError: false);

        return is_array($answer['data'] ?? null) ? $answer['data'] : [];
    }

    public function maps(): array
    {
        return $this->get('/api/v1/maps')['data'] ?? [];
    }

    public function package(string $mapId): array
    {
        return $this->get('/api/v1/maps/'.rawurlencode($mapId));
    }

    public function annotations(string $mapId, array $filters = []): array
    {
        $query = array_filter(array_intersect_key($filters, array_flip(['floor', 'unit_code', 'kind'])), fn ($value): bool => $value !== null && $value !== '');

        return $this->get('/api/v1/maps/'.rawurlencode($mapId).'/annotations', $query)['data'] ?? [];
    }

    public function mall(string $mallSlug): array
    {
        return $this->get('/api/v1/malls/'.rawurlencode($mallSlug))['data'] ?? [];
    }

    public function checkpoint(string $slug): array
    {
        return $this->get('/api/v1/checkpoints/'.rawurlencode($slug))['data'] ?? [];
    }

    public function route(string $mallSlug, string $from, array $to, bool $stepFree = false, string $cost = 'time'): array
    {
        return $this->send('post', '/api/v1/malls/'.rawurlencode($mallSlug).'/routes', [
            'from' => $from,
            'to' => array_values($to),
            'step_free' => $stepFree,
            'cost' => $cost,
        ])['data'] ?? [];
    }

    public function distances(string $mallSlug, string $from, array $to, bool $stepFree = false, array $hiddenFloors = []): array
    {
        // Asked while a visitor waits for an answer, so a map service that is down is reported at once, not retried.
        return $this->send('post', '/api/v1/malls/'.rawurlencode($mallSlug).'/distances', array_filter([
            'from' => $from,
            'to' => array_values($to),
            'step_free' => $stepFree,
            'hidden_floors' => array_values($hiddenFloors),
        ], fn ($value): bool => $value !== []), retryOnConnectionError: false)['data'] ?? [];
    }

    public function embedLink(string $mallSlug, array $options = []): array
    {
        $mapId = is_string($options['map_id'] ?? null) && trim($options['map_id']) !== '' ? trim($options['map_id']) : null;
        $body = array_filter([
            'mall_ref' => $mapId === null ? $mallSlug : null,
            'map_id' => $mapId,
            'from' => $options['from'] ?? null,
            'to' => array_values($options['to'] ?? []),
            'step_free' => (bool) ($options['step_free'] ?? false),
            'cost' => $options['cost'] ?? null,
            'lang' => $options['lang'] ?? null,
            'hidden_floors' => array_values($options['hidden_floors'] ?? []),
        ], fn ($value): bool => $value !== null && $value !== []);

        return $this->send('post', '/api/v1/embed-links', $body)['data'] ?? [];
    }

    public function viewerLink(string $mallId, ?string $mallSlug = null, ?string $mapId = null, ?string $returnUrl = null): array
    {
        $body = array_filter([
            'mall_ref' => $mallSlug,
            'map_id' => $mapId,
            'return_url' => $returnUrl,
        ], fn ($value): bool => is_string($value) && $value !== '');

        return $this->send('post', '/api/v1/viewer-links', $body, $this->mallKey($mallId), retryOnConnectionError: false)['data'] ?? [];
    }

    public function renameMap(string $mallId, string $mapId, string $name): array
    {
        return $this->send(
            'patch',
            '/api/v1/maps/'.rawurlencode($mapId),
            ['name' => $name],
            $this->mallKey($mallId),
            retryOnConnectionError: false,
        )['data'] ?? [];
    }

    public function hasMallKey(string $mallId): bool
    {
        return $this->credentials->hasSyncKey($mallId);
    }

    public function syncShop(string $mallId, string $shopId, array $details): array
    {
        $answer = $this->send('patch', '/api/v1/shops/'.rawurlencode($shopId), $details, $this->mallKey($mallId));

        return ['details' => (string) ($answer['details'] ?? ''), 'maps' => $answer['maps'] ?? []];
    }

    public function registerShop(string $mallId, string $shopId, array $details): array
    {
        return $this->registration($this->send('put', '/api/v1/shops/'.rawurlencode($shopId), $details, $this->mallKey($mallId)));
    }

    /**
     * The answer to a registration (D-033): what happened to the details and which maps it is on.
     *
     * @param  array<string, mixed>  $answer
     * @return array{details: string, maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}
     */
    private function registration(array $answer): array
    {
        return [
            'details' => (string) ($answer['details'] ?? ''),
            'maps' => array_values($answer['maps'] ?? []),
            'attached' => array_values($answer['attached'] ?? []),
            'skipped' => array_values($answer['skipped'] ?? []),
        ];
    }

    public function registerFacility(string $mallId, string $facilityId, array $details): array
    {
        return $this->registration($this->send('put', '/api/v1/facilities/'.rawurlencode($facilityId), $details, $this->mallKey($mallId)));
    }

    public function registerDisplay(string $mallId, string $displayId, array $content): array
    {
        return $this->registration($this->send('put', '/api/v1/displays/'.rawurlencode($displayId), $content, $this->mallKey($mallId)));
    }

    public function removeDisplay(string $mallId, string $displayId): void
    {
        $this->send('delete', '/api/v1/displays/'.rawurlencode($displayId), [], $this->mallKey($mallId));
    }

    public function attachShop(string $mallId, string $mapId, string $shopId, array $details): array
    {
        $answer = $this->send('put', '/api/v1/maps/'.rawurlencode($mapId).'/shops/'.rawurlencode($shopId), $details, $this->mallKey($mallId));

        return ['attached' => (bool) ($answer['attached'] ?? false), 'details' => (string) ($answer['details'] ?? ''), 'shop' => $answer['data'] ?? []];
    }

    public function detachShop(string $mallId, string $mapId, string $shopId): void
    {
        $this->send('delete', '/api/v1/maps/'.rawurlencode($mapId).'/shops/'.rawurlencode($shopId), [], $this->mallKey($mallId));
    }

    public function mapShops(string $mallId, string $mapId): array
    {
        $answer = $this->send('get', '/api/v1/maps/'.rawurlencode($mapId).'/shops', [], $this->mallKey($mallId));

        return ['shops' => $answer['data'] ?? [], 'editor_mall_id' => is_string($answer['editor_mall_id'] ?? null) ? $answer['editor_mall_id'] : null];
    }

    /**
     * The mall's own key: sync calls never use another mall's key or MAP_SERVICE_KEY.
     */
    private function mallKey(string $mallId): string
    {
        $resolved = $this->credentials->resolveForSync($mallId);

        if ($resolved->disconnected) {
            throw new MapServiceUnavailable("The map service is disconnected for mall {$mallId}.", null, 'disconnected');
        }

        if (! $resolved->hasKey()) {
            throw new MapServiceUnavailable(
                "Mall {$mallId} has no map service key of its own: connect one on the mall's Map service page or add mall-id=key to MAP_SERVICE_KEYS in .env, with a key that has shops:sync.",
                null,
                'no_mall_key',
            );
        }

        return (string) $resolved->key;
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query);
    }

    /**
     * @param  'get'|'post'|'put'|'patch'|'delete'  $method
     * @param  array<string, mixed>  $data
     * @param  string|null  $key  an explicit key (sync call or candidate verification)
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = [], ?string $key = null, bool $retryOnConnectionError = true): array
    {
        $baseUrl = $this->credentials->serviceUrl();

        try {
            $response = $this->client($key, $retryOnConnectionError)->{$method}($path, $data);
        } catch (ConnectionException) {
            throw new MapServiceUnavailable("The map service at {$baseUrl} is not reachable. Is it running?");
        }

        if ($response->redirect()) {
            throw new MapServiceUnavailable('The map service returned an unexpected redirect.', $response->status(), 'redirect_refused');
        }

        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $reason = $response->json('reason');

        throw new MapServiceUnavailable($this->explain($response), $response->status(), is_string($reason) ? $reason : null);
    }

    private function client(?string $key = null, bool $retryOnConnectionError = true): PendingRequest
    {
        $baseUrl = $this->credentials->serviceUrl();

        if ($key === null) {
            if ($this->scopedMallId !== null) {
                $resolved = $this->credentials->resolveForViewer($this->scopedMallId);

                if ($resolved->disconnected) {
                    throw new MapServiceUnavailable('The map service is disconnected for this mall.', null, 'disconnected');
                }

                $key = $resolved->key;
            } else {
                $key = $this->credentials->sharedKey();
            }
        }

        if ($baseUrl === null || empty($key)) {
            throw new MapServiceUnavailable('The map service is not configured: set MAP_SERVICE_URL and MAP_SERVICE_KEY in .env.');
        }

        $request = Http::baseUrl($baseUrl)
            ->withoutRedirecting()
            ->withToken((string) $key)
            ->acceptJson()
            ->timeout($this->credentials->timeout());

        if ($retryOnConnectionError) {
            $request = $request->retry(2, 200, fn (\Throwable $error): bool => $error instanceof ConnectionException, throw: false);
        }

        return $request;
    }

    private function explain(Response $response): string
    {
        $detail = $response->json('message');

        return match ($response->status()) {
            401 => 'The map service refused the API key (unknown, revoked or expired). Create a new key on its API keys page.',
            403 => 'The API key lacks permission for this request'.($detail ? ": {$detail}" : '.'),
            404, 409, 410, 422 => $detail ? (string) $detail : 'The map service has no published map with that id.',
            429 => 'Too many requests to the map service; try again in a minute.',
            default => "The map service answered HTTP {$response->status()}".($detail ? ": {$detail}" : '.'),
        };
    }
}
