<?php

namespace Database\Seeders;

use App\Modules\MallShopDirectory\Enums\MallStatus;
use App\Modules\MallShopDirectory\Enums\ShopStatus;
use App\Modules\MallShopDirectory\Models\Facility;
use App\Modules\MallShopDirectory\Models\Floor;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MallShopDirectory\Models\Shop;
use App\Modules\MallShopDirectory\Models\ShopCategory;
use App\Modules\MallShopDirectory\Services\ShopSchedule;
use App\Modules\ParkingFacilities\Models\ParkingZone;
use App\Modules\ProductsCatalogue\Models\Product;
use App\Modules\ProductsCatalogue\Models\ProductCategory;
use App\Modules\ProductsCatalogue\Models\ShopProduct;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Synthetic demonstration data for one fictional mall. Names, brands and prices
 * are invented; never use this seeder for tests (use factories).
 */
class DemoMallSeeder extends Seeder
{
    public const MALL_SLUG = 'niagara-city-mall';

    /**
     * Shop category slug => name.
     */
    public const SHOP_CATEGORIES = [
        'food-drinks' => 'Food & Drinks',
        'fashion' => 'Fashion',
        'electronics' => 'Electronics',
        'groceries' => 'Groceries',
        'health-beauty' => 'Health & Beauty',
        'books-stationery' => 'Books & Stationery',
        'services' => 'Services',
        'other' => 'Other',
    ];

    /** @var array<string, Floor> */
    protected array $floors = [];

    /** @var array<string, ShopCategory> */
    protected array $shopCategories = [];

    /** @var array<string, Shop> */
    protected array $shops = [];

    public function run(): void
    {
        $mall = Mall::query()->create([
            'slug' => self::MALL_SLUG,
            'name' => 'Niagara City Mall',
            'address' => 'Demo Road 32, Sonadanga',
            'city' => 'Khulna',
            'timezone' => 'Asia/Dhaka',
            'status' => MallStatus::Active,
        ]);

        $this->seedFloors($mall);
        $this->seedFacilities();
        $this->seedParkingZones($mall);
        $this->seedShopCategories();
        $this->seedShops($mall);
        $this->seedCatalogue();
    }

    /**
     * Two zones of the basement car park (decision D-013).
     */
    private function seedParkingZones(Mall $mall): void
    {
        foreach ([['B1-A', 'Zone A (near Lift A)', 60], ['B1-B', 'Zone B (near the ramp)', 80]] as [$code, $name, $capacity]) {
            ParkingZone::query()->create([
                'mall_id' => $mall->getKey(),
                'floor_id' => $this->floors['B1']->getKey(),
                'code' => $code,
                'name' => $name,
                'capacity' => $capacity,
                'status' => 'active',
            ]);
        }
    }

    /**
     * Product categories, shared products with variants, and each shop's listings
     * (price in BDT). Listings of shops that are not active stay archived.
     */
    private function seedCatalogue(): void
    {
        $categories = [];

        foreach ([
            'drinks' => 'Drinks', 'snacks-meals' => 'Snacks & Meals', 'phone-accessories' => 'Phone Accessories',
            'audio' => 'Audio', 'clothing' => 'Clothing', 'footwear' => 'Footwear', 'personal-care' => 'Personal Care',
            'medicine' => 'Medicine', 'books' => 'Books', 'stationery' => 'Stationery', 'groceries' => 'Groceries',
            'household' => 'Household', 'computer-accessories' => 'Computer Accessories', 'wearables' => 'Wearables',
            'fashion-accessories' => 'Fashion Accessories', 'cosmetics' => 'Cosmetics', 'toys-games' => 'Toys & Games',
            'sports-equipment' => 'Sports Equipment', 'repair-services' => 'Repair Services', 'bank-services' => 'Bank Services',
            'cinema-tickets' => 'Cinema Tickets',
        ] as $slug => $name) {
            $categories[$slug] = ProductCategory::query()->create(['slug' => $slug, 'name' => $name]);
        }

        $catalogue = [
            ['Mineral Water', 'AquaPure', 'drinks', 'Still drinking water.', [
                ['500ml', '500 ml bottle', ['volume' => '500 ml'], ['Fresh Mart' => 20, 'Juice Corner' => 25, 'Pharma Care' => 20, 'Food Court' => 30]],
                ['1500ml', '1.5 litre bottle', ['volume' => '1.5 L'], ['Fresh Mart' => 35]],
            ]],
            ['Cola Soft Drink', 'Fizzo', 'drinks', 'Chilled carbonated cola.', [
                ['250ml', '250 ml can', ['volume' => '250 ml'], ['Fresh Mart' => 40, 'Juice Corner' => 45, 'Food Court' => 50]],
            ]],
            ['Mango Juice', 'Sonali Orchard', 'drinks', 'Fresh mango juice, served cold.', [
                ['regular', 'Regular cup', ['size' => 'Regular'], ['Juice Corner' => 120]],
                ['bottle', '250 ml bottle', ['volume' => '250 ml'], ['Fresh Mart' => 60]],
            ]],
            ['Cold Coffee', 'Cafe Brew', 'drinks', 'Iced coffee with milk.', [
                ['regular', 'Regular', ['size' => 'Regular'], ['Cafe Brew' => 220]],
                ['large', 'Large', ['size' => 'Large'], ['Cafe Brew' => 280]],
            ]],
            ['Espresso', 'Cafe Brew', 'drinks', 'Single-shot espresso.', [['default', 'Single shot', [], ['Cafe Brew' => 150]]]],
            ['Chicken Burger', null, 'snacks-meals', 'Grilled chicken burger with fries.', [['default', 'Burger with fries', [], ['Food Court' => 350]]]],
            ['Butter Croissant', null, 'snacks-meals', 'Baked fresh every morning.', [['default', 'One piece', [], ['Cafe Brew' => 160]]]],
            ['USB-C Charger 20W', 'VoltEdge', 'phone-accessories', 'Fast wall charger with USB-C port.', [
                ['default', '20 W', ['power' => '20 W'], ['Gadget Hub' => 1450, 'Phone Fix' => 1350]],
            ]],
            ['Tempered Glass Screen Protector', 'VoltEdge', 'phone-accessories', 'Fits most 6.1–6.7 inch phones.', [
                ['default', 'Universal', [], ['Gadget Hub' => 350, 'Phone Fix' => 300]],
            ]],
            ['Wireless Earbuds', 'VoltEdge', 'audio', 'Bluetooth earbuds with charging case.', [
                ['black', 'Black', ['colour' => 'Black'], ['Gadget Hub' => 2900]],
                ['white', 'White', ['colour' => 'White'], ['Gadget Hub' => 2900]],
            ]],
            ['Cotton T-Shirt', 'Northloom', 'clothing', 'Plain cotton crew-neck T-shirt.', [
                ['s', 'Size S', ['size' => 'S'], ['Style Avenue' => 650, 'Sports Zone' => 700]],
                ['m', 'Size M', ['size' => 'M'], ['Style Avenue' => 650, 'Sports Zone' => 700]],
                ['l', 'Size L', ['size' => 'L'], ['Style Avenue' => 650]],
            ]],
            ['Cotton Panjabi', 'Northloom', 'clothing', 'Festive cotton panjabi.', [
                ['m', 'Size M', ['size' => 'M'], ['Style Avenue' => 2400]],
                ['l', 'Size L', ['size' => 'L'], ['Style Avenue' => 2400]],
            ]],
            ['Kids Sneakers', 'Little Steps', 'footwear', 'Lightweight sneakers for children.', [['30', 'EU 30', ['size' => 'EU 30'], ['Little Steps' => 1800]]]],
            ['Running Shoes', 'Stride', 'footwear', 'Cushioned shoes for daily running.', [['42', 'EU 42', ['size' => 'EU 42'], ['Sports Zone' => 4800]]]],
            ['Sunscreen SPF 50', 'SunShield', 'personal-care', 'Broad-spectrum sunscreen, 50 ml.', [
                ['50ml', '50 ml tube', ['volume' => '50 ml'], ['Glow Beauty' => 950, 'Pharma Care' => 900]],
            ]],
            ['Paracetamol 500 mg', null, 'medicine', 'Strip of 10 tablets.', [['strip', 'Strip of 10', [], ['Pharma Care' => 12]]]],
            ['A5 Notebook', 'Lekha', 'stationery', '120-page ruled notebook.', [['default', '120 pages', [], ['Book Nook' => 90, 'Fresh Mart' => 100]]]],
            ['Bangla–English Dictionary', 'Lekha', 'books', 'Pocket bilingual dictionary.', [['default', 'Paperback', [], ['Book Nook' => 450]]]],
            ['Miniket Rice', null, 'groceries', 'Polished rice.', [['5kg', '5 kg bag', ['weight' => '5 kg'], ['Fresh Mart' => 420]]]],
            ...$this->shopRangeCatalogue(),
            ...$this->fullShelvesCatalogue(),
        ];

        $skuNumber = 0;

        foreach ($catalogue as [$name, $brand, $category, $description, $variants]) {
            $product = Product::query()->create([
                'product_category_id' => $categories[$category]->getKey(),
                'name' => $name,
                'brand' => $brand,
                'description' => $description,
                'status' => 'active',
            ]);

            foreach ($variants as [$code, $label, $attributes, $prices]) {
                $variant = $product->variants()->create([
                    'variant_code' => $code,
                    'label' => $label,
                    'attributes_json' => $attributes,
                    'status' => 'active',
                ]);

                foreach ($prices as $shopName => $price) {
                    $shop = $this->shops[$shopName];

                    ShopProduct::query()->create([
                        'shop_id' => $shop->getKey(),
                        'variant_id' => $variant->getKey(),
                        'seller_sku' => sprintf('DEMO-%04d', ++$skuNumber),
                        'price_amount' => $price,
                        'currency' => 'BDT',
                        'availability_status' => $skuNumber % 9 === 0 ? 'unavailable' : 'available',
                        'status' => $shop->status === ShopStatus::Active ? 'active' : 'archived',
                    ]);
                }
            }
        }
    }

