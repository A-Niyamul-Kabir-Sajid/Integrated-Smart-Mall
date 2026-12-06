<?php

namespace App\Modules\MapsNavigation\Console;

use App\Modules\MallShopDirectory\Contracts\DirectoryLookup;
use App\Modules\MapsNavigation\Contracts\MapServiceGateway;
use App\Modules\MapsNavigation\Contracts\MapServiceUnavailable;
use Illuminate\Console\Command;

/**
 * Registers a mall's existing records with its maps on the map service
 * (D-033): every active shop, with its current details. The map service
 * attaches each to the maps whose list the mall edits, skipping maps it was
 * detached from on purpose. Run it once a map is connected (after Set shop
 * editor on the map service's Maps page); running it again changes nothing.
 * Later changes are sent by the queued listeners.
 */
class RegisterMapContent extends Command
{
    /** The kinds of record this command registers. */
    public const KINDS = ['shops'];

    protected $signature = 'maps:register
        {mall : the mall slug}
        {--only=* : register only these kinds (shops)}';

    protected $description = 'Register the mall\'s existing shops with the maps it edits on the map service (safe to run again)';

    public function handle(MapServiceGateway $maps, DirectoryLookup $directory): int
    {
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
            $this->warn('Nothing sent: the mall has no map service key of its own. Add mall-id=key to MAP_SERVICE_KEYS in .env, with a key that has shops:sync.');

            return self::SUCCESS;
        }

        return in_array('shops', $kinds, true) ? $this->registerShops($maps, $directory, $mall->getKey()) : self::SUCCESS;
    }

    /**
     * The kinds chosen with --only (every kind when none is given); null after an unknown one.
     *
     * @return list<string>|null
     */
    private function kinds(): ?array
    {
        $chosen = array_values(array_unique(array_filter(array_map('trim', explode(',', implode(',', (array) $this->option('only')))))));

        if ($chosen === []) {
            return self::KINDS;
        }

        $unknown = array_diff($chosen, self::KINDS);

        if ($unknown !== []) {
            $this->error('Unknown kind '.implode(', ', $unknown).'. Choose from: '.implode(', ', self::KINDS).'.');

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
