<?php

namespace Tests\Feature\Seeders;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallOwnerAdmin\Enums\WorkOrderStatus;
use App\Modules\MallOwnerAdmin\Models\WorkOrder;
use App\Modules\MallOwnerAdmin\Services\MallOverviewService;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\ShopOwnerOperations\Enums\ApplicationStatus;
use App\Modules\ShopOwnerOperations\Enums\MaintenanceStatus;
use App\Modules\ShopOwnerOperations\Models\MaintenanceRequest;
use App\Modules\ShopOwnerOperations\Models\ShopApplication;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoMallSeeder;
use Database\Seeders\DemoOperationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoOperationsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_overview_has_applications_maintenance_requests_and_work_orders_waiting(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoOperationsSeeder::class]);
        $mall = Mall::query()->sole();
        $administrator = User::query()->where('email', 'mall.admin@demo.test')->sole();

        $waiting = app(MallOverviewService::class)->summary($administrator, $mall)['waiting'];

        $this->assertSame(4, $waiting['applications']);
        $this->assertSame(5, $waiting['maintenance']);
        $this->assertSame(6, $waiting['work_orders']);
        $this->assertSame(1, ShopApplication::query()->where('status', ApplicationStatus::Rejected)->count(), 'one application the mall turned down');
        $this->assertSame(['acknowledged', 'acknowledged', 'in_progress', 'open', 'open', 'resolved'], MaintenanceRequest::query()->pluck('status')->map(fn (MaintenanceStatus $status): string => $status->value)->sort()->values()->all());
        $this->assertSame(['assigned', 'assigned', 'in_progress', 'in_progress', 'open', 'open'], WorkOrder::query()->pluck('status')->map(fn (WorkOrderStatus $status): string => $status->value)->sort()->values()->all());
        $this->assertSame(['Cafe Brew', 'Gadget Hub'], WorkOrder::query()->whereNotNull('maintenance_request_id')->with('shop')->get()->pluck('shop.name')->sort()->values()->all());
        $this->assertTrue(MaintenanceRequest::query()->where('title', 'Water stain on the ceiling near the back shelves')->sole()->created_at->lt(now()->subDays(4)), 'requests are dated in the past');

        $this->assertTrue(auth()->attempt(['email' => 'gadget.owner@sim.demo.test', 'password' => DemoAccountsSeeder::PASSWORD]), 'the simulated owners can sign in');
        $this->get(route('mall-admin.dashboard', $mall))->assertForbidden();
        $this->actingAs($administrator)->get(route('mall-admin.dashboard', $mall))->assertOk()->assertSeeInOrder(['Shop applications', 'Maintenance requests']);
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $this->seed([DemoMallSeeder::class, DemoAccountsSeeder::class, DemoOperationsSeeder::class]);
        $counts = fn (): array => [ShopApplication::query()->count(), MaintenanceRequest::query()->count(), WorkOrder::query()->count(), User::query()->count()];
        $before = $counts();

        $this->seed(DemoOperationsSeeder::class);

        $this->assertSame([5, 6, 6], array_slice($before, 0, 3));
        $this->assertSame($before, $counts());
    }

    public function test_nothing_is_seeded_without_the_demo_mall(): void
    {
        $this->seed(DemoOperationsSeeder::class);

        $this->assertSame(0, ShopApplication::query()->count() + MaintenanceRequest::query()->count() + WorkOrder::query()->count());
    }
}