    private function seedFloors(Mall $mall): void
    {
        foreach ([['B1', 'Basement Parking', -1, -4.0], ['G', 'Ground Floor', 0, 0.0], ['F1', 'First Floor', 1, 4.5]] as [$code, $name, $order, $elevation]) {
            $this->floors[$code] = $mall->floors()->create([
                'code' => $code,
                'name' => $name,
                'sort_order' => $order,
                'elevation_m' => $elevation,
                'status' => 'active',
            ]);
        }
    }

    /**
     * Two washrooms, an ATM, two exits and a prayer room on each shopping floor,
     * lifts on every floor (decision D-013), and the other services visitors ask
     * for, typed "other". The baby care room shows a temporarily closed facility.
     */
    private function seedFacilities(): void
    {
        foreach ([
            ['G', 'Washroom (West)', 'toilet', true, 'open', 'West corridor, next to Cafe Brew'],
            ['G', 'Washroom (East)', 'toilet', true, 'open', 'East corridor, next to Busy Kids'],
            ['G', 'ATM Corner', 'atm', true, 'open', 'Next to Fresh Mart'],
            ['G', 'Main Exit', 'exit', true, 'open', 'Demo Road side'],
            ['G', 'East Exit', 'exit', true, 'open', 'East side, to the rickshaw and taxi stand'],
            ['G', 'Prayer Room (Ground Floor)', 'prayer_room', true, 'open', 'Next to the East Exit, with a wudu area; separate rooms for men and women'],
            ['G', 'Information Desk', 'information', true, 'open', 'Main entrance'],
            ['G', 'Lift A', 'lift', true, 'open', 'Centre atrium'],
            ['G', 'Escalator', 'other', false, 'open', 'Centre atrium, up to the First Floor'],
            ['G', 'First Aid Room', 'other', true, 'open', 'Behind the Information Desk'],
            ['G', 'Wheelchair and Stroller Loan', 'other', true, 'open', 'At the Information Desk; free, ask the staff'],
            ['G', 'Drinking Water Point', 'other', true, 'open', 'Next to Washroom (West)'],
            ['F1', 'Washroom (West)', 'toilet', true, 'open', 'West corridor, next to Book Nook'],
            ['F1', 'Washroom (East)', 'toilet', true, 'open', 'End of the east corridor'],
            ['F1', 'ATM Booth', 'atm', true, 'open', 'Next to Easy Bank Service Point'],
            ['F1', 'Fire Exit (North)', 'exit', false, 'open', 'North stairs, down to Demo Road'],
            ['F1', 'Fire Exit (South)', 'exit', false, 'open', 'South stairs, down to the car park ramp'],
            ['F1', 'Prayer Room', 'prayer_room', false, 'open', 'Near Book Nook, separate rooms for men and women'],
            ['F1', 'Lift A', 'lift', true, 'open', 'Centre atrium'],
            ['F1', 'Escalator', 'other', false, 'open', 'Centre atrium, down to the Ground Floor'],
            ['F1', 'Baby Care Room', 'other', true, 'temporarily_closed', 'Next to Little Steps'],
            ['F1', 'Kids Play Area', 'other', true, 'open', 'Beside the Food Court seating'],
            ['F1', 'Phone Charging Station', 'other', true, 'open', 'Food Court seating area'],
            ['F1', 'Mall Management Office', 'other', true, 'open', 'Behind STAR Cineplex; complaints and lost property'],
            ['B1', 'Lift A', 'lift', true, 'open', 'Between zones A and B'],
            ['B1', 'Car Park Exit', 'exit', true, 'open', 'Ramp to Demo Road'],
            ['B1', 'Security Office', 'other', true, 'open', 'Next to the ramp'],
        ] as [$floor, $name, $type, $accessible, $status, $note]) {
            Facility::query()->create([
                'floor_id' => $this->floors[$floor]->getKey(),
                'name' => $name,
                'facility_type' => $type,
                'is_accessible' => $accessible,
                'status' => $status,
                'location_note' => $note,
            ]);
        }
    }

    private function seedShopCategories(): void
    {
        foreach (self::SHOP_CATEGORIES as $slug => $name) {
            $this->shopCategories[$slug] = ShopCategory::query()->create(['slug' => $slug, 'name' => $name]);
        }
    }

    private function seedShops(Mall $mall): void
    {
        $everyDay = fn (string $opens, string $closes, bool $nextDay = false): array => array_map(
            fn (int $day): array => [$day, 1, $opens, $closes, $nextDay],
            range(1, 7),
        );

        $shops = [
            ['Cafe Brew', 'food-drinks', 'Coffee, tea and fresh pastries.', ['G-01'], 'active', $everyDay('08:00', '23:00')],
            ['Fresh Mart', 'groceries', 'Everyday groceries, snacks and cold drinks.', ['G-02'], 'active', $everyDay('09:00', '22:00')],
            ['Gadget Hub', 'electronics', 'Phones, chargers, audio and accessories.', ['G-03'], 'active', $everyDay('10:00', '21:00')],
            ['Style Avenue', 'fashion', 'Casual and festive wear for men and women.', ['G-04'], 'active',
                array_map(fn (int $day): array => [$day, 1, '10:00', '21:00', false], [1, 3, 4, 5, 6, 7])],
            ['Juice Corner', 'food-drinks', 'Fresh juices and smoothies, open late.', ['G-05'], 'active', $everyDay('10:00', '01:00', true)],
            ['Pharma Care', 'health-beauty', 'Pharmacy and personal care, open 24 hours.', ['G-06'], 'active', $everyDay('00:00', '00:00', true)],
            ['Phone Fix', 'services', 'Phone repairs and screen replacement.', ['G-07'], 'active', $everyDay('11:00', '20:00')],
            ['Busy Kids', 'other', 'Toys and games for children.', ['G-08'], 'active', $everyDay('10:00', '21:00')],
            ['Book Nook', 'books-stationery', 'Books, notebooks and art supplies.', ['F1-01'], 'active', [
                ...array_map(fn (int $day): array => [$day, 1, '10:00', '21:00', false], [1, 2, 3, 4, 6, 7]),
                [5, 1, '15:00', '21:00', false],
            ]],
            ['Little Steps', 'fashion', 'Clothing and shoes for children.', ['F1-02'], 'active', $everyDay('10:00', '21:00')],
            ['Sports Zone', 'fashion', 'Sportswear and running shoes.', ['F1-03'], 'closed', []],
            ['Glow Beauty', 'health-beauty', 'Skin care and cosmetics.', ['F1-04'], 'active', $everyDay('10:00', '21:00')],
            ['Food Court', 'food-drinks', 'Lunch and dinner from several counters.', ['F1-05', 'F1-06'], 'active', [
                ...array_map(fn (int $day): array => [$day, 1, '11:00', '15:00', false], range(1, 7)),
                ...array_map(fn (int $day): array => [$day, 2, '17:00', '23:30', false], range(1, 7)),
            ]],
            ['Easy Bank Service Point', 'services', 'Cash withdrawal and account services.', ['F1-07'], 'active',
                array_map(fn (int $day): array => [$day, 1, '10:00', '17:00', false], [1, 2, 3, 4, 7])],
            ['STAR Cineplex', 'services', 'Cinema with daily shows.', ['F1-08'], 'active', $everyDay('10:00', '23:30')],
            ['Shoilo', 'fashion', 'Clothing for men and women, closed on Tuesdays.', ['F1-09'], 'active',
                array_map(fn (int $day): array => [$day, 1, '10:00', '20:00', false], [1, 3, 4, 5, 6, 7])],
        ];

        foreach ($shops as [$name, $category, $description, $unitCodes, $status, $hours]) {
            $shop = $mall->shops()->create([
                'shop_category_id' => $this->shopCategories[$category]->getKey(),
                'slug' => Str::slug($name),
                'name' => $name,
                'description' => $description,
                'contact_phone' => '+8801700'.str_pad((string) (count($this->shops) + 1), 6, '0', STR_PAD_LEFT),
                'status' => $status,
            ]);

            foreach ($unitCodes as $unitCode) {
                $shop->units()->create([
                    'floor_id' => $this->floors[Str::before($unitCode, '-')]->getKey(),
                    'unit_code' => $unitCode,
                    'area_sq_m' => 137.5,
                    'status' => 'open',
                ]);
            }

            // Hours are written as weekly intervals and kept in the shared schedule format (ShopSchedule).
            $shop->forceFill(['opening_schedule' => ShopSchedule::fromWeeklyIntervals(array_map(fn (array $interval): array => [
                'weekday' => $interval[0],
                'opens_at' => $interval[2],
                'closes_at' => $interval[3],
                'closes_next_day' => $interval[4],
            ], $hours))])->save();

            $this->shops[$name] = $shop;
        }
    }

