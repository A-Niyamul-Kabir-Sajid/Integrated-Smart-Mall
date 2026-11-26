<?php

namespace App\Modules\MallShopDirectory\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Core\Services\PhoneNumberNormalizer;
use App\Modules\MallShopDirectory\Enums\MallStatus;
use App\Modules\MallShopDirectory\Enums\ShopStatus;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\ShopCategory;
use App\Modules\SharedPlatform\Models\AuditLog;
use App\Modules\SharedPlatform\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Imports a mall snapshot fetched from OpenStreetMap (OsmMallFetcher) as demo
 * data that reads like the real directory (ISM-190, decision D-025): the mall
 * under its own name, a floor per OpenStreetMap level (Ground Floor, First
 * Floor …), the shops with a category, a unit (G-01 …), a phone number and
 * opening hours where OpenStreetMap has them, all through the directory's own
 * services. Visitors see real names and plain descriptions ending with the
 * credit OpenStreetMap's licence asks for; the audit log keeps the marker
 * ("mall.demo_imported") that tells an imported mall apart, so only such a
 * mall can be taken off the site again.
 */
class DemoMallImporter
{
    public const MARKER = 'mall.demo_imported';

    public const CREDIT = 'Source: © OpenStreetMap contributors.';

    /** OpenStreetMap shop or amenity value => the directory's shop category slug. */
    private const CATEGORIES = [
        'food-drinks' => ['restaurant', 'cafe', 'fast_food', 'food_court', 'ice_cream', 'bakery', 'confectionery', 'pastry', 'coffee', 'tea', 'beverages', 'chocolate', 'deli', 'juice'],
        'fashion' => ['clothes', 'shoes', 'fashion', 'boutique', 'jewelry', 'bag', 'fabric', 'tailor', 'watches', 'leather', 'fashion_accessories', 'sewing'],
        'electronics' => ['electronics', 'mobile_phone', 'computer', 'hifi', 'appliance', 'camera', 'video_games', 'telecommunication', 'electrical'],
        'groceries' => ['supermarket', 'convenience', 'greengrocer', 'butcher', 'seafood', 'dairy', 'frozen_food', 'general', 'spices'],
        'health-beauty' => ['cosmetics', 'beauty', 'chemist', 'perfumery', 'hairdresser', 'optician', 'hearing_aids', 'herbalist', 'medical_supply', 'massage', 'pharmacy'],
        'books-stationery' => ['books', 'stationery', 'copyshop'],
        'services' => ['bank', 'atm', 'bureau_de_change', 'cinema', 'travel_agency', 'laundry', 'dry_cleaning', 'money_lender', 'mobile_phone_repair', 'photo', 'printing'],
    ];

    /** Names of the categories the importer may have to create (the demo mall seeder makes the same). */
    private const CATEGORY_NAMES = [
        'food-drinks' => 'Food & Drinks', 'fashion' => 'Fashion', 'electronics' => 'Electronics', 'groceries' => 'Groceries',
        'health-beauty' => 'Health & Beauty', 'books-stationery' => 'Books & Stationery', 'services' => 'Services', 'other' => 'Other',
    ];

    /** How a kind of place is called in a description ("… is a clothing store on the First Floor."). */
    private const KINDS = [
        'clothes' => 'clothing store', 'shoes' => 'shoe store', 'jewelry' => 'jewellery shop', 'bag' => 'bag shop', 'boutique' => 'boutique',
        'fashion_accessories' => 'fashion accessories shop', 'watches' => 'watch shop', 'tailor' => 'tailor', 'fabric' => 'fabric shop',
        'electronics' => 'electronics store', 'mobile_phone' => 'mobile phone shop', 'computer' => 'computer shop', 'appliance' => 'home appliance store',
        'supermarket' => 'supermarket', 'convenience' => 'convenience store', 'bakery' => 'bakery', 'confectionery' => 'sweet shop',
        'cosmetics' => 'cosmetics shop', 'beauty' => 'beauty salon', 'hairdresser' => 'hair salon', 'optician' => 'optician', 'perfumery' => 'perfume shop',
        'chemist' => 'chemist', 'books' => 'bookshop', 'stationery' => 'stationery shop', 'toys' => 'toy shop', 'gift' => 'gift shop',
        'sports' => 'sports store', 'furniture' => 'furniture store', 'department_store' => 'department store', 'variety_store' => 'variety store',
        'restaurant' => 'restaurant', 'cafe' => 'café', 'fast_food' => 'fast food restaurant', 'food_court' => 'food court', 'ice_cream' => 'ice cream parlour',
        'bank' => 'bank branch', 'atm' => 'ATM', 'pharmacy' => 'pharmacy', 'cinema' => 'cinema', 'bureau_de_change' => 'money exchange',
        'travel_agency' => 'travel agency', 'laundry' => 'laundry',
    ];

