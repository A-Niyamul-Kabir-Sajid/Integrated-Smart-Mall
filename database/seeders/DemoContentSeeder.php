<?php

namespace Database\Seeders;

use App\Modules\AccountsAccess\Enums\RoleCode;
use App\Modules\AccountsAccess\Models\User;
use App\Modules\AccountsAccess\Services\RoleAssignmentService;
use App\Modules\FavouritesPreferences\Models\ShoppingList;
use App\Modules\FavouritesPreferences\Services\FavouriteService;
use App\Modules\FavouritesPreferences\Services\PreferenceService;
use App\Modules\FavouritesPreferences\Services\ShoppingListService;
use App\Modules\MallOwnerAdmin\Models\Announcement;
use App\Modules\MallOwnerAdmin\Models\Complaint;
use App\Modules\MallOwnerAdmin\Models\MapDisplay;
use App\Modules\MallOwnerAdmin\Services\AnnouncementService;
use App\Modules\MallOwnerAdmin\Services\ComplaintService;
use App\Modules\MallOwnerAdmin\Services\MapDisplayService;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\ParkingFacilities\Models\ParkingZone;
use App\Modules\ParkingFacilities\Services\ParkingService;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use App\Modules\PurchaseVerification\Models\Purchase;
use App\Modules\ShopOwnerOperations\Enums\ShopFunction;
use App\Modules\ShopOwnerOperations\Models\ShopOrder;
use App\Modules\ShopOwnerOperations\Models\ShopPromotion;
use App\Modules\ShopOwnerOperations\Models\ShopStaffInvitation;
use App\Modules\ShopOwnerOperations\Models\StockMovement;
use App\Modules\ShopOwnerOperations\Models\SupportThread;
use App\Modules\ShopOwnerOperations\Services\OrderService;
use App\Modules\ShopOwnerOperations\Services\PromotionService;
use App\Modules\ShopOwnerOperations\Services\ReturnService;
use App\Modules\ShopOwnerOperations\Services\SaleService;
use App\Modules\ShopOwnerOperations\Services\StaffService;
use App\Modules\ShopOwnerOperations\Services\StockService;
use App\Modules\ShopOwnerOperations\Services\SupportService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * One of every kind of content the demo mall can hold that the other demo seeders leave empty (Jira ISM-202):
 * notices and events, map ads and signs, favourites, a shopping list, preferences, a saved parking spot, shop
 * promotions and a coupon, stock deliveries, support conversations, a staff invitation, orders in each state,
 * sales with returns and an exchange, and complaints with their history.
 *
 * Everything goes through the real services, so their rules apply. The shop is Cafe Brew, run by
 * owner@demo.test. customer@demo.test keeps the favourites, list, parking spot, preferences and support
 * conversations; orders, sales, returns and complaints come from shopper@sim.demo.test (password "password"),
 * because the demo customer already holds as many open orders and complaints as the services allow. Running the
 * seeder again adds nothing that is already there. No record is marked SIM-, so DemoSalesHistorySeeder never
 * removes it. Requires DemoMallSeeder and DemoAccountsSeeder. Never run against real data.
 */
class DemoContentSeeder extends Seeder
{
    public const SHOPPER_EMAIL = 'shopper@sim.demo.test';

    /**
     * Events: [title, body, location, starts in (hours from now), lasts (hours)]. One is running while seeding.
     */
    private const EVENTS = [
        ['Winter Book Fair', 'Publishers from Khulna and Dhaka bring new Bangla and English titles, with readings for children every afternoon.', 'Centre atrium, Ground Floor', 72, 10],
        ['Kids Drawing Competition', 'Children aged 5 to 12 draw "My favourite place in Khulna". Paper and colours are provided; prizes at 5 pm.', 'Beside the Food Court, First Floor', 120, 3],
        ['Live Acoustic Evening', 'Local musicians play acoustic sets while you shop and eat.', 'Food Court stage, First Floor', -1, 4],
        ['Victory Day Celebration', 'Songs, poems and a flag parade by students of nearby schools.', 'Main entrance plaza', 216, 3],
    ];

