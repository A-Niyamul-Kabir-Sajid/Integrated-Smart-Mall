# Role capability check: screenshots

Run on 2026-12-07 against the local demo data (`php artisan db:seed`), main app at <http://127.0.0.1:8000> and map service at <http://127.0.0.1:8100>. Every demo password is `password`. Each role was signed in in a fresh session, then every page it should reach was opened, and pages it must not reach were tried directly by URL.

**File names:** `NN_name.png` is a page the role opened (HTTP 200). `RNN_name.png` is a **refusal check**: 403 forbidden, 404 not found, or a redirect to sign in. Screenshots are full page at 1440 px wide.

## Result

| Folder | Account | Pages opened | Refusals checked | Result |
|---|---|---|---|---|
| [01_guest](01_guest) | signed out | 15 | 5 | all pass |
| [02_customer](02_customer) | `customer@demo.test` | 24 | 5 | all pass |
| [03_shop_owner](03_shop_owner) | `owner@demo.test` (Cafe Brew) | 27 | 5 | all pass |
| [04_shop_manager](04_shop_manager) | `manager@demo.test` (Cafe Brew, Manager) | 14 | 7 | all pass |
| [05_shop_staff_cashier](05_shop_staff_cashier) | `staff@demo.test` (Cafe Brew, Cashier) | 12 | 8 | all pass |
| [06_mall_admin](06_mall_admin) | `mall.admin@demo.test` (Niagara City Mall) | 33 | 3 | all pass |
| [07_platform_admin](07_platform_admin) | `platform@demo.test` | 15 | 1 | all pass |
| [08_test_user_no_role](08_test_user_no_role) | `test@example.com` (no role) | 5 | 3 | all pass |
| [09_map_admin](09_map_admin) | `admin@map.test` (map service) | 10 | 1 | pass after a database fix (see Findings) |

No page returned a server error in the main app. Detail pages that had no record to open in the demo data are listed under each role as "not shown".

## What each role can do

### Guest (signed out)

Can browse the whole public mall: mall home, shop directory, shop profile, shop and product reviews (read only), product search and product detail with prices per shop, facilities, news and events, the indoor map (2D plan served by the map service) and the mall assistant. Can open sign-in, create-account and forgot-password.

Refused: account pages, order-and-collect, shop workspace and mall admin all send to sign-in (R16 to R19); a draft shop answers 404 (R20).

### Customer

Everything a guest can do, plus their own account: profile, password, preferences (language, usual mall), saved shops and offers, shopping lists, orders and order detail, purchases and receipts, returns, messages to shops, complaints (list, detail, file new), their reviews, and shop applications (apply to open a shop). On shop pages they get the order-and-collect form, the contact-a-shop form and the write-a-review forms.

Refused: shop workspace, mall admin, moderation desk and platform categories all answer 403 (R32 to R35); `/login` sends them back to their account (R31).

Not shown: shopping list detail, purchase detail, return detail and support thread, because the demo customer has none. The purchases page says "No purchases are linked to your account yet."

### Shop owner (Cafe Brew)

The full shop workspace, 15 menu items: Overview, Orders, Sales, Returns & exchanges, Promotions & coupons, Catalogue, Stock, Reviews, Customer messages, Performance, Page views, Reports, Shop profile, Staff, Maintenance requests. Screenshots include an order detail, a sale with its printable receipt, the record-a-sale form, a new promotion, listing edit, add product, CSV import, stock history, the sales forecast, the metric catalogue, shop profile and hours, and staff and invitations.

Refused: another shop's workspace and review inbox answer 403 (R35, R36); opening a Fresh Mart listing through the Cafe Brew URL answers 404 (R37); mall admin and platform categories answer 403 (R38, R39).

Not shown: return detail, promotion edit, message thread, monthly report detail and maintenance detail (none in the demo data).

### Shop manager (Cafe Brew staff, Manager function)

Day-to-day running of the shop, 10 menu items: Overview, Orders, Sales, Returns & exchanges, Promotions & coupons, Catalogue, Stock, Reviews, Customer messages, Maintenance requests. Can record sales, create promotions and add products.

Refused (403): Performance, Page views, Reports, Shop profile and Staff (owner-only management pages, R17 to R21), another shop's workspace (R22) and mall admin (R23).

### Shop staff (Cafe Brew staff, Cashier function)

Selling and customer contact, 7 menu items: Overview, Orders, Sales, Returns & exchanges, Catalogue, Reviews, Customer messages. Can open orders, record a sale, and (like every shop member, decision D-014) use the catalogue, add a product and import a CSV.

Refused (403): Stock, Promotions, Maintenance, Performance, Shop profile, Staff (R15 to R20), another shop's workspace (R21) and mall admin (R22).

### Mall admin (Niagara City Mall)

The mall office, 19 menu items: Overview, Shops, Shop applications, Floors, Facilities & parking, Maintenance requests, Work orders, News & events, Complaints, Review moderation, Performance, Reports, Search insights, Page views, Ask the assistant, Knowledge base, Conversations, Mall profile, Audit log. Screenshots include editing and creating shops, facilities and parking zones, new work orders and announcements, a complaint, the moderation desk, the forecast and metric catalogue, the admin assistant and a knowledge document.

Refused (403): platform shop categories (R40), and the Cafe Brew workspace and its performance page (R41, R42). A mall admin does not get into shop workspaces.

Not shown: maintenance detail, work order detail, announcement edit and monthly report detail (none in the demo data).

### Platform admin

Everything in every mall and every shop. The mall admin menu gains **Categories** (20 items), and the platform-only shop categories page opens (04). Opens any shop's workspace with the full owner menu: Cafe Brew (11 to 13) and Fresh Mart (14 to 17), which the Cafe Brew owner is refused.

### Test user (`test@example.com`, no role)

Behaves like a customer: account, orders, saved, shop applications, public mall. Refused (403): shop workspace, mall admin, platform categories (R08 to R10).

### Map admin (separate map service, port 8100)

A separate app with its own accounts; the Smart Mall accounts do not sign in here. Signed out, `/admin/maps` sends to sign-in (R01); the API docs are public (03). Signed in: the maps list (06); the 3D map editor (07), with tools to add shop signs, advertisements, points, QR codes and paths and to edit the navigation graph; the annotations JSON export (08); the navigation graph (09); closures (10); points and paths (11); QR checkpoints (13); and API keys for the Smart Mall app (14).

Not shown: raw scan viewer and embedded visitor map (no link to them on the pages walked).

## Findings

1. **Map service database was behind its code.** On the first run, `/admin/maps` answered **500** with `no such table: map_node_names` ([X_before_fix_admin_maps_500_error.png](09_map_admin/X_before_fix_admin_maps_500_error.png)). Three migrations had not been run on `map-service/database/database.sqlite`. Running `php artisan migrate` in `map-service/` fixed it, and every map page then opened. Anyone running the map service from an older local database will hit the same error until they migrate.
2. **Main app had one migration pending** (`add_buyer_secret_to_verification_tokens_table`, part of the uncommitted review-key work). It was applied before the run.
3. **Access control matches the rules** in `guide/TestByYourself/13_access_control_matrix.md` and the work functions in decision D-014. Every refusal returned the expected 403, 404 or sign-in redirect, and menus only list what the role can open.
