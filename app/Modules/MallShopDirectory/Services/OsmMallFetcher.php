<?php

namespace App\Modules\MallShopDirectory\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Fetches one mall and the shops mapped inside it from OpenStreetMap through
 * the public Overpass API, once, into a small snapshot that is kept as a
 * file and imported from there (ISM-190, decision D-025). The public servers
 * are shared and often busy, so each is tried twice with a pause and the
 * next mirror is used after that.
 */
class OsmMallFetcher
{
    public const FORMAT = 'ism-osm-mall';

    public const ENDPOINTS = [
        'https://overpass-api.de/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
    ];

    /** Amenities that are shops for a visitor of a mall. */
    private const AMENITIES = 'restaurant|cafe|fast_food|food_court|ice_cream|bank|atm|pharmacy|cinema|bureau_de_change';

    /** Tags kept for each place; everything else stays in OpenStreetMap. */
    private const KEEP = ['name', 'name:en', 'shop', 'amenity', 'level', 'addr:unit', 'ref', 'phone', 'contact:phone', 'opening_hours', 'website', 'contact:website', 'brand'];

    /**
     * @param  list<string>|null  $endpoints
     */
    public function __construct(private ?array $endpoints = null) {}

    /**
     * Malls whose name (or English name) contains the text.
     *
     * @return list<array{osm: string, name: string, city: string|null}>
     */
    public function findMalls(string $name): array
    {
        $pattern = $this->regex($name);
        $query = "[out:json][timeout:60];(nwr[\"shop\"=\"mall\"][\"name\"~\"{$pattern}\",i];nwr[\"shop\"=\"mall\"][\"name:en\"~\"{$pattern}\",i];);out tags center;";

        return array_values(array_map(fn (array $element): array => [
            'osm' => $element['type'].'/'.$element['id'],
            'name' => $element['tags']['name:en'] ?? $element['tags']['name'] ?? '',
            'city' => $element['tags']['addr:city'] ?? null,
        ], array_filter($this->run($query)['elements'], fn (array $element): bool => $element['type'] !== 'node')));
    }

    /**
     * The mall (a way or relation, "way/123") and every shop, restaurant,
     * bank and pharmacy mapped inside it.
     *
     * @return array<string, mixed>
     */
    public function fetch(string $osm): array
    {
        if (preg_match('#^(way|relation)/(\d+)$#', $osm, $id) !== 1) {
            throw new RuntimeException('Give the mall as way/<id> or relation/<id> (a mall drawn as a single point has no inside to search).');
        }
        $query = "[out:json][timeout:90];{$id[1]}({$id[2]})->.mall;.mall out tags center;.mall map_to_area->.inside;"
            .'(nwr(area.inside)["shop"]["shop"!="mall"];nwr(area.inside)["amenity"~"^('.self::AMENITIES.')$"];);out tags center;';
        $answer = $this->run($query);

        $mall = null;
        $places = [];
        foreach ($answer['elements'] as $element) {
            $key = $element['type'].'/'.$element['id'];
            $tags = $element['tags'] ?? [];
            if ($key === $osm) {
                $mall = $tags;

                continue;
            }
            if (($tags['name:en'] ?? $tags['name'] ?? '') === '') {
                continue;
            }
            $places[] = ['osm' => $key] + array_intersect_key($tags, array_flip(self::KEEP));
        }
        if ($mall === null) {
            throw new RuntimeException("OpenStreetMap has no {$osm}.");
        }

        return [
            'format' => self::FORMAT,
            'format_version' => 1,
            'source' => 'OpenStreetMap, through the Overpass API',
            'licence' => 'Open Database License 1.0 (ODbL)',
            'attribution' => '© OpenStreetMap contributors',
            'fetched_at' => now()->toIso8601String(),
            'mall' => [
                'osm' => $osm,
                'name' => $mall['name:en'] ?? $mall['name'] ?? $osm,
                'address' => $this->address($mall),
                'city' => $mall['addr:city'] ?? null,
                'website' => $mall['website'] ?? $mall['contact:website'] ?? null,
            ],
            'places' => $places,
        ];
    }

    /**
     * @return array{elements: list<array<string, mixed>>}
     */
    private function run(string $query): array
    {
        $problems = [];
        foreach ($this->endpoints ?? self::ENDPOINTS as $endpoint) {
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                try {
                    $response = Http::withUserAgent('IntegratedSmartMall-demo-import/1.0 (Laravel)')
                        ->asForm()->timeout(120)->post($endpoint, ['data' => $query]);
                    // A busy server can answer 200 with no elements and a "runtime error" remark: that is no answer.
                    $remark = (string) $response->json('remark', '');
                    if ($response->successful() && is_array($response->json('elements')) && ! str_contains(strtolower($remark), 'error')) {
                        return ['elements' => $response->json('elements')];
                    }
                    $problems[] = "{$endpoint}: ".($remark !== '' ? $remark : "HTTP {$response->status()}");
                } catch (ConnectionException $error) {
                    $problems[] = "{$endpoint}: {$error->getMessage()}";
                }
                Sleep::for($attempt * 5)->seconds();
            }
        }

        throw new RuntimeException('The Overpass servers did not answer (they are often busy; try again in a few minutes): '.implode('; ', array_slice($problems, -3)));
    }

    /**
     * @param  array<string, string>  $tags
     */
    private function address(array $tags): ?string
    {
        if (isset($tags['addr:full'])) {
            return $tags['addr:full'];
        }
        $parts = array_filter([trim(($tags['addr:housenumber'] ?? '').' '.($tags['addr:street'] ?? '')), $tags['addr:city'] ?? null]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * The name as a case-insensitive Overpass regular expression that matches it literally.
     */
    private function regex(string $name): string
    {
        return addcslashes(preg_quote(trim($name)), '"\\');
    }
}