    /**
     * Notices: [title, body, starts in (hours, null: now), ends in (hours, null: no end), state].
     * The state is published, draft or archived.
     */
    private const NOTICES = [
        ['Car park ramp resurfacing', 'The ramp from Demo Road is being resurfaced. Cars enter by the East Exit side until the work is finished.', null, 240, 'published'],
        ['Prayer rooms open all day', 'Both prayer rooms now stay open from opening to closing time, with separate rooms for men and women.', null, null, 'published'],
        ['Lost and found at the Management Office', 'Items found in the mall are kept for 30 days at the Mall Management Office behind STAR Cineplex.', null, null, 'published'],
        ['Escalator maintenance on Friday morning', 'The escalator is stopped for servicing until 11 am. Please use Lift A.', 30, 36, 'published'],
        ['Extended hours during the winter sale', 'Draft: the mall stays open until 11 pm during the winter sale.', null, null, 'draft'],
        ['Old parking fee notice', 'Parking fees changed last year; this notice is kept for reference.', null, null, 'archived'],
    ];

    /**
     * Map ads and signs: [kind, shop name or null, text, subtitle, schedule, hidden]. Every other listed shop gets a
     * shop sign of its own as well (its name, and its description as the second line): see seedDisplays().
     */
    private const DISPLAYS = [
        ['advertisement', 'Cafe Brew', 'Fresh coffee from 8 am', 'Cafe Brew, Ground Floor', null, false],
        ['advertisement', 'Fresh Mart', 'Weekend groceries 10% off', 'Fresh Mart, every Friday and Saturday', ['type' => 'daily', 'opens' => '09:00', 'closes' => '22:00'], false],
        ['advertisement', null, 'Winter Book Fair', 'Centre atrium, this week', 'once', false],
        ['advertisement', null, 'Winter Sale: up to 30% off', 'Fashion and kids shops, First Floor, all month', null, false],
        ['shop_sign', 'Book Nook', 'Book Nook', 'Books, notebooks and art supplies', null, false],
        ['shop_sign', 'Gadget Hub', 'Gadget Hub', 'Phones and accessories', null, false],
        ['advertisement', 'STAR Cineplex', 'New releases every Friday', 'STAR Cineplex, First Floor', null, true],
    ];

    /**
     * Cafe Brew promotions: [title, type, value, coupon, minimum order, starts in (days), lasts (days), then].
     * Then is "run", "pause" or "end".
     */
    private const PROMOTIONS = [
        ['Morning coffee 10% off', 'percent', 10, null, 0, -3, 30, 'run'],
        ['Welcome coupon', 'amount_off', 50, 'WELCOME50', 0, -1, 60, 'run'],
        ['Winter warmers 15% off', 'percent', 15, null, 0, 5, 20, 'run'],
        ['Student Tuesdays', 'percent', 20, 'STUDENT20', 0, -10, 90, 'pause'],
        ['Opening week', 'amount_off', 30, 'OPENING30', 0, -20, 30, 'end'],
    ];

    public function __construct(
        private readonly AnnouncementService $announcements,
        private readonly MapDisplayService $displays,
        private readonly FavouriteService $favourites,
        private readonly ShoppingListService $shoppingLists,
        private readonly PreferenceService $preferences,
        private readonly ParkingService $parking,
        private readonly PromotionService $promotions,
        private readonly StockService $stock,
        private readonly SupportService $support,
        private readonly StaffService $staff,
        private readonly OrderService $orders,
        private readonly SaleService $sales,
        private readonly ReturnService $returns,
        private readonly ComplaintService $complaints,
        private readonly RoleAssignmentService $roles,
    ) {}

    public function run(): void
    {
        $mall = Mall::query()->where('slug', DemoMallSeeder::MALL_SLUG)->first();
        $administrator = User::query()->where('email', 'mall.admin@demo.test')->first();
        $owner = User::query()->where('email', 'owner@demo.test')->first();
        $customer = User::query()->where('email', 'customer@demo.test')->first();
        $cafe = $mall === null ? null : Shop::query()->whereBelongsTo($mall)->where('slug', 'cafe-brew')->first();

        if ($mall === null || $administrator === null || $owner === null || $customer === null || $cafe === null) {
            return;
        }

        $shopper = $this->shopper();
        $listings = ShopProduct::query()->where('shop_id', $cafe->getKey())->where('status', 'active')->orderByDesc('price_amount')->limit(3)->get();

        $this->seedAnnouncements($mall, $administrator);
        $this->seedDisplays($mall, $administrator);
        $this->seedCustomerItems($mall, $customer);
        $this->seedPromotions($cafe, $owner);
        $this->seedStock($owner, $listings);
        $this->seedSupport($cafe, $owner, $customer);
        $this->seedInvitation($cafe, $owner);
        $this->seedOrders($mall, $cafe, $owner, $shopper, $listings);
        $this->seedSalesAndReturns($cafe, $owner, $shopper, $listings);
        $this->seedComplaints($mall, $administrator, $shopper);
    }

