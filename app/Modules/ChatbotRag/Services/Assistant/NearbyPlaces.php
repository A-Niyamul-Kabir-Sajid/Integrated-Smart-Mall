<?php

namespace App\Modules\ChatbotRag\Services\Assistant;

use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Enums\FacilityType;
use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Services\FacilityService;
use App\Modules\MapsNavigation\Services\VisitorDistanceService;

/**
 * The "Near your location" part of an answer (ISM-206): the shops and
 * facilities the answer found, ranked by the walking time the map service
 * measured from the visitor's saved place. Every distance comes from
 * MapsNavigation; this class only chooses the places and orders them. A
 * place without a measured distance is never given one.
 */
class NearbyPlaces
{
    /** How many places the section shows. */
    public const SHOWN = 5;

    public const UNREACHABLE = 'unreachable';

    public const NOT_MEASURED = 'not_measured';

    public function __construct(
        private VisitorDistanceService $distances,
        private DirectoryLookup $directory,
        private FacilityService $facilities,
        private NavigationHandoff $handoff,
    ) {}

    /**
     * The places to measure: every open facility of a type the question
     * names, every listed shop when it names nothing ("which shops are
     * nearest?"), or else the shops and facilities the answer offers
     * directions to.
     *
     * @param  list<array{type: string, id: string, label: string, detail: string|null}>  $handoffs
     * @return list<array{type: string, id: string, label: string, detail: string|null, places: list<string>}>
     */
    public function candidates(Mall $mall, array $handoffs, ?FacilityType $facilityType, bool $everyShop): array
    {
        if ($facilityType !== null) {
            return $this->facilities->find($mall, ['type' => $facilityType->value, 'open_only' => true])
                ->map(fn (Facility $facility): array => $this->facilityCandidate($facility))->values()->all();
        }

        if ($everyShop) {
            return $this->directory->listedShops((string) $mall->getKey())
                ->map(fn (Shop $shop): ?array => $this->shopCandidate($shop))->filter()->values()->all();
        }

        $candidates = [];
        foreach ($handoffs as $handoff) {
            $candidate = match ($handoff['type']) {
                NavigationHandoff::SHOP => $this->shopCandidate($this->directory->shop($handoff['id'])),
                NavigationHandoff::FACILITY => $this->facilityById($mall, $handoff['id']),
                default => null,
            };

            if ($candidate !== null) {
                $candidates[$candidate['type'].':'.$candidate['id']] = $candidate;
            }
        }

        return array_values($candidates);
    }

    /**
     * The section kept with the answer: status (ok, no_location,
     * stale_location or unavailable), the visitor's place, and the places
     * with their measured distance, nearest first.
     *
     * @param  list<array{type: string, id: string, label: string, detail: string|null, places: list<string>}>  $candidates
     * @return array<string, mixed>
     */
    public function rank(Mall $mall, array $candidates, string $question): array
    {
        $measured = $this->distances->fromVisitor($mall, array_merge(...array_column($candidates, 'places')));
        $location = $measured['location'] === null ? null : [
            'label' => $measured['location']['label'],
            'text' => $measured['location']['text'],
            'start' => $measured['location']['start'],
            'set_at_label' => $measured['location']['set_at_label'],
        ];

        $section = ['status' => $measured['status'], 'location' => $location, 'computed_at' => $measured['computed_at'], 'question' => $question, 'items' => []];

        if ($measured['status'] === VisitorDistanceService::NO_LOCATION || $measured['status'] === VisitorDistanceService::STALE_LOCATION) {
            return $section;
        }

        $items = array_map(fn (array $candidate): array => $this->item($candidate, $measured['results']), $candidates);
        usort($items, fn (array $a, array $b): int => [$this->rankOf($a['status']), $a['seconds'] ?? INF, $a['length_m'] ?? INF, $a['label']]
            <=> [$this->rankOf($b['status']), $b['seconds'] ?? INF, $b['length_m'] ?? INF, $b['label']]);
        $section['items'] = array_slice($items, 0, self::SHOWN);

        return $section;
    }

    /**
     * The place's nearest door among those the map service measured.
     *
     * @param  array{type: string, id: string, label: string, detail: string|null, places: list<string>}  $candidate
     * @param  array<string, array{status: string, length_m: float|null, seconds: float|null, minutes: int|null, floor_code: string|null}>  $results
     * @return array<string, mixed>
     */
    private function item(array $candidate, array $results): array
    {
        $best = null;
        $blocked = false;

        foreach ($candidate['places'] as $place) {
            $result = $results[$place] ?? null;

            if ($result === null) {
                continue;
            }

            if ($result['status'] === 'ok') {
                if ($best === null || [$result['seconds'], $result['length_m']] < [$best['seconds'], $best['length_m']]) {
                    $best = [...$result, 'place' => $place];
                }
            } elseif (in_array($result['status'], ['unreachable', 'closed'], true)) {
                $blocked = true;
            }
        }

        return [
            'type' => $candidate['type'],
            'id' => $candidate['id'],
            'label' => $candidate['label'],
            'detail' => $candidate['detail'],
            'status' => $best !== null ? 'ok' : ($blocked ? self::UNREACHABLE : self::NOT_MEASURED),
            'place' => $best['place'] ?? null,
            'length_m' => $best['length_m'] ?? null,
            'seconds' => $best['seconds'] ?? null,
            'minutes' => $best['minutes'] ?? null,
        ];
    }

    private function rankOf(string $status): int
    {
        return match ($status) {
            'ok' => 0,
            self::UNREACHABLE => 1,
            default => 2,
        };
    }

    /**
     * @return array{type: string, id: string, label: string, detail: string|null, places: list<string>}|null
     */
    private function shopCandidate(?Shop $shop): ?array
    {
        if ($shop === null) {
            return null;
        }

        $places = $shop->units->where('status', '!=', 'archived')->map(fn ($unit): string => 'unit:'.$unit->unit_code)->values()->all();

        return $places === [] ? null : [...$this->handoff->forShop($shop), 'places' => $places];
    }

    /**
     * @return array{type: string, id: string, label: string, detail: string|null, places: list<string>}|null
     */
    private function facilityById(Mall $mall, string $id): ?array
    {
        $facility = $this->facilities->find($mall)->first(fn (Facility $facility): bool => $facility->getKey() === $id);

        return $facility === null ? null : $this->facilityCandidate($facility);
    }

    /**
     * @return array{type: string, id: string, label: string, detail: string|null, places: list<string>}
     */
    private function facilityCandidate(Facility $facility): array
    {
        return [...$this->handoff->forFacility($facility), 'places' => ['facility-id:'.$facility->getKey()]];
    }
}