    /**
     * The full range of every shop, added after the original nineteen products so
     * their listings, SKUs and prices stay as the guides quote them. Each row is
     * [name, brand, category, description, variants]; each variant is
     * [code, label, attributes, [shop name => price in BDT]].
     *
     * @return list<array{0: string, 1: string|null, 2: string, 3: string, 4: list<array{0: string, 1: string, 2: array<string, string>, 3: array<string, int>}>}>
     */
    private function shopRangeCatalogue(): array
    {
        $one = fn (string $label, array $prices, array $attributes = []): array => [['default', $label, $attributes, $prices]];

        return [
            // Cafe Brew
            ['Cappuccino', 'Cafe Brew', 'drinks', 'Espresso with steamed milk foam.', [
                ['regular', 'Regular', ['size' => 'Regular'], ['Cafe Brew' => 250]],
                ['large', 'Large', ['size' => 'Large'], ['Cafe Brew' => 310]],
            ]],
            ['Cafe Latte', 'Cafe Brew', 'drinks', 'Espresso with plenty of steamed milk.', [
                ['regular', 'Regular', ['size' => 'Regular'], ['Cafe Brew' => 260]],
                ['large', 'Large', ['size' => 'Large'], ['Cafe Brew' => 320]],
            ]],
            ['Masala Tea', null, 'drinks', 'Milk tea brewed with ginger and cardamom.', $one('One cup', ['Cafe Brew' => 80, 'Food Court' => 60])],
            ['Hot Chocolate', 'Cafe Brew', 'drinks', 'Rich cocoa with steamed milk.', $one('Regular', ['Cafe Brew' => 280])],
            ['Chocolate Muffin', null, 'snacks-meals', 'Soft muffin with chocolate chips.', $one('One piece', ['Cafe Brew' => 140])],
            ['Chicken Club Sandwich', null, 'snacks-meals', 'Toasted sandwich with chicken, egg and salad.', $one('One sandwich', ['Cafe Brew' => 320])],
            ['Baked Cheesecake', null, 'snacks-meals', 'New York style cheesecake.', $one('One slice', ['Cafe Brew' => 350])],

            // Fresh Mart
            ['Soybean Oil', 'Nodi', 'groceries', 'Fortified soybean cooking oil.', [
                ['1l', '1 litre bottle', ['volume' => '1 L'], ['Fresh Mart' => 190]],
                ['2l', '2 litre bottle', ['volume' => '2 L'], ['Fresh Mart' => 375]],
            ]],
            ['Red Lentils', 'Shapla', 'groceries', 'Masoor dal, cleaned and sorted.', $one('1 kg pack', ['Fresh Mart' => 140], ['weight' => '1 kg'])],
            ['White Sugar', 'Shapla', 'groceries', 'Refined white sugar.', $one('1 kg pack', ['Fresh Mart' => 135], ['weight' => '1 kg'])],
            ['Farm Eggs', null, 'groceries', 'Fresh brown eggs.', $one('One dozen', ['Fresh Mart' => 150])],
            ['Full Cream Milk Powder', 'Shapla', 'groceries', 'Instant full cream milk powder.', $one('500 g pack', ['Fresh Mart' => 480], ['weight' => '500 g'])],
            ['Black Tea Leaves', 'Shapla', 'groceries', 'Strong CTC tea from Sylhet gardens.', $one('400 g pack', ['Fresh Mart' => 220], ['weight' => '400 g'])],
            ['Instant Noodles', 'Shapla', 'groceries', 'Masala instant noodles.', $one('Pack of 4', ['Fresh Mart' => 95])],
            ['Whole Wheat Atta', 'Shapla', 'groceries', 'Whole wheat flour for ruti and paratha.', $one('2 kg pack', ['Fresh Mart' => 130], ['weight' => '2 kg'])],
            ['Iodised Salt', 'Shapla', 'groceries', 'Fine iodised table salt.', $one('1 kg pack', ['Fresh Mart' => 42], ['weight' => '1 kg'])],
            ['Potato Chips', 'Krunch', 'snacks-meals', 'Salted potato chips.', $one('40 g pack', ['Fresh Mart' => 30], ['weight' => '40 g'])],
            ['Dishwashing Liquid', 'Jhilik', 'household', 'Lemon dishwashing liquid.', $one('500 ml bottle', ['Fresh Mart' => 120], ['volume' => '500 ml'])],
            ['Laundry Detergent', 'Jhilik', 'household', 'Powder detergent for hand and machine wash.', $one('1 kg pack', ['Fresh Mart' => 210], ['weight' => '1 kg'])],
            ['Herbal Toothpaste', 'Glowra', 'personal-care', 'Fluoride toothpaste with clove and neem.', $one('140 g tube', ['Fresh Mart' => 120, 'Pharma Care' => 115], ['weight' => '140 g'])],

            // Gadget Hub and Phone Fix
            ['Power Bank', 'VoltEdge', 'phone-accessories', 'Fast-charging power bank with USB-C.', [
                ['10000', '10000 mAh', ['capacity' => '10000 mAh'], ['Gadget Hub' => 1650]],
                ['20000', '20000 mAh', ['capacity' => '20000 mAh'], ['Gadget Hub' => 2600]],
            ]],
            ['USB-C Cable', 'VoltEdge', 'phone-accessories', 'Braided USB-C to USB-C charging cable.', $one('1 m', ['Gadget Hub' => 350, 'Phone Fix' => 320], ['length' => '1 m'])],
            ['Phone Case', 'VoltEdge', 'phone-accessories', 'Clear shock-proof case for popular phones.', $one('Clear', ['Gadget Hub' => 300, 'Phone Fix' => 280], ['colour' => 'Clear'])],
            ['Wired Earphones', 'VoltEdge', 'audio', 'In-ear earphones with microphone.', $one('3.5 mm jack', ['Gadget Hub' => 450, 'Phone Fix' => 400])],
            ['Bluetooth Speaker', 'VoltEdge', 'audio', 'Portable water-resistant speaker.', $one('Black', ['Gadget Hub' => 2200], ['colour' => 'Black'])],
            ['Smartwatch', 'VoltEdge', 'wearables', 'Fitness tracking, heart rate and notifications.', [
                ['black', 'Black', ['colour' => 'Black'], ['Gadget Hub' => 3500]],
                ['silver', 'Silver', ['colour' => 'Silver'], ['Gadget Hub' => 3500]],
            ]],
            ['MicroSD Memory Card', 'VoltEdge', 'phone-accessories', 'Class 10 card for phones and cameras.', [
                ['64gb', '64 GB', ['capacity' => '64 GB'], ['Gadget Hub' => 850]],
                ['128gb', '128 GB', ['capacity' => '128 GB'], ['Gadget Hub' => 1400]],
            ]],
            ['Car Charger', 'VoltEdge', 'phone-accessories', 'Dual USB car charger.', $one('Dual USB', ['Gadget Hub' => 650])],
            ['Wireless Mouse', 'VoltEdge', 'computer-accessories', 'Silent wireless mouse with USB receiver.', $one('Black', ['Gadget Hub' => 750], ['colour' => 'Black'])],
            ['Phone Screen Replacement', null, 'repair-services', 'New screen fitted while you wait, with a 3-month warranty.', [
                ['standard', 'Standard screen', [], ['Phone Fix' => 2500]],
                ['premium', 'Premium screen', [], ['Phone Fix' => 4500]],
            ]],
            ['Phone Battery Replacement', null, 'repair-services', 'New battery fitted, with a 6-month warranty.', $one('One battery', ['Phone Fix' => 1800])],
            ['Charging Port Repair', null, 'repair-services', 'Cleaning or replacement of the charging port.', $one('One repair', ['Phone Fix' => 700])],
            ['Software Update and Cleanup', null, 'repair-services', 'System update, virus scan and storage cleanup.', $one('One phone', ['Phone Fix' => 300])],

            // Style Avenue and Shoilo
            ['Denim Jeans', 'Northloom', 'clothing', 'Slim-fit stretch denim jeans.', [
                ['30', 'Waist 30', ['size' => '30'], ['Style Avenue' => 1650]],
                ['32', 'Waist 32', ['size' => '32'], ['Style Avenue' => 1650]],
                ['34', 'Waist 34', ['size' => '34'], ['Style Avenue' => 1650]],
            ]],
            ['Formal Shirt', 'Northloom', 'clothing', 'Long-sleeve cotton office shirt.', [
                ['m', 'Size M', ['size' => 'M'], ['Style Avenue' => 1450]],
                ['l', 'Size L', ['size' => 'L'], ['Style Avenue' => 1450]],
            ]],
            ['Polo Shirt', 'Northloom', 'clothing', 'Pique cotton polo shirt.', [
                ['m', 'Size M', ['size' => 'M'], ['Style Avenue' => 950]],
                ['l', 'Size L', ['size' => 'L'], ['Style Avenue' => 950]],
            ]],
            ['Cotton Kurti', null, 'clothing', 'Printed cotton kurti for everyday wear.', [
                ['m', 'Size M', ['size' => 'M'], ['Style Avenue' => 1250, 'Shoilo' => 1190]],
                ['l', 'Size L', ['size' => 'L'], ['Style Avenue' => 1250, 'Shoilo' => 1190]],
            ]],
            ['Three-Piece Salwar Kameez', null, 'clothing', 'Stitched lawn three-piece with dupatta.', $one('Free size', ['Style Avenue' => 2650, 'Shoilo' => 2550])],
            ['Leather Belt', 'Northloom', 'fashion-accessories', 'Genuine leather belt with metal buckle.', $one('One size', ['Style Avenue' => 750])],
            ['Leather Wallet', 'Northloom', 'fashion-accessories', 'Bi-fold leather wallet.', $one('Brown', ['Style Avenue' => 850], ['colour' => 'Brown'])],
            ['Chiffon Hijab', null, 'fashion-accessories', 'Lightweight chiffon hijab.', $one('Free size', ['Style Avenue' => 450, 'Shoilo' => 420])],
            ['Embroidered Panjabi', null, 'clothing', 'Festive panjabi with hand embroidery.', [
                ['m', 'Size M', ['size' => 'M'], ['Shoilo' => 2950]],
                ['l', 'Size L', ['size' => 'L'], ['Shoilo' => 2950]],
            ]],
            ['Cotton Saree', null, 'clothing', 'Soft woven cotton saree.', $one('Free size', ['Shoilo' => 1850])],
            ['Fatua', null, 'clothing', 'Short cotton fatua for men.', [
                ['m', 'Size M', ['size' => 'M'], ['Shoilo' => 850]],
                ['l', 'Size L', ['size' => 'L'], ['Shoilo' => 850]],
            ]],
            ['Woollen Shawl', null, 'fashion-accessories', 'Warm woollen shawl for winter.', $one('Free size', ['Shoilo' => 1450])],
            ['Printed Orna', null, 'fashion-accessories', 'Printed georgette orna.', $one('Free size', ['Shoilo' => 550])],

            // Juice Corner
            ['Orange Juice', 'Sonali Orchard', 'drinks', 'Freshly squeezed orange juice.', $one('Regular cup', ['Juice Corner' => 140], ['size' => 'Regular'])],
            ['Watermelon Juice', null, 'drinks', 'Fresh watermelon juice.', $one('Regular cup', ['Juice Corner' => 120], ['size' => 'Regular'])],
            ['Banana Smoothie', null, 'drinks', 'Banana, milk and honey.', $one('Regular cup', ['Juice Corner' => 180], ['size' => 'Regular'])],
            ['Mint Lemonade', null, 'drinks', 'Lemon, mint and soda.', $one('Regular cup', ['Juice Corner' => 110], ['size' => 'Regular'])],
            ['Sweet Lassi', null, 'drinks', 'Chilled sweet yoghurt drink.', $one('Regular glass', ['Juice Corner' => 130, 'Food Court' => 120])],
            ['Strawberry Milkshake', null, 'drinks', 'Strawberry milkshake with ice cream.', $one('Regular cup', ['Juice Corner' => 220], ['size' => 'Regular'])],
            ['Fruit Salad Cup', null, 'snacks-meals', 'Seasonal cut fruit.', $one('One cup', ['Juice Corner' => 150])],

            // Pharma Care
            ['Antacid Tablets', null, 'medicine', 'Chewable tablets for heartburn.', $one('Strip of 10', ['Pharma Care' => 30])],
            ['Oral Rehydration Salts', null, 'medicine', 'ORS for dehydration, mix with half a litre of water.', $one('One sachet', ['Pharma Care' => 6])],
            ['Vitamin C 250 mg', null, 'medicine', 'Chewable vitamin C tablets.', $one('Strip of 10', ['Pharma Care' => 20])],
            ['Cetirizine 10 mg', null, 'medicine', 'Antihistamine for allergies.', $one('Strip of 10', ['Pharma Care' => 30])],
            ['Antiseptic Liquid', 'CareWell', 'medicine', 'For cuts, grazes and bites.', $one('100 ml bottle', ['Pharma Care' => 85], ['volume' => '100 ml'])],
            ['Adhesive Bandages', 'CareWell', 'medicine', 'Fabric plasters in mixed sizes.', $one('Pack of 20', ['Pharma Care' => 60])],
            ['Digital Thermometer', 'CareWell', 'medicine', 'Fast oral and underarm thermometer.', $one('One piece', ['Pharma Care' => 280])],
            ['Hand Sanitizer', 'CareWell', 'personal-care', 'Alcohol-based hand rub.', $one('100 ml bottle', ['Pharma Care' => 90, 'Fresh Mart' => 95], ['volume' => '100 ml'])],
            ['Surgical Face Masks', 'CareWell', 'personal-care', 'Three-layer disposable masks.', $one('Box of 50', ['Pharma Care' => 250])],

            // Busy Kids
            ['Building Blocks Set', 'Kheyal Toys', 'toys-games', 'Colourful interlocking blocks, age 4+.', [
                ['100', '100 pieces', ['pieces' => '100'], ['Busy Kids' => 950]],
                ['250', '250 pieces', ['pieces' => '250'], ['Busy Kids' => 1850]],
            ]],
            ['Remote Control Car', 'Kheyal Toys', 'toys-games', 'Rechargeable off-road car, age 6+.', $one('Red', ['Busy Kids' => 1650], ['colour' => 'Red'])],
            ['Fashion Doll', 'Kheyal Toys', 'toys-games', 'Doll with two outfits, age 3+.', $one('One doll', ['Busy Kids' => 750])],
            ['Ludo and Snakes Board', 'Kheyal Toys', 'toys-games', 'Two classic board games in one.', $one('One board', ['Busy Kids' => 250])],
            ['Jigsaw Puzzle', 'Kheyal Toys', 'toys-games', 'Picture puzzle of the Sundarbans.', $one('500 pieces', ['Busy Kids' => 600], ['pieces' => '500'])],
            ['Teddy Bear', 'Kheyal Toys', 'toys-games', 'Soft plush bear.', [
                ['30cm', '30 cm', ['height' => '30 cm'], ['Busy Kids' => 650]],
                ['60cm', '60 cm', ['height' => '60 cm'], ['Busy Kids' => 1250]],
            ]],
            ['Speed Cube', 'Kheyal Toys', 'toys-games', '3x3 puzzle cube with smooth turning.', $one('3x3', ['Busy Kids' => 350])],
            ['Wax Crayons', 'Lekha', 'stationery', 'Non-toxic wax crayons.', $one('24 colours', ['Busy Kids' => 160, 'Book Nook' => 150])],

            // Book Nook
            ['Megher Bari', 'Lekha', 'books', 'A Bangla novel about a family in old Khulna.', $one('Hardcover', ['Book Nook' => 400])],
            ['Rupkothar Desh', 'Lekha', 'books', 'Illustrated fairy tales for children.', $one('Paperback', ['Book Nook' => 220])],
            ['English Grammar Practice', 'Lekha', 'books', 'Exercises with answers for classes 6 to 10.', $one('Paperback', ['Book Nook' => 350])],
            ['Colour Pencils', 'Lekha', 'stationery', 'Bright colour pencils in a tin.', $one('24 colours', ['Book Nook' => 280])],
            ['Gel Pens', 'Lekha', 'stationery', 'Smooth 0.5 mm gel pens.', $one('Pack of 5', ['Book Nook' => 120])],
            ['A4 Sketchbook', 'Lekha', 'stationery', '50 sheets of drawing paper.', $one('50 sheets', ['Book Nook' => 220])],
            ['Geometry Box', 'Lekha', 'stationery', 'Compass, protractor, set squares and ruler.', $one('One box', ['Book Nook' => 180])],
            ['Scientific Calculator', 'Lekha', 'stationery', '240-function calculator for exams.', $one('One piece', ['Book Nook' => 1450])],
            ['Watercolour Set', 'Lekha', 'stationery', 'Watercolour cakes with a brush.', $one('12 colours', ['Book Nook' => 320])],

            // Little Steps
            ['Kids T-Shirt', 'Chhoto Pa', 'clothing', 'Soft cotton T-shirt with a print.', [
                ['4-5', 'Age 4–5', ['size' => '4–5 years'], ['Little Steps' => 450]],
                ['6-7', 'Age 6–7', ['size' => '6–7 years'], ['Little Steps' => 480]],
            ]],
            ['Baby Romper', 'Chhoto Pa', 'clothing', 'Snap-button cotton romper.', [
                ['0-6m', '0–6 months', ['size' => '0–6 months'], ['Little Steps' => 550]],
                ['6-12m', '6–12 months', ['size' => '6–12 months'], ['Little Steps' => 590]],
            ]],
            ['Party Frock', 'Chhoto Pa', 'clothing', 'Layered party frock for girls.', [
                ['4-5', 'Age 4–5', ['size' => '4–5 years'], ['Little Steps' => 1350]],
                ['6-7', 'Age 6–7', ['size' => '6–7 years'], ['Little Steps' => 1450]],
            ]],
            ['Kids Jeans', 'Chhoto Pa', 'clothing', 'Stretch jeans with an adjustable waist.', $one('Age 6–7', ['Little Steps' => 850], ['size' => '6–7 years'])],
            ['Kids Panjabi', null, 'clothing', 'Cotton panjabi for boys.', $one('Age 6–7', ['Little Steps' => 990, 'Shoilo' => 950], ['size' => '6–7 years'])],
            ['School Shoes', 'Chhoto Pa', 'footwear', 'Black school shoes with a velcro strap.', [
                ['32', 'EU 32', ['size' => 'EU 32'], ['Little Steps' => 1250]],
                ['34', 'EU 34', ['size' => 'EU 34'], ['Little Steps' => 1290]],
            ]],
            ['Kids Sandals', 'Chhoto Pa', 'footwear', 'Light sandals with a back strap.', $one('EU 28', ['Little Steps' => 650], ['size' => 'EU 28'])],
            ['Baby Socks', 'Chhoto Pa', 'clothing', 'Cotton socks with grip soles.', $one('Pack of 3', ['Little Steps' => 220])],

            // Sports Zone (closed: its listings stay archived)
            ['Football', 'Stride', 'sports-equipment', 'Machine-stitched match ball.', $one('Size 5', ['Sports Zone' => 1200], ['size' => '5'])],
            ['Cricket Bat', 'Stride', 'sports-equipment', 'Kashmir willow bat.', $one('Full size', ['Sports Zone' => 2800])],
            ['Badminton Racket', 'Stride', 'sports-equipment', 'Lightweight aluminium racket.', $one('One racket', ['Sports Zone' => 1500])],
            ['Track Pants', 'Stride', 'clothing', 'Quick-dry track pants.', [
                ['m', 'Size M', ['size' => 'M'], ['Sports Zone' => 1100]],
                ['l', 'Size L', ['size' => 'L'], ['Sports Zone' => 1100]],
            ]],
            ['Yoga Mat', 'Stride', 'sports-equipment', 'Non-slip 6 mm mat.', $one('6 mm', ['Sports Zone' => 1300])],
            ['Sports Water Bottle', 'Stride', 'sports-equipment', 'BPA-free squeeze bottle.', $one('750 ml', ['Sports Zone' => 450], ['volume' => '750 ml'])],

            // Glow Beauty
            ['Gentle Face Wash', 'Glowra', 'personal-care', 'Foaming face wash for daily use.', $one('100 ml tube', ['Glow Beauty' => 450, 'Pharma Care' => 430], ['volume' => '100 ml'])],
            ['Daily Moisturiser', 'Glowra', 'personal-care', 'Light moisturiser for all skin types.', $one('50 ml jar', ['Glow Beauty' => 650], ['volume' => '50 ml'])],
            ['Matte Lipstick', 'Glowra', 'cosmetics', 'Long-lasting matte lipstick.', [
                ['red', 'Red', ['shade' => 'Red'], ['Glow Beauty' => 550]],
                ['nude', 'Nude', ['shade' => 'Nude'], ['Glow Beauty' => 550]],
                ['pink', 'Pink', ['shade' => 'Pink'], ['Glow Beauty' => 550]],
            ]],
            ['Herbal Shampoo', 'Glowra', 'personal-care', 'Shampoo with amla and aloe vera.', $one('340 ml bottle', ['Glow Beauty' => 420, 'Fresh Mart' => 410], ['volume' => '340 ml'])],
            ['Coconut Hair Oil', 'Glowra', 'personal-care', 'Pure coconut oil.', $one('200 ml bottle', ['Glow Beauty' => 180, 'Fresh Mart' => 175], ['volume' => '200 ml'])],
            ['Eau de Parfum', 'Glowra', 'cosmetics', 'Floral fragrance.', $one('50 ml bottle', ['Glow Beauty' => 2200], ['volume' => '50 ml'])],
            ['Nail Polish', 'Glowra', 'cosmetics', 'Quick-dry nail polish.', [
                ['red', 'Red', ['shade' => 'Red'], ['Glow Beauty' => 220]],
                ['pink', 'Pink', ['shade' => 'Pink'], ['Glow Beauty' => 220]],
            ]],
            ['Kajal', 'Glowra', 'cosmetics', 'Smudge-proof black kajal.', $one('Black', ['Glow Beauty' => 180], ['shade' => 'Black'])],
            ['Body Lotion', 'Glowra', 'personal-care', 'Moisturising lotion with shea butter.', $one('200 ml bottle', ['Glow Beauty' => 480], ['volume' => '200 ml'])],

            // Food Court
            ['Beef Kacchi Biryani', null, 'snacks-meals', 'Slow-cooked rice and beef with potato.', [
                ['half', 'Half plate', ['portion' => 'Half'], ['Food Court' => 320]],
                ['full', 'Full plate', ['portion' => 'Full'], ['Food Court' => 580]],
            ]],
            ['Chicken Fried Rice', null, 'snacks-meals', 'Fried rice with chicken and vegetables.', $one('One plate', ['Food Court' => 280])],
            ['Chicken Pizza', null, 'snacks-meals', 'Chicken tikka pizza with cheese.', [
                ['8in', '8 inch', ['size' => '8 inch'], ['Food Court' => 550]],
                ['12in', '12 inch', ['size' => '12 inch'], ['Food Court' => 950]],
            ]],
            ['French Fries', null, 'snacks-meals', 'Crispy salted fries.', [
                ['regular', 'Regular', ['size' => 'Regular'], ['Food Court' => 150]],
                ['large', 'Large', ['size' => 'Large'], ['Food Court' => 220]],
            ]],
            ['Chicken Shawarma', null, 'snacks-meals', 'Grilled chicken wrap with garlic sauce.', $one('One wrap', ['Food Court' => 220])],
            ['Fuchka', null, 'snacks-meals', 'Crisp shells with spiced potato and tamarind water.', $one('Plate of 8', ['Food Court' => 100])],
            ['Chicken Chowmein', null, 'snacks-meals', 'Stir-fried noodles with chicken.', $one('One plate', ['Food Court' => 250])],
            ['Vanilla Ice Cream Cone', null, 'snacks-meals', 'Soft-serve vanilla ice cream.', $one('One cone', ['Food Court' => 90, 'STAR Cineplex' => 110])],

            // Easy Bank Service Point
            ['Debit Card Replacement', null, 'bank-services', 'A new debit card within 7 working days.', $one('Service fee', ['Easy Bank Service Point' => 500])],
            ['Cheque Book', null, 'bank-services', 'Cheque book for a savings or current account.', [
                ['10', 'Ten leaves', ['leaves' => '10'], ['Easy Bank Service Point' => 150]],
                ['25', 'Twenty-five leaves', ['leaves' => '25'], ['Easy Bank Service Point' => 300]],
            ]],
            ['Printed Account Statement', null, 'bank-services', 'Stamped statement for up to 12 months.', $one('One statement', ['Easy Bank Service Point' => 100])],
            ['Solvency Certificate', null, 'bank-services', 'Certificate of account balance for visas and tenders.', $one('One certificate', ['Easy Bank Service Point' => 300])],

            // STAR Cineplex
            ['Movie Ticket', null, 'cinema-tickets', 'One seat for any show today.', [
                ['2d-regular', '2D Regular', ['format' => '2D', 'seat' => 'Regular'], ['STAR Cineplex' => 450]],
                ['2d-premium', '2D Premium', ['format' => '2D', 'seat' => 'Premium'], ['STAR Cineplex' => 650]],
                ['3d-regular', '3D Regular', ['format' => '3D', 'seat' => 'Regular'], ['STAR Cineplex' => 600]],
            ]],
            ['Popcorn', null, 'snacks-meals', 'Freshly popped corn.', [
                ['salted-regular', 'Salted, regular', ['flavour' => 'Salted', 'size' => 'Regular'], ['STAR Cineplex' => 250]],
                ['caramel-large', 'Caramel, large', ['flavour' => 'Caramel', 'size' => 'Large'], ['STAR Cineplex' => 400]],
            ]],
            ['Nachos with Cheese', null, 'snacks-meals', 'Corn chips with warm cheese sauce.', $one('One tray', ['STAR Cineplex' => 300])],
            ['Movie Combo', null, 'snacks-meals', 'Regular salted popcorn with a soft drink.', $one('Regular combo', ['STAR Cineplex' => 450])],
            ['Iced Lemon Tea', null, 'drinks', 'Chilled lemon tea.', $one('Regular cup', ['STAR Cineplex' => 150], ['size' => 'Regular'])],
        ];
    }