    private function seedAnnouncements(Mall $mall, User $administrator): void
    {
        $at = fn (int $hours): string => now($mall->timezone)->addHours($hours)->startOfHour()->format('Y-m-d H:i');

        foreach (self::EVENTS as [$title, $body, $location, $startsIn, $hours]) {
            if (! $this->announcementExists($mall, $title)) {
                $this->announcements->create($administrator, $mall, [
                    'kind' => 'event', 'title' => $title, 'body' => $body, 'location_note' => $location,
                    'starts_at' => $at($startsIn), 'ends_at' => $at($startsIn + $hours),
                ], publish: true);
            }
        }

        foreach (self::NOTICES as [$title, $body, $startsIn, $endsIn, $state]) {
            if ($this->announcementExists($mall, $title)) {
                continue;
            }

            $notice = $this->announcements->create($administrator, $mall, [
                'kind' => 'notice', 'title' => $title, 'body' => $body,
                'starts_at' => $startsIn === null ? null : $at($startsIn),
                'ends_at' => $endsIn === null ? null : $at($endsIn),
            ], publish: $state !== 'draft');

            if ($state === 'archived') {
                $this->announcements->archive($administrator, $notice);
            }
        }
    }

    private function announcementExists(Mall $mall, string $title): bool
    {
        return Announcement::query()->where('mall_id', $mall->getKey())->where('title', $title)->exists();
    }

    private function seedDisplays(Mall $mall, User $administrator): void
    {
        foreach (self::DISPLAYS as [$kind, $shopName, $text, $subtitle, $schedule, $hidden]) {
            if (MapDisplay::query()->where('mall_id', $mall->getKey())->where('text', $text)->exists()) {
                continue;
            }

            if ($schedule === 'once') {
                $schedule = ['type' => 'once', 'start' => now($mall->timezone)->addDays(3)->format('Y-m-d\TH:i'), 'end' => now($mall->timezone)->addDays(4)->format('Y-m-d\TH:i')];
            }

            $this->displays->create($administrator, $mall, [
                'kind' => $kind,
                'shop_id' => $shopName === null ? null : $this->shop($mall, $shopName)->getKey(),
                'text' => $text,
                'subtitle' => $subtitle,
                'schedule' => $schedule,
                'hidden' => $hidden,
            ]);
        }

        $signed = MapDisplay::query()->where('mall_id', $mall->getKey())->where('kind', 'shop_sign')->whereNotNull('shop_id')->pluck('shop_id')->all();

        foreach (Shop::query()->whereBelongsTo($mall)->listed()->whereNotIn('shop_id', $signed)->orderBy('name')->get() as $shop) {
            $description = rtrim(trim((string) $shop->description), '.');

            $this->displays->create($administrator, $mall, [
                'kind' => 'shop_sign',
                'shop_id' => $shop->getKey(),
                'text' => mb_substr($shop->name, 0, 60),
                'subtitle' => $description === '' ? null : mb_substr($description, 0, 80),
                'schedule' => null,
                'hidden' => false,
            ]);
        }
    }

    /**
     * Saved shops and products, a shopping list, preferences and a parking spot of the demo customer.
     */
    private function seedCustomerItems(Mall $mall, User $customer): void
    {
        $userId = (string) $customer->getKey();

        foreach (['Cafe Brew', 'Book Nook', 'Gadget Hub'] as $name) {
            $this->favourites->saveShop($userId, $this->shop($mall, $name));
        }

        $saved = ShopProduct::query()->whereIn('shop_id', Shop::query()->whereBelongsTo($mall)->whereIn('name', ['Fresh Mart', 'Gadget Hub'])->select('shop_id'))
            ->where('status', 'active')->with('variant.product')->orderBy('shop_product_id')->limit(4)->get();

        foreach ($saved as $listing) {
            $this->favourites->saveListing($userId, $listing);
        }

        if (! ShoppingList::query()->where('user_id', $userId)->where('name', 'Weekend shopping')->exists()) {
            $list = $this->shoppingLists->create($userId, $mall, 'Weekend shopping');

            foreach ($saved->take(3) as $index => $listing) {
                $this->shoppingLists->addProduct($list, $listing->variant->product, $index + 1);
            }

            $this->shoppingLists->addCustomItem($list, 'Birthday card for Nila', 1, 'Ask at Book Nook');
        }

        $this->preferences->update($userId, ['default_mall_id' => $mall->getKey(), 'personalization_opt_in' => true]);

        $zone = ParkingZone::query()->where('mall_id', $mall->getKey())->orderBy('name')->first();

        if ($zone !== null && $this->parking->locationOf($userId, $mall) === null) {
            $this->parking->save($userId, $mall, $zone->getKey(), 'A-12', 'Next to the pillar with the blue stripe');
        }
    }