    private const ORDINALS = [1 => 'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth'];

    public function __construct(
        private MallService $malls,
        private FloorService $floors,
        private ShopService $shops,
        private ShopCategoryService $categories,
        private PhoneNumberNormalizer $phones,
        private AuditLogger $audit,
    ) {}

    public static function slugFor(string $mallName): string
    {
        return Str::limit(Str::slug($mallName), 100, '');
    }

    /**
     * Whether the mall was made by this importer (its marker is in the audit log).
     */
    public function isImported(Mall $mall): bool
    {
        return AuditLog::query()->where('action', self::MARKER)->where('mall_id', $mall->getKey())->exists();
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array{timezone?: string, city?: string|null, fresh?: bool}  $options
     * @return array{mall: Mall, floors: int, shops: int, hours: int, skipped: list<string>}
     *
     * @throws InvalidArgumentException when the snapshot is not one, the city is unknown, or the mall is already there
     */
    public function import(array $snapshot, array $options = []): array
    {
        if (($snapshot['format'] ?? null) !== OsmMallFetcher::FORMAT || ! is_array($snapshot['mall'] ?? null) || ! is_array($snapshot['places'] ?? null)) {
            throw new InvalidArgumentException('This is not a mall snapshot from mall:osm-fetch.');
        }
        $name = Str::limit(trim((string) $snapshot['mall']['name']), 150, '');
        $city = $snapshot['mall']['city'] ?? $options['city'] ?? null;
        if (! filled($city)) {
            throw new InvalidArgumentException('OpenStreetMap does not give the mall\'s city. Add it, for example --city=Dhaka.');
        }
        $slug = self::slugFor($name);
        $existing = Mall::query()->where('slug', $slug)->first();
        if ($existing !== null) {
            if (! $this->isImported($existing)) {
                throw new InvalidArgumentException("A mall with the address /malls/{$slug} is already in the app and was not imported by this command; nothing was changed.");
            }
            if (empty($options['fresh'])) {
                throw new InvalidArgumentException("{$name} is already imported as {$slug}. Add --fresh to import it again from the file.");
            }
            $this->remove($existing);
        }

        return DB::transaction(function () use ($snapshot, $name, $city, $slug, $options): array {
            $mall = $this->malls->create([
                'slug' => $slug,
                'name' => $name,
                'address' => $snapshot['mall']['address'] ?? "{$name}, {$city}",
                'city' => $city,
                'timezone' => $options['timezone'] ?? 'Asia/Dhaka',
            ]);
            $this->malls->changeStatus($mall, MallStatus::Active);
            $this->audit->record(self::MARKER, $mall, ['source' => 'openstreetmap', 'osm' => $snapshot['mall']['osm'] ?? null, 'fetched_at' => $snapshot['fetched_at'] ?? null], mallId: $mall->getKey());

            $floors = [];
            $units = [];
            $taken = [];
            $shops = 0;
            $hours = 0;
            $skipped = [];

            foreach ($snapshot['places'] as $place) {
                $shopName = Str::limit(trim((string) ($place['name:en'] ?? $place['name'] ?? '')), 150, '');
                if ($shopName === '') {
                    continue;
                }
                [$floorCode, $floorName, $order] = $this->floorFor($place['level'] ?? null);
                $floor = $floors[$floorCode] ??= $this->floors->addFloor($mall, $floorCode, $floorName, $order, $order * 4.5);

                $kind = (string) ($place['shop'] ?? $place['amenity'] ?? 'other');
                $shopSlug = $this->uniqueSlug($shopName, $taken);
                $phone = $this->phone($place['phone'] ?? $place['contact:phone'] ?? null);
                $openingHours = OsmOpeningHours::parse($place['opening_hours'] ?? null);
                $website = $place['website'] ?? $place['contact:website'] ?? null;
                $description = implode(' ', array_filter([
                    $this->describe($shopName, $kind, $order, $floorName),
                    $website !== null ? "Website: {$website}" : null,
                    self::CREDIT,
                ]));

                try {
                    // One shop at a time, so a shop the directory refuses leaves nothing half made.
                    $withHours = DB::transaction(function () use ($mall, $kind, $shopSlug, $shopName, $description, $phone, $floor, $place, &$units, $openingHours): bool {
                        $shop = $this->shops->create($mall, $this->category($kind), [
                            'slug' => $shopSlug,
                            'name' => $shopName,
                            'description' => $description,
                            'contact_phone' => $phone,
                        ]);
                        $this->shops->changeStatus($shop, ShopStatus::Active, 'Imported from OpenStreetMap');
                        $this->shops->assignUnit($shop, $floor, $this->unitCode($place, $floor, $units));
                        if ($openingHours === null || $openingHours === []) {
                            return false;
                        }
                        $this->shops->setOpeningHours($shop, $openingHours);

                        return true;
                    });
                    $hours += (int) $withHours;
                    $shops++;
                } catch (BusinessRuleViolation $problem) {
                    $skipped[] = "{$shopName}: {$problem->getMessage()}";
                }
            }

            return ['mall' => $mall, 'floors' => count($floors), 'shops' => $shops, 'hours' => $hours, 'skipped' => $skipped];
        });
    }

    /**
     * Takes an imported mall off the site: it is archived (visitors can no
     * longer open it) and its slug is renamed so the same file can be imported
     * again. Its records stay, because other modules keep history about it
     * (the assistant's knowledge, page views, audit entries);
     * `php artisan migrate:fresh --seed` clears everything.
     *
     * @throws InvalidArgumentException when the mall was not imported by this importer
     */
    public function remove(Mall $mall): string
    {
        if (! $this->isImported($mall)) {
            throw new InvalidArgumentException("{$mall->slug} was not imported from OpenStreetMap; only imported malls can be removed this way.");
        }

        return DB::transaction(function () use ($mall): string {
            if ($mall->status !== MallStatus::Archived) {
                $this->malls->changeStatus($mall, MallStatus::Archived);
            }
            $renamed = Str::limit($mall->slug, 70, '').'-removed-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4));
            $mall->forceFill(['slug' => $renamed])->save();

            return $renamed;
        });
    }

    /**
     * The floor of an OpenStreetMap level: 0 is the Ground Floor (G), 1 the First Floor (F1), -1 the Basement (B1).
     *
     * @return array{0: string, 1: string, 2: int}
     */
    private function floorFor(mixed $level): array
    {
        $first = trim(explode(';', (string) $level)[0]);
        $number = is_numeric($first) ? (int) floor((float) $first) : 0;

        return match (true) {
            $number === -1 => ['B1', 'Basement', -1],
            $number < -1 => ['B'.abs($number), 'Basement '.abs($number), $number],
            $number === 0 => ['G', 'Ground Floor', 0],
            default => ['F'.$number, (self::ORDINALS[$number] ?? "Floor {$number}").(isset(self::ORDINALS[$number]) ? ' Floor' : ''), $number],
        };
    }

    private function describe(string $name, string $kind, int $order, string $floorName): string
    {
        $label = self::KINDS[$kind] ?? str_replace('_', ' ', $kind).' shop';
        $article = preg_match('/^[aeiouAEIOU]/', $label) === 1 && ! str_starts_with($label, 'u') ? 'an' : 'a';
        $where = $order < 0 ? "in the {$floorName}" : "on the {$floorName}";

        return "{$name} is {$article} {$label} {$where}.";
    }

    /**
     * @param  array<string, true>  $taken
     */
    private function uniqueSlug(string $name, array &$taken): string
    {
        $base = Str::limit(Str::slug($name) ?: 'shop', 90, '');
        $slug = $base;
        for ($n = 2; isset($taken[$slug]); $n++) {
            $slug = "{$base}-{$n}";
        }
        $taken[$slug] = true;

        return $slug;
    }

    /**
     * The unit from OpenStreetMap (addr:unit or ref) when it has one, otherwise the next free G-01, G-02 …
     *
     * @param  array<string, mixed>  $place
     * @param  array<string, array<string, true>>  $units
     */
    private function unitCode(array $place, Floor $floor, array &$units): string
    {
        $given = preg_replace('/[^A-Za-z0-9-]+/', '-', trim((string) ($place['addr:unit'] ?? $place['ref'] ?? '')));
        $code = Str::limit(trim((string) $given, '-'), 30, '');
        $used = &$units[$floor->code];
        $used ??= [];
        if ($code === '' || isset($used[$code])) {
            $n = 1;
            do {
                $code = sprintf('%s-%02d', $floor->code, $n++);
            } while (isset($used[$code]));
        }
        $used[$code] = true;

        return $code;
    }

    private function category(string $kind): ShopCategory
    {
        $slug = 'other';
        foreach (self::CATEGORIES as $category => $kinds) {
            if (in_array($kind, $kinds, true)) {
                $slug = $category;
                break;
            }
        }

        return ShopCategory::query()->where('slug', $slug)->first()
            ?? $this->categories->create($slug, self::CATEGORY_NAMES[$slug]);
    }

    private function phone(?string $value): ?string
    {
        $first = trim(explode(';', (string) $value)[0]);

        return $first !== '' && $this->phones->normalize($first) !== null ? $first : null;
    }
}
