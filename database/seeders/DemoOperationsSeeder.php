<?php

namespace Database\Seeders;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\AccountsAccess\Services\RoleAssignmentService;
use App\Modules\MallOwnerAdmin\Models\WorkOrder;
use App\Modules\MallOwnerAdmin\Services\WorkOrderService;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopCategory;
use App\Modules\ShopOwnerOperations\Enums\MaintenanceStatus;
use App\Modules\ShopOwnerOperations\Models\MaintenanceRequest;
use App\Modules\ShopOwnerOperations\Services\MaintenanceRequestService;
use App\Modules\ShopOwnerOperations\Services\ShopApplicationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Simulated work for the mall administrators' "Needs attention" queues, so the demo mall's overview has
 * something waiting in each: shop applications, maintenance requests and work orders. (Complaints come from
 * DemoSalesHistorySeeder and reported reviews from DemoReviewsSeeder.)
 *
 * Everything goes through the real services, so their rules and status transitions apply. The applicants and
 * the owners of Gadget Hub and Book Nook are accounts at sim.demo.test (password "password"). Running the seeder
 * again adds nothing that is already there: applications by shop name, requests by shop and title, work orders
 * by title. Requires DemoMallSeeder and DemoAccountsSeeder. Never run against real data.
 */
class DemoOperationsSeeder extends Seeder
{
    /**
     * Pending applications: [applicant local part, applicant name, shop name, shop category slug, message, days ago].
     */
    private const APPLICATIONS = [
        ['nasrin', 'Nasrin Akter (simulated)', 'Nakshi Kantha Corner', 'fashion', 'Hand-stitched kantha quilts, saris and cushion covers from Jessore artisans. We would like a small unit on the first floor.', 2],
        ['tanvir', 'Tanvir Ahmed (simulated)', 'Kids Planet Toys', 'other', 'Educational toys, puzzles and school bags. We already run two shops in Khulna city.', 4],
        ['sharmin', 'Sharmin Sultana (simulated)', 'Glow Beauty Bar', 'health-beauty', 'Skin care, cosmetics and a small nail bar. We need a water connection in the unit.', 6],
        ['rafiq', 'Rafiq Islam (simulated)', 'Spice Route Kitchen', 'food-drinks', 'Bangladeshi and Thai rice bowls for the food court, open until 11 pm.', 9],
    ];

    /**
     * An application the mall turned down: [applicant local part, applicant name, shop name, category, message, reason].
     */
    private const REJECTED = ['karim', 'Karim Uddin (simulated)', 'Quick Vape Lounge', 'other', 'Vape juices and a small lounge.', 'The mall does not allow smoking or vaping shops.'];

    /**
     * Simulated owners of shops that have no demo account yet: shop name => [local part, name].
     */
    private const OWNERS = [
        'Gadget Hub' => ['gadget.owner', 'Gadget Hub Owner (simulated)'],
        'Book Nook' => ['book.owner', 'Book Nook Owner (simulated)'],
    ];

    /**
     * Maintenance requests: [key, shop, title, description, category, priority, days ago, what happens next].
     * Next: "open" (left waiting), "acknowledged", "work order" (a work order is made and assigned), "started"
     * (a work order is made, assigned and started) or "resolved".
     */
    private const REQUESTS = [
        ['sink', 'Cafe Brew', 'Sink drain blocked behind the counter', 'The washing-up sink behind the counter drains very slowly and smells since this morning.', 'plumbing', 'urgent', 0, 'open'],
        ['lights', 'Cafe Brew', 'Flickering lights over the seating area', 'Three of the ceiling lights over the window tables flicker in the evening.', 'electrical', 'normal', 3, 'work order'],
        ['ac', 'Gadget Hub', 'Air conditioning not cooling the display area', 'The unit is above 30 °C in the afternoon; phones on the display tables get warm.', 'air_conditioning', 'urgent', 2, 'started'],
        ['shutter', 'Gadget Hub', 'Shutter lock sticks at closing time', 'The front shutter lock needs several tries to close at 9 pm.', 'security', 'normal', 1, 'open'],
        ['stain', 'Book Nook', 'Water stain on the ceiling near the back shelves', 'A brown stain is growing on the ceiling above the children’s books. Nothing is dripping yet.', 'plumbing', 'normal', 5, 'acknowledged'],
        ['carpet', 'Book Nook', 'Deep clean of the carpet after a juice spill', 'A customer spilt juice on the reading corner carpet.', 'cleaning', 'low', 12, 'resolved'],
    ];

    /**
     * Work orders of the mall's own: [title, description, floor code, location, priority, days ago, assigned, started].
     */
    private const WORK_ORDERS = [
        ['Ground floor washroom tap leaking', 'The middle tap in the west washroom leaks constantly; the floor stays wet.', 'G', 'Washroom (West), next to Cafe Brew', 'urgent', 1, true, false],
        ['Escalator handrail making noise', 'The up escalator’s left handrail squeaks and jerks now and then.', 'G', 'Central escalator, going up', 'normal', 2, false, false],
        ['Replace faded parking level signs', 'Bay numbers on pillars B3 to B8 are hard to read.', 'B1', 'Basement parking, row B', 'low', 7, false, false],
        ['Food court exhaust fan service', 'Quarterly cleaning of the food court exhaust fans and filters.', 'F1', 'Food court kitchen side', 'normal', 4, true, true],
    ];

    public function __construct(
        private readonly ShopApplicationService $applications,
        private readonly MaintenanceRequestService $maintenance,
        private readonly WorkOrderService $workOrders,
        private readonly MembershipService $memberships,
        private readonly RoleAssignmentService $roles,
    ) {}

