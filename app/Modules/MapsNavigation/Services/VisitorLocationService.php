<?php

namespace App\Modules\MapsNavigation\Services;

use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Exceptions\VisitorLocationRefused;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Carbon;

/**
 * Where a visitor said they are in a mall (ISM-205): the QR code they last
 * scanned there, kept in their session, one per mall. It is set only after
 * the map service resolves the code to this mall's published map, so the
 * browser never supplies coordinates or graph nodes. It is not live
 * tracking: the place stays the same until the visitor scans again or
 * clears it, and a refused scan leaves the previous place as it was.
 */
class VisitorLocationService
{
    private const SESSION_KEY = 'maps.visitor_location';

    private const SCANNED_ADDRESS = '#/malls/([a-z0-9][a-z0-9-]*)/map/qr/([a-z0-9]{1,24})/?$#';

    private const BARE_SLUG = '/^[a-z0-9]{1,24}$/';

    public function __construct(
        private MapServiceGateway $maps,
        private MapFloorVisibilityService $floorVisibility,
        private Session $session,
    ) {}

    /**
     * The place the visitor set in this mall, or null.
     *
     * @return array{slug: string, checkpoint_code: string, label: string, floor_code: string, start: string, map_id: string|null, set_at: string}|null
     */
    public function current(Mall $mall): ?array
    {
        $location = $this->session->get(self::SESSION_KEY.'.'.$mall->getKey());

        return is_array($location) && is_string($location['start'] ?? null) ? $location : null;
    }

    /**
     * Sets the place from the text of a scanned QR code: the code's address
     * (…/malls/{mall}/map/qr/{slug}) or its slug alone.
     *
     * @return array{slug: string, checkpoint_code: string, label: string, floor_code: string, start: string, map_id: string|null, set_at: string}
     *
     * @throws VisitorLocationRefused the place is left unchanged
     */
    public function setFromScan(Mall $mall, string $scanned): array
    {
        $slug = $this->slugFromScan($mall, $scanned);

        try {
            $checkpoint = $this->maps->forMall($mall->getKey())->checkpoint($slug);
        } catch (MapServiceUnavailable $error) {
            throw match ($error->reason) {
                'unknown' => new VisitorLocationRefused('unknown', __('This QR code is not known. Scan a Smart Mall location sign.')),
                'retired', 'not_on_map' => new VisitorLocationRefused('retired', __('This QR code is no longer in use. Scan another location sign.')),
                'no_map' => new VisitorLocationRefused('no_map', __('This mall has no indoor map yet.')),
                default => new VisitorLocationRefused('unavailable', __('The map is not available right now. Please try again in a few minutes.'), 503),
            };
        }

        return $this->remember($mall, $checkpoint);
    }

    /**
     * Keeps a checkpoint the map service resolved as the visitor's place,
     * after checking it belongs to this mall and its floor is shown.
     *
     * @param  array<string, mixed>  $checkpoint  the map service's answer for a scanned code
     * @return array{slug: string, checkpoint_code: string, label: string, floor_code: string, start: string, map_id: string|null, set_at: string}
     *
     * @throws VisitorLocationRefused the place is left unchanged
     */
    public function remember(Mall $mall, array $checkpoint): array
    {
        $start = $checkpoint['start'] ?? null;
        if (($checkpoint['mall_ref'] ?? null) !== $mall->slug || ! is_string($start) || ! str_starts_with($start, 'checkpoint:')) {
            throw new VisitorLocationRefused('other_mall', __('This QR code belongs to another mall.'));
        }
        $mapId = is_string($checkpoint['map_id'] ?? null) && $checkpoint['map_id'] !== '' ? $checkpoint['map_id'] : null;
        $floorCode = is_string($checkpoint['floor_code'] ?? null) ? $checkpoint['floor_code'] : '';
        if ($floorCode !== '' && $this->floorVisibility->isFloorHidden($mall->getKey(), $floorCode, $mapId)) {
            throw new VisitorLocationRefused('floor_hidden', __('That floor is currently unavailable on the visitor map. Choose another floor or location.'));
        }

        $code = (string) ($checkpoint['checkpoint_code'] ?? '');
        $location = [
            'slug' => substr($start, strlen('checkpoint:')),
            'checkpoint_code' => $code,
            'label' => is_string($checkpoint['label'] ?? null) && trim($checkpoint['label']) !== '' ? trim($checkpoint['label']) : __('QR code :code', ['code' => $code]),
            'floor_code' => $floorCode,
            'start' => $start,
            'map_id' => $mapId,
            'set_at' => Carbon::now()->toIso8601String(),
        ];
        $this->session->put(self::SESSION_KEY.'.'.$mall->getKey(), $location);

        return $location;
    }

    public function clear(Mall $mall): void
    {
        $this->session->forget(self::SESSION_KEY.'.'.$mall->getKey());
    }

    /**
     * What the visitor's pages show: the place, its floor, when it was set
     * and a link to the map starting there.
     *
     * @param  array{slug: string, checkpoint_code: string, label: string, floor_code: string, start: string, map_id: string|null, set_at: string}|null  $location
     * @return array{label: string, text: string, checkpoint_code: string, floor_code: string, start: string, set_at: string, set_at_label: string, map_url: string}|null
     */
    public function present(Mall $mall, ?array $location): ?array
    {
        if ($location === null) {
            return null;
        }
        // Shown in the mall's own time, as every other time on the visitor's pages.
        $timezone = filled($mall->timezone) ? $mall->timezone : config('app.timezone');
        $setAt = Carbon::parse($location['set_at'])->setTimezone($timezone);

        return [
            'label' => $location['label'],
            'text' => $location['floor_code'] !== '' ? __(':place, floor :floor', ['place' => $location['label'], 'floor' => $location['floor_code']]) : $location['label'],
            'checkpoint_code' => $location['checkpoint_code'],
            'floor_code' => $location['floor_code'],
            'start' => $location['start'],
            'set_at' => $location['set_at'],
            'set_at_label' => $setAt->isSameDay(Carbon::now($timezone)) ? $setAt->format('H:i') : $setAt->format('d M H:i'),
            'map_url' => route('maps.show', ['publicMall' => $mall->slug, 'from' => $location['start']]),
        ];
    }

    /**
     * The QR slug in the scanned text, for this mall only.
     *
     * @throws VisitorLocationRefused
     */
    private function slugFromScan(Mall $mall, string $scanned): string
    {
        $text = trim($scanned);
        if (preg_match(self::BARE_SLUG, $text) === 1) {
            return $text;
        }
        $path = parse_url($text, PHP_URL_PATH);
        $scheme = parse_url($text, PHP_URL_SCHEME);
        if (! is_string($path) || ! in_array($scheme, ['http', 'https'], true) || preg_match(self::SCANNED_ADDRESS, $path, $match) !== 1) {
            throw new VisitorLocationRefused('not_a_location_code', __('This is not a Smart Mall location code. Scan the QR code on a location sign.'));
        }
        if ($match[1] !== $mall->slug) {
            throw new VisitorLocationRefused('other_mall', __('This QR code belongs to another mall.'));
        }

        return $match[2];
    }
}
