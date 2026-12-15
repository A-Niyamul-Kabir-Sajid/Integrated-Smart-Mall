<?php

namespace App\Modules\MapsNavigation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Exceptions\VisitorLocationRefused;
use App\Modules\MapsNavigation\Services\MapFloorVisibilityService;
use App\Modules\MapsNavigation\Services\MapServiceCredentialResolver;
use App\Modules\MapsNavigation\Services\VisitorLocationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * The visitor's indoor map of a mall (ISM-64): the map service's embedded
 * map in an iframe, opened from a signed link this server asks for with the
 * mall's API key (its own from MAP_SERVICE_KEYS, else MAP_SERVICE_KEY). A
 * scanned QR code lands on qr(), which starts the map where the code hangs
 * and keeps that code as the visitor's place (ISM-205). Without a start in
 * the address, the map starts at the place the visitor set.
 */
class MallMapController extends Controller
{
    private const PLACE = '/^(checkpoint|node|unit|shop|facility|facility-type|facility-id|point):[^\x00-\x1F]{1,190}$/u';

    public function __construct(
        private MapServiceGateway $maps,
        private MapFloorVisibilityService $floorVisibility,
        private MapServiceCredentialResolver $credentials,
        private VisitorLocationService $locations,
    ) {}

    public function show(Request $request, Mall $publicMall): Response
    {
        $from = $this->place($request->query('from'));
        $to = $this->place($request->query('to'));
        $written = array_filter([$request->query('from'), $request->query('to')], fn ($value): bool => $value !== null && $value !== '');
        $notice = count($written) > count(array_filter([$from, $to])) ? __('That place is not on the map. Choose it from the list.') : null;
        $requestedMapId = is_string($request->query('map')) && trim($request->query('map')) !== '' ? trim($request->query('map')) : null;
        $fromMapId = is_string($request->query('from_map')) && trim($request->query('from_map')) !== '' ? trim($request->query('from_map')) : null;

        if ($requestedMapId !== null && $fromMapId !== null && $requestedMapId !== $fromMapId && ($from !== null || $to !== null)) {
            $notice = __('Connect two map feature is not implemented yet.');
        }

        // The place the visitor set by scanning is the start unless the address names one.
        $saved = $request->has('from') ? null : $this->locations->current($publicMall);
        if ($saved !== null) {
            return $this->page($publicMall, $saved['start'], $to, $request->boolean('step_free'), $notice, $saved['label'], $requestedMapId, fromSavedLocation: true);
        }

        return $this->page($publicMall, $from, $to, $request->boolean('step_free'), $notice, null, $requestedMapId);
    }

    public function qr(Mall $publicMall, string $slug): Response
    {
        try {
            $checkpoint = $this->maps->forMall($publicMall->getKey())->checkpoint($slug);
        } catch (MapServiceUnavailable $error) {
            return match ($error->reason) {
                'retired', 'not_on_map' => $this->page($publicMall, null, null, false, __('This QR code is no longer in use. Choose where you are on the map, or scan another code.')),
                'unknown' => abort(404),
                default => $this->unavailable($publicMall, $error),
            };
        }

        abort_unless(($checkpoint['mall_ref'] ?? null) === $publicMall->slug, 404);

        $checkpointMapId = is_string($checkpoint['map_id'] ?? null) && trim($checkpoint['map_id']) !== '' ? trim($checkpoint['map_id']) : null;
        $floorCode = is_string($checkpoint['floor_code'] ?? null) ? $checkpoint['floor_code'] : '';
        if ($floorCode !== '' && $this->floorVisibility->isFloorHidden($publicMall->getKey(), $floorCode, $checkpointMapId)) {
            return $this->page(
                $publicMall,
                null,
                null,
                false,
                __('That floor is currently unavailable on the visitor map. Choose another floor or location.'),
                null,
                $checkpointMapId,
            );
        }

        // Opening a code's address sets the visitor's place too; a code that cannot be kept still opens the map there.
        try {
            $this->locations->remember($publicMall, $checkpoint);
        } catch (VisitorLocationRefused) {
        }

        return $this->page($publicMall, (string) $checkpoint['start'], null, false, null, $checkpoint['label'] ?? null, $checkpointMapId);
    }

