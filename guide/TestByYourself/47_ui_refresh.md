# 47 UI refresh: public, map, shop workspace and mall admin screens

**Covers:** the Smart Mall UI refresh (ISM-192): logo and fonts, customer header, phone tab bar and footer, mall home, map page, the shop workspace shell on every workspace page, the mall admin shell on every admin page, both overview pages, the workspace product search, and the Bangla labels of these screens
**Automated tests:** `tests/Feature/Modules/MallShopDirectory/Http/MallHomeTest.php`, `tests/Feature/Modules/MapsNavigation/MallMapPageTest.php`, `tests/Feature/Modules/ShopOwnerOperations/WorkspaceShellTest.php`, `tests/Feature/Modules/MallOwnerAdmin/AdminShellTest.php`, `tests/Feature/Modules/MallShopDirectory/Services/OpeningStatusServiceTest.php`, `tests/Feature/Modules/ShopOwnerOperations/StockWorkspaceTest.php`, `tests/Feature/Modules/MallOwnerAdmin/MallAdminScreensTest.php`
**Needs:** nothing else; this file is self-contained
**Time:** about 20 minutes

## What you are proving

Every screen of the mockup ("Smart Mall UI Refresh" canvas, exported in the `ui/` folder) is built in the app with live data: the customer pages, the map page and the two staff areas. Every shop and admin page now has the side menu, not only the overview pages. The menu shows a staff member only the areas their work function opens, and only platform administrators see the shared category tree. No figure on these pages is invented.

## Setup

1. Start Docker Desktop and run `docker compose up -d` in the project folder (PostgreSQL on 127.0.0.1:5432).
2. Run `php artisan migrate:fresh --seed`. **It deletes all local data** and creates the demo mall "Niagara City Mall" with 16 shops and these accounts, all with the password `password`:

| Account | Role |
|---|---|
| `customer@demo.test` | Customer |
| `owner@demo.test` | Owner of Cafe Brew |
| `staff@demo.test` | Cafe Brew staff, function Cashier |
| `manager@demo.test` | Cafe Brew staff, function Manager |
| `mall.admin@demo.test` | Mall administrator of Niagara City Mall |
| `platform@demo.test` | Platform administrator |

3. Run `npm run build` (it also downloads the Instrument Sans and Noto Sans Bengali fonts).
4. Run `php artisan serve`. If it says "require a PHP version >= 8.4.1", call PHP 8.5 explicitly, for example `C:\Users\<you>\.php\8.5\php.exe artisan serve`.
5. Run `php artisan tinker guide/TestByYourself/scripts/show-links.php` and keep the output open. Ids change after every `migrate:fresh`, so copy these full URLs from it:
   - **Cafe Brew workspace:** the `workspace` line under Cafe Brew, without the `/catalogue` at its end, so it looks like `http://127.0.0.1:8000/workspace/shops/<id>`.
   - **Admin home:** the `Admin home` line, which starts with `http://127.0.0.1:8000/admin/malls/`.
   - **Admin floors:** the `Admin floors` line.
6. Optional, for step 4: start the map service in a second window (`cd map-service`, then `php artisan serve --port=8100`) as described in guide 41. Without it, the map page shows its "unavailable" state, and step 4 says what to expect then.

## Steps

### 1. Fonts, logo and header (any page)

1. Signed out, open <http://127.0.0.1:8000/malls/niagara-city-mall> in a desktop-wide window.

**Expect:** the logo is the teal mall-in-a-shopping-bag mark (not a "32" tile and not a plain house). Text is set in Instrument Sans (rounded "a", narrow figures), not the system font. The header shows Shops, Products, Map, Facilities, News & events and Assistant, then EN / বাং, a heart (Saved), **Sign in** and a filled **Create account** button.

2. Click the heart.

**Expect:** you are sent to <http://127.0.0.1:8000/login>, because saving needs an account.

### 2. Mall home on a desktop

1. Open <http://127.0.0.1:8000/malls/niagara-city-mall>.

**Expect, top to bottom:**
- A dark teal hero with "Welcome to Niagara City Mall", the address chip "Demo Road 32, Sonadanga, Khulna", a search box with a **Shops / Products** switch, a green chip "N of 16 shops open now" and "Ask the assistant".
- On the right, a "Ground Floor" preview: the ground-floor shops (Cafe Brew G-01 to Phone Fix G-07) as tiles in two rows, one open shop in saffron, a white **Checkpoint** dot with a dotted route to it, and **Start directions** under it.
- Four white cards overlapping the hero: Find a shop ("16 shops on 2 floors"), Compare prices, Map and directions, Facilities.
- Browse by category: seven tiles, each with its own icon (cup, shirt, phone, cart, drop, book, briefcase) and its shop count.
- Open now: up to four shop cards with a heart button, "Floor · unit" and a green "Open until HH:MM" (Pharma Care says "Open 24 hours").
- Floors on the right: First Floor "6 shops", Ground Floor "7 shops", Basement Parking "2 zones · 140 spaces", then a saffron **Save my parking spot** card.
- News & events, the dark "Not sure where to go?" panel with three questions, and the footer with Visit, My account and For businesses.

