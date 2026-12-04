# 14 Automatic tests: what exists and how to run it

**Covers:** the whole project
**Needs:** nothing else; this file is self-contained
**Time:** about 5 minutes; the full suite takes a few minutes

Manual checks prove what a person sees. The automatic suite proves the same rules on every change. Run both.

## Setup

1. `composer install` (once).
2. PHP 8.3 or newer must run the commands. If `php artisan` says it needs PHP >= 8.4.1, prefix every command with the right PHP: `C:\Users\Shomik\.php\8.5\php.exe artisan test --compact`.
3. Nothing else: the suite uses an in-memory SQLite database and never touches your development database. For the PostgreSQL run only, start Docker (`docker compose up -d`).

## Commands

| Goal | Command |
|---|---|
| Whole suite, in-memory SQLite (fast) | `php artisan test --compact` |
| One folder or file | `php artisan test --compact tests/Feature/Modules/ReviewsModeration` |
| One test | `php artisan test --compact --filter=test_a_wrong_purchase_code_publishes_nothing` |
| Same suite on PostgreSQL (needs Docker running) | `composer test:pgsql` |
| Code style (fix) | `vendor/bin/pint --dirty --format agent` |
| Code style check plus suite | `composer ci` |
| Visitor directory, unavailable 3D model, floor switching, the plan first on phones and zooming at the pointer by wheel, double click, double tap and pinch (manual guide 43, installed Chromium browser) | `node --test map-service/tests/js/visitor-map.test.mjs` |
| Dependency advisories | `composer audit` |
| Documentation links | `python DOCS/maintenance/validate_docs.py` |
| Map pipeline, inside Blender (needs Blender 4.2+, about 15 s) | `& "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe" -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py` |
| Map service (separate app, run inside `map-service/`) | `php artisan test --compact` and, one file per run, `node --test tests/js/annotations.test.mjs`, `tests/js/ar.test.mjs`, `tests/js/graph-tools.test.mjs`, `tests/js/edit-list.test.mjs`, `tests/js/view-gizmo.test.mjs`, `tests/js/schedule.test.mjs`, `tests/js/hidden.test.mjs`, `tests/js/map-lists.test.mjs`, `tests/js/qr.test.mjs`, `tests/js/editor-layout.test.mjs` and `tests/js/visitor-map.test.mjs` |

Expected: all pass; two tests are skipped (recorded in `DOCS/PROGRESS.md`). The docs validator reports one known hash mismatch for `archive/project-guide/legacy-inventory/CURRENT_DIRECTORY_INVENTORY.txt`.

## Where tests live and what each area covers