    private function page(Mall $mall, ?string $from, ?string $to, bool $stepFree, ?string $notice = null, ?string $startLabel = null, ?string $requestedMapId = null, bool $fromSavedLocation = false): Response
    {
        $publishedMaps = $this->publishedMapsFor($mall);
        $activeMapId = $this->resolveActiveMapId($publishedMaps, $mall->slug, $requestedMapId);
        $hiddenFloors = $this->floorVisibility->hiddenFloorCodes($mall->getKey(), $activeMapId);

        $embedOptions = [
            'from' => $from,
            'to' => $to === null ? [] : [$to],
            'step_free' => $stepFree,
            'lang' => app()->getLocale() === 'bn' ? 'bn' : 'en',
            'hidden_floors' => $hiddenFloors,
        ];
        if ($activeMapId !== null && $requestedMapId !== null) {
            $embedOptions['map_id'] = $activeMapId;
        }

        try {
            $link = $this->maps->forMall($mall->getKey())->embedLink($mall->slug, $embedOptions);
        } catch (MapServiceUnavailable $error) {
            if ($error->reason === 'unknown_place' && $fromSavedLocation) {
                // The QR code the visitor scanned is no longer on the map: forget it rather than keep failing.
                $this->locations->clear($mall);

                return $this->page($mall, null, $to, $stepFree, __('Your saved location is no longer on the map. Scan a QR code again to set it.'), null, $requestedMapId);
            }
            if ($error->reason === 'unknown_place') {
                return $this->page($mall, null, null, $stepFree, __('That place is not on the map. Choose it from the list.'), null, $requestedMapId);
            }

            return $this->unavailable($mall, $error, $from, $to, $hiddenFloors, $publishedMaps, $activeMapId);
        }

        if (! is_string($link['url'] ?? null) || ! str_starts_with($link['url'], 'http')) {
            return $this->unavailable($mall, new MapServiceUnavailable('The map service answered without an embed link.'), $from, $to, $hiddenFloors, $publishedMaps, $activeMapId);
        }

        $resolvedMapId = is_string($link['map_id'] ?? null) && $link['map_id'] !== '' ? $link['map_id'] : $activeMapId;

        return response()->view('customer.maps.show', [
            'mall' => $mall,
            'embedUrl' => $link['url'],
            'mapOrigin' => $this->origin($link['url']),
            'notice' => $notice,
            'startLabel' => $startLabel,
            // Links carry the start only when the address named it; a saved place comes from the session.
            'from' => $fromSavedLocation ? null : $from,
            'to' => $to,
            'hiddenFloors' => $hiddenFloors,
            'publishedMaps' => $publishedMaps,
            'activeMapId' => $resolvedMapId,
        ]);
    }

    /**
     * @param  list<string>  $hiddenFloors
     * @param  list<array{id: string, name: string, status: string, mall_ref: string|null, floor_codes: list<string>}>  $publishedMaps
     */
    private function unavailable(Mall $mall, MapServiceUnavailable $error, ?string $from = null, ?string $to = null, array $hiddenFloors = [], array $publishedMaps = [], ?string $activeMapId = null): Response
    {
        $noMap = $error->reason === 'no_map';
        $allHidden = $error->reason === 'all_floors_hidden';
        if (! $noMap && ! $allHidden && $error->reason !== 'disconnected') {
            Log::warning('The map service could not open the mall map.', ['mall' => $mall->slug, 'status' => $error->status, 'reason' => $error->reason, 'message' => $error->getMessage()]);
        }

        $notice = match (true) {
            $noMap => __('This mall has no indoor map yet.'),
            $allHidden => __('No floors are currently available on the visitor map.'),
            default => __('The map is not available right now. Please try again in a few minutes.'),
        };

        return response()->view('customer.maps.show', [
            'mall' => $mall,
            'embedUrl' => null,
            'mapOrigin' => null,
            'notice' => $notice,
            'startLabel' => null,
            'from' => $from,
            'to' => $to,
            'hiddenFloors' => $hiddenFloors,
            'publishedMaps' => $publishedMaps,
            'activeMapId' => $activeMapId,
        ], ($noMap || $allHidden) ? 404 : 503);
    }

    /**
     * Published maps cached on the mall's UI connection (zero extra HTTP calls).
     *
     * @return list<array{id: string, name: string, status: string, mall_ref: string|null, floor_codes: list<string>}>
     */
    private function publishedMapsFor(Mall $mall): array
    {
        $record = $this->credentials->connectionRecord($mall->getKey());
        if ($record === null || ! $record->isConnected() || ! is_array($record->accessible_maps)) {
            return [];
        }

        return array_values(array_filter(
            $record->accessible_maps,
            fn (mixed $map): bool => is_array($map) && ($map['status'] ?? null) === 'published' && is_string($map['id'] ?? null),
        ));
    }

    /**
     * @param  list<array{id: string, name: string, status: string, mall_ref: string|null, floor_codes: list<string>}>  $publishedMaps
     */
    private function resolveActiveMapId(array $publishedMaps, string $mallSlug, ?string $requestedMapId): ?string
    {
        if ($requestedMapId !== null) {
            foreach ($publishedMaps as $map) {
                if ($map['id'] === $requestedMapId) {
                    return $requestedMapId;
                }
            }
        }

        foreach ($publishedMaps as $map) {
            if (($map['mall_ref'] ?? null) === $mallSlug) {
                return $map['id'];
            }
        }

        return $publishedMaps[0]['id'] ?? $requestedMapId;
    }

    /**
     * A place written kind:value from the address, or null when it is missing or malformed.
     */
    private function place(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 200 && preg_match(self::PLACE, $value) === 1 ? $value : null;
    }

    private function origin(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? 'http').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
