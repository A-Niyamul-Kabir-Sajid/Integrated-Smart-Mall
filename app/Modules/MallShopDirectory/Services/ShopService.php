<?php

namespace App\Modules\MallShopDirectory\Services;

use App\Core\Exceptions\BusinessRuleViolation;
use App\Core\Services\PhoneNumberNormalizer;
use App\Modules\MallShopDirectory\Enums\MallStatus;
use App\Modules\MallShopDirectory\Enums\ShopStatus;
use App\Modules\MallShopDirectory\Events\ShopDirectoryChanged;
use App\Modules\MallShopDirectory\Events\ShopStatusChanged;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopCategory;
use App\Modules\MallShopDirectory\Models\ShopUnit;
use App\Modules\SharedPlatform\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates shops and moves them through their lifecycle. Other modules change
 * shop records only through this service.
 */
class ShopService
{
    /**
     * The most listed (active or closed) shops one mall may have: the shop spaces of its indoor
     * map. Drafts awaiting approval and archived shops hold no space and are not counted.
     */
    public const MAX_LISTED_SHOPS_PER_MALL = 16;

    public function __construct(
        private AuditLogger $audit,
        private PhoneNumberNormalizer $phones,
    ) {}

    /**
     * New shops start as drafts awaiting mall approval.
     *
     * @param  array{slug: string, name: string, description?: string|null, contact_phone?: string|null}  $data
     */
    public function create(Mall $mall, ShopCategory $category, array $data): Shop
    {
        if ($mall->status === MallStatus::Archived) {
            throw new BusinessRuleViolation('shop.mall_archived', __('Shops cannot be added to an archived mall.'));
        }

        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $data['slug']) !== 1) {
            throw new BusinessRuleViolation('shop.invalid_slug', __('A shop slug may only contain lower-case letters, digits and single hyphens.'));
        }

        if ($mall->shops()->where('slug', $data['slug'])->exists()) {
            throw new BusinessRuleViolation('shop.slug_taken', __('Another shop in this mall already uses this slug.'));
        }

        if (filled($data['contact_phone'] ?? null) && $this->phones->normalize($data['contact_phone']) === null) {
            throw new BusinessRuleViolation('shop.invalid_contact_phone', __('Enter a valid contact number, for example 01712345678.'));
        }

        return DB::transaction(function () use ($mall, $category, $data): Shop {
            $shop = $mall->shops()->create([
                ...$data,
                'shop_category_id' => $category->getKey(),
                'status' => ShopStatus::Draft,
            ]);

            $this->audit->record('shop.created', $shop, ['slug' => $shop->slug], $mall->getKey(), $shop->getKey());

            return $shop;
        });
    }

    /**
     * Changes the details a shop controls itself. The slug, category and status are
     * not part of the profile: the slug is the public address and status belongs to the
     * mall's approval flow.
     *
     * @param  array{name: string, description?: string|null, contact_phone?: string|null}  $data
     */
    public function updateProfile(Shop $shop, array $data): Shop
    {
        $name = trim($data['name']);

        if ($name === '' || mb_strlen($name) > 150) {
            throw new BusinessRuleViolation('shop.invalid_name', __('Enter a shop name of up to 150 characters.'));
        }

        if (filled($data['contact_phone'] ?? null) && $this->phones->normalize($data['contact_phone']) === null) {
            throw new BusinessRuleViolation('shop.invalid_contact_phone', __('Enter a valid contact number, for example 01712345678.'));
        }

        if ($shop->status === ShopStatus::Archived) {
            throw new BusinessRuleViolation('shop.archived', __('An archived shop cannot be edited.'));
        }

        return DB::transaction(function () use ($shop, $name, $data): Shop {
            $shop->update([
                'name' => $name,
                'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
                'contact_phone' => $data['contact_phone'] ?? null,
            ]);

            $this->audit->record('shop.profile_changed', $shop, ['fields' => array_keys($shop->getChanges())], $shop->mall_id, $shop->getKey());

            if ($shop->wasChanged('name')) {
                $this->directoryChanged($shop);
            }

            return $shop;
        });
    }

    /**
     * Places a shop in a physical unit. The floor must belong to the shop's own
     * mall, an ERD rule a foreign key cannot express.
     */
    public function assignUnit(Shop $shop, Floor $floor, string $unitCode, ?float $areaSqM = null): ShopUnit
    {
        if ($floor->mall_id !== $shop->mall_id) {
            throw new BusinessRuleViolation('shop_unit.floor_in_other_mall', __('The floor belongs to another mall.'));
        }

        if ($floor->status !== 'active') {
            throw new BusinessRuleViolation('shop_unit.floor_archived', __('Units cannot be assigned on an archived floor.'));
        }

        $unitCode = Str::upper(trim($unitCode));

        if (preg_match('/^[A-Z0-9][A-Z0-9-]{0,39}$/', $unitCode) !== 1) {
            throw new BusinessRuleViolation('shop_unit.invalid_code', __('A unit code uses letters, digits and hyphens, e.g. G-05.'));
        }

        $existing = $floor->shopUnits()->where('unit_code', $unitCode)->first();

        if ($existing !== null && $existing->status !== 'archived') {
            throw new BusinessRuleViolation('shop_unit.code_taken', __('Unit :code on this floor is already assigned.', ['code' => $unitCode]));
        }

        if ($areaSqM !== null && $areaSqM <= 0) {
            throw new BusinessRuleViolation('shop_unit.invalid_area', __('The unit area must be greater than zero.'));
        }

        return DB::transaction(function () use ($shop, $floor, $unitCode, $areaSqM, $existing): ShopUnit {
            // A released unit keeps its code (one row per floor and code), so a later tenant takes the same row over.
            $unit = $existing ?? new ShopUnit(['floor_id' => $floor->getKey(), 'unit_code' => $unitCode]);
            $unit->fill(['shop_id' => $shop->getKey(), 'area_sq_m' => $areaSqM, 'status' => 'open'])->save();

            $this->audit->record('shop.unit_assigned', $shop, ['unit_code' => $unitCode, 'floor' => $floor->code], $shop->mall_id, $shop->getKey());
            $this->directoryChanged($shop);

            return $unit;
        });
    }

    /**
     * Moves a shop to another category; used by the mall's administrators, who own the classification.
     */
    public function changeCategory(Shop $shop, ShopCategory $category): Shop
    {
        if ($shop->status === ShopStatus::Archived) {
            throw new BusinessRuleViolation('shop.archived', __('An archived shop cannot be edited.'));
        }

        $from = $shop->shop_category_id;
        $shop->update(['shop_category_id' => $category->getKey()]);

        if ($shop->wasChanged('shop_category_id')) {
            $this->audit->record('shop.category_changed', $shop, ['from' => $from, 'to' => $category->getKey()], $shop->mall_id, $shop->getKey());
        }

        return $shop;
    }

    /**
     * Gives a unit back: the shop no longer trades there. The record stays, archived, and the next
     * tenant of the same unit code takes it over.
     */
    public function releaseUnit(Shop $shop, ShopUnit $unit): ShopUnit
    {
        if ($unit->shop_id !== $shop->getKey()) {
            throw new BusinessRuleViolation('shop_unit.not_of_shop', __('This unit does not belong to the shop.'));
        }

        if ($unit->status === 'archived') {
            throw new BusinessRuleViolation('shop_unit.already_released', __('This unit is already released.'));
        }

        DB::transaction(function () use ($shop, $unit): void {
            $unit->update(['status' => 'archived']);

            $this->audit->record('shop.unit_released', $shop, ['unit_code' => $unit->unit_code], $shop->mall_id, $shop->getKey());
            $this->directoryChanged($shop);
        });

        return $unit;
    }

    /**
     * Replaces the shop's opening schedule (the format shared with the map
     * service, ShopSchedule): null for no opening hours (closed). Times are
     * local to the mall's time zone. A change is sent to the map service
     * after it commits (ShopDirectoryChanged).
     *
     * @param  array<string, mixed>|null  $schedule
     *
     * @throws BusinessRuleViolation opening_schedule.invalid
     */
    public function setOpeningSchedule(Shop $shop, ?array $schedule): Shop
    {
        $schedule = ShopSchedule::normalise($schedule);

        return DB::transaction(function () use ($shop, $schedule): Shop {
            $shop->forceFill(['opening_schedule' => $schedule])->save();

            $this->audit->record('shop.hours_changed', $shop, ['type' => $schedule['type'] ?? 'closed'], $shop->mall_id, $shop->getKey());

            if ($shop->wasChanged('opening_schedule')) {
                $this->directoryChanged($shop);
            }

            return $shop;
        });
    }

    /**
     * Replaces the shop's hours with weekly intervals in the earlier form
     * (ISO weekday 1 Monday … 7 Sunday, closes_next_day for past midnight,
     * equal times with closes_next_day for 24 hours), converted to the shared
     * schedule. No intervals means closed.
     *
     * @param  list<array{weekday: int, opens_at: string, closes_at: string, closes_next_day?: bool}>  $intervals
     */
    public function setOpeningHours(Shop $shop, array $intervals): void
    {
        $ranges = [];

        foreach ($intervals as $interval) {
            $ranges = [...$ranges, ...$this->weeklyRanges($interval)];
        }

        usort($ranges, fn (array $a, array $b): int => $a[0] <=> $b[0]);

        for ($i = 1; $i < count($ranges); $i++) {
            if ($ranges[$i][0] < $ranges[$i - 1][1]) {
                throw new BusinessRuleViolation('opening_hour.overlap', __('Opening intervals overlap.'));
            }
        }

        $this->setOpeningSchedule($shop, ShopSchedule::fromWeeklyIntervals($intervals));
    }

    public function changeStatus(Shop $shop, ShopStatus $to, ?string $reason = null): Shop
    {
        $from = $shop->status;

        if (! in_array($to, $from->allowedTransitions(), true)) {
            throw new BusinessRuleViolation('shop.invalid_status_transition', __('A :from shop cannot become :to.', ['from' => $from->value, 'to' => $to->value]));
        }

        DB::transaction(function () use ($shop, $from, $to, $reason): void {
            if ($to->isListed() && ! $from->isListed()) {
                $this->ensureMallHasRoom($shop);
            }

            $shop->update(['status' => $to]);

            $this->audit->record('shop.status_changed', $shop, array_filter([
                'from' => $from->value,
                'to' => $to->value,
                'reason' => $reason,
            ]), $shop->mall_id, $shop->getKey());

            ShopStatusChanged::dispatch($shop->getKey(), $shop->mall_id, $from, $to);
            $this->directoryChanged($shop);
        });

        return $shop;
    }

    /**
     * Refuses a shop that would take the mall past its map's shop spaces. The mall row is locked
     * so two approvals at the same moment cannot both take the last space.
     *
     * @throws BusinessRuleViolation shop.mall_full
     */
    private function ensureMallHasRoom(Shop $shop): void
    {
        Mall::query()->whereKey($shop->mall_id)->lockForUpdate()->first();

        $listed = Shop::query()
            ->where('mall_id', $shop->mall_id)
            ->whereIn('status', [ShopStatus::Active->value, ShopStatus::Closed->value])
            ->count();

        if ($listed >= self::MAX_LISTED_SHOPS_PER_MALL) {
            throw new BusinessRuleViolation('shop.mall_full', __('This mall already has :max shops, as many as its map has room for. Archive a shop that has left before opening another.', ['max' => self::MAX_LISTED_SHOPS_PER_MALL]));
        }
    }

    /**
     * Converts one interval into [start, end) minute ranges on a Monday-00:00
     * weekly timeline, splitting Sunday-night intervals that wrap into Monday.
     *
     * @param  array{weekday: int, opens_at: string, closes_at: string, closes_next_day?: bool}  $interval
     * @return list<array{0: int, 1: int}>
     */
    private function weeklyRanges(array $interval): array
    {
        $weekday = (int) $interval['weekday'];

        if ($weekday < 1 || $weekday > 7) {
            throw new BusinessRuleViolation('opening_hour.invalid_weekday', __('Weekdays run from 1 (Monday) to 7 (Sunday).'));
        }

        $opens = $this->minutes($interval['opens_at']);
        $closes = $this->minutes($interval['closes_at']);
        $nextDay = (bool) ($interval['closes_next_day'] ?? false);

        if (! $nextDay && $closes <= $opens) {
            throw new BusinessRuleViolation('opening_hour.closes_before_opening', __('Closing time must be after opening time, or mark the interval as closing the next day.'));
        }

        $start = ($weekday - 1) * 1440 + $opens;
        $end = match (true) {
            ! $nextDay => ($weekday - 1) * 1440 + $closes,
            $closes === $opens => $start + 1440,
            default => $weekday * 1440 + $closes,
        };

        $week = 7 * 1440;

        return $end <= $week ? [[$start, $end]] : [[$start, $week], [0, $end - $week]];
    }

    /**
     * Raises the shop's directory version and tells the map service, after the commit.
     * Call inside the transaction of the change.
     */
    private function directoryChanged(Shop $shop): void
    {
        $shop->increment('directory_version');
        // Read back: the model may not hold the column's default, and the increment is atomic in the database.
        $version = (int) $shop->newQuery()->whereKey($shop->getKey())->value('directory_version');
        $shop->forceFill(['directory_version' => $version])->syncOriginalAttribute('directory_version');

        ShopDirectoryChanged::dispatch($shop->getKey(), $shop->mall_id, $version);
    }

    private function minutes(string $time): int
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::00)?$/', $time, $parts) !== 1) {
            throw new BusinessRuleViolation('opening_hour.invalid_time', __(':time is not a valid 24-hour time.', ['time' => $time]));
        }

        return ((int) $parts[1]) * 60 + (int) $parts[2];
    }
}