| Area | Folder / file | Proves | Manual guide |
|---|---|---|---|
| Boot, health, routes | `tests/Feature/Smoke/` | App starts, `/up` works, database ready | 01 |
| Core | `tests/Feature/Core/` | Request ids, security headers, module registration and event flow, rule violations | 01 |
| Architecture rules | `tests/Unit/Architecture/` | Modules do not reach into each other; Core stays independent | 01 |
| Shared platform | `tests/Feature/Modules/SharedPlatform/` | Audit log, rate limiters, locale, notifications, SMS channel, secure defaults | 01, 04 |
| Accounts | `tests/Feature/Modules/AccountsAccess/` | Registration, sign-in, password flows, profile, grouped account links and destinations, roles, memberships, abilities | 02, 03, 13 |
| Preferences and favourites | `tests/Feature/Modules/FavouritesPreferences/` | Own preferences only, language switch, preference lookup, Bangla messages, saved shops and offers, shopping lists, ownership | 04, 15, 16, 17 |
| Directory | `tests/Feature/Modules/MallShopDirectory/` | Models, opening hours, search, filters, shop pages, query counts | 05 |
| Products | `tests/Feature/Modules/ProductsCatalogue/` | Catalogue rules, search, product pages, comparison | 06 |
| Shop workspace | `tests/Feature/Modules/ShopOwnerOperations/` | Catalogue screens, CSV import, review inbox and replies, shop applications and approval, suspension, profile and hours, staff invitations and work-function access, stock ledger and low-stock alerts, product options, orders and pickup, counter sales, receipts, returns and exchanges, promotions and coupons, customer support, maintenance requests | 07, 08, 11, 20, 21, 22, 23, 24, 25, 26 |
| Mall administration | `tests/Feature/Modules/MallOwnerAdmin/` | Tenant (shop) creation, editing, activation and archiving, owners and units, floors, mall details, shop categories, activity log, announcements and events, complaints, maintenance desk and work orders, access by role and by mall, admin route protection | 27, 28, 29, 30 |
| Visitor activity analytics | `tests/Feature/Modules/AnalyticsReports/`, `tests/Unit/AnalyticsReports/` | Search and view capture, masking, de-duplication, crawler and staff exclusion, daily roll-ups, retention, demonstration traffic, mall and shop dashboards, funnel reconciliation, access by role | 31, 32, 33 |
| Analytics and reports | `tests/Feature/Modules/AnalyticsReports/` (dashboards, forecast, monthly reports, catalogue, integration), `tests/Unit/AnalyticsReports/` (algorithms) | Hand-calculated reconciliation, period boundaries, access by role, cross-shop and cross-mall isolation, forecast evaluation without leakage, report snapshots, CSV, catalogue completeness, regression, Holt-Winters, k-means, shrinkage against published values | 34, 35, 36 |
| Purchases | `tests/Feature/Modules/PurchaseVerification/` | Sale records, credential lifecycle, redemption rules | 09 |
| Reviews | `tests/Feature/Modules/ReviewsModeration/` | Data layer, review service, rating maths, pages, reports, moderation | 10, 12 |
| Facilities and parking | `tests/Feature/Modules/ParkingFacilities/`, `tests/Feature/Modules/MallShopDirectory/Services/FacilityServiceTest.php`, `tests/Unit/ParkingFacilities/` | Facility rules and finder, admin screens, parking zones, saved spot privacy, directions back, simulated occupancy | 18, 19 |
| Assistant (chatbot and retrieval) | `tests/Feature/Modules/ChatbotRag/` (services, HTTP), `tests/Unit/ChatbotRag/` (text analysis, parsing, matching), `tests/Feature/Seeders/DemoKnowledgeSeederTest.php` (the 37 evaluation cases), `tests/Fixtures/Assistant/FakeAnswerGenerator.php` (fake model driver) | Scoped retrieval and immutable sources, PostgreSQL full-text and trigram search, customer copy in English and Bangla, catalogue budgets, purchase confirmations for available offers, live offer cards, sources and directions, numerical verification, fallback and refusals, administrator reports, audit and retention | 37, 38, 39 |
| Map pipeline | `tests/Blender/test_ism_map.py` (runs in Blender, not in `php artisan test`), `tests/Unit/MapsNavigation/` | Scan levelling and squaring to the layout within centimetres, draft graph shape (junction, doorways, no lines in pillars or wall gaps), marker validation refusals, QR headings, escalator direction, routes across floors, plan image pixels; the PHP test checks the exported package against the ERD rules | 40 |
| Map service and its API | `map-service/tests/Feature/` (own suite), `map-service/tests/js/`, main app `tests/Feature/Modules/MapsNavigation/MapServiceGatewayTest.php` | API keys (missing, unknown, revoked, expired, wrong ability, hashed storage, rate limit, checked before the map lookup), published-only maps, signed file links (tampered, expired, outside the package), package import and rollback, annotation create/update/delete with images, admin sign-in, revision-checked viewer saves and concurrent edit resolution, key create once and revoke; viewer coordinate and yaw maths; the main app's client (bearer key, filters, clear errors, check command) | 41 |
| Map graph, QR codes, routes and the embedded map | `map-service/tests/Feature/GraphImportTest.php`, `CheckpointTest.php`, `RoutePlannerTest.php`, `RouteApiTest.php`, `EmbedTest.php` (own suite), main app `tests/Feature/Modules/MapsNavigation/MallMapPageTest.php` | Graph refusals and composite keys, one published map per mall, QR slugs kept across versions and refused when unknown, retired or not on the map, fastest, shortest, step-free and multi-stop routes, escalator direction, nearest facility, closures, step wording, signed embed links, allowed origins, session tokens, the public docs page, the Map and QR pages, the Map page's frame of at least 560 px on phones and 640 px from 640 px wide | 42, 43 |
| Raw scan preview | `map-service/tests/Feature/AdminTest.php` | Opens a private GLB's preview by its address (the Maps page no longer lists them), streams the selected model, requires sign-in and refuses unknown files | 44 |
| Map API keys | `map-service/tests/Feature/ApiKeyGrantTest.php` | A key reads and writes only the maps given to it; several keys share a map; create, rename, change maps and abilities, extend, revoke and re-issue; grants follow a new map version | 51 |
| Map administration | `map-service/tests/Feature/MapAdminTest.php` | Imports a `.glb` as a draft map, refuses other files and taken names, renames, searches, links each map's QR codes and closures, lists every walkway on the Closures page | 50 |
| Map editor lists and views | `map-service/tests/Feature/EditorListsTest.php`, `map-service/tests/js/hidden.test.mjs`, `map-lists.test.mjs` and `annotations.test.mjs` (run each with `node --test tests/js/<file>` in `map-service`) | The editor reads a map's walkways (both ends named, lifts, search, total) and QR codes (place, floor, state, scan address, position, the page of the code; no address without a mall) as JSON; closes a walkway with a reason and reopens it; a pair that is no walkway refused for the editor and the Closures page; guests refused; what visitors do not see now (hidden, or outside its hours and hidden then), the hidden catalogue and its search, Show hidden items too and Show only hidden items; QR code and walkway rows and their search; the sign list keeps hidden signs under All and lists them alone under Hidden | 52 |
| Map QR codes per map | `map-service/tests/Feature/QrCodePageTest.php`, `map-service/tests/js/qr.test.mjs` and `map-lists.test.mjs` (run each with `node --test tests/js/<file>` in `map-service`) | A code is new until checked, still checked within 5 cm and 2°, moved when a later map places it elsewhere or on another floor; Mark all checked marks only working codes; a new address makes a code new again; the mall's colour and a code's own colour change the print but not the address or scan; dark or malformed colours and colours or checks without an address refused; renaming on the page or in the 3D editor renames the node, an editor point and the scan label (a draft's names when it is published); the code page offers print and downloads; guests refused; readable colours, the real-size SVG, the PNG and file names; the editor's rows say new, moved or checked | 53 |
| Map editor | `map-service/tests/Feature/MapEditTest.php`, `GraphEditTest.php`, `NodeNameTest.php`, `AnnotationNodeTieTest.php`, `AdminTest.php` (Maps page), `map-service/tests/js/graph-tools.test.mjs` and `edit-list.test.mjs` (run each with `node --test tests/js/<file>` in `map-service`) | Hide and opening hours of signs, doors and facilities: schedule types, past midnight, the mall time zone (schedule.test.mjs); the navigation globe's heading, tilt and roll, axes on the globe and bars (view-gizmo.test.mjs); hover cards of nodes and walkways (graph-tools test); the sign list by kind, floor and search (annotations test); signs and advertisements tied to a node of their floor (chosen node, unit door, nearest node, other floors and unknown codes replaced, worked out again on read after a node is removed, saved by the editor) (AnnotationNodeTieTest, graph-tools and annotations tests); the Map points and edits lists: All (every point) / Recently edited (24 hours) / Previously edited, never-edited nodes only under All, search by every word, newest edit first, filtered counts and messages; edit times of points, paths, graph changes and nodes sent, left alone by rebuilds and kept in new versions (MapEditTest); point deletion from the inspector (NodeNameTest), sidebar default size, resizing and hide/show and annotation Done control, live marker-height slider and preview (editor-layout.test.mjs), points of each kind with unique keys and heights, joining walkways, QR codes on walls, paths (snap, split, one way, step-free, edit, merge), changes to the graph (move, remove, remove a door, facility, QR spot or lift stop anyway with what stands on it and undo it, a point's node never removed, connect, one way, step-free, remove with halves, refusals, edit a change with its key and place kept, refused edits leave the graph as it was, fixing a change that no longer applies, undo), replay after rebuilds and in new versions, closures kept on redraw, empty published edit sets carried forward, admin pages and JSON, guests refused; node names (name, rename, clear, a point's node renames the point, unknown nodes and long names refused, kept after rebuilds and in new versions), what every node is and its places; the Maps page's counts and the warning before a publish replaces a map; picking nodes and walkways on the screen, labels, walkways of a node, counts and label overlap | 45 |
| Map service look | `map-service/tests/Feature/AdminThemeTest.php`, `EmbedTest.php` (theme tokens), `map-service/tests/js/graph-tools.test.mjs` (scene colours), `editor-layout.test.mjs`, `visitor-map.test.mjs` | Every admin page, the sign-in page, a raw scan page and the API docs load the indoor stylesheet with `body.indoor` and never the cyberpunk one; the sidebar marks the current section and guests see none; every icon used is in the sprite; the 3D editor uses the theme and the cyberpunk files are gone; the editor's scene colours come from the theme tokens with fallbacks; the ember colours are dark and pass WCAG contrast (text 7:1, secondary text and links 4.5:1, white button text 3:1, every map colour 4.5:1 on the scene, junctions unlike other nodes); pages ask for dark browser controls and QR codes stay black on white; the embedded map loads the tokens and translates its search box; keyboard-accessible tables retain the QR and response columns at phone width; no web fonts; printing stays black on white | 48 |
| AR directions | `map-service/tests/Feature/ArDirectionsTest.php`, `map-service/tests/js/ar.test.mjs` (run with `node --test tests/js/ar.test.mjs` in `map-service`), `tests/Feature/Modules/MapsNavigation/MallMapPageTest.php` | AR links asked for by an open embed only (session, places, language), the AR page in its own tab (signed, expiry, tampering, revoked key, unpublished map, never framed), the QR codes' poses in the map data (floor elevation changes, retired codes left out), signs printed at real size, the docs; the maths of lining up at a code, the pose of a code from its corners (noise, turned corner order, wrong print size), the route's runs, position, next step and arrows; the Map page's iframe allowing `xr-spatial-tracking` | 46 |
| Route protection | `tests/Feature/Security/RouteProtectionTest.php` | Every route that needs sign-in or an ability is protected | 13 |
| UI refresh | `tests/Feature/Modules/MallShopDirectory/Http/MallHomeTest.php`, `tests/Feature/Modules/MapsNavigation/MallMapPageTest.php`, `tests/Feature/Modules/ShopOwnerOperations/WorkspaceShellTest.php`, `tests/Feature/Modules/MallOwnerAdmin/AdminShellTest.php`, `tests/Feature/Modules/MallShopDirectory/Services/OpeningStatusServiceTest.php`, `tests/Feature/Modules/ShopOwnerOperations/StockWorkspaceTest.php`, `tests/Feature/Modules/MallOwnerAdmin/MallAdminScreensTest.php` | Mall home floor preview, opening labels, parking and save buttons; map page panels around the embed; staff shell on every workspace and admin page with role-filtered menus and live counts; workspace product search | 47 |
| Seeders | `tests/Feature/Seeders/` | Demo mall and accounts are seeded consistently | 00 |

The numbers are the files in `guide/TestByYourself/` (for example `10_verified_reviews_customer.md`).

## Conventions for new tests

- Name tests `test_<result>_<condition>`.
- Use factories, never the demo seeders (only the seeder tests use them).
- Feature tests extend `Tests\TestCase`; pure logic uses `PHPUnit\Framework\TestCase`.
- Cover success, validation failure, authorization and tenant isolation.
- Every new slice also adds a self-contained manual file here (see the folder README).
- Details: `DOCS/09_TESTING.md`.

## Known gaps

- `composer test:pgsql` passed on 2026-11-17 (1169 tests, including EPIC-13's PostgreSQL search); true parallel redemption of one code is still unproven.
- The Gemini driver is tested only against a faked API (`Http::fake`); no test calls the real model (a manual real call is step 10 of guide 38).
- No automatic browser tests exist; the manual files in this folder cover the visible behaviour.

## Result

Date: ____  Tester: ____  Command: ____  Passed / failed / skipped: ____

Manual check 48 also runs the browser layout regression with Node from the map-service directory: `node --test tests/js/editor-layout.test.mjs`. It measures hint and button bounds at 320, 390 and 1360 pixels in Chrome or Edge.
