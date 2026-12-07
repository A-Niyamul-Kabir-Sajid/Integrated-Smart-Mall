# 59 The 16-shop limit and one of every kind of demo content

**Covers:** Jira ISM-202. MallShopDirectory (`ShopService`: at most 16 listed shops a mall), ShopOwnerOperations (approving an application), and the demo data seeder `DemoContentSeeder`
**Automated tests:** `tests/Feature/Modules/MallShopDirectory/Services/ShopServiceTest.php` (a 17th listed shop refused; drafts, archived shops and other malls not counted; a full mall still closes, reopens and archives), `tests/Feature/Modules/ShopOwnerOperations/ShopApplicationTest.php` (approving in a full mall refused, the application stays pending), `tests/Feature/Seeders/DemoContentSeederTest.php` (every kind seeded, the public news page, still 16 shops, running twice adds nothing)
**Needs:** nothing else; this file is self-contained
**Time:** about 30 minutes

## What you are proving

- A mall has at most 16 listed shops (open or temporarily closed), as many as its indoor map has shop spaces. A shop waiting for approval and an archived shop take no space.
- Approving a 17th shop is refused with a clear message, and the application stays pending. Once a shop that has left is archived, one application can be approved.
- The demo data holds one of every kind of content: notices and events, map ads and signs, favourites, a shopping list, preferences, a saved parking spot, promotions and coupons, stock deliveries, support conversations, a staff invitation, orders in each state, returns and an exchange, and complaints with their history.

## Setup

Use a throw-away database. The project's `.env` may point at a shared online database, and the commands below must never touch it.

1. PowerShell at the repository root:

```powershell
$db = (New-TemporaryFile).FullName
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = $db
$env:DB_URL = "sqlite:///" + $db.Replace('\', '/')
php artisan tinker --execute 'echo DB::connection()->getDriverName();'
```

   **Expect:** `sqlite`. Anything else: stop and open a new window.

