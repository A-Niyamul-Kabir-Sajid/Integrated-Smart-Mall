<?php

namespace App\Modules\MapsNavigation\Console;

use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use Illuminate\Console\Command;

/**
 * Attaches the mall's shops to a map of the map service, detaches them, or
 * lists those attached (ISM-197, D-032). Attaching sends each shop's current
 * name, unit codes, hours and version; later changes are sent by
 * SyncShopToMapService. Entrances are assigned to shops in the map service's
 * 3D editor or through its API.
 */
class ManageMapShops extends Command
{
    protected $signature = 'maps:shops
        {action : attach, detach or list}
        {map : the map id on the map service}
        {mall : the mall slug}
        {--shop=* : shop slugs; attach takes every listed shop of the mall when none is given}';

    protected $description = 'Attach the mall\'s shops to a map of the map service, detach them, or list those attached';

    public function handle(MapServiceGateway $maps, DirectoryLookup $directory): int
    {
        $mall = $directory->activeMallBySlug((string) $this->argument('mall'));

        if ($mall === null) {
            $this->error('No active mall has the slug '.$this->argument('mall').'.');

            return self::FAILURE;
        }

        // The mall's own key (MAP_SERVICE_KEYS) is made on the map service with this id.
        $this->line("Mall “{$mall->name}”, id {$mall->getKey()}");
        $mapId = (string) $this->argument('map');

        try {
            return match ($this->argument('action')) {
                'attach' => $this->attach($maps, $directory, $mall->getKey(), $mapId),
                'detach' => $this->detach($maps, $directory, $mall->getKey(), $mapId),
                'list' => $this->list($maps, $mall->getKey(), $mapId),
                default => $this->refuse('Choose attach, detach or list.'),
            };
        } catch (MapServiceUnavailable $error) {
            return $this->refuse($error->getMessage());
        }
    }

    private function attach(MapServiceGateway $maps, DirectoryLookup $directory, string $mallId, string $mapId): int
    {
        $shops = $this->chosenShops($directory, $mallId, true);

        if ($shops === []) {
            return $this->refuse('No shop to attach: the mall has no listed shop with those slugs.');
        }

        $rows = [];

        foreach ($shops as $shop) {
            $details = $directory->mapDetails($shop->getKey());
            unset($details['mall_id'], $details['active']);
            $answer = $maps->attachShop($mallId, $mapId, $shop->getKey(), $details);
            $rows[] = [$shop->name, $shop->getKey(), $answer['attached'] ? 'attached' : 'already attached', $answer['details']];
        }

        $this->table(['Shop', 'Shop id', 'Map', 'Details'], $rows);

        return self::SUCCESS;
    }

    private function detach(MapServiceGateway $maps, DirectoryLookup $directory, string $mallId, string $mapId): int
    {
        $shops = $this->chosenShops($directory, $mallId, false);

        if ($shops === []) {
            return $this->refuse('Name the shops to detach with --shop=<slug>.');
        }

        $failed = false;

        foreach ($shops as $shop) {
            try {
                $maps->detachShop($mallId, $mapId, $shop->getKey());
                $this->line("Detached {$shop->name}.");
            } catch (MapServiceUnavailable $error) {
                $this->error("{$shop->name}: {$error->getMessage()}");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function list(MapServiceGateway $maps, string $mallId, string $mapId): int
    {
        ['shops' => $shops, 'editor_mall_id' => $editor] = $maps->mapShops($mallId, $mapId);
        $this->line(match ($editor) {
            null => "No mall edits this map's shops yet: the first to attach one does.",
            $mallId => "This mall edits this map's shops.",
            default => "Mall {$editor} edits this map's shops; this mall only views them.",
        });

        if ($shops === []) {
            $this->warn('No shop is attached to this map yet. Attach them with: php artisan maps:shops attach '.$mapId.' '.$this->argument('mall'));

            return self::SUCCESS;
        }

        $this->table(['Shop', 'Shop id', 'Unit codes', 'Hours', 'Version', 'Entrances'], array_map(fn (array $shop): array => [
            $shop['name'] ?? '',
            $shop['shop_id'] ?? '',
            implode(', ', $shop['codes'] ?? []),
            $shop['hours'] ?? '',
            $shop['version'] ?? '',
            count($shop['entrances'] ?? []),
        ], $shops));

        return self::SUCCESS;
    }

    /**
     * The mall's listed shops named with --shop, or all of them when none is named and $allByDefault.
     *
     * @return list<Shop>
     */
    private function chosenShops(DirectoryLookup $directory, string $mallId, bool $allByDefault): array
    {
        $slugs = array_filter((array) $this->option('shop'));
        $shops = $directory->listedShops($mallId);

        if ($slugs === []) {
            return $allByDefault ? $shops->values()->all() : [];
        }

        foreach (array_diff($slugs, $shops->pluck('slug')->all()) as $unknown) {
            $this->warn("The mall has no listed shop with the slug {$unknown}.");
        }

        return $shops->whereIn('slug', $slugs)->values()->all();
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