    /**
     * More of each shop's range, so every shop has full shelves. Added after
     * shopRangeCatalogue() so the earlier SKUs do not move. Same row shape.
     *
     * @return list<array{0: string, 1: string|null, 2: string, 3: string, 4: list<array{0: string, 1: string, 2: array<string, string>, 3: array<string, int>}>}>
     */
    private function fullShelvesCatalogue(): array
    {
        $one = fn (string $label, array $prices, array $attributes = []): array => [['default', $label, $attributes, $prices]];
        $sizes = fn (array $prices, array $codes = ['m', 'l']): array => array_map(
            fn (string $code): array => [$code, 'Size '.strtoupper($code), ['size' => strtoupper($code)], $prices],
            $codes,
        );

        return [
            // Cafe Brew
            ['Americano', 'Cafe Brew', 'drinks', 'Espresso topped with hot water.', [
                ['regular', 'Regular', ['size' => 'Regular'], ['Cafe Brew' => 200]],
                ['large', 'Large', ['size' => 'Large'], ['Cafe Brew' => 250]],
            ]],
            ['Iced Latte', 'Cafe Brew', 'drinks', 'Espresso and cold milk over ice.', $one('Regular', ['Cafe Brew' => 270], ['size' => 'Regular'])],
            ['Caramel Frappe', 'Cafe Brew', 'drinks', 'Blended iced coffee with caramel and cream.', [
                ['regular', 'Regular', ['size' => 'Regular'], ['Cafe Brew' => 320]],
                ['large', 'Large', ['size' => 'Large'], ['Cafe Brew' => 380]],
            ]],
            ['Green Tea', null, 'drinks', 'Light green tea, served with honey on the side.', $one('One pot', ['Cafe Brew' => 120])],
            ['Chicken Patty', null, 'snacks-meals', 'Flaky pastry with spiced chicken.', $one('One piece', ['Cafe Brew' => 110])],
            ['Cinnamon Roll', null, 'snacks-meals', 'Soft roll with cinnamon sugar and icing.', $one('One piece', ['Cafe Brew' => 170])],
            ['Fudge Brownie', null, 'snacks-meals', 'Dense chocolate brownie with walnuts.', $one('One piece', ['Cafe Brew' => 150])],
            ['Red Velvet Cake', null, 'snacks-meals', 'Red velvet sponge with cream cheese frosting.', $one('One slice', ['Cafe Brew' => 330])],
            ['Creamy Chicken Pasta', null, 'snacks-meals', 'Penne in a white sauce with chicken and mushroom.', $one('One plate', ['Cafe Brew' => 420])],
            ['Ground Coffee', 'Cafe Brew', 'groceries', 'Medium roast ground coffee for home brewing.', $one('250 g pack', ['Cafe Brew' => 650, 'Fresh Mart' => 690], ['weight' => '250 g'])],

            // Fresh Mart
            ['Chinigura Aromatic Rice', 'Shapla', 'groceries', 'Small-grain aromatic rice for polao.', $one('1 kg pack', ['Fresh Mart' => 160], ['weight' => '1 kg'])],
            ['Onion', null, 'groceries', 'Local red onions.', $one('1 kg', ['Fresh Mart' => 90], ['weight' => '1 kg'])],
            ['Potato', null, 'groceries', 'Diamond potatoes.', $one('1 kg', ['Fresh Mart' => 45], ['weight' => '1 kg'])],
            ['Turmeric Powder', 'Shapla', 'groceries', 'Ground turmeric.', $one('200 g pack', ['Fresh Mart' => 95], ['weight' => '200 g'])],
            ['Red Chilli Powder', 'Shapla', 'groceries', 'Ground red chilli.', $one('200 g pack', ['Fresh Mart' => 110], ['weight' => '200 g'])],
            ['Sliced Bread', 'Krunch', 'groceries', 'Soft white sandwich bread.', $one('One loaf', ['Fresh Mart' => 85])],
            ['Salted Butter', 'Shapla', 'groceries', 'Pasteurised salted butter.', $one('200 g pack', ['Fresh Mart' => 260], ['weight' => '200 g'])],
            ['Sweet Yoghurt', null, 'groceries', 'Bogura-style mishti doi in a clay pot.', $one('500 g pot', ['Fresh Mart' => 180], ['weight' => '500 g'])],
            ['Marie Biscuits', 'Krunch', 'snacks-meals', 'Light tea-time biscuits.', $one('Family pack', ['Fresh Mart' => 70])],
            ['Toilet Tissue', 'Jhilik', 'household', 'Soft two-ply toilet rolls.', $one('Pack of 4', ['Fresh Mart' => 140])],
            ['Floor Cleaner', 'Jhilik', 'household', 'Disinfectant floor cleaner, lemon scent.', $one('1 litre bottle', ['Fresh Mart' => 190], ['volume' => '1 L'])],

            // Gadget Hub
            ['Over-Ear Headphones', 'VoltEdge', 'audio', 'Wireless headphones with a 30-hour battery.', [
                ['black', 'Black', ['colour' => 'Black'], ['Gadget Hub' => 3800]],
                ['blue', 'Blue', ['colour' => 'Blue'], ['Gadget Hub' => 3800]],
            ]],
            ['USB Flash Drive', 'VoltEdge', 'computer-accessories', 'USB 3.0 pen drive.', [
                ['32gb', '32 GB', ['capacity' => '32 GB'], ['Gadget Hub' => 550]],
                ['64gb', '64 GB', ['capacity' => '64 GB'], ['Gadget Hub' => 850]],
            ]],
            ['Wireless Keyboard', 'VoltEdge', 'computer-accessories', 'Quiet keyboard with Bangla and English keys.', $one('Black', ['Gadget Hub' => 1450], ['colour' => 'Black'])],
            ['Laptop Cooling Pad', 'VoltEdge', 'computer-accessories', 'Two-fan pad for laptops up to 15.6 inch.', $one('One pad', ['Gadget Hub' => 1250])],
            ['HDMI Cable', 'VoltEdge', 'computer-accessories', '4K HDMI cable.', $one('1.5 m', ['Gadget Hub' => 450], ['length' => '1.5 m'])],
            ['Fitness Band', 'VoltEdge', 'wearables', 'Step, sleep and heart rate tracker.', $one('Black', ['Gadget Hub' => 1950], ['colour' => 'Black'])],
            ['Ring Light with Tripod', 'VoltEdge', 'phone-accessories', '10 inch LED ring light with a phone holder.', $one('10 inch', ['Gadget Hub' => 1350])],
            ['Car Phone Holder', 'VoltEdge', 'phone-accessories', 'Magnetic dashboard holder.', $one('One holder', ['Gadget Hub' => 550, 'Phone Fix' => 500])],
            ['Wi-Fi Router', 'VoltEdge', 'computer-accessories', 'Dual-band router for homes and small offices.', $one('Dual band', ['Gadget Hub' => 2900])],
            ['Smart LED Bulb', 'VoltEdge', 'household', 'Colour bulb controlled from a phone app.', $one('9 W', ['Gadget Hub' => 750], ['power' => '9 W'])],

            // Phone Fix
            ['Back Glass Replacement', null, 'repair-services', 'Cracked back glass replaced.', $one('One repair', ['Phone Fix' => 1500])],
            ['Camera Lens Repair', null, 'repair-services', 'Rear camera lens glass replaced.', $one('One repair', ['Phone Fix' => 600])],
            ['Water Damage Repair', null, 'repair-services', 'Cleaning and drying after water damage; the fee is for the check.', $one('Diagnosis', ['Phone Fix' => 500])],
            ['Speaker and Microphone Repair', null, 'repair-services', 'Loudspeaker or microphone cleaned or replaced.', $one('One repair', ['Phone Fix' => 800])],
            ['Data Backup and Transfer', null, 'repair-services', 'Photos, contacts and chats moved to a new phone.', $one('One phone', ['Phone Fix' => 400])],
            ['Screen Protector Fitting', null, 'repair-services', 'Bubble-free fitting of a protector bought anywhere.', $one('One phone', ['Phone Fix' => 100])],
            ['OTG Adapter', 'VoltEdge', 'phone-accessories', 'USB-A to USB-C adapter.', $one('One adapter', ['Phone Fix' => 150, 'Gadget Hub' => 180])],

            // Style Avenue
            ['Chino Trousers', 'Northloom', 'clothing', 'Cotton chinos with a straight fit.', [
                ['30', 'Waist 30', ['size' => '30'], ['Style Avenue' => 1450]],
                ['32', 'Waist 32', ['size' => '32'], ['Style Avenue' => 1450]],
                ['34', 'Waist 34', ['size' => '34'], ['Style Avenue' => 1450]],
            ]],
            ['Pullover Hoodie', 'Northloom', 'clothing', 'Fleece hoodie for winter.', $sizes(['Style Avenue' => 1650])],
            ['Denim Jacket', 'Northloom', 'clothing', 'Classic blue denim jacket.', $sizes(['Style Avenue' => 2850])],
            ['Ladies Tunic Top', null, 'clothing', 'Printed viscose tunic.', $sizes(['Style Avenue' => 1150])],
            ['Ladies Leggings', null, 'clothing', 'Stretch cotton leggings.', $one('Free size', ['Style Avenue' => 450])],
            ['Aviator Sunglasses', 'Northloom', 'fashion-accessories', 'UV400 sunglasses with a metal frame.', $one('One size', ['Style Avenue' => 1250])],
            ['Ladies Handbag', 'Northloom', 'fashion-accessories', 'Faux leather shoulder bag.', [
                ['black', 'Black', ['colour' => 'Black'], ['Style Avenue' => 2200]],
                ['tan', 'Tan', ['colour' => 'Tan'], ['Style Avenue' => 2200]],
            ]],
            ['Leather Loafers', 'Stride', 'footwear', 'Slip-on leather loafers.', [
                ['41', 'EU 41', ['size' => 'EU 41'], ['Style Avenue' => 3200]],
                ['42', 'EU 42', ['size' => 'EU 42'], ['Style Avenue' => 3200]],
            ]],

            // Shoilo
            ['Jamdani Saree', null, 'clothing', 'Handwoven jamdani saree.', $one('Free size', ['Shoilo' => 6500])],
            ['Lungi', null, 'clothing', 'Checked cotton lungi.', $one('Free size', ['Shoilo' => 450])],
            ['Ladies Kaftan', null, 'clothing', 'Loose printed kaftan.', $one('Free size', ['Shoilo' => 1350])],
            ['Nakshi Kantha Cushion Cover', null, 'household', 'Hand-stitched kantha cushion cover.', $one('16 inch', ['Shoilo' => 650])],
            ['Cotton Gamchha', null, 'household', 'Checked cotton towel.', $one('One piece', ['Shoilo' => 180])],
            ['Waistcoat', null, 'clothing', 'Festive waistcoat to wear over a panjabi.', $sizes(['Shoilo' => 1650])],
            ['Jute Tote Bag', null, 'fashion-accessories', 'Printed jute shopping bag.', $one('One bag', ['Shoilo' => 350])],
            ['Ladies Shawl', null, 'fashion-accessories', 'Light embroidered shawl.', $one('Free size', ['Shoilo' => 950])],

            // Juice Corner
            ['Pineapple Juice', null, 'drinks', 'Fresh pineapple juice.', $one('Regular cup', ['Juice Corner' => 130], ['size' => 'Regular'])],
            ['Pomegranate Juice', null, 'drinks', 'Fresh pomegranate juice.', $one('Regular cup', ['Juice Corner' => 220], ['size' => 'Regular'])],
            ['Mixed Fruit Juice', null, 'drinks', 'Seasonal fruits blended together.', [
                ['regular', 'Regular cup', ['size' => 'Regular'], ['Juice Corner' => 160]],
                ['large', 'Large cup', ['size' => 'Large'], ['Juice Corner' => 210]],
            ]],
            ['Green Coconut Water', null, 'drinks', 'Served in the coconut.', $one('One coconut', ['Juice Corner' => 120])],
            ['Mango Lassi', null, 'drinks', 'Yoghurt blended with mango.', $one('Regular glass', ['Juice Corner' => 170])],
            ['Chocolate Milkshake', null, 'drinks', 'Chocolate milkshake with ice cream.', $one('Regular cup', ['Juice Corner' => 220], ['size' => 'Regular'])],
            ['Papaya Smoothie', null, 'drinks', 'Ripe papaya, yoghurt and honey.', $one('Regular cup', ['Juice Corner' => 170], ['size' => 'Regular'])],
            ['Sugarcane Juice', null, 'drinks', 'Pressed sugarcane with lemon and ginger.', $one('Regular glass', ['Juice Corner' => 80])],
            ['Borhani', null, 'drinks', 'Spiced yoghurt drink with mint.', $one('Regular glass', ['Juice Corner' => 90, 'Food Court' => 80])],

            // Pharma Care
            ['Omeprazole 20 mg', null, 'medicine', 'Capsules for acidity.', $one('Strip of 10', ['Pharma Care' => 50])],
            ['Ibuprofen 400 mg', null, 'medicine', 'For pain and fever.', $one('Strip of 10', ['Pharma Care' => 30])],
            ['Cough Syrup', 'CareWell', 'medicine', 'Soothing syrup for dry cough.', $one('100 ml bottle', ['Pharma Care' => 85], ['volume' => '100 ml'])],
            ['Lubricating Eye Drops', 'CareWell', 'medicine', 'For dry and tired eyes.', $one('10 ml bottle', ['Pharma Care' => 180], ['volume' => '10 ml'])],
            ['Multivitamin Tablets', 'CareWell', 'medicine', 'Daily vitamins and minerals for adults.', $one('Bottle of 30', ['Pharma Care' => 450])],
            ['Blood Pressure Monitor', 'CareWell', 'medicine', 'Automatic upper-arm monitor.', $one('One monitor', ['Pharma Care' => 3200])],
            ['Glucose Test Strips', 'CareWell', 'medicine', 'Strips for a CareWell glucometer.', $one('Box of 50', ['Pharma Care' => 1250])],
            ['Crepe Bandage', 'CareWell', 'medicine', 'Elastic support bandage.', $one('10 cm', ['Pharma Care' => 90])],
            ['Baby Diapers', 'CareWell', 'personal-care', 'Soft diapers with a wetness line.', [
                ['m', 'Size M', ['size' => 'M'], ['Pharma Care' => 950, 'Fresh Mart' => 980]],
                ['l', 'Size L', ['size' => 'L'], ['Pharma Care' => 1050, 'Fresh Mart' => 1080]],
            ]],
            ['Baby Wipes', 'CareWell', 'personal-care', 'Alcohol-free wet wipes.', $one('Pack of 80', ['Pharma Care' => 220, 'Little Steps' => 240])],

            // Busy Kids
            ['Toy Train Set', 'Kheyal Toys', 'toys-games', 'Battery train with a round track, age 3+.', $one('One set', ['Busy Kids' => 1450])],
            ['Kitchen Play Set', 'Kheyal Toys', 'toys-games', 'Pots, pans and pretend food, age 3+.', $one('One set', ['Busy Kids' => 1150])],
            ['Doctor Play Set', 'Kheyal Toys', 'toys-games', 'Toy stethoscope and kit in a case.', $one('One set', ['Busy Kids' => 650])],
            ['Carrom Board', 'Kheyal Toys', 'toys-games', 'Wooden carrom board with coins and striker.', $one('Medium', ['Busy Kids' => 2400])],
            ['Chess Set', 'Kheyal Toys', 'toys-games', 'Folding wooden chess board.', $one('One set', ['Busy Kids' => 750, 'Book Nook' => 780])],
            ['Modelling Clay', 'Kheyal Toys', 'toys-games', 'Soft clay in bright colours.', $one('12 colours', ['Busy Kids' => 220])],
            ['Kick Scooter', 'Kheyal Toys', 'toys-games', 'Three-wheel scooter with light-up wheels, age 4+.', $one('Blue', ['Busy Kids' => 2900], ['colour' => 'Blue'])],
            ['Toy Keyboard', 'Kheyal Toys', 'toys-games', '37-key musical keyboard.', $one('37 keys', ['Busy Kids' => 1350])],
            ['Paper Kite', null, 'toys-games', 'Colourful kite with string and reel.', $one('One kite', ['Busy Kids' => 150])],
            ['Bubble Gun', 'Kheyal Toys', 'toys-games', 'Battery bubble maker with liquid.', $one('One gun', ['Busy Kids' => 450])],

            // Book Nook
            ['Nodir Gaan', 'Lekha', 'books', 'Poems about the rivers of Bangladesh.', $one('Hardcover', ['Book Nook' => 300])],
            ['Ranna Ghor', 'Lekha', 'books', 'Everyday Bangla recipes with pictures.', $one('Paperback', ['Book Nook' => 550])],
            ['Biggan Jiggasa', 'Lekha', 'books', 'Science questions and answers for children.', $one('Paperback', ['Book Nook' => 380])],
            ['Ekattorer Dinguli', 'Lekha', 'books', 'Stories of 1971 told by the people who lived them.', $one('Hardcover', ['Book Nook' => 480])],
            ['World Atlas', 'Lekha', 'books', 'Maps of every country, with a Bangladesh section.', $one('Hardcover', ['Book Nook' => 650])],
            ['Spoken English Made Easy', 'Lekha', 'books', 'Everyday conversations with Bangla notes.', $one('Paperback', ['Book Nook' => 320])],
            ['Highlighter Pens', 'Lekha', 'stationery', 'Fluorescent highlighters.', $one('Pack of 4', ['Book Nook' => 160])],
            ['Sticky Notes', 'Lekha', 'stationery', '3 x 3 inch notes in four colours.', $one('Pack of 400', ['Book Nook' => 140])],
            ['Fountain Pen', 'Lekha', 'stationery', 'Steel nib pen with an ink converter.', $one('Black', ['Book Nook' => 450], ['colour' => 'Black'])],
            ['Clear File Folder', 'Lekha', 'stationery', 'A4 folder with press button.', $one('Pack of 5', ['Book Nook' => 120])],
            ['Desk Stapler', 'Lekha', 'stationery', 'Stapler with 1000 pins.', $one('One stapler', ['Book Nook' => 220])],
            ['2027 Diary', 'Lekha', 'stationery', 'A day-a-page diary with a Bangla calendar.', $one('A5', ['Book Nook' => 350])],

            // Little Steps
            ['Baby Blanket', 'Chhoto Pa', 'clothing', 'Soft fleece blanket.', $one('One blanket', ['Little Steps' => 850])],
            ['Kids Hoodie', 'Chhoto Pa', 'clothing', 'Zip hoodie with a print.', [
                ['4-5', 'Age 4–5', ['size' => '4–5 years'], ['Little Steps' => 950]],
                ['6-7', 'Age 6–7', ['size' => '6–7 years'], ['Little Steps' => 990]],
            ]],
            ['Kids Shorts', 'Chhoto Pa', 'clothing', 'Cotton shorts with an elastic waist.', $one('Age 6–7', ['Little Steps' => 420], ['size' => '6–7 years'])],
            ['Kids Pyjama Set', 'Chhoto Pa', 'clothing', 'Two-piece cotton night suit.', $one('Age 6–7', ['Little Steps' => 750], ['size' => '6–7 years'])],
            ['Kids Raincoat', 'Chhoto Pa', 'clothing', 'Hooded raincoat for the monsoon.', $one('Age 6–7', ['Little Steps' => 650], ['size' => '6–7 years'])],
            ['Soft Baby Shoes', 'Chhoto Pa', 'footwear', 'Soft-sole first walkers.', $one('6–12 months', ['Little Steps' => 550], ['size' => '6–12 months'])],
            ['School Backpack', 'Chhoto Pa', 'fashion-accessories', 'Light school bag with a padded back.', $one('One bag', ['Little Steps' => 1250, 'Book Nook' => 1290])],
            ['Kids Sun Cap', 'Chhoto Pa', 'fashion-accessories', 'Cotton cap with a long peak.', $one('One size', ['Little Steps' => 250])],

            // Sports Zone (closed: its listings stay archived)
            ['Cricket Ball', 'Stride', 'sports-equipment', 'Leather ball for club cricket.', $one('Red', ['Sports Zone' => 650], ['colour' => 'Red'])],
            ['Shuttlecocks', 'Stride', 'sports-equipment', 'Feather shuttlecocks.', $one('Tube of 12', ['Sports Zone' => 950])],
            ['Dumbbells', 'Stride', 'sports-equipment', 'Rubber-coated dumbbells, sold in pairs.', [
                ['2kg', '2 kg pair', ['weight' => '2 kg'], ['Sports Zone' => 1100]],
                ['5kg', '5 kg pair', ['weight' => '5 kg'], ['Sports Zone' => 2400]],
            ]],
            ['Skipping Rope', 'Stride', 'sports-equipment', 'Adjustable rope with ball bearings.', $one('One rope', ['Sports Zone' => 350])],
            ['Football Jersey', 'Stride', 'clothing', 'Breathable team jersey.', $sizes(['Sports Zone' => 850])],
            ['Table Tennis Bats', 'Stride', 'sports-equipment', 'Two bats and three balls.', $one('One set', ['Sports Zone' => 1200])],

            // Glow Beauty
            ['Liquid Foundation', 'Glowra', 'cosmetics', 'Medium-coverage foundation.', [
                ['fair', 'Fair', ['shade' => 'Fair'], ['Glow Beauty' => 950]],
                ['medium', 'Medium', ['shade' => 'Medium'], ['Glow Beauty' => 950]],
                ['tan', 'Tan', ['shade' => 'Tan'], ['Glow Beauty' => 950]],
            ]],
            ['Compact Powder', 'Glowra', 'cosmetics', 'Oil-control pressed powder.', $one('Natural', ['Glow Beauty' => 520], ['shade' => 'Natural'])],
            ['Volume Mascara', 'Glowra', 'cosmetics', 'Black mascara for fuller lashes.', $one('Black', ['Glow Beauty' => 480], ['shade' => 'Black'])],
            ['Vitamin C Face Serum', 'Glowra', 'personal-care', 'Brightening serum.', $one('30 ml bottle', ['Glow Beauty' => 1150], ['volume' => '30 ml'])],
            ['Sheet Face Mask', 'Glowra', 'personal-care', 'Hydrating sheet mask.', $one('Pack of 5', ['Glow Beauty' => 450])],
            ['Micellar Cleansing Water', 'Glowra', 'personal-care', 'Removes make-up without rinsing.', $one('200 ml bottle', ['Glow Beauty' => 620], ['volume' => '200 ml'])],
            ['Hair Conditioner', 'Glowra', 'personal-care', 'Conditioner for dry hair.', $one('180 ml bottle', ['Glow Beauty' => 380, 'Fresh Mart' => 370], ['volume' => '180 ml'])],
            ['Rose Water', 'Glowra', 'personal-care', 'Pure rose water toner.', $one('120 ml bottle', ['Glow Beauty' => 220], ['volume' => '120 ml'])],
            ['Mehedi Cone', null, 'cosmetics', 'Natural henna cone for hand designs.', $one('Pack of 3', ['Glow Beauty' => 120])],
            ['Makeup Brush Set', 'Glowra', 'cosmetics', 'Seven brushes in a pouch.', $one('7 brushes', ['Glow Beauty' => 1250])],

            // Food Court
            ['Chicken Tehari', null, 'snacks-meals', 'Spiced rice cooked with chicken in mustard oil.', $one('One plate', ['Food Court' => 260])],
            ['Morog Polao', null, 'snacks-meals', 'Aromatic rice with a whole chicken leg.', $one('One plate', ['Food Court' => 320])],
            ['Beef Burger', null, 'snacks-meals', 'Beef patty burger with cheese and fries.', $one('Burger with fries', ['Food Court' => 420])],
            ['Fried Chicken', null, 'snacks-meals', 'Crispy fried chicken.', [
                ['2pc', '2 pieces', ['portion' => '2 pieces'], ['Food Court' => 280]],
                ['4pc', '4 pieces', ['portion' => '4 pieces'], ['Food Court' => 520]],
            ]],
            ['Thai Clear Soup', null, 'snacks-meals', 'Chicken and prawn soup with lemongrass.', $one('One serving', ['Food Court' => 240])],
            ['Chicken Momo', null, 'snacks-meals', 'Steamed dumplings with chilli sauce.', $one('Plate of 8', ['Food Court' => 220])],
            ['Beef Seekh Kebab', null, 'snacks-meals', 'Grilled minced beef kebab with naan.', $one('Two kebabs', ['Food Court' => 340])],
            ['Chotpoti', null, 'snacks-meals', 'Yellow peas with egg, tamarind and spices.', $one('One plate', ['Food Court' => 100])],
            ['Falooda', null, 'snacks-meals', 'Rose milk, vermicelli, jelly and ice cream.', $one('One glass', ['Food Court' => 220])],
            ['Vegetable Khichuri', null, 'snacks-meals', 'Rice and lentils with vegetables, served with an egg.', $one('One plate', ['Food Court' => 180])],

            // Easy Bank Service Point
            ['Pay Order Issue', null, 'bank-services', 'Pay order for tenders and payments.', $one('Service fee', ['Easy Bank Service Point' => 100])],
            ['Demand Draft Issue', null, 'bank-services', 'Demand draft payable at another branch.', $one('Service fee', ['Easy Bank Service Point' => 200])],
            ['Debit Card PIN Reissue', null, 'bank-services', 'A new PIN sent within 3 working days.', $one('Service fee', ['Easy Bank Service Point' => 100])],
            ['SMS Alert Service', null, 'bank-services', 'Text message for every transaction.', $one('Yearly fee', ['Easy Bank Service Point' => 300])],
            ['Safe Deposit Locker', null, 'bank-services', 'Locker rent for documents and jewellery.', [
                ['small', 'Small locker, yearly', ['size' => 'Small'], ['Easy Bank Service Point' => 2500]],
                ['large', 'Large locker, yearly', ['size' => 'Large'], ['Easy Bank Service Point' => 4500]],
            ]],
            ['Credit Card Annual Fee', null, 'bank-services', 'Classic credit card, first year.', $one('Yearly fee', ['Easy Bank Service Point' => 1500])],
            ['Foreign Currency Endorsement', null, 'bank-services', 'Dollar endorsement in a passport for travel.', $one('Service fee', ['Easy Bank Service Point' => 200])],
            ['Account Closing', null, 'bank-services', 'Closing a savings or current account.', $one('Service fee', ['Easy Bank Service Point' => 300])],

            // STAR Cineplex
            ['Fountain Soft Drink', null, 'drinks', 'Cola, lemon or orange, with ice.', [
                ['regular', 'Regular cup', ['size' => 'Regular'], ['STAR Cineplex' => 150]],
                ['large', 'Large cup', ['size' => 'Large'], ['STAR Cineplex' => 200]],
            ]],
            ['Hot Dog', null, 'snacks-meals', 'Chicken sausage in a soft bun.', $one('One hot dog', ['STAR Cineplex' => 250])],
            ['Chicken Nuggets', null, 'snacks-meals', 'Crispy nuggets with sauce.', $one('Six pieces', ['STAR Cineplex' => 280])],
            ['Couple Combo', null, 'snacks-meals', 'Large popcorn with two soft drinks.', $one('One combo', ['STAR Cineplex' => 750])],
            ['Cinema Gift Card', null, 'cinema-tickets', 'Pay for tickets and snacks; valid for one year.', [
                ['500', '৳500', ['value' => '500'], ['STAR Cineplex' => 500]],
                ['1000', '৳1000', ['value' => '1000'], ['STAR Cineplex' => 1000]],
            ]],
            ['Private Hall Booking', null, 'cinema-tickets', 'A whole hall for birthdays and office shows.', $one('One show', ['STAR Cineplex' => 25000])],
            ['Chocolate Bar', null, 'snacks-meals', 'Milk chocolate.', $one('One bar', ['STAR Cineplex' => 120, 'Fresh Mart' => 100])],
        ];
    }
}