2. Switch the search to **Products**, type `charger` and press **Search**.

**Expect:** <http://127.0.0.1:8000/malls/niagara-city-mall/products?q=charger> opens with the USB-C charger.

3. Go back, keep **Shops**, type `coffee`, press **Search**.

**Expect:** the shop directory lists Cafe Brew.

4. Go back and click **Start directions** under the floor preview.

**Expect:** the map page opens with `to=unit:G-0…` in the address bar.

5. Go back and click "Where is the prayer room?".

**Expect:** the assistant page opens and answers that question (no need to type it).

6. Sign in at <http://127.0.0.1:8000/login> as `customer@demo.test`, open <http://127.0.0.1:8000/malls/niagara-city-mall> and click the heart on an Open now card.

**Expect:** "… was saved." appears and the heart turns filled teal. Clicking it again removes the shop from <http://127.0.0.1:8000/account/saved>.

### 3. Mall home and tab bar on a phone

1. In the browser's developer tools, switch to a 390 px wide phone and reload <http://127.0.0.1:8000/malls/niagara-city-mall>.

**Expect:** no sideways page scroll; the header shows the logo, "Niagara City Mall" and EN / বাং; the four quick links are a 2×2 grid; Open now is a row you can swipe sideways; a fixed bottom bar shows Home (highlighted), Shops, Map, Saved and Account.

2. Make the window 800 px wide (a tablet).

**Expect:** the bottom bar is still there. Before this change, widths between 640 and 1023 px had no navigation at all.

3. Tap **Map** in the bottom bar.

**Expect:** the map page opens and Map is highlighted in the bar.

### 4. Map page

1. On a desktop width, open <http://127.0.0.1:8000/malls/niagara-city-mall/map?to=unit:G-03>.

**Expect:** "Home / Map", the title **Mall map**, the chips "N of 16 shops open now" and "3 floors · B1, G, F1", and **Ask the assistant** on the right. Left column: **Find on the map** (search box and category chips), the chosen shop **Gadget Hub** (Electronics, "Ground Floor · G-03", "Open until 21:00", **Start directions** and **View shop**), **Directions** with the "Scan a checkpoint" box, and **Floors** with Ground Floor highlighted. Right column: the dark map panel and, below it, **Facilities** (Exits, Lifts, ATM, Information desk, Washrooms, Prayer room). There is no **Parking** tile (parking is on the Facilities page and in the Floors list) and no **Other facilities** tile: each tile routes to the nearest facility of one kind, and "other" mixes unrelated things.

- With the map service running: the map panel has B1 / G / F1 buttons above the embedded map, and the route to Gadget Hub is drawn. Click **F1** above the map: the map switches to the first floor and First Floor is highlighted in the Floors list. The Directions box replaces its three general steps with the route's own numbered steps and shows "N m · N min".
- With a published map that draws only some floors (for example a one-floor test map with only G): once the map has loaded, the floors it does not draw are greyed out, both above the map and in the Floors list, where they say "· Not on the map yet". Clicking them does nothing; G still switches.
- Without the map service: a yellow notice says "The map is not available right now…", the dark panel says "The map is unavailable", and every other panel is still shown. The Floors rows now carry an arrow: **First Floor** opens <http://127.0.0.1:8000/malls/niagara-city-mall/shops?floor=F1> ("6 shops found"), **Ground Floor** opens the shop list with `floor=G`, and **Basement Parking** opens <http://127.0.0.1:8000/malls/niagara-city-mall/facilities#parking>. A floor with no shops and no parking is shown but is not a link.

2. Type `prayer` in Find on the map and press the search button.

**Expect:** "Nearest: Prayer room" is offered and opens the map with `to=facility-type:prayer_room`.

3. Click the **Electronics** chip.

**Expect:** Gadget Hub is listed (with "Ground Floor · G-03") and links to `to=unit:G-03`.

4. Type `helicopter` and search.

**Expect:** "Nothing on the map matches “helicopter”."

5. Switch to a 390 px phone width and reload <http://127.0.0.1:8000/malls/niagara-city-mall/map?to=unit:G-03>.

**Expect:** one column in this order: Find on the map, the map, Gadget Hub, Directions, Floors, Facilities.

### 5. Shop workspace as the owner

1. Sign in at <http://127.0.0.1:8000/login> as `owner@demo.test` and open the **Cafe Brew workspace** URL.

**Expect:** a white side menu with the logo and "Shop workspace", a Cafe Brew card ("Niagara City Mall · G-01"), **Overview** highlighted, and the groups Sell (Orders, Sales, Returns & exchanges, Promotions & coupons), Products (Catalogue, Stock), Customers (Reviews, Customer messages), Insights (Performance, Page views, Reports) and Shop (Shop profile, Staff, Maintenance requests). Orders has an amber number badge equal to the orders waiting for confirmation. The top bar reads "Shop workspace / Overview" and has a search box, a bell, EN / বাং and your name.

