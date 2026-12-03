# UI renaming and refresh plan

**Status:** proposal, waiting for your edits. Nothing in this file is implemented yet.
**Branch:** `feature/ui-refresh`
**Mockup:** [Smart Mall UI Refresh canvas](https://claude.ai/artifact/K164aU2nfd6b1XyuNxYGEz). The mockup uses the *proposed* names below; the names you settle here win.

## How to edit this file

1. Section 1 holds decisions that apply everywhere. Tick one option per decision (`[x]`). The recommended option is ticked already.
2. In the tables, the **Final** column is pre-filled with the proposal. Overwrite it with the wording you want, write `keep` to keep the current text, or `skip` to drop the row. Add anything else in **Notes**.
3. Add rows anywhere; give them a new ID.
4. When you are done, ask Claude to "implement DOCS/UI_RENAMING_PLAN.md". Only rows with a Final value are changed. Each implemented row gets `done` in Notes.

"Tab" means the browser tab title (`:title` on the layout). "H1" means the page heading. "Menu" means a navigation label or dashboard tile.

---

## 0. Before implementation

- [ ] Create a Jira story for this work. No ISM issue covers a UI refresh or renaming today. Then rename the branch to `feature/ISM-<key>-ui-refresh` (`git branch -m`) so commits link to it ([CONTRIBUTING](../CONTRIBUTING.md)).
- [ ] Decide whether renaming and re-skinning ship together or in two pull requests (recommended: renames first, one commit per area, then the re-skin, so test diffs stay readable).

## 1. Decisions that apply everywhere

**D1. Product name in the interface.** `APP_NAME` is `3 2 SyStem`, which reads like a typo in tab titles and the header.
- [x] A. **Smart Mall**: header when no mall is chosen, tab-title suffix, footer "Powered by Smart Mall". The team name stays in the README and credits.
- [ ] B. **Integrated Smart Mall**
- [ ] C. **32 System** (fixes spacing and casing only)
- [ ] D. Keep `3 2 SyStem`

**D2. Logo mark.**
- [x] A. Stacked-floors mark from the mockup (three layers: the mall, level by level). Works down to 16 px.
- [ ] B. Keep the "32" tile.

**D3. Possessives.** Today they are mixed: "Your orders", "My complaints", "Your reviews", "Your account".
- [x] A. No possessive inside the account area: "Orders", "Complaints", "Reviews". The entry point is called **My account**. Shorter, and shorter in Bangla too.
- [ ] B. "My …" everywhere.
- [ ] C. "Your …" everywhere.

**D4. "&" or "and" in short labels.**
- [x] A. "&" in menu labels, tab titles and H1s ("Returns & exchanges", "News & events"); "and" inside sentences. Category names already use "&" ("Food & Drinks").
- [ ] B. Always "and".

**D5. Pages that create a record.** Today: "Add a shop", "Add product", "Add facility", "Write an announcement", "New work order", "New promotion".
- [x] A. **New ‹thing›** for the page and the button that opens it. Actions that are not record creation keep their verb: "Record a sale", "File a complaint", "Open a shop".
- [ ] B. **Add ‹thing›** everywhere.

**D6. One name per page.** Tab, H1 and menu label use the same words. Extra wording moves to a subtitle under the H1. (Today, for example: tab "Shops" with H1 "Shop directory"; tab "Products" with H1 "Find a product".)
- [x] Yes
- [ ] No, keep tab and H1 independent

**D7. Tab title format:** `‹Page› · ‹Shop or mall› · Smart Mall`, for example "Orders · Cafe Brew · Smart Mall". Today the layout adds the mall name only when a page passes `mall`, and admin pages add it by hand, so tabs end inconsistently.
- [x] Yes, the layout builds it from page, context and product name.
- [ ] Keep the current behaviour.

**D8. Area names.**
- [x] Customer site: no label. Shop side: **Shop workspace** (today "Workspace", "Shop workspace", "Manage catalogue"). Mall side: **Mall admin** (today "Mall administration", "Administration"). The home page of both staff areas is **Overview**.
- [ ] Other: ___

**D9. Bangla (a rule, not a choice).** `__()` keys are the English text, so every rename changes a key in `lang/bn.json`. Every renamed or new key gets a Bangla entry in the same commit. Many current titles have no Bangla at all (for example "Counter sales", "Customer support", "Shops and tenants", "Workspaces"), so they show in English after switching to বাং. Draft translations are listed in the pull request for a Bangla speaker to check.

---

## 2. Shared shell: header, menus, footer

| ID | Where | Current | Final | Notes |
|---|---|---|---|---|
| S-01 | Header brand, `components/layouts/customer.blade.php` | "32" tile + `3 2 SyStem` | Stacked-floors mark + Smart Mall | D1, D2 |
| S-02 | Header button, register page tab | Create an account | Create account | |
| S-03 | Header, signed in | Display name link + "Sign out" | Avatar menu: My account · Saved · Sign out | UI change |
| S-04 | Customer menu | Shops · Products · Map · Facilities · Assistant | Shops · Products · Map · Facilities · News & events · Assistant | News page exists but has no menu link |
| S-05 | Customer menu on phones | No menu below the `sm` breakpoint (`hidden sm:flex`) | Bottom tab bar: Home · Shops · Map · Saved · Account | UI change; phones currently have no navigation at all |
| S-06 | Footer | None | Visit · My account · For businesses · "Powered by Smart Mall" | UI change |
| S-07 | Language switch | EN · বাং | keep | |
| S-08 | Skip link | Skip to content | keep | |

## 3. Customer pages

| ID | View | Current (tab / H1) | Final | Notes |
|---|---|---|---|---|
| C-01 | `customer/malls/index` | Choose a mall / Choose a mall | keep | |
| C-02 | `customer/malls/show` | (no tab title) / Welcome to :mall | Tab: Home · H1: keep | |
| C-03 | `customer/shops/index` | Shops / Shop directory | Shops | D6; subtitle "Every shop in :mall" |
| C-04 | `customer/products/index` | Products / Find a product | Products | D6 |
| C-05 | `customer/products/compare` | Compare / Compare offers | Compare prices | "Offers" reads like promotions, a separate feature |
| C-06 | `customer/maps/show` | Map / Map | keep | |
| C-07 | `customer/facilities/index` | Facilities / Facilities | keep | |
| C-08 | `customer/announcements/index` | News and events | News & events | D4; same name as M-15 |
| C-09 | `customer/assistant/show` | Assistant / Ask the assistant | Assistant | D6; "Ask the assistant" stays as button text |
| C-10 | `customer/reviews/index` | Reviews · :target / :target | keep | |
| C-11 | Home search | Searches shops only | Shops / Products switch inside the search box | UI change, see mockup |
| C-12 | Home quick links | "All shops", ":open of :total shops open now", "Ask the assistant" | Find a shop · Compare prices · Map and directions · Facilities, plus an "open now" chip | UI change |

## 4. My account (customer)

| ID | View | Current (tab / H1) | Final | Notes |
|---|---|---|---|---|
| A-01 | `account/show` | Your account | My account | D3 |
| A-02 | `account/show` section | Malls you administer | Malls you manage | |
| A-03 | `account/show` links | Administration · Workspace · Manage catalogue | Mall admin · Shop workspace · Catalogue | D8 |
| A-04 | `account/show` link | Support | Messages | Matches A-15 |
| A-05 | `account/profile` | Edit profile | Profile | |
| A-06 | `account/password` | Change password | Password | H1 may keep "Change password"; your call |
| A-07 | `account/preferences` | Preferences | keep | |
| A-08 | `account/saved` | Saved | keep | |
| A-09 | `account/lists/index` | Shopping lists | keep | |
| A-10 | `account/orders/index` | Your orders | Orders | D3 |
| A-11 | `account/purchases/index` | Your purchases / Your purchases and receipts | Purchases & receipts | D3, D4, D6 |
| A-12 | `account/returns/index` | Your returns / Your returns and exchanges | Returns & exchanges | D3, D4, D6 |
| A-13 | `customer/reviews/mine` | Your reviews | Reviews | D3; tab "Reviews · My account" |
| A-14 | `account/complaints/index` | My complaints | Complaints | D3 |
| A-15 | `account/support/index` | Your messages to shops | Messages | Shop side is W-12 "Customer messages" |
| A-16 | `account/shop-applications/index` | Your shop applications | Shop applications | D3 |
| A-17 | `account/complaints/create` | File a complaint | keep | D5 exception |
| A-18 | `account/shop-applications/create` | Open a shop | keep | D5 exception |
| A-19 | `account/support/create` | Contact :shop | keep | |
| A-20 | `account/orders/create`, `orders/show`, `returns/show` | Order from :shop · Order :number · Return :number | keep | |
| A-21 | `account/staff-invitation` | Staff invitation | keep | |
| A-22 | `auth/login`, `forgot-password`, `reset-password` | Sign in · Forgot your password? · Choose a new password | keep | |
| A-23 | `receipts/show` | Receipt | keep | |

## 5. Shop workspace

| ID | View or source | Current (tab / H1) | Final | Notes |
|---|---|---|---|---|
| W-01 | `shop-owner/dashboard` | Workspace · :shop / eyebrow "Shop workspace", H1 :shop | Overview | D8; shop name moves to the shop switcher |
| W-02 | `shop-owner/dashboard` | Your function: :function | Your role: :role | Label only; the code keeps "function" |
| W-03 | `shop-owner/dashboard` tile | Orders and sales | Two items: Orders · Sales | One link pointed at two pages |
| W-04 | `shop-owner/orders/index` | Orders | keep | |
| W-05 | `shop-owner/sales/index` | Counter sales | Sales | Subtitle "Sales recorded at the counter" |
| W-06 | `shop-owner/sales/create`, `sales/show` | Record a sale · Sale :ref | keep | |
| W-07 | `shop-owner/returns/index` | Returns / Returns and exchanges | Returns & exchanges | D4, D6 |
| W-08 | `shop-owner/promotions/index` | Promotions / Promotions and coupons | Promotions & coupons | D4, D6 |
| W-09 | `shop-owner/catalogue/index` | Catalogue / :shop · Catalogue | Catalogue | Shop name moves to the switcher |
| W-10 | `shop-owner/catalogue/create` | Add product | New product | D5 |
| W-11 | `shop-owner/catalogue/import` | Import CSV / Import products from a CSV file | Import products | D6; subtitle mentions CSV |
| W-12 | `shop-owner/support/index` | Customer support | Customer messages | Pairs with A-15 |
| W-13 | `shop-owner/stock/index` | Stock | keep | |
| W-14 | `shop-owner/reviews/index` | Reviews / :shop · Reviews | Reviews | |
| W-15 | `shop-owner/maintenance/index` | Maintenance requests / Maintenance requests to the mall | Maintenance requests | D6 |
| W-16 | `shop-owner/profile` | Shop profile / Shop profile and opening hours | Shop profile | D6; hours go in the subtitle |
| W-17 | `shop-owner/staff/index` | Staff | keep | |
| W-18 | `shop-owner/analytics/index` | Visitors and views | Page views | Same name as M-21 |
| W-19 | `shop-owner/insights/index` | Sales and performance | Performance | Same name as M-18 |
| W-20 | `analytics/reports`, shared | Monthly reports | Reports | |
| W-21 | `analytics/report`, shared | Monthly report: :month | keep | |
| W-22 | `analytics/forecast`, shared | Sales forecast (prototype) | keep | The docs call the forecast a prototype on purpose |
| W-23 | `analytics/metrics`, shared | How each figure is calculated | keep | |
| W-24 | `ShopInsightsController`, `MallInsightsController` scope labels | Shop dashboard · Mall dashboard | Performance | Must match W-19 and M-18 |
| W-25 | Side menu groups | none (flat tile list) | Sell · Products · Customers · Insights · Shop | UI change, see mockup |

## 6. Mall admin

| ID | View or source | Current (tab / H1) | Final | Notes |
|---|---|---|---|---|
| M-01 | `mall-admin/dashboard` | Mall administration · :mall / H1 :mall | Overview | D8; mall name stays as eyebrow |
| M-02 | dashboard section | Waiting for you | Needs attention | Same as the shop side |
| M-03 | dashboard section | Tenants and structure | Tenants & floors | D4 |
| M-04 | dashboard section | Workspaces | Quick links | "Workspace" belongs to shops; the full list moves to the side menu |
| M-05 | dashboard counts | Draft shops | Waiting for approval | Matches the shop-side badge "Waiting for mall approval" |
| M-06 | dashboard counts | Active shops · Suspended shops · Archived shops · Active floors | Active · Suspended · Archived · Active floors | Under the "Tenants & floors" heading |
| M-07 | `mall-admin/shops/index` | Shops and tenants | Shops | One word for the object everywhere |
| M-08 | `mall-admin/shops/create` | Add a shop | New shop | D5 |
| M-09 | `mall-admin/shop-applications/index` | Shop applications / :mall · Shop applications | Shop applications | Drop the ":mall ·" prefix (also M-12, M-17, M-23, M-24) |
| M-10 | `mall-admin/categories/index` | Shop categories | Categories | Sits under the "Tenants" menu group |
| M-11 | `mall-admin/floors/index` | Floors | keep | |
| M-12 | `mall-admin/facilities/index` + tile | Facilities / Facilities and parking | Facilities & parking | D4, D6 |
| M-13 | `mall-admin/facilities/form` | Add facility | New facility | D5 |
| M-14 | `mall-admin/parking-zones/form` | Add parking zone | New parking zone | D5 |
| M-15 | `mall-admin/announcements/index` | Announcements and events | News & events | Same as C-08 |
| M-16 | `mall-admin/announcements/form` | Write an announcement | New announcement | D5 |
| M-17 | `mall-admin/moderation/index` | Review moderation | keep | Queue label "Reported reviews" also kept |
| M-18 | `mall-admin/analytics/dashboard` | Sales and performance | Performance | Same as W-19 |
| M-19 | `analytics/reports` (mall) | Monthly reports | Reports | Same as W-20 |
| M-20 | `mall-admin/analytics/search` | Search demand | Search insights | |
| M-21 | `mall-admin/analytics/views` | Page views | keep | |
| M-22 | `mall-admin/assistant/show` | Assistant | Ask the assistant | Sits under the "Assistant" menu group |
| M-23 | `mall-admin/knowledge/index` | Assistant knowledge | Knowledge base | |
| M-24 | `mall-admin/assistant/activity` | Assistant activity | Conversations | Too close to "Activity log" today |
| M-25 | `mall-admin/knowledge/form` | Add document | New document | D5 |
| M-26 | `mall-admin/activity/index` | Activity log | Audit log | "Who changed what, and when" |
| M-27 | `mall-admin/profile/edit` | Mall details | Mall profile | Mirrors W-16 "Shop profile" |
| M-28 | `mall-admin/maintenance`, `work-orders`, `complaints` | Maintenance requests · Work orders · New work order · Complaints | keep | |
| M-29 | Side menu groups | none (flat tile list) | Tenants · Operations · Customer care · Insights · Assistant · Settings | UI change, see mockup |

## 7. Not renamed unless you add rows

- Route names and URLs (`workspace.*`, `mall-admin.*`, `/account/...`). Renaming them breaks bookmarks, tests and links from the map service.
- Enum cases, database values and module or folder names.
- Report metric labels in `ReportMetric`. They are the published metric definitions; renaming one changes what a report says it measures.
- Seeded data (shop, category and floor names).

## 8. UI refresh, after the names are settled

Each step is one slice with automatic tests and a `guide/TestByYourself` file, as AGENTS.md requires. No new packages: Tailwind 4 and Blade are enough. Alpine.js is mentioned in the docs but not installed, so the phone menu uses CSS or `<details>`. Ask before adding Alpine.

1. **Tokens.** Extend `@theme` in `resources/css/app.css`. The brand teal 50–900 already exists; add saffron, status colours, radii and shadows. Markup does not change yet.
2. **Components.** New `x-button`, `x-badge`, `x-card`, `x-page-header` (title, subtitle, actions; it also sets the tab title per D7), `x-empty-state`, `x-side-nav`. Restyle `x-shop-card`, `x-metric-tile`, `x-nav-link`, `x-open-badge`.
3. **Layouts.** All 99 views use `x-layouts.customer` today, including shop and admin pages. Split it into `customer` (top bar, phone tab bar, footer), `workspace` and `admin` (side menu and top bar), sharing one base `<head>`.
4. **Customer pages:** home, shops, products, map, facilities.
5. **Shop workspace pages.**
6. **Mall admin pages.**

## 9. What implementation touches (checklist)

- [ ] Blade views in sections 2–6: `:title`, H1, menu labels.
- [ ] Labels built in PHP: `MallDashboardController` (queues and tiles), `$areaLinks` in `shop-owner/dashboard.blade.php`, the insights controllers (W-24).
- [ ] `lang/bn.json`: rename keys, add missing Bangla (D9).
- [ ] `tests/`: assertions on old text. Examples found: "Workspace" (3 files), "Saved" (2), "Monthly reports", "Visitors and views", "News and events", "Create an account" (1 each). Grep every old string before committing.
- [ ] `guide/TestByYourself/`: steps that name old buttons or pages. Examples: "Monthly reports" and "Assistant knowledge" (4 files each), "Sales and performance", "Search demand", "Assistant activity", "Mall administration", "Workspace" (3 each). Grep every old string.
- [ ] `DOCS/PROGRESS.md`: record the change.
- [ ] Run `vendor/bin/pint --dirty` and `php artisan test`.
