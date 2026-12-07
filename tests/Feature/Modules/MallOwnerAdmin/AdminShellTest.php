<?php

namespace Tests\Feature\Modules\MallOwnerAdmin;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\AccountsAccess\Services\RoleAssignmentService;
use App\Modules\MallOwnerAdmin\Services\AdminNavigation;
use App\Modules\MallOwnerAdmin\Services\ComplaintService;
use App\Modules\MallOwnerAdmin\Services\WorkOrderService;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\ParkingFacilities\Models\ParkingZone;
use App\Modules\SharedPlatform\Notifications\SystemNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The mall admin shell of the UI refresh: every admin page has the grouped side menu with
 * live waiting counts, and the overview shows tenants, parking, quick links and recent changes.
 */
class AdminShellTest extends TestCase
{
    use RefreshDatabase;

    private Mall $mall;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mall = Mall::factory()->create(['name' => 'Harbour Mall']);
        $this->admin = User::factory()->create();
        app(MembershipService::class)->grantMallRole($this->admin, $this->mall, RoleCode::MallAdmin);
    }

    public function test_an_inner_admin_page_has_the_shell_with_breadcrumb_title_and_grouped_menu(): void
    {
        $page = $this->actingAs($this->admin)->get(route('mall-admin.floors.index', $this->mall))->assertOk();

        $page->assertSee('data-area="admin"', false)
            ->assertSee('<title>Floors · Harbour Mall · Smart Mall</title>', false)
            ->assertSeeInOrder(['Mall admin', '/', 'Floors'])
            ->assertSeeInOrder(['Tenants', 'Operations', 'Customer care', 'Insights', 'Assistant', 'Settings'])
            ->assertSee('href="'.route('mall-admin.work-orders.index', $this->mall).'"', false)
            ->assertSee('href="'.route('mall-admin.activity.index', $this->mall).'"', false)
            ->assertSee('action="'.route('mall-admin.shops.index', $this->mall).'"', false)
            ->assertSee('href="'.route('malls.show', ['publicMall' => $this->mall->slug]).'"', false);
    }

    public function test_complaints_waiting_are_counted_in_the_menu_on_every_admin_page(): void
    {
        $customer = User::factory()->create();
        app(ComplaintService::class)->file($customer, $this->mall, null, ['category' => 'noise', 'subject' => 'Loud music', 'description' => 'The music near the atrium is far too loud.']);

        $badges = collect(app(AdminNavigation::class)->sections($this->admin, $this->mall))->flatMap(fn (array $section): array => $section['items'])->pluck('badge', 'label');

        $this->assertSame(1, $badges['Complaints']);
        $this->assertSame(0, $badges['Shop applications']);
        $this->actingAs($this->admin)->get(route('mall-admin.floors.index', $this->mall))->assertOk()->assertSeeInOrder(['Complaints', '1', 'waiting']);
    }

    public function test_only_platform_administrators_are_offered_the_shared_category_tree(): void
    {
        $categories = 'href="'.route('mall-admin.categories.index').'"';
        $this->actingAs($this->admin)->get(route('mall-admin.dashboard', $this->mall))->assertOk()->assertDontSee($categories, false);
        $this->get(route('mall-admin.categories.index'))->assertForbidden();

        $platform = User::factory()->create();
        app(RoleAssignmentService::class)->assignPlatformRole($platform, RoleCode::PlatformAdmin);
        $this->actingAs($platform)->get(route('mall-admin.dashboard', $this->mall))->assertOk()->assertSee($categories, false);
        $this->get(route('mall-admin.categories.index'))->assertOk()->assertSee('data-area="admin"', false);
    }

    public function test_the_overview_shows_recent_changes_quick_links_and_parking_floors(): void
    {
        app(WorkOrderService::class)->create($this->admin, $this->mall, ['title' => 'Fix the door', 'description' => 'The main door sticks.', 'priority' => 'low']);
        $basement = Floor::factory()->create(['mall_id' => $this->mall->getKey(), 'code' => 'B1', 'name' => 'Basement Parking', 'sort_order' => -1]);
        ParkingZone::factory()->count(2)->create(['floor_id' => $basement->getKey(), 'capacity' => 70]);

        $page = $this->actingAs($this->admin)->get(route('mall-admin.dashboard', $this->mall))->assertOk();

        $this->assertNotEmpty($page->viewData('recentChanges'));
        $page->assertSee('Recent changes')
            ->assertSee($page->viewData('recentChanges')->first()->action)
            ->assertSeeInOrder(['Quick links', 'Shops', 'News &amp; events', 'Reports'], false)
            ->assertSeeInOrder(['Basement Parking', '2 parking zones', '140 spaces']);
    }

    public function test_the_admin_shell_stays_closed_to_other_accounts(): void
    {
        $this->get(route('mall-admin.floors.index', $this->mall))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('mall-admin.floors.index', $this->mall))->assertForbidden();
    }

    public function test_the_header_notification_bell_renders_a_dropdown_with_waiting_items_and_recent_notices(): void
    {
        $emptyPage = $this->actingAs($this->admin)->get(route('mall-admin.floors.index', $this->mall))->assertOk();
        $emptyPage->assertSee('data-notification-dropdown', false)
            ->assertSee('All caught up')
            ->assertSee('Nothing needs your attention right now.')
            ->assertSee('href="'.route('mall-admin.dashboard', $this->mall).'#attention"', false);

        $customer = User::factory()->create();
        app(ComplaintService::class)->file($customer, $this->mall, null, [
            'category' => 'noise',
            'subject' => 'Loud music',
            'description' => 'The music near the atrium is far too loud.',
        ]);
        $this->admin->notifyNow(new SystemNotice(
            title: 'Map sync ready',
            body: 'New mall hours have been published.',
            actionUrl: route('mall-admin.floors.index', $this->mall),
        ));

        $activePage = $this->actingAs($this->admin)->get(route('mall-admin.floors.index', $this->mall))->assertOk();
        $activePage->assertSee('data-notification-dropdown', false)
            ->assertSee('3 waiting')
            ->assertSee('Waiting for review')
            ->assertSee('Recent notices')
            ->assertSee('Loud music')
            ->assertSee('Map sync ready')
            ->assertSee('New mall hours have been published.')
            ->assertSee('View all on overview');
    }
}
