<?php

namespace App\Modules\MapsNavigation\Console;

use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MapsNavigation\Contracts\MapContentSource;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use App\Modules\MapsNavigation\Services\MapServiceCredentialResolver;
use Illuminate\Console\Command;

/**
 * Registers a mall's existing records with its maps on the map service
 * (D-033): every active shop and every facility that is not archived, with
 * their current details, and the records of the other modules' content
 * sources (MapContentSource), such as the ads and signs in use. The map
 * service attaches each to the maps whose directory the mall edits, skipping
 * maps it was detached from on purpose. Run it once a map is connected
 * (after Set shop editor on the map service's Maps page); running it again
 * changes nothing. Later changes are sent by the queued listeners.
 */
class RegisterMapContent extends Command
{
    /** The kinds of record MapsNavigation registers itself; content sources add theirs (displays). */
    public const KINDS = ['shops', 'facilities'];

    protected $signature = 'maps:register
        {mall : the mall slug}
        {--only=* : register only these kinds (shops, facilities, displays)}';

    protected $description = 'Register the mall\'s existing shops, facilities, and ads and signs with the maps it edits on the map service (safe to run again)';

    /** @var array<string, MapContentSource> by kind */
    private array $sources = [];

    public function handle(MapServiceGateway $maps, DirectoryLookup $directory, MapServiceCredentialResolver $credentials): int
    {
        foreach ($this->laravel->tagged(MapContentSource::TAG) as $source) {
            $this->sources[$source->kind()] = $source;
        }

        $mall = $directory->activeMallBySlug((string) $this->argument('mall'));

        if ($mall === null) {
            $this->error('No active mall has the slug '.$this->argument('mall').'.');

            return self::FAILURE;
        }

        $kinds = $this->kinds();

        if ($kinds === null) {
            return self::FAILURE;
        }

        $this->line("Mall “{$mall->name}”, id {$mall->getKey()}");

        if (! $maps->hasMallKey($mall->getKey())) {
            if ($credentials->resolveForSync($mall->getKey())->disconnected) {
                $this->warn('Nothing sent: the map service is disconnected for this mall. Reconnect it on the mall\'s Map service administration page.');
            } else {
                $this->warn('Nothing sent: the mall has no map service key of its own. Connect one on the mall\'s Map service page or add mall-id=key to MAP_SERVICE_KEYS in .env, with a key that has shops:sync.');
            }

            return self::SUCCESS;
        }

        $result = self::SUCCESS;

        if (in_array('shops', $kinds, true)) {
            $result = max($result, $this->registerShops($maps, $directory, $mall->getKey()));
        }

        if (in_array('facilities', $kinds, true)) {
            $result = max($result, $this->registerFacilities($maps, $directory, $mall->getKey()));
        }

        foreach ($this->sources as $kind => $source) {
            if (in_array($kind, $kinds, true)) {
                $result = max($result, $this->registerSource($source, $mall->getKey()));
            }
        }

        return $result;
    }

    /**
     * The kinds chosen with --only (every kind when none is given); null after an unknown one.
     *
     * @return list<string>|null
     */
    private function kinds(): ?array
    {
        $chosen = array_values(array_unique(array_filter(array_map('trim', explode(',', implode(',', (array) $this->option('only')))))));
        $all = [...self::KINDS, ...array_keys($this->sources)];

        if ($chosen === []) {
            return $all;
        }

        $unknown = array_diff($chosen, $all);

        if ($unknown !== []) {
            $this->error('Unknown kind '.implode(', ', $unknown).'. Choose from: '.implode(', ', $all).'.');

            return null;
        }

        return $chosen;
    }

