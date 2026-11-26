<?php

namespace App\Modules\MallShopDirectory\Console;

use App\Modules\MallShopDirectory\Services\DemoMallImporter;
use App\Modules\MallShopDirectory\Services\OsmMallFetcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Fetches one mall and its shops from OpenStreetMap once and saves them as a
 * file under database/demo/osm, to be imported with mall:demo-import and
 * shared through the repository (ISM-190).
 */
class FetchOsmMall extends Command
{
    protected $signature = 'mall:osm-fetch
        {name? : Part of the mall\'s name as written in OpenStreetMap}
        {--osm= : The mall as way/<id> or relation/<id>, when several malls match the name}
        {--out= : The file to write (default database/demo/osm/<mall>.json)}';

    protected $description = 'Fetch a mall\'s shops from OpenStreetMap into a demo data file';

    public function handle(OsmMallFetcher $fetcher): int
    {
        try {
            $osm = $this->option('osm');
            if (! filled($osm)) {
                if (! filled($this->argument('name'))) {
                    $this->error('Give part of the mall\'s name, or --osm=way/<id>.');

                    return self::FAILURE;
                }
                $malls = $fetcher->findMalls((string) $this->argument('name'));
                if ($malls === []) {
                    $this->error('OpenStreetMap has no mall (shop=mall) with that name. Try a shorter part of the name, or find the mall on openstreetmap.org and use --osm=way/<id>.');

                    return self::FAILURE;
                }
                if (count($malls) > 1) {
                    $this->warn('Several malls match; run again with --osm=…:');
                    $this->table(['--osm', 'Name', 'City'], array_map(fn (array $mall): array => [$mall['osm'], $mall['name'], $mall['city'] ?? ''], $malls));

                    return self::FAILURE;
                }
                $osm = $malls[0]['osm'];
            }

            $snapshot = $fetcher->fetch((string) $osm);
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $file = $this->option('out') ?: database_path('demo/osm/'.DemoMallImporter::slugFor($snapshot['mall']['name']).'.json');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        $places = collect($snapshot['places']);
        $this->info("Saved {$snapshot['mall']['name']} ({$osm}) with {$places->count()} places to {$file}.");
        $this->line(sprintf(
            'Floor given for %d, opening hours for %d, phone for %d. © OpenStreetMap contributors (ODbL).',
            $places->filter(fn (array $place): bool => isset($place['level']))->count(),
            $places->filter(fn (array $place): bool => isset($place['opening_hours']))->count(),
            $places->filter(fn (array $place): bool => isset($place['phone']) || isset($place['contact:phone']))->count(),
        ));
        $this->line('Import it with: php artisan mall:demo-import '.str_replace('\\', '/', str_replace(base_path().DIRECTORY_SEPARATOR, '', $file)));

        return self::SUCCESS;
    }
}