    public function run(): void
    {
        $mall = Mall::query()->where('slug', DemoMallSeeder::MALL_SLUG)->first();
        $administrator = User::query()->where('email', 'mall.admin@demo.test')->first();
        $cafeOwner = User::query()->where('email', 'owner@demo.test')->first();

        if ($mall === null || $administrator === null || $cafeOwner === null) {
            return;
        }

        $this->seedApplications($mall, $administrator);
        $this->seedMaintenance($mall, $administrator, $cafeOwner);
        $this->seedWorkOrders($mall, $administrator);
    }

    private function seedApplications(Mall $mall, User $administrator): void
    {
        foreach (self::APPLICATIONS as [$who, $name, $shop, $category, $message, $daysAgo]) {
            if (! $this->shopExists($mall, $shop)) {
                $application = $this->applications->apply($this->account($who, $name), $mall, $this->category($category), ['name' => $shop, 'message' => $message]);
                $this->backdate($application, $daysAgo);
            }
        }

        [$who, $name, $shop, $category, $message, $reason] = self::REJECTED;

        if (! $this->shopExists($mall, $shop)) {
            $application = $this->applications->apply($this->account($who, $name), $mall, $this->category($category), ['name' => $shop, 'message' => $message]);
            $this->applications->reject($administrator, $application, $reason);
            $this->backdate($application, 15);
        }
    }

    private function seedMaintenance(Mall $mall, User $administrator, User $cafeOwner): void
    {
        $owners = ['Cafe Brew' => $cafeOwner];

        foreach (self::OWNERS as $shopName => [$who, $name]) {
            $owner = $this->account($who, $name);
            $this->memberships->grantShopRole($owner, $this->shop($mall, $shopName), RoleCode::ShopOwner);
            $owners[$shopName] = $owner;
        }

        foreach (self::REQUESTS as [, $shopName, $title, $description, $category, $priority, $daysAgo, $next]) {
            $shop = $this->shop($mall, $shopName);

            if (MaintenanceRequest::query()->where('shop_id', $shop->getKey())->where('title', $title)->exists()) {
                continue;
            }

            $request = $this->maintenance->create($owners[$shopName], $shop, compact('title', 'description', 'category', 'priority'));

            match ($next) {
                'acknowledged' => $this->maintenance->updateStatus($administrator, $request, MaintenanceStatus::Acknowledged),
                'work order' => $this->workOrders->assign($administrator, $this->workOrders->create($administrator, $mall, [], $request), $administrator, now($mall->timezone)->addDays(2)->toDateString()),
                'started' => $this->workOrders->start($administrator, $this->workOrders->assign($administrator, $this->workOrders->create($administrator, $mall, [], $request), $administrator)),
                'resolved' => $this->resolveRequest($administrator, $request),
                default => null,
            };

            $this->backdate($request, $daysAgo);
            WorkOrder::query()->where('maintenance_request_id', $request->getKey())->get()->each(fn (WorkOrder $order) => $this->backdate($order, $daysAgo));
        }
    }

    private function resolveRequest(User $administrator, MaintenanceRequest $request): void
    {
        $this->maintenance->updateStatus($administrator, $request, MaintenanceStatus::Acknowledged);
        $this->maintenance->updateStatus($administrator, $request, MaintenanceStatus::InProgress);
        $this->maintenance->updateStatus($administrator, $request, MaintenanceStatus::Resolved, 'Carpet shampooed and dried overnight.');
    }

    private function seedWorkOrders(Mall $mall, User $administrator): void
    {
        foreach (self::WORK_ORDERS as [$title, $description, $floorCode, $location, $priority, $daysAgo, $assigned, $started]) {
            if (WorkOrder::query()->where('mall_id', $mall->getKey())->where('title', $title)->exists()) {
                continue;
            }

            $floor = Floor::query()->where('mall_id', $mall->getKey())->where('code', $floorCode)->first();
            $order = $this->workOrders->create($administrator, $mall, [
                'title' => $title,
                'description' => $description,
                'floor_id' => $floor?->getKey(),
                'location_note' => $location,
                'priority' => $priority,
            ]);

            if ($assigned) {
                $this->workOrders->assign($administrator, $order, $administrator);
            }

            if ($started) {
                $this->workOrders->start($administrator, $order);
            }

            $this->backdate($order, $daysAgo);
        }
    }

    private function account(string $localPart, string $name): User
    {
        $email = $localPart.'@sim.demo.test';
        $user = User::query()->where('email', $email)->first() ?? User::query()->create([
            'display_name' => $name,
            'email' => $email,
            'password_hash' => DemoAccountsSeeder::PASSWORD,
            'email_verified_at' => now(),
        ]);
        $this->roles->assignPlatformRole($user, RoleCode::Customer);

        return $user;
    }

    private function shopExists(Mall $mall, string $name): bool
    {
        return Shop::query()->whereBelongsTo($mall)->where('slug', Str::slug($name))->exists();
    }

    private function shop(Mall $mall, string $name): Shop
    {
        return Shop::query()->whereBelongsTo($mall)->where('name', $name)->firstOrFail();
    }

    private function category(string $slug): ShopCategory
    {
        return ShopCategory::query()->where('slug', $slug)->firstOrFail();
    }

    /**
     * Dates the record as if it was raised that many days ago (its history keeps today's times).
     */
    private function backdate(Model $record, int $daysAgo): void
    {
        if ($daysAgo === 0) {
            return;
        }

        $at = now()->subDays($daysAgo)->setTime(10, 30);
        DB::table($record->getTable())->where($record->getKeyName(), $record->getKey())->update(['created_at' => $at, 'updated_at' => $at]);
    }
}