2. In the same window: `php artisan migrate --seed --no-interaction`, then `npm run build`.
3. `php artisan tinker guide/TestByYourself/scripts/show-links.php` and note `MALL_ID` (the line `Mall id`) and Cafe Brew's id (the `id` after `Cafe Brew  [active]`) as `CAFE_ID`.
4. In the same window: `php artisan serve` and keep it running (<http://127.0.0.1:8000>).

PHP too old (">= 8.4.1" error)? Use `C:\Users\Shomik\.php\8.5\php.exe artisan ...`.

Accounts (password `password` for all):

| Who | Account |
|---|---|
| M, mall administrator | `mall.admin@demo.test` |
| O, Cafe Brew owner | `owner@demo.test` |
| C, demo customer | `customer@demo.test` |
| R, simulated shopper | `shopper@sim.demo.test` |

## Steps

### 1. News and events (anyone, signed out)

1. Open <http://127.0.0.1:8000/malls/niagara-city-mall/news>.

**Expect:** under **Events**: `Live Acoustic Evening` (running now), `Winter Book Fair`, `Kids Drawing Competition`, `Victory Day Celebration`, each with its place. Under **Notices**: `Car park ramp resurfacing`, `Prayer rooms open all day`, `Lost and found at the Management Office`. **Not shown:** `Escalator maintenance on Friday morning` (it starts later), `Extended hours during the winter sale` (a draft) and `Old parking fee notice` (archived).

2. As M open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/announcements`.

**Expect:** all ten, with the draft first, then the published ones, then the archived one.

### 2. Map ads and signs (M)

1. Open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`.

**Expect:** 21 rows: five advertisements (`Fresh coffee from 8 am`, `Weekend groceries 10% off` shown daily 09:00 to 22:00, `Winter Book Fair` shown once, `Winter Sale: up to 30% off` for the whole mall, `New releases every Friday` marked hidden) and one shop sign for each of the 16 listed shops, named after the shop with its description as the second line (`Book Nook` reads "Books, notebooks and art supplies", `Gadget Hub` "Phones and accessories", `Cafe Brew` "Coffee, tea and fresh pastries"). Draft and archived shops (such as `Quick Vape Lounge`) have no sign.

### 3. The demo customer's own items (C)

1. <http://127.0.0.1:8000/account/saved>. **Expect:** saved shops Cafe Brew, Book Nook and Gadget Hub, and four saved products.
2. <http://127.0.0.1:8000/account/lists>. **Expect:** `Weekend shopping`; open it: products with quantities 1, 2 and 3 and the item `Birthday card for Nila` with the note `Ask at Book Nook`.
3. <http://127.0.0.1:8000/account/preferences>. **Expect:** the default mall is Niagara City Mall and **Use my activity to personalise suggestions** is ticked.
4. <http://127.0.0.1:8000/malls/niagara-city-mall/facilities>. **Expect:** your saved parking spot, bay `A-12`, with the note `Next to the pillar with the blue stripe`.
5. <http://127.0.0.1:8000/account/support>. **Expect:** `Do you have oat milk?` (open, with Cafe Brew's answer) and `Cold coffee was served warm` (closed).

### 4. Cafe Brew's workspace (O)

Replace `<CAFE_ID>` in each URL.

1. `http://127.0.0.1:8000/workspace/shops/<CAFE_ID>/promotions`. **Expect:** five: `Morning coffee 10% off` and `Welcome coupon` (code `WELCOME50`) running, `Winter warmers 15% off` scheduled, `Student Tuesdays` (code `STUDENT20`) paused, `Opening week` ended.
2. `.../orders`. **Expect:** five orders by Rumana Haque (simulated): one each requested, accepted, ready, collected (with `WELCOME50` and the discount) and cancelled.
3. `.../returns`. **Expect:** three: a return waiting for a decision, a completed return put back into stock, and a completed exchange.
4. `.../support`. **Expect:** the two conversations of step 3.5.
5. `.../staff`. **Expect:** a pending invitation for `new.barista@sim.demo.test` as cashier.
6. `.../stock`, open the first listing. **Expect:** a `Morning delivery` of 40, and for one listing a count `Weekly count: two damaged`.

### 5. Complaints with their history (R, then M)

1. As R open <http://127.0.0.1:8000/account/complaints>. **Expect:** `Loud music near the Food Court` (open), `Washroom (East) on the First Floor had no soap` (in progress), `Charger stopped working after two days` (resolved).
2. As M open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/complaints` and the resolved one. **Expect:** its history: filed, assigned, started, resolved with the note `The shop replaced the charger; the customer confirmed by phone.`

### 6. The mall is full: approving a 17th shop is refused (M)

The demo mall has 15 open shops and Sports Zone, temporarily closed: 16.

1. Open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/shop-applications`. Next to `Nakshi Kantha Corner` click **Approve**.

**Expect:** the error `This mall already has 16 shops, as many as its map has room for. Archive a shop that has left before opening another.` The application is still `Waiting for a decision`. <http://127.0.0.1:8000/malls/niagara-city-mall/shops> does **not** list Nakshi Kantha Corner.

2. Open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/shops`, click **Edit** next to `Sports Zone`. In **Reason for archiving** write `Moved out of the mall`, click **Archive the shop**.
3. Back on the applications page, click **Approve** next to `Nakshi Kantha Corner`.

**Expect:** `Nakshi Kantha Corner was approved and is now active.` The public shop list shows it.

4. Click **Approve** next to `Kids Planet Toys`.

**Expect:** refused with the same message as in step 1; it stays pending.

### 7. Running the seeder again adds nothing

1. Stop `php artisan serve` (Ctrl+C) and in the same window run `php artisan db:seed --class=DemoContentSeeder --no-interaction`.
2. Start `php artisan serve` again and reload the pages of steps 1 to 5.

**Expect:** the same records, none twice.

## Must be refused

| Who | Action | Expected |
|---|---|---|
| M | approve an application while 16 shops are listed | Error `This mall already has 16 shops…`, the application stays pending, the shop stays a draft |
| M | activate a draft shop from the Shops page while 16 are listed | the same error, the shop stays a draft |
| anyone | see a draft, archived or not-yet-started notice on the public news page | not shown |

## Result

| Date | Tester | Pass or fail | Notes |
|---|---|---|---|
| | | | |