    private function seedPromotions(Shop $cafe, User $owner): void
    {
        foreach (self::PROMOTIONS as [$title, $type, $value, $coupon, $minimum, $startsIn, $days, $then]) {
            if (ShopPromotion::query()->where('shop_id', $cafe->getKey())->where('title', $title)->exists()) {
                continue;
            }

            $promotion = $this->promotions->create($owner, $cafe, [
                'title' => $title,
                'discount_type' => $type,
                'discount_value' => $value,
                'coupon_code' => $coupon,
                'min_subtotal' => $minimum,
                'starts_at' => now()->addDays($startsIn)->toDateTimeString(),
                'ends_at' => now()->addDays($startsIn + $days)->toDateTimeString(),
                'per_customer_limit' => $coupon === null ? 10 : 1,
            ]);

            match ($then) {
                'pause' => $this->promotions->pause($owner, $promotion),
                'end' => $this->promotions->end($owner, $promotion),
                default => null,
            };
        }
    }

    /**
     * A delivery into each listing used by the demo orders and sales, and one stock count.
     *
     * @param  Collection<int, ShopProduct>  $listings
     */
    private function seedStock(User $owner, Collection $listings): void
    {
        foreach ($listings as $index => $listing) {
            if (StockMovement::query()->where('shop_product_id', $listing->getKey())->where('reason', 'Morning delivery')->exists()) {
                continue;
            }

            $this->stock->receive($owner, $listing, 40, 'Morning delivery');

            if ($index === 0) {
                $counted = (int) $this->stock->stockFor($listing)?->on_hand - 2;
                $this->stock->adjustTo($owner, $listing, max($counted, 0), 'Weekly count: two damaged');
            }
        }
    }

    private function seedSupport(Shop $cafe, User $owner, User $customer): void
    {
        $threads = [
            ['Do you have oat milk?', 'question', 'Hello, do you make lattes with oat milk? I cannot drink cow’s milk.', 'Yes, we have oat and almond milk at no extra charge.', false],
            ['Cold coffee was served warm', 'complaint', 'My iced coffee on Saturday evening was not cold at all.', 'Sorry about that. Our ice machine failed that evening; it is fixed. Your next iced coffee is on us.', true],
        ];

        foreach ($threads as [$subject, $kind, $body, $reply, $close]) {
            if (SupportThread::query()->where('shop_id', $cafe->getKey())->where('customer_user_id', $customer->getKey())->where('subject', $subject)->exists()) {
                continue;
            }

            $thread = $this->support->open($customer, $cafe, ['subject' => $subject, 'kind' => $kind, 'body' => $body]);
            $this->support->staffReply($owner, $thread, $reply);

            if ($close) {
                $this->support->close($owner, $thread);
            }
        }
    }

    private function seedInvitation(Shop $cafe, User $owner): void
    {
        $email = 'new.barista@sim.demo.test';

        if (! ShopStaffInvitation::query()->where('shop_id', $cafe->getKey())->where('email', $email)->exists()) {
            $this->staff->invite($owner, $cafe, $email, ShopFunction::Cashier);
        }
    }

    /**
     * One order in each state: waiting, accepted, ready, collected (with the welcome coupon) and cancelled.
     *
     * @param  Collection<int, ShopProduct>  $listings
     */
    private function seedOrders(Mall $mall, Shop $cafe, User $owner, User $shopper, Collection $listings): void
    {
        if ($listings->isEmpty()) {
            return;
        }

        $pickup = now($mall->timezone)->addDay()->setTime(12, 0);
        $orders = [
            ['Demo: please keep it warm', 'reservation', null, 'requested'],
            ['Demo: extra napkins please', 'click_and_collect', null, 'accepted'],
            ['Demo: collecting at lunch', 'click_and_collect', null, 'ready'],
            ['Demo: first order with the welcome coupon', 'click_and_collect', 'WELCOME50', 'collected'],
            ['Demo: plans changed', 'reservation', null, 'cancelled'],
        ];

        foreach ($orders as $index => [$note, $kind, $coupon, $state]) {
            if (ShopOrder::query()->where('customer_user_id', $shopper->getKey())->where('customer_note', $note)->exists()) {
                continue;
            }

            $order = $this->orders->place($shopper, $cafe, [
                'items' => [['shop_product_id' => $listings[$index % $listings->count()]->getKey(), 'quantity' => 2]],
                'kind' => $kind,
                'pickup_by' => $pickup,
                'note' => $note,
                'coupon_code' => $coupon,
            ]);

            match ($state) {
                'accepted' => $this->orders->accept($owner, $order, 'Will be ready on time.'),
                'ready' => $this->orders->markReady($owner, $this->orders->accept($owner, $order), 'Waiting at the counter.'),
                'collected' => $this->orders->complete($owner, $this->orders->accept($owner, $order), $order->pickup_code),
                'cancelled' => $this->orders->cancel($shopper, $order),
                default => null,
            };
        }
    }

