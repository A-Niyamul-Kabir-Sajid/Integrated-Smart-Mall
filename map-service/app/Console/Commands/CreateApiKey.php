<?php

namespace App\Console\Commands;

use App\Models\ApiKey;
use App\Services\ApiKeyIssuer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('api-key:create {name : The mall or app the key is given to, e.g. "Niagara City Mall"} {--ability=* : maps:read (default), annotations:write, graph:write and/or shops:sync} {--origin=* : Web origin allowed to frame the embedded map, e.g. http://127.0.0.1:8000} {--days= : Expire after this many days} {--map=* : Id of a map the key may use (repeat for several; none: every map)} {--mall-id= : Stable id of the Smart Mall app mall the key serves (needed for shops:sync)}')]
#[Description('Create an API key for another app; the key is printed once')]
class CreateApiKey extends Command
{
    public function handle(ApiKeyIssuer $issuer): int
    {
        $abilities = $this->option('ability') ?: ['maps:read'];
        $days = $this->option('days');

        try {
            [$key, $plain] = $issuer->issue((string) $this->argument('name'), $abilities, $days ? now()->addDays((int) $days) : null, $this->option('origin'), $this->option('map'), $this->option('mall-id'));
        } catch (InvalidArgumentException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info("Key “{$key->name}” with ".implode(', ', $key->abilities).($key->expires_at ? ', expires '.$key->expires_at->toDateString() : '').'.');
        $this->line('Maps: '.($key->reachesEveryMap() ? 'every map' : $key->maps()->pluck('name')->implode(', ')));
        if ($key->mall_id !== null) {
            $this->line("Smart Mall app mall: {$key->mall_id}");
        }
        if ($key->origins() !== []) {
            $this->line('Embedded map allowed on: '.implode(', ', $key->origins()));
        }
        $this->line('Copy it now, it is not shown again:');
        $this->line($plain);
        $this->line('Abilities available: '.implode(', ', array_keys(ApiKey::ABILITIES)));

        return self::SUCCESS;
    }
}
