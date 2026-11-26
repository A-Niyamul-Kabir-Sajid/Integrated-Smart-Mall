<?php

namespace App\Modules\MallShopDirectory\Console;

use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Services\DemoMallImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Imports a mall file written by mall:osm-fetch as demo data, or removes it
 * again (ISM-190). It reads only the file, so a teammate with the repository
 * gets the same mall without calling OpenStreetMap.
 */
class ImportDemoMall extends Command
{
    protected $signature = 'mall:demo-import
        {file : A file written by mall:osm-fetch, for example database/demo/osm/<mall>.json}
        {--into= : Add the shops to this existing mall (its slug) on its own floors, instead of creating the mall}
        {--fresh : Take the earlier import off the site first, then import again}
        {--remove : Take this import off the site (archived) instead of importing it}
        {--timezone=Asia/Dhaka : The mall\'s time zone}
        {--city= : The city, when OpenStreetMap does not give it}';

    protected $description = 'Import (or remove) a mall from OpenStreetMap as demo data';

    public function handle(DemoMallImporter $importer): int
    {
        if (app()->isProduction()) {
            $this->error('Demo data is not imported in production.');

            return self::FAILURE;
        }
        $path = (string) $this->argument('file');
        $file = File::exists($path) ? $path : base_path($path);
        if (! File::exists($file)) {
            $this->error("There is no file {$path}.");

            return self::FAILURE;
        }
        $snapshot = json_decode((string) File::get($file), true);
        if (! is_array($snapshot) || ! isset($snapshot['mall']['name'])) {
            $this->error("{$path} is not a mall file from mall:osm-fetch.");

            return self::FAILURE;
        }

        $into = null;
        if (filled($this->option('into'))) {
            $into = Mall::query()->where('slug', (string) $this->option('into'))->first();
            if ($into === null) {
                $this->error("There is no mall {$this->option('into')}.");

                return self::FAILURE;
            }
        }

        try {
            if ($into !== null && $this->option('remove')) {
                $count = $importer->removeShops($into);
                $this->info($count === 0 ? "{$into->name} has no imported shops; nothing to remove." : "Took {$count} imported shops of {$into->name} off the site (archived).");

                return self::SUCCESS;
            }
            if ($this->option('remove')) {
                $mall = Mall::query()->where('slug', DemoMallImporter::slugFor((string) $snapshot['mall']['name']))->first();
                if ($mall === null) {
                    $this->info('That demo mall is not imported; nothing to remove.');

                    return self::SUCCESS;
                }
                $slug = $mall->slug;
                $renamed = $importer->remove($mall);
                $this->info("Removed the demo mall {$slug} from the site: it is archived as {$renamed}, so visitors no longer see it. `php artisan migrate:fresh --seed` clears it completely.");

                return self::SUCCESS;
            }

            $result = $importer->import($snapshot, [
                'timezone' => (string) $this->option('timezone'),
                'city' => $this->option('city'),
                'fresh' => (bool) $this->option('fresh'),
                'into' => $into,
            ]);
        } catch (InvalidArgumentException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $mall = $result['mall'];
        $this->info($into !== null
            ? "Added {$result['shops']} shops to {$mall->name} ({$result['hours']} with opening hours), on its own floors."
            : "Imported {$mall->name} as {$mall->slug}: {$result['floors']} floors, {$result['shops']} shops ({$result['hours']} with opening hours).");
        foreach ($result['skipped'] as $skipped) {
            $this->warn("Skipped {$skipped}");
        }
        $this->line('See it at '.url("/malls/{$mall->slug}").' · data © OpenStreetMap contributors (ODbL) · take it off the site with --remove');

        return self::SUCCESS;
    }
}
