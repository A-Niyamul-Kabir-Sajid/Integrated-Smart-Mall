<?php

namespace App\Modules\MapsNavigation\Adapters;

use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Calls the map service's /api/v1 with the key from MAP_SERVICE_KEY, or with
 * a mall's own key from MAP_SERVICE_KEYS (forMall()). Shop calls use only the
 * mall's own key; its abilities on the map service decide what it may do.
 */
class HttpMapServiceGateway implements MapServiceGateway
{
    /**
     * @param  array{url?: string|null, key?: string|null, timeout?: int, mall_keys?: array<string, string>}  $config  config('services.map_service')
     */
    public function __construct(private array $config) {}

    public function forMall(string $mallId): MapServiceGateway
    {
        return new self(['key' => $this->config['mall_keys'][$mallId] ?? $this->config['key'] ?? null] + $this->config);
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

    public function embedLink(string $mallSlug, array $options = []): array
    {
        $body = array_filter([
            'mall_ref' => $mallSlug,
            'from' => $options['from'] ?? null,
            'to' => array_values($options['to'] ?? []),
            'step_free' => (bool) ($options['step_free'] ?? false),
            'cost' => $options['cost'] ?? null,
            'lang' => $options['lang'] ?? null,
        ], fn ($value): bool => $value !== null && $value !== []);

        return $this->send('post', '/api/v1/embed-links', $body)['data'] ?? [];
    }

    public function hasMallKey(string $mallId): bool
    {
        return filled($this->config['mall_keys'][$mallId] ?? null);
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
     * The mall's own key: shops are never sent with another mall's key or with MAP_SERVICE_KEY.
     */
    private function mallKey(string $mallId): string
    {
        if (! $this->hasMallKey($mallId)) {
            throw new MapServiceUnavailable("Mall {$mallId} has no map service key of its own: add mall-id=key to MAP_SERVICE_KEYS in .env, with a key that has shops:sync.");
        }

        return (string) $this->config['mall_keys'][$mallId];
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
     * @param  string|null  $key  a mall's own key, for shop calls
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = [], ?string $key = null): array
    {
        try {
            $response = $this->client($key)->{$method}($path, $data);
        } catch (ConnectionException) {
            throw new MapServiceUnavailable("The map service at {$this->config['url']} is not reachable. Is it running?");
        }

        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $reason = $response->json('reason');

        throw new MapServiceUnavailable($this->explain($response), $response->status(), is_string($reason) ? $reason : null);
    }

    private function client(?string $key = null): PendingRequest
    {
        $key ??= $this->config['key'] ?? null;

        if (empty($this->config['url']) || empty($key)) {
            throw new MapServiceUnavailable('The map service is not configured: set MAP_SERVICE_URL and MAP_SERVICE_KEY in .env.');
        }

        return Http::baseUrl(rtrim((string) $this->config['url'], '/'))
            ->withToken((string) $key)
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 10))
            ->retry(2, 200, fn (\Throwable $error): bool => $error instanceof ConnectionException, throw: false);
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