The page shows **Overview**, "Active", "Your role: Owner", **New product** and **Record a sale**; four tiles (Sales today in BDT, Orders to confirm, Low on stock, Average rating with a star); **Needs attention** with four rows and their counts; **Sales, last 14 days** as bars (today dark); and **Stock watch** with Cold Coffee, Espresso and Butter Croissant, their prices in BDT, on-hand counts and status badges.

2. Click **Stock** in the side menu.

**Expect:** the stock page opens inside the same shell, with Stock highlighted and "Shop workspace / Stock" in the top bar. The browser tab reads "Stock · Cafe Brew · Smart Mall".

3. Type `espresso` in the top search box and press Enter.

**Expect:** the Catalogue opens with only the Espresso listing and "1 listing matches “espresso”", plus **Clear search**. Searching `DEMO-0013` (a SKU) finds the same listing; searching `%` finds nothing.

4. Click the bell in the top bar.

**Expect:** a notification dropdown box opens below the bell (without leaving the page) showing any pending items needing attention with counts, any recent notices, and a **View all on overview** link that opens the overview scrolled to Needs attention. Clicking outside the box or pressing Escape closes it. Covered by `AdminShellTest.php`.

### 6. Shop workspace as the cashier

1. Sign out (your name, top right, then **Sign out**), sign in as `staff@demo.test` and open the **Cafe Brew workspace** URL.

**Expect:** "Your role: Cashier". The menu offers only Overview, Orders, Sales, Returns & exchanges, Catalogue, Reviews and Customer messages. There is no Stock, Promotions & coupons, Performance, Page views, Reports, Shop profile, Staff or Maintenance requests. The page has no Sales today, Low on stock, Average rating, sales chart or Stock watch.

### 7. Mall admin as the mall administrator

1. Sign out, sign in as `mall.admin@demo.test` and open the **Admin home** URL.

**Expect:** a dark teal side menu with "Mall admin", a saffron "NC" card for Niagara City Mall, and the groups Tenants, Operations, Customer care, Insights, Assistant and Settings. There is **no Categories** entry. Complaints shows the number of open complaints. The page shows "Niagara City Mall", **Overview**, an "Active" badge and **New shop**; five Needs attention cards, all amber because each has something waiting (Shop applications 4, Maintenance requests 5, Complaints, Open work orders 6, Reported reviews 2); Tenants & floors with Active 12, Waiting for approval 5, Suspended 1, Archived 1 (the four shops that applied, and one turned down); Shops by floor with First Floor "6 shops", Ground Floor "7 shops" and Basement Parking "2 parking zones · 140 spaces"; five Quick links; and **Recent changes** with the latest audit entries.

2. Open the **Admin floors** URL.

**Expect:** the floors page inside the same shell, with Floors highlighted and "Mall admin / Floors" in the top bar.

3. Type `cafe` in the top search box and press Enter.

**Expect:** the Shops page opens with Cafe Brew.

4. Click the notification bell in the top bar (for example on the Floors or Map ads & signs page).

**Expect:** a notification dropdown opens below the bell listing pending admin queues (Shop applications, Maintenance requests, Complaints) with their live counts, any recent notices, and a **View all on overview** link. Clicking a queue opens that screen directly; clicking outside or pressing Escape closes the dropdown. Covered by `AdminShellTest.php`.

5. Switch to a 390 px phone width.

**Expect:** the side menu is replaced by a teal bar with **Menu**; tapping it opens the same groups; tapping it again closes them.

### 8. Bangla

1. Click **বাং** in the top bar of any page from steps 2, 5 or 7.

**Expect:** the menus, buttons and headings of these screens are in Bangla (for example দোকানের কর্মক্ষেত্র, মল প্রশাসন, মনোযোগ দরকার, মানচিত্রে খুঁজুন), set in Noto Sans Bengali. **বাং** stays highlighted. Click **EN** to switch back.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Guest | Open the **Cafe Brew workspace** URL | Redirect to <http://127.0.0.1:8000/login>; no shop data is shown. |
| `staff@demo.test` (Cashier) | Add `/stock` to the end of the **Cafe Brew workspace** URL | HTTP 403. Stock is also missing from this account's menu. |
| `customer@demo.test` | Open the **Admin home** URL | HTTP 403; no admin data is shown. |
| `owner@demo.test` | Open the **Admin home** URL | HTTP 403. |
| `mall.admin@demo.test` | Open <http://127.0.0.1:8000/admin/categories> | HTTP 403. Only `platform@demo.test` sees Categories in the menu and can open this page. |
| `owner@demo.test` | Type `a` repeated 101 times into the workspace search box (paste it) | The catalogue refuses the search with a validation message; nothing is listed. |

## If something looks wrong

- The page looks unstyled, or the old layout shows: run `npm run build` again and reload.
- Text is in the system font: the fonts are bundled by `npm run build`; reload with Ctrl+F5.
- The map page says the map is unavailable: start the map service (setup step 6) and reload.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
