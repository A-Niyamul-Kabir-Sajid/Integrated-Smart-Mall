# 47 UI refresh: public, shop and admin screens

**Covers:** the Smart Mall visual refresh, responsive customer shell, shop workspace overview and mall-admin overview
**Automated tests:** `tests/Feature/Modules/MallShopDirectory/Http/CustomerDirectoryTest.php`, `tests/Feature/Modules/ShopOwnerOperations/ShopProfileTest.php`, `tests/Feature/Modules/MallOwnerAdmin/MallAdminScreensTest.php`
**Needs:** nothing else; this file is self-contained
**Time:** about 10 minutes

## What you are proving

The public mall home follows the Smart Mall visual system on desktop and phone widths. Staff members get the new Shop workspace or Mall admin shell, with their existing links, live counts and access boundaries intact.

## Setup

1. Start Docker Desktop and run `docker compose up -d` in the project folder.
2. Run `php artisan migrate:fresh --seed` to reset the local demo database.
3. Run `npm run build`.
4. Start the app with `php artisan serve` and open <http://127.0.0.1:8000>.
5. Demo accounts use the password `password`. Use the seeded customer, shop-owner and mall-admin accounts printed by `php artisan tinker guide/TestByYourself/scripts/show-links.php`; copy the full URLs for the `CAFE_WORKSPACE` and `MALL_ADMIN` entries from that output.

## Steps

### 1. Check the public mall home on desktop

1. As a visitor who is not signed in, open <http://127.0.0.1:8000/malls/niagara-city-mall>.
2. Confirm the header shows the mall mark, mall name, language switch, Sign in and Create account.
3. Confirm the dark hero contains “Welcome to Niagara City Mall”, the shop search, open-shop status, and Ask the assistant when that feature is enabled.
4. Select Shops, Compare prices, Map and directions, and Facilities from the four quick-link cards.
5. Return to <http://127.0.0.1:8000/malls/niagara-city-mall> and scroll through Browse by category, Open now, Floors, News & events and the assistant callout.

**Expect:** cards use rounded borders, teal brand actions and saffron accents; every card opens the existing route. No link should expose a staff-only page without first requiring sign-in and the proper role.

### 2. Check the public mall home on a phone viewport

1. In browser developer tools, switch to a 390px-wide phone viewport.
2. Open <http://127.0.0.1:8000/malls/niagara-city-mall>.
3. Confirm the bottom navigation shows Home, Shops, Map, Saved and Account.
4. Tap Shops and Map, then use the browser back button to return home.

**Expect:** the page has no horizontal page scroll, the bottom navigation remains available, and the active item has the teal selected treatment.

### 3. Check the map shell

1. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map> as a visitor.
2. Confirm the page shows Mall map, the open-shop status, Find on the map, Directions and the embedded map when the map service is running.
3. Select a destination in the embedded map and confirm the route summary can update above the map.
4. Switch to a 390px-wide viewport and reload the same URL.

**Expect:** the map remains usable inside the responsive frame, the start-point message is visible, and the page does not claim a route when the map service is unavailable.

### 4. Check the Shop workspace overview

1. Sign in at <http://127.0.0.1:8000/login> as the seeded shop owner.
2. Open the full `CAFE_WORKSPACE` URL printed by `show-links.php` (it starts with `http://127.0.0.1:8000/workspace/shops/`).
3. Confirm the light Shop workspace sidebar contains Overview, Sell, Products, Customers, Insights and Shop groups.
4. Confirm the page heading is Overview, the shop status and role are visible, and the metric cards show live stock/rating/sales information or an explicit empty state rather than invented data.
5. Select New product, Record a sale, Open Performance and Open Stock where those actions are available.

**Expect:** the existing shop routes open with the correct shop id, low-stock counts are live, and unavailable sales history is described as unavailable instead of being presented as a real number.

### 5. Check the Mall admin overview

1. Sign out, then sign in at <http://127.0.0.1:8000/login> as the seeded mall administrator.
2. Open the full `MALL_ADMIN` URL printed by `show-links.php` (it starts with `http://127.0.0.1:8000/admin/malls/`).
3. Confirm the dark Mall admin sidebar contains Tenants, Operations, Customer care, Insights, Assistant and Settings groups.
4. Confirm Overview shows Needs attention, Tenants & floors, Quick links and Recent changes.
5. Open Shops, Shop applications, Work orders and Audit log from the overview or sidebar.

**Expect:** queue counts and tenant/floor counts match the seeded mall. Empty queues remain neutral; queues with waiting records use the amber treatment.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Guest | Open the full `CAFE_WORKSPACE` URL | Redirect to <http://127.0.0.1:8000/login>; no shop data is shown. |
| Customer account | Open the full `MALL_ADMIN` URL | HTTP 403; no admin data is shown. |
| Shop owner | Open the full `MALL_ADMIN` URL | HTTP 403; no mall-admin data is shown. |
| Mall administrator of another mall | Replace the mall slug in the admin URL with another mall’s slug | HTTP 403 or not found according to the existing authorization/binding rules; no other mall’s counts are shown. |

## If something looks wrong

- If the Vite manifest is missing, run `npm run build` again.
- If the map says it is unavailable, start the separate map service on port 8100 and reload <http://127.0.0.1:8000/malls/niagara-city-mall/map>.
- If the seeded slug differs, use the mall URL printed by `show-links.php` rather than guessing an id.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