    private function registerShops(MapServiceGateway $maps, DirectoryLookup $directory, string $mallId): int
    {
        $shopIds = $directory->operationalShopIds($mallId);

        if ($shopIds === []) {
            $this->line('Shops: the mall has no active shop to register.');

            return self::SUCCESS;
        }

        $rows = [];
        $failed = false;

        foreach ($shopIds as $shopId) {
            $details = $directory->mapDetails($shopId);

            if ($details === null || ! $details['active']) {
                continue;
            }

            unset($details['mall_id'], $details['active']);

            try {
                $answer = $maps->registerShop($mallId, $shopId, $details);
                $rows[] = [$details['name'], $shopId, $this->outcome($answer)];
            } catch (MapServiceUnavailable $error) {
                if ($error->reason === 'missing_ability') {
                    $this->table(['Shop', 'Shop id', 'Result'], $rows);
                    $this->warn('Shops: not registered. The mall\'s key only views its map: give it shops:sync on the map service\'s API keys page.');

                    return self::SUCCESS;
                }

                $rows[] = [$details['name'], $shopId, 'not sent: '.$error->getMessage()];
                $failed = true;

                // A refused key or an unreachable service fails every other shop too.
                if ($error->status !== 422) {
                    break;
                }
            }
        }

        $this->table(['Shop', 'Shop id', 'Result'], $rows);

        if ($failed) {
            $this->error('Some shops were not registered. Fix the cause and run the command again: shops already registered are not changed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function registerFacilities(MapServiceGateway $maps, DirectoryLookup $directory, string $mallId): int
    {
        $facilityIds = $directory->mapFacilityIds($mallId);

        if ($facilityIds === []) {
            $this->line('Facilities: the mall has no facility to register.');

            return self::SUCCESS;
        }

        $rows = [];
        $failed = false;

        foreach ($facilityIds as $facilityId) {
            $details = $directory->facilityMapDetails($facilityId);

            if ($details === null) {
                continue;
            }

            unset($details['mall_id']);

            try {
                $answer = $maps->registerFacility($mallId, $facilityId, $details);
                $rows[] = [$details['name'], $facilityId, $this->outcome($answer)];
            } catch (MapServiceUnavailable $error) {
                if ($error->reason === 'missing_ability') {
                    $this->table(['Facility', 'Facility id', 'Result'], $rows);
                    $this->warn('Facilities: not registered. The mall\'s key has no facilities:sync: give it that ability on the map service\'s API keys page.');

                    return self::SUCCESS;
                }

                $rows[] = [$details['name'], $facilityId, 'not sent: '.$error->getMessage()];
                $failed = true;

                if ($error->status !== 422) {
                    break;
                }
            }
        }

        $this->table(['Facility', 'Facility id', 'Result'], $rows);

        if ($failed) {
            $this->error('Some facilities were not registered. Fix the cause and run the command again: facilities already registered are not changed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Registers the records of another module's content source, such as the ads and signs.
     */
    private function registerSource(MapContentSource $source, string $mallId): int
    {
        $kind = ucfirst($source->kind());
        $ids = $source->registrableIds($mallId);

        if ($ids === []) {
            $this->line("{$kind}: the mall has none to register.");

            return self::SUCCESS;
        }

        $rows = [];
        $failed = false;

        foreach ($ids as $id) {
            try {
                $registered = $source->register($mallId, $id);

                if ($registered !== null) {
                    $rows[] = [$registered['name'], $id, $this->outcome($registered['answer'])];
                }
            } catch (MapServiceUnavailable $error) {
                if ($error->reason === 'missing_ability') {
                    $this->table([$source->label(), 'Id', 'Result'], $rows);
                    $this->warn("{$kind}: not registered. The mall's key has no {$source->kind()}:sync: give it that ability on the map service's API keys page.");

                    return self::SUCCESS;
                }

                $rows[] = ['', $id, 'not sent: '.$error->getMessage()];
                $failed = true;

                if ($error->status !== 422 && $error->status !== 409) {
                    break;
                }
            }
        }

        $this->table([$source->label(), 'Id', 'Result'], $rows);

        if ($failed) {
            $this->error("Some {$source->kind()} were not registered. Fix the cause and run the command again: those already registered are not changed.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * What a registration did, in words.
     *
     * @param  array{details: string, maps: list<string>, attached: list<string>, skipped: list<array{map_id: string, reason: string}>}  $answer
     */
    private function outcome(array $answer): string
    {
        $maps = fn (int $count): string => $count === 1 ? '1 map' : "{$count} maps";
        $outcome = match (true) {
            $answer['details'] === 'stale' => 'not changed: the map service has a newer version',
            $answer['attached'] !== [] => 'attached to '.$maps(count($answer['attached'])),
            $answer['maps'] !== [] => 'already on '.$maps(count($answer['maps'])),
            $answer['skipped'] === [] => 'on no map: the mall edits no map yet (Set shop editor on the map service\'s Maps page)',
            default => 'on no map',
        };

        if ($answer['skipped'] !== []) {
            $outcome .= '; kept off '.$maps(count($answer['skipped'])).' it was detached from';
        }

        return $outcome;
    }
}