    /**
     * Three counter sales to the shopper: one with a return waiting for a decision, one refunded and one exchanged.
     *
     * @param  Collection<int, ShopProduct>  $listings
     */
    private function seedSalesAndReturns(Shop $cafe, User $owner, User $shopper, Collection $listings): void
    {
        if ($listings->isEmpty()) {
            return;
        }

        $sales = [
            ['DEMO-R1', 'return', 'The cup lid was cracked.', 'requested'],
            ['DEMO-R2', 'return', 'Ordered twice by mistake.', 'refunded'],
            ['DEMO-R3', 'exchange', 'Wanted a larger size.', 'exchanged'],
        ];

        foreach ($sales as $index => [$reference, $kind, $reason, $state]) {
            if (Purchase::query()->where('shop_id', $cafe->getKey())->where('external_receipt_ref', $reference)->exists()) {
                continue;
            }

            $purchase = $this->sales->record($owner, $cafe, [
                'items' => [['shop_product_id' => $listings[$index % $listings->count()]->getKey(), 'quantity' => 2]],
                'buyer_contact' => self::SHOPPER_EMAIL,
                'receipt_ref' => $reference,
            ])->purchase;

            $item = $purchase->items()->firstOrFail();
            $return = $this->returns->request($shopper, $purchase, [
                'items' => [['purchase_item_id' => $item->getKey(), 'quantity' => $state === 'refunded' ? 2 : 1]],
                'kind' => $kind,
                'reason' => $reason,
            ]);

            if ($state !== 'requested') {
                $this->returns->complete($owner, $this->returns->approve($owner, $return, 'Please bring the goods to the counter.'), restock: $state === 'refunded');
            }
        }
    }

    /**
     * Complaints with their history: one waiting, one being handled and one resolved.
     */
    private function seedComplaints(Mall $mall, User $administrator, User $shopper): void
    {
        $complaints = [
            ['noise', null, 'Loud music near the Food Court', 'The music near the Food Court was very loud on Friday evening; we could not talk at our table.', 'open'],
            ['cleanliness', null, 'Washroom (East) on the First Floor had no soap', 'There was no soap and no tissue in the East washroom on the First Floor at about 6 pm.', 'in_progress'],
            ['shop_service', 'Gadget Hub', 'Charger stopped working after two days', 'The phone charger I bought stopped working; the shop asked me to come back another day.', 'resolved'],
        ];

        foreach ($complaints as [$category, $shopName, $subject, $description, $state]) {
            if (Complaint::query()->where('customer_user_id', $shopper->getKey())->where('subject', $subject)->exists()) {
                continue;
            }

            $complaint = $this->complaints->file($shopper, $mall, $shopName === null ? null : $this->shop($mall, $shopName), compact('category', 'subject', 'description'));

            if ($state !== 'open') {
                $this->complaints->start($administrator, $this->complaints->assign($administrator, $complaint, $administrator));
            }

            if ($state === 'resolved') {
                $this->complaints->resolve($administrator, $complaint->refresh(), 'The shop replaced the charger; the customer confirmed by phone.');
            }
        }
    }

    private function shopper(): User
    {
        $user = User::query()->where('email', self::SHOPPER_EMAIL)->first() ?? User::query()->create([
            'display_name' => 'Rumana Haque (simulated)',
            'email' => self::SHOPPER_EMAIL,
            'password_hash' => DemoAccountsSeeder::PASSWORD,
            'email_verified_at' => now(),
        ]);
        $this->roles->assignPlatformRole($user, RoleCode::Customer);

        return $user;
    }

    private function shop(Mall $mall, string $name): Shop
    {
        return Shop::query()->whereBelongsTo($mall)->where('name', $name)->firstOrFail();
    }
}
