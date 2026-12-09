# 00 Prerequisites and demo data (reference)

**Covers:** EPIC-00 setup, `DemoMallSeeder`, `DemoAccountsSeeder`
**Automated tests:** `tests/Feature/Seeders/DemoMallSeederTest.php`, `tests/Feature/Seeders/DemoAccountsSeederTest.php`
**Needs:** nothing. Every other file repeats the setup it needs, so this file is only a reference.
**Time:** about 10 minutes the first time

## Start the app

1. Start Docker Desktop, then in the project folder: `docker compose up -d` (PostgreSQL on 127.0.0.1:5432).
2. `php artisan migrate:fresh --seed` creates a clean database with the demo mall, products and accounts. **It deletes all local data.**
3. `npm run build` once (or keep `npm run dev` running). Without it pages look unstyled.
4. `php artisan serve`, then open <http://127.0.0.1:8000>. `composer run dev` starts the server, queue, logs and Vite together.

**PHP version:** Laravel 13 needs PHP 8.3 or newer. If `php artisan` says "require a PHP version >= 8.4.1", the PHP first on your PATH is too old (XAMPP ships 8.2). Call the right one explicitly: `C:\Users\Shomik\.php\8.5\php.exe artisan serve`.

## Start both apps on Windows

On a configured checkout with PHP on PATH, installed dependencies, built assets and the configured database running, open the project folder in File Explorer. These checks use a signed-out browser and require no demo data.

1. Double-click `run-smart-mall.bat`. Open <http://127.0.0.1:8000/> and check that the mall homepage loads.
2. Double-click `run-map-service.bat`. Open <http://127.0.0.1:8100/> and check that the map service displays its login page.
3. Double-click either launcher again. The second server must refuse the occupied port. The first server should still answer at its original URL.
4. Press Ctrl+C in each server window you started to stop it. Confirm termination if Windows prompts.

Automatic coverage for directory and port selection lives in `tests/WindowsLaunchers.ps1`.

## Demo accounts

Sign in at <http://127.0.0.1:8000/login>. Every password is `password`.

| Email | Role | Used for |
|---|---|---|
| `customer@demo.test` | Customer | Browsing, reviews, reporting |
| `owner@demo.test` | Shop owner of Cafe Brew | Shop workspace, selling, replies |
| `staff@demo.test` | Shop staff of Cafe Brew, function Cashier | Orders, sales, returns and support; no stock or promotions; cannot manage the shop |
| `manager@demo.test` | Shop staff of Cafe Brew, function Manager | Every workspace area except staff and shop profile |
| `mall.admin@demo.test` | Mall administrator of Niagara City Mall | Moderation desk |
| `platform@demo.test` | Platform administrator | Passes every ability check |
| `test@example.com` | Plain account from `DatabaseSeeder` (no role) | "Someone with no role" checks |

## Demo data worth knowing

- One active mall: **Niagara City Mall**, slug `niagara-city-mall`, timezone Asia/Dhaka, 3 floors (B1 Basement Parking, G, F1), 16 shops: 8 on the ground floor (units G-01 to G-08) and 8 on the first floor (units F1-01 to F1-09; Food Court takes F1-05 and F1-06). Home: <http://127.0.0.1:8000/malls/niagara-city-mall>
- Every shop is listed. **Sports Zone** is *closed* (listed, no hours, no location); the other 15 are active. The seed has no draft shop: a file that checks one adds **Tech Galaxy** (a *draft*, never visible to customers) with `php artisan tinker guide/TestByYourself/scripts/add-draft-shop.php`.
- About 280 shared products with variants; every shop sells at least 14 listings of its own kind (Fresh Mart the most, Easy Bank Service Point the fewest). Cafe Brew sells Cold Coffee (Regular, Large), Espresso, Butter Croissant and about twenty more. Mineral Water 500 ml is sold by four shops. Sports Zone's listings are archived because the shop is closed.
- Work waiting for the mall administrators (seeded by `DemoOperationsSeeder`, so every **Needs attention** card on the mall overview has something):
  - 4 pending shop applications: Nakshi Kantha Corner, Kids Planet Toys, Glow Beauty Bar and Spice Route Kitchen. Each applicant has an account at `sim.demo.test`, for example `nasrin@sim.demo.test`, password `password`. Quick Vape Lounge was turned down.
  - 6 maintenance requests from Cafe Brew, Gadget Hub and Book Nook. Five are waiting: two sent, two acknowledged and one being fixed. The carpet clean is fixed and waiting for the shop's confirmation. The owners of Gadget Hub and Book Nook are `gadget.owner@sim.demo.test` and `book.owner@sim.demo.test`.
  - 6 open work orders. Two come from those requests; four are the mall's own: a washroom tap, an escalator handrail, parking signs and the food court exhaust fans.
  - Complaints come from `DemoSalesHistorySeeder` and 2 reported reviews from `DemoReviewsSeeder`. Running `DemoSalesHistorySeeder` again removes the review demonstrations, so run `php artisan db:seed --class=DemoReviewsSeeder` after it.
- Facilities: on each shopping floor (G and F1) two washrooms, one ATM, two exits and one prayer room, so 4 washrooms, 2 ATMs, 4 exits and 2 prayer rooms in all. The basement adds a car park exit. The First Floor Baby Care Room is *temporarily closed*.
- A mall may have at most 16 listed (open or temporarily closed) shops, the shop spaces of its map. The demo mall has 16 (15 open, Sports Zone closed), so approving an application is refused until a shop is archived.
- One of every other kind of content (`DemoContentSeeder`): 4 events and 6 notices (published, starting later, draft, archived) on <http://127.0.0.1:8000/malls/niagara-city-mall/news>; 6 map ads and signs; for `customer@demo.test` saved shops and products, the shopping list `Weekend shopping`, preferences, parking bay A-12 and two support conversations with Cafe Brew; at Cafe Brew 5 promotions (coupons `WELCOME50` and `STUDENT20`), stock deliveries, a pending staff invitation, and from the simulated shopper `shopper@sim.demo.test` 5 orders (one in each state), 3 returns or exchanges and 3 complaints with their history.
- Currency is BDT (shown with the ৳ sign).

## Print every link and id

Ids are random UUIDs and change after every `migrate:fresh --seed`. This prints, read-only, every full URL the guide files use for the data that exists right now (mall, shops, workspaces, CSV import pages, listings, product pages, moderation desk, existing reviews):

```text
php artisan tinker guide/TestByYourself/scripts/show-links.php
```

Other URLs in the guide have no id and are written out in full.

## Limits you may hit

| Limit | Value | If you hit it |
|---|---|---|
| Sign in | 5 attempts per minute per login | Wait one minute (HTTP 429) |
| Registration | 10 per hour per IP | Wait, or run `php artisan cache:clear` (the cache is the database) |
| Password reset | 3 per minute per IP | Wait one minute |
| Search pages | 60 per minute | Wait one minute |
| Review submissions | 10 per minute per account | Wait one minute |

## Reset to a clean state

`php artisan migrate:fresh --seed` returns everything, including purchase codes, reviews and any accounts you registered, to the seeded state.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
