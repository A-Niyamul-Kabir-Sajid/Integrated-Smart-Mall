<?php

namespace Tests\Feature\Modules\ShopOwnerOperations;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\MembershipService;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\ProductsCatalogue\Models\Product;
use App\Modules\ProductsCatalogue\Models\ProductVariant;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use App\Modules\ShopOwnerOperations\Enums\ShopArea;
use App\Modules\ShopOwnerOperations\Enums\ShopFunction;
use App\Modules\ShopOwnerOperations\Models\ShopOrder;
use App\Modules\ShopOwnerOperations\Models\ShopStaffFunction;
use App\Modules\ShopOwnerOperations\Services\ShopAccessService;
use App\Modules\ShopOwnerOperations\Services\StockService;
use App\Modules\ShopOwnerOperations\Services\SupportService;
use App\Modules\ShopOwnerOperations\Services\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The shop workspace shell of the UI refresh: every workspace page has the grouped side menu,
 * the menu offers only the areas the member may open, and its counts come from the records.
 */
class WorkspaceShellTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create(['name' => 'Cafe Brew']);
        $this->owner = User::factory()->create();
        app(MembershipService::class)->grantShopRole($this->owner, $this->shop, RoleCode::ShopOwner);
    }

    private function staff(ShopFunction $function): User
    {
        $user = User::factory()->create();
        $membership = app(MembershipService::class)->grantShopRole($user, $this->shop, RoleCode::ShopStaff);
        ShopStaffFunction::query()->create(['shop_membership_id' => $membership->getKey(), 'staff_function' => $function]);

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function areaLinks(): array
    {
        return [
            ShopArea::Stock->value => route('workspace.stock.index', $this->shop),
            ShopArea::Orders->value => route('workspace.orders.index', $this->shop),
            ShopArea::Promotions->value => route('workspace.promotions.index', $this->shop),
            ShopArea::Support->value => route('workspace.support.index', $this->shop),
            ShopArea::Maintenance->value => route('workspace.maintenance.index', $this->shop),
        ];
    }

    public function test_an_inner_workspace_page_has_the_shell_with_breadcrumb_title_and_the_owners_full_menu(): void
    {
        $page = $this->actingAs($this->owner)->get(route('workspace.stock.index', $this->shop))->assertOk();

        $page->assertSee('data-area="workspace"', false)
            ->assertSee('<title>Stock · Cafe Brew · Smart Mall</title>', false)
            ->assertSeeInOrder(['Shop workspace', '/', 'Stock'])
            ->assertSeeInOrder(['Sell', 'Products', 'Customers', 'Insights', 'Shop']);

        foreach ([...array_values($this->areaLinks()), route('workspace.catalogue.index', $this->shop), route('workspace.reviews.index', $this->shop),
            route('workspace.insights.index', $this->shop), route('workspace.staff.index', $this->shop), route('workspace.profile.edit', $this->shop)] as $link) {
            $page->assertSee('href="'.$link.'"', false);
        }

        $page->assertSee('aria-current="page"', false);
    }

    public function test_the_menu_offers_a_staff_member_only_what_their_function_opens(): void
    {
        foreach ([ShopFunction::Cashier, ShopFunction::CatalogueEditor, ShopFunction::Manager] as $function) {
            $member = $this->staff($function);
            $areas = app(ShopAccessService::class)->areasFor($member, $this->shop);
            $page = $this->actingAs($member)->get(route('workspace.dashboard', $this->shop))->assertOk();

            foreach ($this->areaLinks() as $area => $link) {
                in_array(ShopArea::from($area), $areas, true)
                    ? $page->assertSee('href="'.$link.'"', false)
                    : $page->assertDontSee('href="'.$link.'"', false);
            }

            // Every member keeps the catalogue and the review inbox; management pages stay with those who manage the shop.
            $page->assertSee('href="'.route('workspace.catalogue.index', $this->shop).'"', false)
                ->assertSee('href="'.route('workspace.reviews.index', $this->shop).'"', false)
                ->assertDontSee('href="'.route('workspace.staff.index', $this->shop).'"', false)
                ->assertDontSee('href="'.route('workspace.insights.index', $this->shop).'"', false)
                ->assertSee('Your role: '.$function->label());
        }
    }

    public function test_a_shop_waiting_for_approval_opens_no_area_in_the_menu(): void
    {
        $draft = Shop::factory()->draft()->create();
        app(MembershipService::class)->grantShopRole($this->owner, $draft, RoleCode::ShopOwner);

        $page = $this->actingAs($this->owner)->get(route('workspace.dashboard', $draft))->assertOk()->assertSee('Waiting for mall approval');

        $page->assertDontSee('href="'.route('workspace.orders.index', $draft).'"', false)
            ->assertDontSee('href="'.route('workspace.stock.index', $draft).'"', false)
            ->assertSee('href="'.route('workspace.profile.edit', $draft).'"', false);
    }

    public function test_orders_and_messages_waiting_for_the_shop_are_counted_in_the_menu_and_on_the_overview(): void
    {
        ShopOrder::factory()->count(2)->for($this->shop)->create(['status' => 'requested']);
        ShopOrder::factory()->for($this->shop)->create(['status' => 'accepted']);
        app(SupportService::class)->open(User::factory()->create(), $this->shop, ['subject' => 'Wrong item', 'kind' => 'complaint', 'body' => 'I received tea instead of coffee.']);

        $page = $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->shop))->assertOk();

        $this->assertSame(2, $page->viewData('ordersToConfirm'));
        $this->assertSame(1, $page->viewData('unansweredMessages'));
        $page->assertSeeInOrder(['Orders waiting for you to confirm', '2'])
            ->assertSeeInOrder(['Unanswered customer messages', '1'])
            ->assertSee('href="'.route('workspace.orders.index', [$this->shop, 'status' => 'requested']).'"', false);

        $badges = collect(app(WorkspaceNavigation::class)->sections($this->owner, $this->shop))->flatMap(fn (array $section): array => $section['items'])->pluck('badge', 'label');
        $this->assertSame(2, $badges['Orders']);
        $this->assertSame(1, $badges['Customer messages']);
        $this->assertSame(0, $badges['Sales']);
    }

    public function test_the_overview_watches_stock_only_for_members_who_manage_stock(): void
    {
        $listing = ShopProduct::factory()->for($this->shop)->for(ProductVariant::factory()->for(Product::factory()->create(['name' => 'Butter Croissant'])), 'variant')->create();
        app(StockService::class)->receive($this->owner, $listing, 2);
        app(StockService::class)->setThreshold($this->owner, $listing, 5);

        $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->shop))
            ->assertOk()->assertSee('Stock watch')->assertSeeInOrder(['Butter Croissant', 'Low stock'])->assertSee('1 item low');

        $this->actingAs($this->staff(ShopFunction::Cashier))->get(route('workspace.dashboard', $this->shop))
            ->assertOk()->assertDontSee('Stock watch')->assertDontSee('Butter Croissant');
    }

    public function test_the_workspace_search_finds_catalogue_listings_by_product_name_or_sku(): void
    {
        $coffee = ProductVariant::factory()->for(Product::factory()->create(['name' => 'Cold Coffee']));
        $espresso = ProductVariant::factory()->for(Product::factory()->create(['name' => 'Espresso']));
        ShopProduct::factory()->for($this->shop)->for($coffee, 'variant')->create(['seller_sku' => 'CB-100']);
        ShopProduct::factory()->for($this->shop)->for($espresso, 'variant')->create(['seller_sku' => 'CB-200']);

        $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->shop))
            ->assertSee('action="'.route('workspace.catalogue.index', $this->shop).'"', false);

        $this->get(route('workspace.catalogue.index', [$this->shop, 'q' => 'COFFEE']))->assertOk()->assertSee('CB-100')->assertDontSee('CB-200')->assertSee('Clear search');
        $this->get(route('workspace.catalogue.index', [$this->shop, 'q' => 'cb-2']))->assertOk()->assertSee('CB-200')->assertDontSee('CB-100');
        $this->get(route('workspace.catalogue.index', [$this->shop, 'q' => '%']))->assertOk()->assertDontSee('CB-100')->assertDontSee('CB-200');
        $this->get(route('workspace.catalogue.index', [$this->shop, 'q' => str_repeat('a', 101)]))->assertSessionHasErrors('q');
    }

    public function test_the_shell_is_not_shown_to_guests_or_members_of_other_shops(): void
    {
        $this->get(route('workspace.catalogue.index', $this->shop))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('workspace.catalogue.index', $this->shop))->assertForbidden();
    }
}
