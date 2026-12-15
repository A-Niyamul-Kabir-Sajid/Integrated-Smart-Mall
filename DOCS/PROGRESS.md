# Progress

## 2026-12-15: location-aware assistant (ISM-206)

Branch `feature/ISM-206-location-aware-assistant`, on top of ISM-205. A visitor asks the mall's assistant "which shops are nearest?", "nearest toilet" or "a phone charger under 1500 taka near me", in English or Bangla, and the answer gets a **Near your location** section: up to five places with measured metres and minutes from the place they set, each with **Directions**. Decision D-040.

- **Map service.** New `GET|POST /api/v1/malls/{mall}/distances` and `/api/v1/maps/{id}/distances` (`maps:read`): one start, up to 50 places, one search. Each place has its own status, and its figures equal those of the route to it.
- **Smart Mall app.** `VisitorDistanceService` (MapsNavigation) measures from the visitor's saved place. `NearbyIntent` and `NearbyPlaces` (ChatbotRag) read the question and order the places. No model is asked how far anything is.
- **When it cannot measure.** No place set: the answer asks for a scan, and asks the question again once a place is set. Place no longer on the map: it is forgotten and the visitor is told. No open walkway: "Currently unreachable". Map service down: the answer comes without distances.
- **Also fixed.** The time a place was set (ISM-205) was shown in UTC; it is now in the mall's time zone.

Evidence: whole suites, Smart Mall on PHP 8.5: 1,458 passed, 3 skipped; map service: 424 passed. `node --test tests/js/assistant-nearby.test.mjs` 2 passed; `npm run build` passed. Also run end to end over HTTP on scratch SQLite databases with the Blender test package: from G-C01 the shops came back at 19, 20 and 72 m, matching the route API (18.9, 20.2 and 71.5 m); with the lift closed the shops on the other floor were "Currently unreachable"; with the map service stopped the answer came without distances. Bangla was checked by the automatic tests only in that run. Manual guide 63. Not tried on a physical phone, and no distance was compared with a tape measure.

## 2026-12-15: Set My Location (ISM-205)

Branch `feature/ISM-205-set-my-location`. A visitor presses **Set my location** on the mall home, map or assistant page and scans a QR location sign, with the camera or a photo (jsQR, approved by the user). The Smart Mall app asks the map service where that code hangs and keeps it in the visitor's session for that mall. Decision D-039.

- **Checked on the server.** Only the scanned text is sent. Another mall's address, text that is no sign, coordinates and graph nodes are refused before the map service is asked. Unknown, retired and hidden-floor codes are refused after. Each refusal keeps the previous place and says which one is kept.
- **Not live tracking.** The card shows the place, its floor and when it was set. **Scan again** replaces it, **Clear** removes it, **View on map** opens the map there.
- **Directions.** `/malls/{mall}/map` starts at the place unless the address names a start. Opening a sign's address sets the place too. A place the map no longer knows is forgotten with a notice. On the map page a new place moves the map's start at once.
- **Browser.** The camera runs only while the scan window is open. Only the newest request's answer is shown, and overlapping requests end with a fresh read.

Evidence: `tests/Feature/Modules/MapsNavigation/VisitorLocationTest.php` 14 passed; `node --test tests/js/location-scanner.test.mjs` 4 passed (Edge headless with its fake camera; it fails when the stale-answer check is removed); `npm run build` passed. The whole suite on PHP 8.5: 1,421 passed, 3 skipped (with the `pdo_sqlite`, `sqlite3` and `gd` extensions loaded; under the PHP 8.3 command line, `ShopDetailTest` needs `Dom\HTMLDocument` from PHP 8.4 and errors, on `main` too). Manual guide 62. Not tried on a physical phone.

## 2026-12-15: Test directions in the map service (ISM-204)

Branch `feature/ISM-204-directions-tester`. Map-service administrators open **Test directions** on a map's row (published or draft) and ask for routes in the visitors' own embedded map. With **Show diagnostics** they see the graph, every segment of the route, the lifts and escalators taken and, for a place that cannot be reached, why. Decision D-038.

- **One route engine.** The frame asks the visitors' route endpoint. The diagnostics call `RoutePlanner::planWithPath()`, which `plan()` now wraps, so both use the same planner and `RouteGraph`. The segment lengths add up to the route's total (tested).
- **Why unreachable** (`RouteDiagnostics`): what the start reaches, then the first cause found by searching the same graph with one rule relaxed: closed walkways on the edge of what is reached (named), only walkways that are not step-free, only one-way walkways, or separate parts.
- **Drafts stay private.** An administrator's session token (signed-in user and map, at most 120 minutes) replaces the key token in the tester's frame only. Key tokens, the API and visitors still refuse drafts. The tester asks for no AR links (`ar-link` answers 403 `admin_preview`).
- **The panel** (`public/theme/directions-test.js`) accepts messages only from its own frame and origin, ignores an older answer that arrives late, and remembers its switch in the browser.

Evidence: `php artisan test --compact` in `map-service` 415 passed (`tests/Feature/DirectionsTesterTest.php` 9 passed); `node --test tests/js/directions-test.test.mjs` 1 passed (Edge headless; it fails when the stale-answer check is removed); `node --test tests/js/visitor-map.test.mjs` 7 passed. The guide's expected numbers were taken from the Blender test mall (`tests/Blender/test_ism_map.py`, 66 passed) imported into the in-memory test database. Manual guide 61.

## 2026-12-15: AR wall calibration, Connect to Wall (ISM-203)

Branch `feature/ISM-203-ar-wall-calibration`. After a QR code lines up the AR view, the page says **QR code verified** and offers **Connect to Wall**: the back of the phone is held flat on the wall at the code, then taken away. The wall's facing replaces the QR code's own facing, which is rough for a small code seen nearly straight on.

- **Why the old line-ups were off.** These were found in the code; the size of each effect has not been measured on a phone.
  - QR heading ambiguity: the fit's `ambiguity` was ignored, and three sightings were accepted however far they spread.
  - The floor snap took any first hit test, so a wall hit could set the floor height.
  - The old "hold phone flat on QR" line-up used the last tracked pose from before the camera was covered, and the route's start code rather than the scanned one, and accepted a phone tilted up to about 44°.
  - A reset of the tracking frame was not handled.
  - Camera mode assumes the visitor stands square to the code.
- **Fixes.**
  - Sightings must agree within 10°. The floor snap needs a level hit (normal y > 0.9).
  - XRReferenceSpace `reset` drops the line-up, the QR fix and any calibration under way, and asks for a QR code again. A stale transform is never carried over.
  - The old touch line-up (`alignByTouch`) was removed.
- **Detecting the touch** (`public/ar/wall-calibration.js`, `public/ar/ar-math.js`). Contact is counted only when all of these hold:
  - covered: a dark picture after a bright one, or tracking paused after being good, or the tracked camera within 6 cm of a hit-test wall;
  - the phone's back within 10° of vertical;
  - turning under 5°/s and accelerating under 0.9 m/s²;
  - facing the code's wall within 30°;
  - the last tracked place within 0.8 m of the code.

  Darkness alone never counts. The heading is held for 1.5 s with a spread of at most 1.5°, bridged by the orientation sensor (gyroscope without the compass) or by the added-up gyroscope turning.
- **Accepting the result.** Only when tracking is back for 0.6 s, the gyroscope link moved at most 4°, and the camera is in front of the wall near the code. Every failure shows its reason, with **Try again** or **Continue without calibration**. **Recalibrate** repeats it while guiding. Camera mode has the same touch, told by the picture turning dark plus the sensors.
- **Diagnostics.** A hidden panel (`#debug` or `localStorage ism-ar-debug = 1`) shows phase, tracking, the QR fix, tilt, turning, brightness, the calibration's reasons and the last result.

Evidence: `node --test tests/js/wall-calibration.test.mjs` 12 passed, `tests/js/ar.test.mjs` 30 passed, `tests/js/ar-camera.test.mjs` 13 passed (Edge headless), `php artisan test --compact --filter=Ar` passed in `map-service`. Not verified on a physical phone: no accuracy figure is claimed. Manual guide 46 (B9 to B11) has the measuring procedure and the record table.

## 2026-12-06: map content registration (ISM-197, ISM-94, ISM-198), in progress

Shops, facilities, and ads and signs are kept in the Smart Mall app and placed in the map service's 3D editor; a mall works before it has a map. Plan, findings, field ownership, API design, slices, checklist and verification log: [MAP_CONTENT_REGISTRATION_PROGRESS.md](MAP_CONTENT_REGISTRATION_PROGRESS.md). Branch `feature/ISM-197-map-content-registration`.

## 2026-12-04: mobile WebXR implementation handoff

Added [WEBXR_MOBILE_PIPELINE.md](WEBXR_MOBILE_PIPELINE.md) as the implementation and deployment handoff for the Android Chrome live-camera route flow. It covers ownership, service/API and HTTPS wiring, map and QR prerequisites, route delivery, WebXR capability and permission checks, 3D floor loading, QR anchoring, tracking, multi-floor relocalization, recovery and acceptance checks. Linked from the documentation entry point and MapsNavigation module. Documentation only; no application behavior changed.

## 2026-10-06: folder architecture

Laravel exists at the project root. Thirteen `app/Modules` directories and the requested `app/Core` folders were created and verified during the earlier folder-only task. Module READMEs are placeholders. This does not establish implemented business functionality, registered module routes or providers.

## 2026-10-06: documentation organization

Inspected the three documentation packages and their subfolders, compared duplicate content, mapped current module names to requirements and ERD domains, and separated active guidance from references and archived templates. No application code, database configuration, ERD relationship or business-rule content was changed.

See [reorganization findings](maintenance/REORGANIZATION.md) and [validation](maintenance/VALIDATION.md) for evidence. No Laravel tests or business workflow tests were run for this documentation-only change.

## 2026-11-03: EPIC-00 architecture and project setup (ISM-1)

Branch `feature/epic-00-architecture-setup`, stories ISM-2 to ISM-8.

- Baseline: Laravel 13.34.0 on PHP 8.5.12, Composer 2.8.12, Node 22.16.0. symfony/mime upgraded to 8.1.10 (CVE-2026-45070); `composer audit` clean. Laravel Boost guidelines installed for AI-assisted work.
- Repository: CONTRIBUTING.md (branch/commit/review rules), ignores verified, clean clone + `composer run setup` succeeded.
- Modules: 13 folders documented with namespace `App\Modules\<Module>` and the layout/coupling rules in `app/Modules/README.md`.
- Core: `app/Core` with `BusinessRuleViolation` and `PhoneNumberNormalizer`; boundary documented.
- Database: PostgreSQL 17 via `compose.yaml` (localhost only, `ism` + `ism_testing`), `.env.example` defaults to pgsql, `composer test:pgsql`.
- Documentation entry points link setup, conventions, module/Core rules and the ERD.

Evidence: `php artisan test` 25 passed (SQLite); `composer test:pgsql` 25 passed (PostgreSQL 17.11); architecture tests mutation-checked; `composer validate` valid.

Known structural issues: module service providers and route loading are not implemented yet (EPIC-01 story 1.1); `validate_docs.py` reports a preserved-source hash mismatch for `archive/project-guide/legacy-inventory/CURRENT_DIRECTORY_INVENTORY.txt` that already exists on `main` (line-ending normalisation), left for a team decision.

## 2026-11-03: EPIC-01 shared platform foundation (ISM-9)

Branch `feature/epic-01-shared-platform`, stories ISM-10 to ISM-16.

- Module bootstrapping: `ModuleServiceProvider` base (routes, `$listen` listeners) and the `config/modules.php` manifest; discovery tests.
- Contracts and dependency rules: `DOCS/11_MODULE_CONTRACTS.md` with architecture tests for the HTTP-layer and orchestrator rules.
- Security baseline: security headers, named rate limiters, password and Eloquent strictness defaults, production guards; conventions in `08_SECURITY.md`.
- Events: listener registration per module and an after-commit example flow.
- Notifications: `notifications` table, type enum, preferences contract, SMS adapter boundary, `SystemNotice`.
- Logging and audit: request ids on every request and log line; append-only `audit_logs` with `AuditLogger`.
- Testing: layout and database strategy, `composer ci`, GitHub Actions on SQLite and PostgreSQL, Definition of Done.

Evidence: `composer ci` passed (Pint clean, 70 tests on SQLite); `composer test:pgsql` passed (70 tests on PostgreSQL 17).

Decisions applied (approved by the user, to be recorded in DECISIONS.md with EPIC-02): the `notifications` and `audit_logs` tables are SharedPlatform additions outside the ERD; notifiable and actor ids are strings so they hold the UUID account keys planned for APP_USER.

## 2026-11-03: EPIC-02 accounts and access (ISM-17)

Branches `feature/epic-02-accounts-core` and `feature/epic-02-access-control`, stories ISM-18 to ISM-26.

- Identity (D-008): `users` is the physical APP_USER with UUID keys, normalised email/phone and `password_hash`; Laravel database sessions replace AUTH_SESSION.
- Roles and memberships per the ERD; four abilities (`administer-platform`, `administer-mall`, `manage-shop`, `work-in-shop`) defined as gates; deactivated accounts are signed out.
- Registration, sign-in/out with email or mobile, own profile, password change and email reset with session invalidation and throttles.
- Preferences (D-010) in FavouritesPreferences: language (EN/BN switch), usual mall, route mode, AR, notification switches feeding the notification channels.
- Demo accounts per role (`DemoAccountsSeeder`).

Evidence: full suite on SQLite and PostgreSQL green; role-by-ability matrix test; route-protection guard test; screenshots of registration and sign-in checked.

Known limitations: phone-only accounts have no self-service password reset yet (information desk); email/phone verification flows are not built (fields exist); EPIC-08 ISM-89 overlaps D-010.

## 2026-11-03: EPIC-03 mall and shop directory (ISM-27)

Branches `feature/epic-03-directory-data` and `feature/epic-03-directory-customer`, stories ISM-28 to ISM-37.

- Data layer per ERD domain 02: malls, floors, shop categories (acyclic), shops, units (floor must be in the shop's mall), weekly opening hours (no overlaps, overnight and 24-hour intervals); services with audited lifecycles; Demo City Mall seed (2 floors, 7 categories, 14 shops).
- Customer pages: mall home, paginated directory with keyword search, category/floor/open-now filters and sorting, shop detail with weekly hours in the mall timezone.
- `DirectoryLookup` contract for ProductsCatalogue, MapsNavigation and the workspaces.

Evidence: suites on SQLite and PostgreSQL green; opening-hour boundary cases; search escaping; query-count guard (directory and mall home run a constant number of queries); route-protection guard; screenshots of the directory and detail pages.

Review notes: keyword search uses `lower(column) like` and cannot use an index, acceptable at mall scale (tens to hundreds of shops); add a trigram or full-text index if a mall grows far beyond that. The ERD needed no change. FACILITY (washrooms, prayer rooms, exits) is not created yet: it is built with the facility directory stories of EPIC-09 (ISM-92/ISM-93).

## 2026-11-03: EPIC-04 products catalogue (ISM-38)

Branch `feature/epic-04-products-catalogue`, stories ISM-48, ISM-51 and ISM-54.

- Decision D-011 resolves C-06: shared products and variants, shop-owned listings, shared details editable by the sole lister or the mall administrator.
- Data layer per ERD domain 03 (categories, products, variants, images, listings; PostgreSQL price check) and a demo catalogue of 19 products across the demo shops.
- Shop workspace (`work-in-shop`): add, edit, archive and restore listings, shared details and photos as sole lister, CSV import with row-level preview and all-or-nothing commit.
- Customer pages: product search (keyword, category, shop, price range, in stock, sort), product offers across shops, comparison of up to four offers; `CatalogueLookup` contract for favourites, navigation and the assistant.

Evidence: suites on SQLite and PostgreSQL green; cross-shop 403/404 tests; import error and token tests; visibility tests (archived, closed or draft shops, other malls); screenshot of a product page with four offers.

Limitations: no inventory ledger (availability is owner-maintained); mall-administrator curation of shared products has no screen yet (EPIC-11); images use the public disk without resizing; workspace pages are English only.

## 2026-11-08: EPIC-06 purchase verification (ISM-40)

Branch `feature/epic-06-purchase-verification`, stories ISM-66, ISM-68 and ISM-71 (one commit per story).

- ISM-66 purchase records: `purchases` and `purchase_items` (ERD domain 05) with `PurchaseService`. Authorised shop staff (`work-in-shop`) record completed sales; the service computes amounts, validates a supplied total, snapshots product labels and prices, and keeps header and lines in one transaction. Recorded sales and lines are immutable (only completed to voided or refunded is allowed); lists are scoped per shop for staff and per buyer for customers.
- ISM-68 credentials: `verification_tokens` with `VerificationCredentialService` and `CredentialSecrets`. One credential per purchase line from 256 random bits; only the SHA-256 digest is stored; 90 day default expiry (at most one year); reissue rotates the secret; revoke; all audited. The raw secret is returned once and kept out of serialisation, dumps, logs and audit metadata.
- ISM-71 redemption: `token_redemptions` (primary key is the token id) and the `PurchaseVerifier` contract (`checkEligibility`, `redeem`) bound in the new `PurchaseVerificationServiceProvider`. Enforces buyer ownership, listing scope, expiry, revocation, completed sale and replay; unknown, malformed and foreign secrets are indistinguishable.

Evidence: `php artisan test` 375 tests (373 passed, 2 skipped, none failed) on SQLite after Pint; 46 new tests in `tests/Feature/Modules/PurchaseVerification` cover authorisation, scoping, immutability, secret leakage and the lost-race path.

Limitations: the PostgreSQL run (`composer test:pgsql`) was not done because Docker was not running, so the PostgreSQL CHECK constraints (non-negative totals, line arithmetic, expiry after issue) are written but unverified; true parallel redemption needs the PostgreSQL run (the lock plus the primary key are the guards, and the single-connection test only simulates the lost race). No routes or screens yet (EPIC-07, EPIC-10); no redemption rate limiter until the HTTP entry point exists; refunds are a status change only (C-02); only product-listing reviews can be verified (C-03).

## 2026-11-08: EPIC-07 reviews and moderation (ISM-41)

Branch `feature/epic-07-reviews-moderation` (built on the EPIC-06 branch), stories ISM-74, ISM-77 and ISM-80 (one or more commits per story).

- ISM-74 data layer: `reviews`, `review_verifications`, `review_replies`, `review_reports` and `moderation_actions` (ERD domain 06) with models, enums and factories. One review per user and target (partial unique indexes), listing must belong to the reviewed shop (composite foreign key), author, target, history and evidence are immutable, and the verified badge is derived from the binding. `ReviewPolicy` holds the edit window and the staff self-review rule; `RatingSummaryService` (contract `ReviewSummaryLookup`) calculates summaries from published reviews only, separately for shops and listings.
- ISM-77 customer reviews and replies: `ReviewService` (submit, edit in place within 30 days, withdraw, verify), `ReviewReplyService`, `ReviewQueryService`, public review pages with summary and verified filter, `GET /account/reviews`, and the shop review inbox in the workspace. A product review is verified only by redeeming a purchase code through `PurchaseVerifier` in the same transaction; the form and services have no verified input. `PurchaseStatusChanged` (new event in PurchaseVerification) revokes the badge when a sale is voided or refunded. Rating summaries appear on the shop page and product offers through view composers. Bengali strings added for the customer pages.
- ISM-80 reporting and moderation: `ReviewReportService`, `ModerationService` and the mall moderation desk (`/admin/malls/{mall}/moderation`) with reported and hidden queues and the decisions hide, restore, publish, dismiss and remove the verified badge, each with a written reason and an append-only history entry in the same transaction. Reporters are never shown. Mall administrators reach the desk from their account page.

Evidence: `php artisan test` 459 tests (457 passed, 2 skipped, none failed) on SQLite after Pint; 84 new tests in `tests/Feature/Modules/ReviewsModeration` and `tests/Feature/Modules/ShopOwnerOperations/ReviewWorkspaceTest.php` cover constraints, immutability, aggregate maths, permissions for every role against another shop or mall, forged verified flags, rate limits, reporter privacy and moderation consistency with aggregates.

Decisions taken as defaults (need team confirmation): reviews publish at once; 30 day edit window; shop staff cannot review their own shop; one public reply per review; verification for product-listing reviews only (C-03 unchanged).

Limitations: the PostgreSQL run was not done (Docker was not running), so the rating CHECK constraint and the partial unique indexes were only exercised on SQLite; `npm run build` was not run (no node modules installed here), so new Tailwind classes need a build before they show; no review edit history; shop list cards do not show ratings yet; no notifications for reports or decisions; sentiment analysis not built.

## 2026-11-12: EPIC-08 favourites and preferences (ISM-42)

Branch `feature/epic-08-favourites-preferences`, stories ISM-83, ISM-86 and ISM-89 (taken over from the original assignee on 2026-11-12).

- ISM-83 favourites: `favourite_shops` and `favourite_products` exactly as in ERD domain 07 (composite keys). `FavouriteService` saves only visible targets (through `DirectoryLookup` and `CatalogueLookup`), saves and removes idempotently and reports saved items that were later archived as unavailable. Save buttons on shop pages and per offer on product pages (view composers), `GET /account/saved`, `throttle:favourites`.
- ISM-86 shopping lists (decision D-012, outside the ERD): `shopping_lists` (account, mall, name) and `shopping_list_items` (optional product, label snapshot, quantity, note, done). `ShoppingListService` scopes every lookup to the owner, enforces 20 lists / 100 lines / quantity 99, merges repeated products and refuses products the mall does not sell; `CatalogueLookup::soldProductIds()` checks a whole list in one query. Screens `/account/lists` and the list page; product pages get an "Add to a shopping list" box.
- ISM-89 preferences: storage already existed (D-010). New `PreferenceLookup` contract with a `PreferenceData` DTO (incl. `needsStepFreeRoutes()` for MapsNavigation); the usual mall is listed first on the mall list; Bangla validation, sign-in, password-reset and pagination messages (`lang/bn/*.php`) and Bangla account, notification and review messages.

Evidence: `php artisan test` 497 tests (495 passed, 2 skipped, none failed) on SQLite and `composer test:pgsql` 497 passed on PostgreSQL 17, both after Pint. The PostgreSQL run found and fixed a `FOR UPDATE` on an aggregate (shopping list limit); it also covers the EPIC-06/07 tests that had not run on PostgreSQL before. 38 new tests in `tests/Feature/Modules/FavouritesPreferences`. Manual checks: `guide/TestByYourself/15_favourites_saved_items.md`, `16_shopping_lists.md`, `17_language_and_usual_mall.md`.

Limitations: shop and admin workspaces stay English only; AR preference and step-free routes have no consumer until MapsNavigation (EPIC-05); personalisation opt-in is stored but no recommendations exist; favourites are not yet shown on the shop list cards; `npm run build` must be re-run for the new Tailwind classes.

## 2026-11-12: EPIC-09 parking and facilities (ISM-43)

Branch `feature/epic-09-parking-facilities` (built on the EPIC-08 branch), stories ISM-92, ISM-95 and ISM-98. Decision D-013.

- ISM-92 facility directory: `facilities` (ERD FACILITY, owned by MallShopDirectory) plus types atm and lift and a location note. `FacilityService` places facilities only on active floors of the managed mall, audits changes and finds customer-visible ones by type, floor, step-free access and open status. Mall administrators add and edit facilities at `/admin/malls/{mall}/facilities` (administer-mall gate; reached from the account page). Demo data: basement parking floor B1 and eleven facilities. ISM-94's map-node link (FACILITY_ANCHOR) is deferred with EPIC-05.
- ISM-95 saved parking: `parking_zones` and `parking_locations` (ParkingFacilities, outside the ERD). Administrators maintain zones; a signed-in customer saves, replaces or clears one spot per mall (zone, bay, note; private; deleted with the account) and gets floor-by-floor directions back naming the lift on the starting floor. Routed paths through the common routing service wait for EPIC-05.
- ISM-98 finder and occupancy: public `/malls/{publicMall}/facilities` with filters, floor sections and labelled controls, linked from the header; `SimulatedOccupancyFeed` shows free spaces per zone from capacity and the hour of day, always labelled "Simulated data, not live" (C-09). Map markers wait for EPIC-05.

Evidence: `php artisan test` 527 tests (525 passed, 2 skipped, none failed) on SQLite and `composer test:pgsql` 527 passed on PostgreSQL 17, after Pint; 30 new tests (`tests/Feature/Modules/ParkingFacilities`, `FacilityServiceTest`, `tests/Unit/ParkingFacilities`). A browser walkthrough of the EPIC-08 and EPIC-09 flows (12 steps, no console errors) found a lazy-loading crash on directions from the first floor, fixed with a regression test. Manual checks: `guide/TestByYourself/18_facility_finder_and_admin.md`, `19_saved_parking_and_occupancy.md`.

Limitations: no map markers, facility anchors or routed return paths until MapsNavigation (EPIC-05); occupancy is simulated only; the admin screens are English only; parking checkpoints (QR) belong to EPIC-05.

## 2026-11-14: EPIC-10 shop owner operations (ISM-44)

Branch `feature/epic-10-shop-owner-operations`, stories ISM-101, ISM-104 and ISM-107 (one or more commits per story). Decision D-014.

- ISM-101 onboarding and staff: `shop_applications`, `shop_staff_invitations`, `shop_staff_functions`. A customer applies (draft shop, owner membership, pending application); the mall approves (shop active) or rejects with a reason (archived) at `/admin/malls/{mall}/shop-applications`, and suspends or reopens active shops; only an active shop is operational. Owners edit the profile and weekly hours and invite staff by email (40-character secret, SHA-256 hash, 7 days, accepted only by the invited email) with a work function (manager, catalogue editor, cashier) that gates the stock, orders, promotions, support and maintenance areas through the `shop-area-*` gates. Demo staff accounts got functions.
- ISM-104 stock: `listing_stocks` and the append-only `stock_movements` ledger (quantity always equals the ledger sum, never below zero, availability flag follows zero, owner alerted once when stock falls to the threshold), stock screens, catalogue integration and extra product options (`CatalogueService::addVariantListing`, `setAvailability`).
- ISM-107 orders, sales, receipts and returns (commits under ISM-108): `shop_orders` (with items and history) carry a pickup code and price snapshot; staff accept, prepare and hand over, which records the sale through `PurchaseService`, deducts stock and issues the receipt (`purchase_receipts`) in one transaction; counter sales (also review-code issue and void); customer purchase, receipt and return pages; `shop_returns` (with items and history) within a 14 day window, restock option, refunded sale after a full refund-return; `orders:expire-overdue` scheduled daily.
- ISM-107 promotions, support, maintenance (commits under ISM-109): `shop_promotions` and `promotion_redemptions` (storewide offers apply automatically, coupons when entered, uses given back when an order is cancelled); `support_threads` and `support_messages`; `maintenance_requests` and their history, with `MaintenanceRequestService::updateStatus()` ready for the mall screens of EPIC-11.

Evidence: `php artisan test` 641 tests (639 passed, 2 skipped, none failed) on SQLite after Pint; about 100 new tests in `tests/Feature/Modules/ShopOwnerOperations` cover lifecycles, validation, tenant isolation, role-by-area access, rollback of a failed hand-over, ledger reconciliation and immutability. Building them found and fixed a lazy-loading failure in the stock service. Manual checks: `guide/TestByYourself/20_shop_onboarding_and_staff.md` to `26_maintenance_requests.md`.

Limitations: PostgreSQL update 2026-11-14: the whole suite (765 tests, including the tables and constraints of EPIC-10, EPIC-11 and EPIC-14) was run on PostgreSQL 17 with PHP 8.3 and passed after two fixes, see the EPIC-14 entry; the PostgreSQL run (`composer test:pgsql`) was not done because Docker was not running, so the new CHECK constraints, composite foreign keys and row locks (stock, orders, promotions) are written but unverified on PostgreSQL, and true parallel hand-overs need that run; no payment, delivery or POS integration (C-02, refunds are recorded amounts handed back at the counter); the 14 day return window, 7 day invitation life, 24 hour pickup grace and the numeric limits are defaults to confirm with the team; no mall-side screens for maintenance requests (EPIC-11, ISM-117) or for the broader tenant administration (ISM-110/111, which should reuse `ShopApplicationService` and `ShopLifecycleService`); staff without a work function keep only the catalogue and review inbox; the order form lists up to 100 listings; shop and customer pages are English only; `npm run build` must be re-run for new Tailwind classes; reports on these records belong to EPIC-12.

## 2026-11-14: EPIC-11 mall owner administration (ISM-45)

Branch `feature/epic-11-mall-owner-administration` (built on the EPIC-10 branch), stories ISM-110 and ISM-116. ISM-113 (map and QR administration) is not built: it needs the MapsNavigation graph of EPIC-05. Decision D-015.

- ISM-110 tenants and facilities (commits under ISM-111 and ISM-112): `MallOwnerAdmin` gets its provider and the `/admin/malls/{mall}` workspace. A home page shows what waits in each queue (shop applications, maintenance requests, complaints, open work orders, reported reviews) and links to the workspaces. Administrators create, edit, place, activate and archive shops and name their owners, manage floors, edit the mall's details and visibility, and read an activity log of the mall's audit records; platform operators maintain the shared category tree. MallShopDirectory gained the rules behind this (mall profile, floor update/archive/restore, shop category change, unit release and takeover, category rename). Facilities and parking zones (EPIC-09), shop applications and suspension (EPIC-10) and review moderation (EPIC-07) stay where they are and are linked from the home page.
- ISM-116 operations and moderation (commits under ISM-117 and ISM-118): `announcements` (notices and events shown on the mall page and `/malls/{mall}/news`), `complaints` and `complaint_events` (customer files, administrator assigns, works and resolves or rejects with notes the customer sees, customer confirms or reopens; at `/account/complaints` and `/admin/malls/{mall}/complaints`), `work_orders` and `work_order_events` (common-area jobs or jobs raised from a shop's maintenance request, which they move through acknowledged, being fixed and fixed), and the mall-side maintenance desk at `/admin/malls/{mall}/maintenance` that EPIC-10 left open. The reported-review queue is counted on the home page and the moderation desk links back to it; every operational change is audited and visible in the activity log.

Evidence: `php artisan test` 706 tests (704 passed, 2 skipped, none failed) on SQLite after Pint; 65 new tests in `tests/Feature/Modules/MallOwnerAdmin` cover the lifecycles, validation, rollback of a half-created shop, tenant and mall isolation (404 for other malls' records, 403 for other malls' administrators), role access for customers, owners and staff over every `/admin` page, a guard that every `/admin` route carries an access rule, append-only histories and the activity log scope. Manual checks: `guide/TestByYourself/27_mall_admin_tenants_and_floors.md` to `30_work_orders_and_maintenance_desk.md`.

Limitations: PostgreSQL update 2026-11-14: the whole suite (765 tests, including the tables and constraints of EPIC-10, EPIC-11 and EPIC-14) was run on PostgreSQL 17 with PHP 8.3 and passed after two fixes, see the EPIC-14 entry; the PostgreSQL run (`composer test:pgsql`) was not done (Docker was not running) and the new migration is untested there; the manual guides were not walked through in a browser; map graph and QR checkpoint administration (ISM-113/114/115) waits for EPIC-05; leases, rent, service charges, advertising placements and role and permission administration are not built; complaints and announcements are English only and have no attachments; the numeric limits (5 open complaints per customer, 10 complaint filings an hour, 20 per page) and the workflow choices of D-015 are defaults to confirm with the team; the activity log shows the audit records already written (older records without a mall id are not included); `npm run build` must be re-run for new Tailwind classes.

## 2026-11-14: EPIC-14 visitor activity analytics (ISM-171)

Branch `feature/epic-14-visitor-activity-analytics` (built on the EPIC-11 branch), stories ISM-172, ISM-173, ISM-174 and ISM-175. Decision D-016.

- ISM-172 contracts and recorder: the event catalogue, privacy rules and metric catalogue (`SummaryMetric`, with meaning, formula, source and visibility for each code), the three tables, the `VisitorActivity` event, and one recorder (text normalising and masking, crawler detection, staff exclusion, daily-reset anonymous visitor key, 30 minute de-duplication, failure isolation).
- ISM-173 search demand: first-page searches on the shop and product search are recorded (not empty ones, not later pages); the mall administrators' screen `/admin/malls/{mall}/analytics/search` shows totals, searches with no result, masked searches, most searched terms and searches by category and floor filter, with a shop or product filter, a date range and a real or demonstration switch.
- ISM-174 views and funnel: shop-page and product-page views are recorded; `/admin/malls/{mall}/analytics/views` lists views and visitor-days per shop and per product with a daily series; the shop owner's `/workspace/shops/{shop}/analytics` shows the shop's views and, per listing, product views, orders, completed sales and orders per 100 views (no rate when there were no views).
- ISM-175 lifecycle: `analytics:rollup` (hourly) and `analytics:purge-events` (daily 03:30) are scheduled; `DemoTrafficService` and `DemoActivitySeeder` (called by the database seeder) write labelled demonstration traffic for the demo mall; the screens read the summaries.

Evidence: `php artisan test` 764 tests (762 passed, 2 skipped, none failed) on SQLite after Pint; 58 new tests in `tests/Feature/Modules/AnalyticsReports` and `tests/Unit/AnalyticsReports` cover masking and normalising, crawler and staff exclusion, de-duplication and the daily key, failure isolation, no personal columns, mall-day boundaries in the mall time zone, idempotent roll-ups, retention after summarising, real and demonstration separation, reconciliation of summaries with events and of the funnel with orders and sales, other malls' and other shops' isolation and access by role. `phpunit.xml` raises the test memory limit to 512M (the suite had reached the 128M default). Manual checks: `guide/TestByYourself/31_search_demand.md`, `32_page_views_and_funnel.md`, `33_activity_rollups_retention_and_demo_data.md`. PostgreSQL 17 run (2026-11-14, PHP 8.3): `composer test:pgsql` now runs as is (the `pdo_pgsql` and `pgsql` extensions were enabled in the PHP 8.3 `php.ini` and the local database login was added to the git-ignored `.env`, whose `DB_CONNECTION` stays sqlite): 769 tests, 769 passed. The first run (765 tests) found two defects, both fixed: the keyword search of shops and products failed on PHP 8.3 with PostgreSQL because PDO's statement parser misreads a backslash LIKE escape (now `escape '!'`, with a test that `!` is literal), and a duplicate coupon code poisoned an enclosing PostgreSQL transaction (the insert and update now run in a savepoint). The same savepoint now guards the retry loops that pick random order, return, receipt, request, complaint and work order numbers, with `NumberCollisionTest` (checked to fail on PostgreSQL without the savepoint). The manual guides 31 to 33 and the page loads of guides 20 to 30 were walked through over HTTP against `php artisan serve` (65 checks plus a 25 page sweep, all passing after two corrections to guides 32 and 33); no browser tool was available, so nothing was checked visually.

Limitations: nothing was checked visually in a browser; the metric catalogue lives in code (`SummaryMetric`) and in `DOCS/modules/AnalyticsReports/README.md` and is not yet connected to the EPIC-12 metric definitions (ISM-119 is not built), nor to monthly reports and CSV exports (ISM-125); orders and sales for the funnel are read live from their tables, not from summaries; the duplicate rule uses the cache store, so a cache flush allows one extra count; behind a proxy that hides visitors' addresses all visitors with the same browser look like one; barcode searches of seven or more digits are masked like phone numbers; search click-through, navigation-request demand and footfall are not part of this epic; view-to-order matching is by product, so product views are shared by all sellers of that product; the screens are English only; the dashboards show tables and bars, no chart library; `npm run build` must be re-run for new Tailwind classes.

## 2026-11-15: EPIC-12 analytics and reports (ISM-46)

Branch `feature/epic-12-analytics-and-reports` (built on the EPIC-14 branch), stories ISM-119, ISM-122 and ISM-125, and the integration subtask ISM-183 of EPIC-14. Decision D-017.

- ISM-119 metric catalogue and contracts: `ReportMetric` (35 figures and analyses with source, formula, dimensions, refresh, method and access), `MetricCatalogue` (rows per audience, joined with the visitor metrics of `SummaryMetric`), `SourceData` (all queries; reconciliation by construction), and a catalogue page for shop owners and for mall administrators.
- ISM-122 dashboards: `/workspace/shops/{shop}/insights` (sales, average sale, units, orders and reservations, product table with ABC-XYZ, stock, feedback with rating trend and review words, promotions, unusual days, visitors) and `/admin/malls/{mall}/analytics` (totals, shop comparison with counts and coverage, adjusted ratings, k-means segments, demand by category and floor, complaints, service-quality flags with evidence, search demand, navigation demand marked not available); date filter and CSV on both.
- ISM-125 monthly reports, exports and forecast: stored monthly reports with comparison, narrative and CSV, a print view; the forecast prototype (`/insights/forecast`, `/analytics/forecast`) with baselines, cross-validation, a hold-out, a verdict, a run id and limitations.
- ISM-183 (EPIC-14): the shop's real page views and funnel and the mall's real searches, unmet terms and page views appear in the dashboards, reports and CSV files, never demonstration traffic, never another shop's rows.
- `DemoSalesHistorySeeder` (in the database seeder): about 150 days of marked simulated sales, orders, reviews, complaints and stock, with four built-in stories (Cafe Brew's falling ratings, Phone Fix's sales drop, Book Nook's unresolved complaints, a busy day at Fresh Mart).

Evidence: `php artisan test` 861 tests (859 passed, 2 skipped, none failed) on SQLite after Pint, and `composer test:pgsql` 861 of 861 on PostgreSQL 17 with PHP 8.3. 92 new tests: 40 unit tests of the algorithms against textbook values (Anscombe's quartet fit, t-distribution tables, Wilson interval, hand-calculated error measures) and 52 feature tests in `tests/Feature/Modules/AnalyticsReports` (hand-calculated reconciliation with period boundaries in Dhaka time, other shops and malls excluded, access by role, held-out days cannot change the choice of method, same history gives the same run id, report snapshot and month rules, catalogue completeness, CSV and formula injection, seeded stories). An HTTP walkthrough of the new pages against a seeded scratch database (sign-in, filters, downloads, report generation, 403 and 404 cases) passed (63 checks after adding the platform operator and export cases). Manual checks: guides 34, 35 and 36.

Limitations: nothing was checked visually in a browser (the print view and the SVG chart in particular); the seeded history is simulated, so the forecast demonstrates the method and shows that simple baselines are hard to beat on noisy data, it says nothing about a real shop; PDF is the browser's print dialog (no PDF library, no new dependency); navigation demand and the map-based metrics wait for EPIC-05; review words are English only; mall-wide figures read the source tables live and bucket days in PHP, which is fine at demo scale and should move to summaries for a large mall; stock figures are a snapshot of the moment a report is read; a stored report is not re-generated automatically; thresholds listed in D-017 are defaults to confirm.

## 2026-11-17: EPIC-13 chatbot and retrieval (ISM-47)

Branch `feature/epic-13-chatbot-rag` (from `main`), stories ISM-128 (subtasks ISM-129, ISM-130), ISM-131 (ISM-132, ISM-133) and ISM-134 (ISM-135, ISM-136). Decision D-018; resolves the RAG part of C-09.

- ISM-128 knowledge and retrieval: the ERD domain 08 tables with immutable revisions; `DocumentParser` and `Chunker` (headings, question-and-answer pairs, about 700 characters per piece); `KnowledgeService` (add, revise, withdraw, restore, delete, audited) and `KnowledgeSyncService` (captures shop profiles with hours and public offers, listed offers and the floor guide; `assistant:sync-knowledge` hourly and on `ShopStatusChanged`); `RetrievableChunks` as the single access filter; `PostgresChunkSearch` (generated `tsvector`, GIN, `pg_trgm`) and `PortableChunkSearch`; `KnowledgeRetriever` with coverage scoring and English and Bangla synonym groups; knowledge screens at `/admin/malls/{mall}/assistant/knowledge`.
- ISM-131 visitors' assistant at `/malls/{mall}/assistant` (guests and accounts): `AssistantService` (mask, detect language, guard, route, allow-list, tool, generator, directions), tools for documents, the product finder (categories, price limits, stock, cheapest or best rated, shop, from plain English or Bangla words), facilities and shops open now; `AnswerGenerator` with `GeminiAnswerGenerator`, `TemplateAnswerGenerator` and `FallbackAnswerGenerator`; the directions seam `/malls/{mall}/assistant/go/{type}/{id}` (no navigation handoff existed; it redirects to the shop page or the facility finder until EPIC-05); conversations per session or account with display-time re-checks of sources and live prices. Promotions reach the assistant through the `PublicOfferSource` contract implemented by ShopOwnerOperations.
- ISM-134 administrators' assistant at `/admin/malls/{mall}/assistant`: figures of the metric catalogue for a period read through AnalyticsReports, rankings (complaints, sales, ratings), a monthly report draft that stores nothing (`MonthlyReportService::draftForMall`), internal notes; refusals of actions and of shop-private figures; `assistant.*` audit entries; the activity page `/admin/malls/{mall}/assistant/activity`; `assistant:purge` (daily); the evaluation (`EvaluationRunner`, 37 cases, `php artisan assistant:evaluate`) and `DemoKnowledgeSeeder` (visitor questions and answers, house rules, an internal handbook).
- Other modules, through their contracts only: `CatalogueLookup::visibleListings()` and `categories()` (ProductsCatalogue), `DirectoryLookup::listedShops()` (MallShopDirectory), the admin home's tool links (MallOwnerAdmin).

Evidence: `php artisan test --compact` 1169 tests (1166 passed, 3 skipped for PostgreSQL only, none failed) on SQLite after Pint; the same 1169 tests on PostgreSQL 17 (`composer test:pgsql` settings): 1169 of 1169 passed. The assistant's own folders hold 303 tests (`tests/Feature/Modules/ChatbotRag`, `tests/Unit/ChatbotRag`, `tests/Feature/Seeders/DemoKnowledgeSeederTest.php`), with a fake model driver and `Http::fake` for every Gemini case (no real API call); the access filter was mutation-checked (removing the mall, status, scope or current-revision condition each fails tests). The PostgreSQL run found that `pg_trgm`'s default threshold (0.6) missed one-letter misspellings; fixed. `php artisan assistant:evaluate` on a freshly seeded PostgreSQL scratch database: 37 of 37 cases passed; retrieval over 11 questions with a known source hit@1 1.0, hit@3 1.0, MRR 1.0; no quote missing from its source, no offer outside the catalogue, no source shown to the wrong reader. An HTTP walkthrough (guest, customer, shop owner, cashier, mall and platform administrators; English and Bangla; knowledge add, revise, withdraw, restore, delete; directions redirects; 403, 404 and validation cases) matched the manual guides. Manual checks: guides 37, 38 and 39.

Limitations: the automatic tests use a faked Gemini API only; one manual call on 2026-11-19 with a real key (model `gemini-3.5-flash-lite`) answered a parking question in English and in Bangla, citing its source and passing the answer check, and the key appeared in no log; retrieval is lexical (no embeddings), so a question needs words of the source or of a fixed synonym list, and Bangla questions outside that list match only Bangla text; with the template driver a source is quoted in the language it was written in; directions open the shop page or the facility finder until MapsNavigation exists; the scores of the evaluation come from a small fixed set on demonstration data and say nothing about real visitors; the knowledge screens and the administrators' assistant are English only; nothing was checked visually in a browser (pages were checked as HTML); thresholds, retention, rate limits and the default model listed in D-018 are defaults to confirm.

### 2026-12-02 assistant response checkup

- On the demo mall, Gemini omitted one of five returned drinks and intermittently reported HTTP 503. Two conversational Bangla questions missed their public FAQs. A second pass exposed drinks matching the fragment `rink` and a fallback that included a parking quote beside the mall's closing hours.
- ChatbotRag renders live lists directly, improves matching for common Bangla FAQ phrasing, requires a whole search term when relaxing product requests, limits secondary fallback quotes to passages that share a question term, and validates generated figures against cited source text. PHPUnit clears the real Gemini key for test runs.
- Evidence on the isolated branch includes 37/37 seeded evaluation cases on PostgreSQL, 309/309 assistant tests on PostgreSQL, 1,199 root-suite tests passing on SQLite with three skipped, and seven successful localhost HTTP checks with live Gemini available. Bangla Wi-Fi and parking questions returned cited Gemini answers. See [guide 38](../guide/TestByYourself/38_customer_assistant.md) for the manual checks.
- Follow-up on [ISM-131](https://thevariant32.atlassian.net/browse/ISM-131). The customer assistant uses shorter, warmer English and Bangla copy. Product answers render a short summary and live offer cards with one set of directions. The customer form shows only the expiry date and deletion reminder. CustomerAssistantTest covers the notice for guests, signed-in customers and returning conversations. Budget searches keep the requested product and can label the cheapest matching available offer above budget. With no phone to sell, the assistant offers the information desk. Verified with 1,204 root-suite passes on SQLite with three skipped, 314 assistant and demo seeder tests on PostgreSQL, 37 seeded evaluation cases, and six preview HTTP checks covering the shopper's phrases and a sourced Gemini reply.
- 2026-12-03. Direct purchase questions now start with `Yes` when a returned offer is available and the request's filters were satisfied. The existing above-budget reply still applies when there is no within-budget match. The 66 focused customer, product finder and evaluation tests passed.
- 2026-12-03. Customer Ask and example buttons disable as soon as a form submits. A submission ID stored with the answer makes repeat POSTs return to the existing reply, including when JavaScript is unavailable. Two simultaneous HTTP posts in the preview produced one reply and a fresh form accepted the same question again. The duplicate-submission regression tests passed on PostgreSQL. See [guide 38](../guide/TestByYourself/38_customer_assistant.md#9-repeated-clicks-and-enter-presses-g).

## 2026-11-21: EPIC-05 map preparation pipeline (ISM-57, ISM-58)

Branch `feature/ISM-57-map-authoring-pipeline`. Decision D-019 (partly resolves C-07: WebXR AR on Android Chrome, 2D map for iPhone and other browsers).

- `tools/blender/ism_map.py`: offline pipeline in Blender (command line, sidebar tab "ISM Map", or add-on). `prepare` imports a LiDAR mesh per floor (GLB, glTF, OBJ, USD/USDZ, PLY, STL, FBX), merges vertices, removes floating fragments, finds the floor level, squares the walls to the axes, cuts the ceiling, places the floor at its elevation and reduces triangles. `draft-graph` traces the walkable area's centre lines and cleans them (corner branches and spikes removed, doorway branches kept, junctions centred, lines straightened). Markers cover QR checkpoints (yaw from the arrow), shop entrances, connector stops and facilities. `validate` and `export` write `map_package.json`, `report.json` and per-floor plan PNG, graph preview PNG and Y-up GLB. `make-test-scan` writes a synthetic two-floor scan with a known layout.
- `tools/blender/README.md` (workflow, package format mapped to the ERD tables, limits) and `tools/blender/SCANNING.md` (iPhone 17 Pro scanning, joining sections, lining up floors, measurements). Sample package `tools/blender/samples/pilot_map_package.json`. `tools/blender/work/` is git-ignored for scans and .blend files.
- Blender 5.3.0 installed on the development machine with winget (0.92 GB).

Evidence: `tests/Blender/test_ism_map.py` 65 checks passed inside Blender 5.3.0 (about 11 s): rotation recovered within 0.01 degrees, floor level within 1 mm, pillar faces within 6 cm of the layout, the T-junction found, doorway branches kept, no graph point inside pillars or wall gaps, six validation refusals, QR yaw 270 and 0 degrees, escalator one way, routes across floors via the lift, plan pixels for floor, pillar and outside. `tests/Unit/MapsNavigation/MapPackageContractTest.php` 8 tests (927 assertions) check the sample against the ERD rules; three deliberately broken samples (a walking edge across floors, a reversed escalator, two primary entrances) each made it fail. The command-line validate and export (also with Draco) and the sidebar operators were run headless, and every expected message in manual check 40 was reproduced by a script.

Limitations: only synthetic scans so far (no real mall scan yet); nothing was checked in the Blender window by a person; the draft graph needs a human check; tilted scans, ramps inside a floor and automatic alignment between floors are not handled; glass fronts scan poorly; timing and clearance values are defaults to confirm. Next: ISM-59 migrations, models and an import command for this package, then ISM-60/61/62 checkpoints and routing, and ISM-63/64/65 map UI and the Android WebXR prototype with measured alignment error.

## 2026-11-22: EPIC-05 first real scan, 3D viewer and separate map service (ISM-57, ISM-63)

Same branch. Decision D-020.

- First real iPhone 17 Pro LiDAR scan (Scaniverse GLB, 275k triangles, 8 by 17 m L-shaped corridor) went through prepare (279 fragments removed, rotation -0.41 degrees, floor found), draft-graph (one corridor line) and export. Fixed: export with a relative `--out` folder silently wrote no plan or preview images; paths are now absolute and a missing image stops the export (new Blender check, 66 in total).
- `map-service/`: separate Laravel 13.43 app (own SQLite database). Administrators sign in, import packages from `tools/blender/work` (or `php artisan map:import`), publish or unpublish them, and place shop signs and advertisements in the 3D editor (`public/viewer`, three.js 0.170.0 from jsDelivr) with automatic save. API keys are created on a page or with `php artisan api-key:create`, shown once, stored as SHA-256 hashes, and can be limited to `maps:read` and/or `annotations:write`, given an expiry, revoked and rate-limited. API `/api/v1` lists maps and returns the package and the signs and advertisements; files come behind 120-minute signed links.
- Main app: `MapsNavigation` registered with `MapServiceGateway` (HTTP adapter with the bearer key and clear errors), configuration `services.map_service` (`MAP_SERVICE_URL`, `MAP_SERVICE_KEY` in `.env.example`) and `php artisan maps:service-check`.

Evidence: map-service `php artisan test` 33 passed (keys, ordering of key check before map lookup, published-only, signed links including tampered, expired and outside-package, import rollback, annotation images, admin flows); `node --test tests/js/annotations.test.mjs` 8 passed (it caught a heading that could round to 360 degrees and be refused; fixed). Main app `tests/Feature/Modules/MapsNavigation` 5 passed. Live run: the service on port 8100 with the real scan; headless Edge signed in, opened the 3D editor, placed a wall sign and an advertisement that were saved, survived a reload and were read back by the main app's key through the API; `maps:service-check` listed the map; requests without a key (401), with an unknown key (401) and a read-only key writing (403) were refused.

Limitations: the 3D editor was checked in headless Edge with software WebGL, not on a phone; three.js loads from a CDN, so the editor needs internet; the map service has one kind of user (every account is an administrator); images are limited to 1 MB; Laravel Boost was not installed in map-service. Next: ISM-59 import into the main app's own tables or a decision to keep maps only in the service, then the map UI and Android WebXR page reading signs and advertisements through the gateway.

## 2026-11-24: EPIC-05 navigation graph, QR checkpoints, routes and embedded map (ISM-58, ISM-59, ISM-61, ISM-62, ISM-64)

Branch `feature/epic-05-maps-navigation` (from `main` after merging `feature/ISM-57-map-authoring-pipeline`). Decision D-021 (the map service owns the graph, checkpoints and routes; approves the D-019 graph conventions for ISM-58).

- Main before the branch: the generated map-service files committed in `85f9f63` (installed packages, caches, the local SQLite database, an imported map) stopped being tracked and are ignored; they stay on disk. The map branch was renumbered (its D-018 and D-019 became D-019 and D-020, its manual checks 37 and 38 became 40 and 41) and merged into `main`.
- ISM-59 (map-service): `map_floors`, `map_nodes`, `map_edges`, `map_connectors`, `map_connector_stops`, `map_shop_entrances`, `map_facility_anchors`, `map_checkpoint_anchors` with composite foreign keys; `GraphBuilder` checks the graph (unknown or duplicate nodes, self-loops, non-positive costs, floor changes outside connector stops, two-way escalators, one-floor connectors, two primary doors, missing QR poses) and writes it in the import transaction; `mall_ref` links a map to a Smart Mall mall; `MapPublisher` keeps one published map per mall (partial unique index); `map:import --mall`, `map:rebuild-graph`; a two-floor pilot fixture (`MallMapFactory::pilotPackage()`).
- ISM-61: `checkpoints` with random public slugs kept across map versions; `CheckpointRegistry` (sync on publish, resolve, retire, reactivate, new address); `GET /api/v1/checkpoints/{slug}`; admin page **QR codes** with printable codes (qrcode-generator 1.4.4 from jsDelivr in the browser, no new Composer or npm dependency).
- ISM-62: `RouteGraph` (Dijkstra, node-code tie-breaking), `PlaceResolver` (`checkpoint:`, `node:`, `unit:`, `facility:`, `facility-type:`), `RoutePlanner` (stops in order, step-free, time or distance, totals, steps with turns, connectors, stops and arrival); `GET|POST /api/v1/malls/{mall}/routes` and `/maps/{id}/routes`, `GET /api/v1/malls/{mall}` (map and places), `/maps/{id}/places`, `/maps/{id}/closures`, `PATCH /maps/{id}/edges` (new ability `graph:write`); admin **Closures** page per map. A live run on a Blender export showed one-metre steps and "Escalator Up up"; fixed (pieces under 2 m folded, turns measured across them, direction not repeated).
- ISM-64: `POST /api/v1/embed-links`; API keys get allowed origins (admin page, `api-key:create --origin`); the embedded map page `/embed/maps/{id}` (signed link, CSP `frame-ancestors`, encrypted session token, `public/embed/embed.js` and `embed.css`, no build) with its data and route calls, a one-minute route refresh and `postMessage` events; public documentation `/docs`. Smart Mall app: `MallMapController` with `/malls/{mall}/map` and `/malls/{mall}/map/qr/{slug}`, `MapServiceGateway::mall()`, `checkpoint()`, `route()`, `embedLink()` and the service's refusal `reason`; **Map** in the mall menu, **Show on map** per shop unit, Bangla strings.

Evidence: map-service `php artisan test` 104 passed (graph import and refusals 25, checkpoints 9, route engine 19, route API and closures 7, embed and docs 12, earlier suites 32) and `node --test tests/js/annotations.test.mjs` 8 passed; the step-folding test was mutation-checked (fails with folding switched off). Main app `php artisan test` 1195 tests (1192 passed, 3 skipped for PostgreSQL only, none failed), including `tests/Feature/Modules/MapsNavigation` 18 and the route protection test with the two new public pages. Blender `tests/Blender/test_ism_map.py` 66 passed. Live run: the Blender test package (`--keep`) imported into a throwaway map-service database for mall `niagara-city-mall`, both apps served on 8100 and 8000; QR page → signed iframe link (no key in the page) → CSP `frame-ancestors http://127.0.0.1:8000 http://localhost:8000` → data (38 nodes, 37 walkways, labels) → routes: QR G-C01 to shop 1-105 72 m and 67 s by the escalator, step-free 46 m and 69 s by the lift, escalator closed → lift, lift also closed → 422 unreachable, first floor to G-101 down by the lift; headless Edge screenshots at 1280 and 390 px showed the plan, route, floor hop, steps and the host page's summary from `postMessage`, and found a collapsed iframe (new Tailwind classes not in the built CSS; fixed with an inline height), a cramped form at phone width (fixed) and a first-floor QR opening on the ground floor without a start marker (fixed). Manual checks: guides 42 and 43.

Limitations: route steps are English only (the embedded map's labels are English or Bangla); the embedded map is 2D, the 3D view and Android WebXR guidance stay with ISM-63/64/65 and alignment accuracy is still unmeasured (C-07); no real mall has QR codes, shop doors or facilities placed yet (the first real scan has only a corridor line); routes are not stored (ROUTE_SESSION off); the turn, fold, link, session, refresh and rate-limit values are defaults to confirm; the main app's pages are wider than a 390 px phone screen (an existing layout issue seen in the screenshots, not changed here); ISM-94 (facilities on map nodes), ISM-97 (return navigation to the parking spot) and ISM-113 to ISM-115 (map and QR administration in the mall app) can now use these APIs and are not done. Your own map-service database needs `php artisan migrate` and `php artisan map:rebuild-graph`, and its maps need a mall before they get QR codes.

## 2026-11-24: EPIC-05 first real scan as the demo mall's ground floor (ISM-57)

Branch `feature/ISM-57-pilot-scan` (from `feature/epic-05-maps-navigation`, because it uses the graph import and `--mall`). No Blender MCP server was connected, so Blender 5.3 ran from the command line with `tools/blender/ism_map.py`.

- `tools/blender/work/scans/Scaniverse 2026-11-22 151619.glb` prepared again as floor G at 0 m (279 fragments removed, rotation -0.41 degrees, 231,275 triangles) and drafted (3 vertices over 26.9 m2 walkable) in the git-ignored `tools/blender/work/real-ground/`.
- `tools/blender/samples/pilot_ground_markers.py` places demonstration markers with `ism_map.add_marker`: QR codes `G-C01` and `G-C02`, doors of the demo mall's units `G-01` to `G-04`, and three facilities (toilet, information, exit). The first export warned that both QR codes had no wall behind them and a door's link crossed the scan; walls were measured by casting rays in the scan (east wall x 3.2 to 3.5 m, north wall y 16.3 m), the markers moved, and the final export is valid with no warning: 17 nodes, 32 edges.
- Imported into the map service for `niagara-city-mall` and published (replacing the two-floor test mall in the throwaway demo database; the QR codes `G-C01` and `G-C02` kept their addresses because the mall and codes were the same).
- `tools/blender/README.md` section "The first real scan with demonstration markers"; manual check guide 44.

Evidence: export report `ok`, no warnings. Routes through the API and the Smart Mall Map page in headless Edge: QR G-C01 to G-04 17 m and 1 minute (Walk 12 m, Bear right 3 m, Turn right 2 m), QR G-C02 to G-02 9 m, nearest toilet 11 m, step-free identical (no stairs on this floor); Fresh Mart's "Show on map" opens the map with G-02; the map service viewer shows the scan in 3D with its photo colours and the markers, in perspective and top view.

Limitations: the marker places and the link of unit codes to doors are invented for the demonstration and must be replaced by the real QR positions, doors and unit codes; one floor only, so no lifts or escalators; the scan has holes in its walls, so some places cannot hold a QR code; the scan and package are not in git, so this data has no automated test.

## 2026-11-24: map end points with keys (ISM-114)

Branch `feature/ISM-114-map-end-points` (from `feature/ISM-57-pilot-scan`). Decision D-022.

- Map service: `map_end_points` (key, name, floor, position, node, link distance) and the columns `map_nodes.map_end_point_id`, `map_edges.map_end_point_id` and `map_edges.parent_edge_id`; `EndPointService` (create, rename, delete, link to the nearest walkway through a junction or a walkway end within 0.25 m, unlink, relink after `map:rebuild-graph`, copy into a new map version of the same mall with the same keys); `RouteGraph` treats an added half edge as closed when its parent walkway is; places `point:<key>` and `end_points`; embed labels and **To** list; admin **End points** page per map (add by floor and x/y, rename, copy key, delete, link into the Smart Mall app) and JSON for the 3D editor, whose **＋ End point** tool adds one by clicking the floor and shows its key, a purple pin and the link to the graph. `/docs` and README updated.
- Smart Mall app: the Map page accepts `point:<key>` as start or destination.

Evidence: map-service `php artisan test` 115 passed (end points 11) and `node --test tests/js/annotations.test.mjs` 8 passed; main app `tests/Feature/Modules/MapsNavigation` 19 passed. Live: in headless Edge the 3D editor on the real scan, **Top**, **＋ End point**, a click at x 2.40 y 5.00 and the name "Kiosk (demo)" gave key `4xyv7cvadu`, a pin and the panel with the key; the End points page showed it "on the map, 0.3 m from the walkway"; the Smart Mall Map page routed from the north QR code to `point:4xyv7cvadu` (12 m, "Arrive at Kiosk (demo)"). On the two-floor test mall a point at x 20 y 16 linked 4.9 m from the walkway and was reached from the first floor by the lift; x 200 y 200 was refused. Manual check: guide 45.

Limitations: end points belong to one map version and are copied to new versions of the same mall (unlinked when no walkway is within 6 m); they can be added, renamed and deleted but not moved (delete and add again); the 3D editor asks for the name with the browser's prompt box; the 6 m and 0.25 m values are defaults to confirm.

## 2026-11-24: map editor for administrators (ISM-114, ISM-115)

Same branch `feature/ISM-114-map-end-points`. Decision D-022 (rewritten).

- The end points of the morning became a map editor. The first version asked for a point's name with the browser's prompt box; the user reported that adding was not possible, and the service log showed that no request ever arrived (the prompt box failed silently). The 3D editor now uses forms in its panel and shows errors in red.
- Points: node, shop entrance, facility or QR code, each with a unique key and a height (1.5 m, QR 1.4 m, editable); edit, move (click), delete. QR codes are placed by clicking a wall (facing from the wall) and join the mall's QR codes.
- Paths: drawn corner by corner, corners snap to nodes and path ends (yellow in the editor), step-free and one way, redraw, merge two paths that meet at an end.
- The navigation graph itself: move or remove a node, connect two nodes, one way or not step-free, remove a walkway (with the halves added on it); every change listed with Undo. `MapEditService` now rebuilds the package's graph and replays all edits in order after every change, rebuild and new version, keeping closures by node codes; `GraphBuilder` writes only the package's graph.
- Pages: **Points and paths** with edit forms, a merge form and a graph change form; the 3D editor draws the live graph from `/admin/maps/{id}/graph` and has a **✎ Graph** tool.

Evidence: map-service `php artisan test` 138 passed (map editor 23, graph changes 11) and the viewer tests 8 passed. Live in headless Edge on the real scan: a shop entrance for G-05, a QR code on the east wall (182°, 1.40 m, then 1.60 m by Edit), a path into the north room and a seating node reached through it from the new QR code (18 m), Juice Corner's Show on map routed to the new G-05 door; the graph tool selected node G-N0005, moved it, made the walkway G-N0001 – G-N0002 one way (dashed with an arrow) and undid it. The run found two bugs, both fixed: editing a point that was not a QR code failed, and new map versions did not copy graph changes. The guide's numbers were checked on the Blender test mall in a rolled-back transaction. Manual check: guide 45 (rewritten).

Mistake recorded: while testing, `php artisan migrate --env=testing` in `map-service` ran against the user's own map-service database (there is no `.env.testing`), adding the new tables and columns as batch 2. Only additive changes; the user's map, signs, key and administrator were checked unchanged. `php artisan migrate:rollback` in `map-service` undoes it if wanted.

Limitations: graph changes name nodes by code, so they need the same codes in a re-drafted package; lifts, escalators and stairs come only from the package; points cannot be dragged (Move is click-to-place); the heights are used by the 3D views, not by routing.

## 2026-11-24: graph changes can be edited (ISM-114)

Same branch `feature/ISM-114-map-end-points`. Decision D-022 (extended).

- The user reported that the list of graph changes had no Edit option (points and paths had one; changes to the navigation graph only had Undo). Each change now has **Edit**, on the Points and paths page (a form with the change's own fields: node, new x and y; from and to nodes; one way and step-free; direction) and in the 3D editor (the same form in the panel, with **Pick** to take a node by clicking it and **Pick the new place** for a move). What a change does (move, remove, connect …) stays; to make another kind of change, undo it and make the new one.
- `PATCH /admin/maps/{map}/graph/{change}` (`MapEditService::updateGraphEdit`) keeps the change's key and its place in the order of edits, writes the package's graph again and replays every edit. An edit that does not fit is refused with the reason and nothing changes. Later changes that no longer fit are kept and shown as "not applied", as after a new import, and can be edited too.
- The checks of a change now live in one place, where it is applied, so adding and editing refuse the same things with the same words; moving a node that belongs to a point is also refused when a change is replayed.
- The 3D editor's number boxes (x, y, height, facing) are dark like its other boxes.

Evidence: map-service `php artisan test` 143 passed (graph changes 16, five new: edit a move, edit a connection and replay a later change, refused edits leave the graph as it was, fix a change that no longer applies, JSON and page form with a change of another map refused), the viewer tests 8 passed. Live in headless Edge on the real scan: a new move of G-N0003 edited with Edit, Pick the new place and Save change (same key, node at x 2.70, y 4.23), a node code `NOPE-1` refused with "Node NOPE-1 is not on this map." and nothing changed, Pick filled the Node box with G-N0004, the page form saved x 2.20 ("— saved."), then Undo; the two graph changes already in the demo list were the same before and after. The guide's new steps were checked on the Blender test mall in a rolled-back transaction. Manual check: guide 45 (steps 4.6, 4.7, 5.4 to 5.6 and two refusals added).

## 2026-11-25: AR directions on Android phones (ISM-65), advertisements wait for production (ISM-188)

Branch `feature/ISM-65-webar-guidance`, started from `feature/ISM-114-map-end-points`. Decisions D-023 and D-024.

- The user chose Android only for AR (WebXR, no paid SDK for iPhone). They also chose to build advertisements and their on-time tracking when moving to production; that is recorded as D-024 and on ISM-188 with the label `production`.
- **Map service, the AR page** `/embed/maps/{map}/ar` (`resources/views/embed/ar.blade.php`, `public/ar/ar.js`, `code-scanner.js`, `ar-math.js`, `ar.css`). It does:
  - finding the floor;
  - lining up at any QR code, by camera or by touch. The camera uses raw camera access and `BarcodeDetector`; the code's pose is fitted to its four corners and averaged over six sightings;
  - arrows on the floor, a destination pin, turn and lift signs, and steps with distances;
  - the lift and the next floor, a new route when off the route, and arrival;
  - **Details** for the accuracy record, Bangla, and `#preview` for computers.
- **Map service, the rest:**
  - `GET /embed/maps/{map}/ar-link` gives a signed link to an open embed only.
  - The map data gives each active QR code's pose and the node heights.
  - The embedded map shows **View in AR** only where AR works.
  - The QR codes page has **Print signs at real size**: one per A4 page at the code's width.
  - `/docs` has a section **AR directions**.
- **Smart Mall app:** the Map page's iframe allows `xr-spatial-tracking`.

Evidence:
- **Tests:** map-service `php artisan test` 151 passed (8 new in `ArDirectionsTest`). `node --test tests/js/ar.test.mjs` 13 passed; the viewer tests 8 passed. The Smart Mall app's map tests 19 passed.
- **Pose estimate against corner noise:** on a 720-pixel picture with ±1 pixel noise, a code seen straight on gave single sightings within 1.4, 3.2 and 6.8 degrees at 0.4, 0.6 and 0.8 m. Averages of five were within 0.5, 1.3 and 1.8 degrees. Beyond about 1.5 m single sightings could take the mirrored answer; the ambiguity check removes them, hence the 1.2 m limit.
- **Headless Edge** (the page had to be made visible: background throttling off):
  - the embed hides the button on a computer and shows it where AR is reported;
  - a tap opens the AR page in a new tab; without a tap a link appears;
  - the AR page's intro and its refusal text, in English and Bangla;
  - the preview from G-C01 to Shop 1-105: turns, the lift banner, the first floor, the off-route banner, a new route from node 1-N0009, and arrival;
  - the QR signs printed to PDF with the code 18 cm wide, one per A4 page;
  - no page errors.
  - These checks ran on a copy of the scratch database served on port 8101, so the demo map on port 8100 was not changed.
- **Not checked here:** a real AR session, since there is no Android phone here. Raw camera access, the picture's row order and the line-up accuracy need the phone: manual check 46 part B, with its accuracy table for C-07.

Limitations:
- One line-up per code, with no continuous localization (D-019); after a lift the visitor lines up again.
- Routes do not refresh by themselves during AR: a closure needs **New route from here** or a new line-up.
- No shop signs or advertisements in AR yet (D-024).
- Route steps are English only.

## 2026-11-26: node names, node details and fixes in the map editor (ISM-114)

Branch `feature/ISM-114-ISM-191-map-editor`, from `main`, in its own worktree (another session was working in the main folder). Decision D-025 (extends D-022).

- The user reported that nodes showed no name, that clicking a node should open its details, and that a node could not be renamed. They asked for every function of the Maps page to be checked.
- Every function was then driven in headless Chrome on a copy of the demo map database, first unchanged and again after the fixes. That run found the bugs below; the server-side forms all worked.
- **Node names (D-025).** Table `map_node_names` (`MapNodeName`, factory). `NodeCatalog` says for every node:
  - its name and label;
  - what it is ("Shop entrance of unit G-101 (main door)", "Stop of the lift “Central Lift” on floor G", "Corner of path …");
  - the places apps route to it with.
  - `POST /admin/maps/{map}/node-names` names a node, or clears its name. A point's own node renames the point.
  - Names are copied into a new map version (`PackageImporter`). They stay after `map:rebuild-graph`.
  - The graph JSON gives each node `name`, `label`, `what`, `places` and `point_key`.
- **3D editor (`public/viewer/viewer.js`, new `graph-tools.js`):**
  - nodes are labelled with their names; labels keep their size on screen and hide where they would cover a more important one;
  - **Node labels**: names, names and codes, or none; a **Points** layer;
  - a click on any node, walkway or point opens its details, no tool needed: name to change, what it is, position, walkways (each opens the node at its other end), copyable places, and Move, Connect and Remove;
  - hovering shows the node in the status bar;
  - the counts box shows the map as it is now.
- **Bugs fixed:**
  - nodes and walkways over a hole in the scan could not be clicked ("That click missed the scanned floor"); they are now picked where they are drawn;
  - with one floor shown, points, paths and moves can be placed beside the scan, on that floor's level;
  - a sign or advertisement placed by a click did not open its Selected panel or appear in the list until clicked again;
  - path snapping showed the package's original nodes instead of the moved and added ones;
  - **Navigation graph** did not hide the added walkways, and **QR checkpoints** did not hide added QR codes;
  - **✎ Graph** did not stop "Pick";
  - the counts box showed the package's numbers (17 nodes, 2 QR codes) instead of the map's (29 nodes, 4 QR codes).
- **Maps page:**
  - counts nodes, walkways (as the editor draws them, not 72 directed edges) and QR codes as they are now (it showed the package's 2);
  - shows points, paths, graph changes, named nodes and each map's mall;
  - suggests known mall slugs (the demo had `niagara-ity-mall`, a typo);
  - asks before a publish that replaces another map, and says which map went back to draft;
  - names an import after its folder.
  - Confirmations no longer put map names into inline JavaScript.
- **Points and paths page:** a **Node names** card (name, rename, clear; names of nodes that left the graph are marked and can be cleared). The node lists on this page and on Closures show each node's name and what it is.

Evidence:
- **Tests:** map-service `php artisan test` 159 passed (`NodeNameTest` 7 new, the Maps page test new, the graph JSON test updated). `node --test tests/js/graph-tools.test.mjs` 7 passed, the viewer tests 8, AR 13.
- **Headless Chrome, 18 checks passed:** counts, labels, hover, the node panel, renaming and clearing a junction, the walkway link, the walkway over the hole in the scan opened and made one way, a point's panel and Edit point, the layer toggles and label modes, a path corner beside the scan, and the sign panel. The walkthrough of every 3D tool and of every page form passed with no page errors.
- Manual check: guide 45 (new section 6, steps 5.12 and 7.3, four refusals).

Limitations: names are for administrators; the public API and route steps do not show them yet. Labels are hidden, not moved, where they would overlap.

## 2026-11-26: cyberpunk look for the map service's administrator screens (ISM-191)

Same branch `feature/ISM-114-ISM-191-map-editor`. Jira story ISM-191 was created for it under EPIC-15 (ISM-184). Decision D-026.

- The user asked for "a cyberpunk vibe (the ui) and the representation" and chose the scope: the administrator screens and the 3D editor. Shopper-facing pages are not changed.
- **One stylesheet, `map-service/public/theme/cyberpunk.css`, scoped to `body.cyber`:**
  - a near-black page with a purple grid, faint scanlines and neon cyan and magenta;
  - yellow for what is selected or focused;
  - cut corners on buttons, corner brackets on cards, monospace capitals for headings, menus, buttons and badges;
  - glowing focus rings on fields, and green and red boxes for messages and errors.
- **Where it applies:** `layouts/app.blade.php` loads it unless a page passes `'theme' => 'plain'`, which the public API docs do. The sign-in page centres its card. The 3D editor (`viewer/index.html`) loads it with a scanline layer over the view.
- **The editor's drawing (`viewer.js`):**
  - walkways as glowing two-layer lines (three.js `LineSegments2` from the same pinned 0.170.0 CDN, so no new package): cyan, not step-free amber, closed grey, lifts violet, one-way and closed dashed;
  - nodes, pins and QR codes glow;
  - labels sit on dark plates with cut corners and a neon edge in the colour of what they name;
  - a neon grid and depth fog;
  - what is selected glows yellow.
- **Drawing on demand:** the editor draws only when something changes (camera, map, layers, selection) instead of every frame. In headless Chrome's software drawing (6.5 frames a second) reloads had become slow; an idle editor now costs nothing.
- **Fixes made along the way:**
  - action cells of tables stay table cells, so a row's lines meet (the old flex cell broke them);
  - printing (QR signs at real size) stays black on white;
  - keyboard focus shows inside the cut corners.

Evidence:
- **Tests:** map-service `php artisan test` 162 passed (`AdminThemeTest` 3 new). JS tests: graph tools 7, viewer 8, AR 13.
- **Headless Chrome:**
  - the 18 editor checks passed twice in a row on the neon drawing;
  - every page form passed again with no page errors, including the publish and delete confirmations;
  - screenshots checked for the sign-in, Maps, Points and paths, Closures, QR codes, API keys, the docs (unchanged) and the editor;
  - at 390 px wide there is no sideways scroll;
  - the print preview of the signs is white with no glow.
- **Guide 48's data** was replayed on a fresh scratch database.
- Manual check: guide 48 (new).

Limitations:
- The look relies on system fonts (no web fonts), so headings use Cascadia Code or Consolas where installed.
- The glowing lines need WebGL; very old graphics drivers may draw them thin.

## 2026-12-01: Smart Mall UI refresh

Branch `feature/ui-reference-implementation`.

- Added the shared Smart Mall visual tokens, stacked-floors mark, reusable badges/page headers and expanded icon set in `resources/views/components` and `resources/css/app.css`.
- Refreshed the customer shell with the public navigation, News & events link, responsive phone tab bar, account actions and footer.
- Refreshed the public mall home and map wrapper to match the supplied desktop and phone references, while keeping existing routes, map-service messaging and live directory data.
- Added a reusable staff shell with separate visual treatment for Shop workspace and Mall admin, then refreshed both overview pages with live queues, tenant/floor counts, stock information and existing authorization-protected links.
- Added manual guide 47 and extended the directory, workspace and mall-admin feature assertions for the refreshed screens.

Evidence: `npm run build` passed with Vite 8.3.7. Laravel view compilation and PHPUnit were blocked in this environment because the available `C:\xampp\php\php.exe` is PHP 8.2.12 while the locked dependencies require PHP >= 8.4.1. The manual browser check is `guide/TestByYourself/47_ui_refresh.md`.

Limitations: the screenshots' 3D map visualization remains owned by the separate map-service iframe; this change styles the host shell and responsive frame rather than duplicating that map implementation. Other non-overview staff/customer pages still use the existing customer shell and can be migrated in follow-up slices.

## 2026-12-02: UI refresh matched to the mockup (ISM-192)

Branch `feature/ISM-192-ui-refresh`. Reference: the "Smart Mall UI Refresh" canvas and its exports in `ui/`.

- **Brand and type:** `x-brand-mark` is the traced mall-in-a-shopping-bag logo from the canvas. Both layouts now call `@fonts`, so Instrument Sans (and the newly bundled Noto Sans Bengali) actually load; before, every page fell back to the system font. Tokens in `app.css` use the mockup's hex values.
- **Staff shell on every staff page:** all 57 shop-owner, mall-admin and shared analytics views use `x-layouts.staff`, which finds the shop or mall from the route. The menus come from `ShopOwnerOperations\Services\WorkspaceNavigation` and `MallOwnerAdmin\Services\AdminNavigation`. They keep the old access rules: a member sees only the areas `ShopAccessService` opens, management pages need manage-shop, and Categories (platform-wide, `administer-platform`) is shown to platform administrators only. Badges count requested orders, open customer messages, pending applications, open maintenance requests and open complaints. Tab titles read "Page · Shop or mall · Smart Mall". The phone and tablet menu is a `<details>` disclosure. The search box searches the workspace catalogue (new `q` filter: product name or SKU, LIKE wildcards literal) or the admin shop list. The bell links to Needs attention.
- **Overviews:** the shop overview reads today's sales and 30-day ratings (manage-shop only), orders to confirm, return requests, unanswered messages, low stock and a stock watch table, each only for members with that area. The admin overview adds parking zones per floor, distinct shop counts per floor, five quick links and the latest three audit entries.
- **Customer site:** the header gains an account menu; the phone tab bar now shows below `lg` (tablets had no navigation); there is a new footer. The home page has the schematic floor preview built from the listed units, "Open until …" labels (`OpeningStatusService::closesAt`), category icons, save buttons (FavouritesPreferences view composer), parking per floor (ParkingFacilities view composer), dated news cards, and example questions posted straight to the assistant.
- **Map page:** Find on the map (shop and facility search, category chips; links keep a scanned `from`), the chosen shop for `to=unit:…`, Directions with the route's own steps, Floors and floor buttons that drive the embed (`ism-map:floor`), and a facility summary. The directory data comes from `MallShopDirectory\Services\MapPageDirectory` through a view composer. The map service's embed now adds the steps to its `ism-map:route` message (additive).
- **Bangla:** 200 strings of these screens added to `lang/bn.json` (many were already missing). They should be read by a Bangla speaker.
- Fixed a regression from the first refresh commit: the workspace home lost "N item(s) low" (`StockWorkspaceTest`).

Evidence: `php artisan test` with `GEMINI_API_KEY` empty, as in CI: 1225 tests, 1222 passed, 3 skipped, 0 failed (8850 assertions). New: `MallHomeTest`, `WorkspaceShellTest`, `AdminShellTest`, three map page tests in `MallMapPageTest` and `closesAt` cases in `OpeningStatusServiceTest`. With a real Gemini key in the local `.env`, about 18 ChatbotRag tests reach the live model and fail, before and after this change. `npm run build` and `vendor/bin/pint --dirty` passed. Every mockup screen was compared with headless-Chrome screenshots of the seeded app (desktop, phone, Bangla). Manual check: `guide/TestByYourself/47_ui_refresh.md`.

Not done: the mockup's 3D isometric map. The embed is a 2D plan and the 3D viewer is a staff editor, so a customer 3D view needs its own map-service story. Page headings and tab titles of inner pages keep their current wording until `DOCS/UI_RENAMING_PLAN.md` is decided; the menus already use the plan's proposed names.

## 2026-12-03 — Ordered route stops at the same node (ISM-62)

The browser audit on a two-floor map found that the API returned all three requested legs but announced only the final destination when the first stop was at the start and the last two shared a node. The route planner now emits each stop in order, including zero-distance legs. A single already-at-destination route retains its existing message. The HTTP regression is in `RouteApiTest`, with the matching walkthrough in guide 42.

## 2026-12-03 — Walkway counts in the map editor (ISM-114)

On the two-floor Niagara package the Maps page counted the stair connection among its 93 walkways. The 3D editor reported 92 walkways and one connector. The dashboard now excludes vertical connectors. The admin feature test compares its count with horizontal walkways in the editor graph. Guide 45 covers the comparison.

## 2026-12-03 — Map service UI and functional audit (ISM-191)

The cyberpunk administrator UI and 3D editor came from local branch `feature/ISM-114-ISM-191-map-editor` (`5410db4`), with its ISM-114 editor prerequisite. All 19 published GitHub branch heads were checked. The two ISM-192 UI refs point to the Smart Mall host refresh. ISM-190 has separate map-label and routing work. The working branch is based on current main and the map-service manual is guide 48.

| Area | Evidence from this checkout |
|---|---|
| Admin screens | Signed in to an isolated service, inspected the theme on Maps, Points and paths, Closures, QR codes and API keys. At 390 px, the old layout hid QR images and the API Answer column, and the docs overflowed the viewport by 40 px. Named, keyboard-focusable table regions now scroll locally. The columns were visible, the page fit the viewport and print emulation produced a white background. |
| Authoring | Imported and published two-floor packages. In the running service, created, renamed, routed to and deleted a point, added a shop entrance, facility and QR marker, named a junction, created and edited a path, and changed and undid the direction of a graph edge. The 3D editor loaded both Niagara floors. |
| Signs and API | Created a sign, changed it to a poster and deleted it. Unpublishing hid the map from the API, republishing restored it, and revoking a key returned HTTP 401. |
| Navigation | The signed embed drew a six-step, 30.1 m route between the two Niagara floors. Closing the only staircase returned `unreachable`, and reopening restored the route. The Niagara package only has stairs. On the synthetic mall the step-free route used the Central Lift. The QR lookup returned 410 after retirement, worked after reactivation, and returned 404 for the old address after replacement. |
| AR | Opened the signed AR page and started its desktop preview. Physical Android camera alignment, drift and print measurements remain field checks in guide 46. |

Verification: 164 map-service PHP tests, 28 JavaScript tests, 27 Smart Mall gateway/page/package tests, and 66 Blender checks passed. Live write checks used disposable SQLite data. The development database received the additive node-name migration. Guide 48 generates its fixture from tracked source and uses a disposable database.

## 2026-12-06: review and regression recheck, review demonstration data (ISM-200, ISM-201, ISM-202)

Full report: [update.md](../update.md). Jira: [ISM-200](https://thevariant32.atlassian.net/browse/ISM-200) removed badge (EPIC-07), [ISM-201](https://thevariant32.atlassian.net/browse/ISM-201) regression check (EPIC-12), [ISM-202](https://thevariant32.atlassian.net/browse/ISM-202) review demo data (EPIC-16).

- **Regression verified:** the rating trend, ridge and least-squares regression, t-tests, prediction intervals and the forecast pipeline agree with an independent numpy calculation to within 2 × 10⁻¹⁰, including every figure the app produces from the seeded demo data. Simulation shows about 10% false alarms at p < 0.10 and 80% interval coverage.
- **Caution:** the mall's rating-decline flag fires for 2–5% of shops without a trend; the threshold is left for the team to decide.
- **Review demo data:** new `DemoReviewsSeeder` (run by `DatabaseSeeder`) creates every review state through the real services, from `rv.*@sim.demo.test` accounts.
- **Fixed:**
  - `DemoSalesHistorySeeder` failed to run again after a reply, report or moderation on a simulated review.
  - A review whose badge was revoked was offered a verify form that always failed; it now explains instead (`review.verification_revoked`).
- **Evidence:** 1,251 tests, 1,248 passed, 3 skipped (SQLite); map service 151 passed.
  - New tests: `RatingTrendTest`, `DemoReviewsSeederTest`, and one test each in `ReviewServiceTest` and `CustomerReviewPagesTest`.
  - Manual check: [guide 49](../guide/TestByYourself/49_review_demo_data.md). Guides 11 and 12 were corrected.
- **Not verified:** PostgreSQL (Docker not running) and a tester's sign-off of the manual guides.

## 2026-12-06 Shop profile icon sizing and map floor rows (ISM-192)

The shared Blade icon now defaults to 1.25rem in both dimensions when a caller supplies a color or spacing class. On the live Book Nook page, headless Edge measured the location, contact, opening-hours and directions icons at 20 × 20 CSS pixels at viewport widths of 390 and 1366 pixels. All five tests in `tests/Feature/Modules/MallShopDirectory/Http/ShopDetailTest.php` passed. [Manual check 05](../guide/TestByYourself/05_mall_and_shop_directory.md) covers both widths.

On the Map page, floors the published map does not draw are greyed out above the map and in the Floors list, which marks them "Not on the map yet". Without the map service, each Floors row opens that floor's shop list, and the parking level opens the parking section of the facilities page. `MallMapPageTest` covers the links and [manual check 47](../guide/TestByYourself/47_ui_refresh.md) covers both cases.

## Next implementation handoff

Select a requested vertical slice using [build order](10_BUILD_ORDER.md), resolve its relevant [open questions](CONFLICTS.md), and complete [the checklist](IMPLEMENTATION_CHECKLIST.md). No feature is automatically authorized by its presence in the catalogue.

Future entries should record date, module, requirement/task, changed files/contracts, exact checks/results, evidence, limitations and next work.

## 2026-12-03 Map editor corrections

ISM-114 gives redrawn path corners persistent codes, refuses a redraw that would discard a closure, and uses the published map as the source even after its final edit was deleted. Point and graph fields follow the selected action. A failed point edit returns to its own form with the attempted values. See manual check 45 and MapEditTest.

ISM-65 recalculates edited QR marker world heights during graph replay from the current floor elevation and the mounting height. ArDirectionsTest checks the data delivered to the AR page. See manual check 46.

ISM-185 checks annotation revisions on save. The editor reconciles edits to different signs, asks about conflicting edits to the same sign, warns on leaving with pending edits, and offers recovery of a locally retained draft. See manual check 41, AdminTest and the viewer annotation tests.

ISM-191 puts authoring and save feedback near the top of the editor, separates tool hints from camera controls, and adds phone section links to Points and paths. See manual check 48 and the browser layout regression.

ISM-114 also refuses to move either end of a physically closed segment during a redraw with the same corner count. MapEditTest checks that a one-direction closure and the reverse route survive the refused save.

The visitor map now has a searchable destination directory and switchable 2D plans and 3D floor models. The 3D view reads signed GLB assets and overlays the selected route. Guide 43 covers the visitor workflow. EmbedTest and ArDirectionsTest passed (20 tests), and visitor-map.test.mjs passed in headless Edge. A local browser check loaded Niagara City Mall, returned three directions for a checkpoint-to-shop route and displayed the first-floor model.

Map-service administrators can open raw GLB scans from local private storage on the Maps page. AdminTest covers listing, preview links, model delivery and access control. See manual check 44.

The customer map iframe now reserves 640 px of height before responsive styles load. After rebuilding the customer assets, a live check of the mall page at 1440 × 900 and 390 × 844 measured floor plans and 3D canvases of 612 × 525 and 282 × 503 CSS pixels. Guide 43 and MallMapPageTest cover the host-page regression.

## 2026-12-03: indoor look for the map service (ISM-191, D-027)

- The user asked for the map service's UI in the style of a reference image of a light indoor-map app ("You dont have to make exactly like this, just UI theme shall be this type") and chose to delete the cyberpunk theme rather than keep it as an option. Decision D-027 replaces D-026.
- **One stylesheet, `map-service/public/theme/indoor.css`, scoped to `body.indoor`:** light grey-blue background, white rounded cards with soft shadows, one blue accent, rounded fields and buttons, soft tinted badges and messages. Every page uses it: sign-in, Maps with Raw scans, Points and paths, Closures, QR codes, API keys, a raw scan page, the public API docs and the 3D editor. `cyberpunk.css` and the `'theme' => 'plain'` switch are deleted.
- **Admin shell:** a left sidebar of section tiles with outline icons (Maps, QR codes, API keys, API docs; the current one pale blue with `aria-current="page"`) and a top bar with the signed-in address and **Sign out**. Below 900 px the sidebar becomes a band of pills. Icons are one sprite, `public/theme/icons.svg`, used through the Blade component `<x-icon>`.
- **3D editor:** the scene colours come from the theme's `--map-*` tokens (`sceneColours()` in `graph-tools.js`, with fallbacks): a light scene and grid, walkways and nodes in clear colours with white outlines instead of the neon glow, labels on white rounded tags with a coloured dot, the selection in dark navy. Cores and outlines are drawn in the same transparent pass so the coloured line stays on top.
- **Embedded map:** loads the theme's tokens; white panels, a rounded destination search with a translated placeholder, directory tiles, floating floor pills, 2D/3D and zoom cards, and numbered steps. The AR directions page keeps its dark camera screen.
- Checks: `php artisan test --compact` in `map-service` passed (175 tests); `node --test` passed for `annotations`, `ar`, `graph-tools` (9, two new), `editor-layout` and `visitor-map`. The pages were looked at in headless Edge at 1440 px and 390 px, the editor with the Niagara ground floor loaded. Manual check 48 is rewritten for the new look and is self-contained (raw scan and embed link included); guide 45's colour words were updated.

## 2026-12-03: a bigger map frame, the plan first on phones and zooming at the pointer (ISM-64)

After the ISM-192 and ISM-191 merges the visitor map was hard to use. At desktop width the Map page was one column with the map far below the fold, because `public/build` predated ISM-192's layout classes (`npm run build` fixes it; it is generated and not in git). At 390 px the frame was 440 px tall and the embed stacked its title bar, Directory, From, To and **Show route** above the plan, so a visitor saw a form and no map; this also failed manual check 43's 560 px minimum.

- **Map page frame:** at least 560 px on phones (75% of the screen, up to 760 px) and, from 640 px wide, the window height below the site header (at least 640 px, up to 1100 px; about 790 px at 1440 × 900).
- **Embed on phones:** the route summary, the plan and its **+**, **−** and **Fit** buttons come first and fit the frame; the directory and the route form follow below.
- **Zoom:** still 3 m to 2 km across, but the place under the pointer now stays under it: positions come from the plan's screen transform, so wheel zoom and dragging are exact even when the plan is letterboxed. Pinch zooms around the fingers and follows their midpoint (it used to zoom around the centre of the plan). Double click and double tap zoom in about twice at that spot.
- Checks: `MallMapPageTest` asserts both frame minimums; `visitor-map.test.mjs` gains a phone layout test and a zoom test (wheel, double click, double tap, pinch, limits), both shown to fail on the previous embed. Map tests in the main app (30), `map-service` PHP tests (176) and its five JS test files passed. Manual check 43 covers the sizes and every way of zooming.

## 2026-12-04: shops on the map, follow-up: one shop editor per map, each mall's own key, several main doors, Bangla hours (ISM-197, D-032)

- **What the user asked** (review of the first ISM-197 commit): Bangla for the new screen text; holidays left to the mall administrator, who closes the shop for the day; one list of shops per map that its entrances link to, edited by one mall and only viewed by the others; a key per mall, some only viewing; a shop with two main doors reached by whichever is nearer, worked out when the route is asked for; plain message boxes instead of the coloured left stripe; and the work still open.
- **Map service:** `mall_maps.shop_editor_mall_id` (the migration gives a map that already holds shops to their mall; a new version keeps it). The first mall to change a map's shop list becomes its editor. Every other key granted the map reads the list and gets 403 `not_editor` for a change; the check and the change share a transaction, so a refused change takes nothing. The `other_mall` refusal is gone: the editor attaches its own mall's shops and assigns, clears and detaches any shop of the list. **Set shop editor** on the Maps page hands the list to another mall or frees it, and the map's row says which mall edits it. A shop may have several main doors, and `shop:` and `unit:` routes go to the nearest; a unit with no shop keeps one main door. A 403 for a missing ability carries `reason: missing_ability`. Messages, errors, selected rows and hints lost their coloured left stripe (`indoor.css` v5, `embed.css` v9).
- **Smart Mall app:** `MAP_SERVICE_KEYS=mall-id=key,…` replaces `MAP_SERVICE_SYNC_KEYS`. Each mall uses its own key for its map page, its QR pages and its shop sync (`MapServiceGateway::forMall`); a mall without one views with `MAP_SERVICE_KEY` and sends nothing. A view-only key's `missing_ability` answer ends the sync job without a failure. `maps:shops list` says which mall edits the map. `lang/bn.json` gains 65 strings: the hours form, its refusals and answers, the rest of the profile page and the schedule words. Holidays need no new feature: a weekly day off is a day without hours, and a closure on one date is **Suspend** then **Reactivate** on the mall's shop list (D-032, MallShopDirectory README).
- Checks: main app `php artisan test --compact` passed (1303 passed, 3 PostgreSQL-only skips), with `ShopSyncTest` (per-mall keys, a view-only key, the editor line of `maps:shops`), `MallMapPageTest` (a mall's own key) and `ShopProfileTest` (the hours form in Bangla). `map-service` passed (299), with `ShopSyncApiTest` (editor, viewers, handover, refusals that take nothing, the migration's backfill) and `ShopEntranceEditorTest` (several main doors, the nearest door from three starts, the unit rule kept, the editor copied to a new version). All eleven JS test files passed (75). Pint passed, the docs validator passed. Manual check 54 is rewritten for the new rules (several main doors, Bangla, a suspended day, handing the list over, a view-only key).

## 2026-12-04: shops on the map: directory sync and entrance assignment (ISM-197, D-032)

- **What the user asked:** link the Smart Mall app's shops to the map service's entrances without matching names or unit codes: the Smart Mall app owns the shop id, name, codes and hours, the map service owns where each entrance is and which shop it belongs to; an API to attach, update, assign, clear and detach; a Shop selector in the 3D editor; a `shops:sync` key ability; sync that is queued, retried and safe against old or repeated updates; the same five kinds of hours in both apps. Chosen: several intervals per day for split hours, and a shop with no hours counts as closed.
- **Map service:** `api_keys.mall_id` and the `shops:sync` ability (API keys page and `api-key:create`); tables `map_shops`, `map_shop_attachments` and `map_entrance_shops` (an entrance linked to a shop by its node code, so links survive graph rebuilds); shop entrances may have no unit code. `/api/v1/maps/{map}/shops` lists, attaches (`PUT`, 201 then 200) and detaches (409 `still_assigned`), `PATCH /api/v1/shops/{shop}` updates every attached map with version checks (`updated`, `unchanged`, `stale`), and an entrance's shop is assigned or cleared. The editor's shop-entrance panel picks from the map's attached shops (searchable) or **Unassigned** and shows "unit G-07 (not linked)" for old entrances. Visitors route to `shop:<id>`; a linked entrance is named after its shop and opens and closes by the shop's hours. Schedules accept up to four intervals a day.
- **Smart Mall app:** `shops.opening_schedule` (one schedule in the shared format; saved weekly hours converted by the migration, `shop_opening_hours` kept unread) and `shops.directory_version`. The owner's profile page has a new hours form for the five kinds (closed, always, one time, every day, weekly, each day its own), with up to four intervals. Shop pages, the mall home, the map page and the assistant read the new schedule. A name, unit, hours or status change raises the version and, after the commit, `ShopDirectoryChanged` is sent to the map service by the queued `SyncShopToMapService` listener (6 tries) with the mall's key from `MAP_SERVICE_SYNC_KEYS`. `php artisan maps:shops attach|detach|list` attaches shops to a map.
- Checks: main app `php artisan test --compact` passed (1301 passed, 3 PostgreSQL-only skips), with new `ShopScheduleTest` (33 with the shared fixture), `ShopDirectoryVersionTest` (6), `OpeningScheduleMigrationTest`, `ShopSyncTest` (7) and a rewritten `ShopProfileTest`. `map-service` passed (297), with new `ShopSyncApiTest` (10), `ShopEntranceEditorTest` (9) and `ScheduleContractTest`. All eleven JS test files passed (75). Pint passed, the docs validator passed. Manual check 54 is new; guide 20 uses the new hours form.

## 2026-12-04: hide and opening hours of signs, advertisements, doors and facilities (map service)

- **What the user asked:** opening and end times for every advertisement (one time, every day, weekly, or per day of the week, plus always on) and a hide option, and the same for shop doors, entrances and facilities such as the prayer room. Chosen: five schedule types; **Hide** and **Show as closed** as two separate options; per-door schedules in the map service for now (syncing the main app's `shop_opening_hours` is left for later); one time zone per mall.
- **Data:** `annotations.hidden`, `when_closed` (`hide` or `show_closed`) and `schedule` (JSON, null = always on); a new `map_node_settings` table by node code (kept through rebuilds, copied to new map versions like node names); `mall_maps.timezone` (empty: `MAP_TIMEZONE`, default `Asia/Dhaka`), set with **Set time zone** on the Maps page for every map of the mall. The rules live in `App\Services\Availability` and, for the editor, `public/viewer/schedule.js`.
- **Visitors and apps:** the annotation list shows only what visitors see now (`all=1` for everything) and each annotation gains `availability`; hidden doors, facilities and points (or closed ones hidden when closed) leave `places` and the embedded map, and routes to them answer 422 `reason: closed`; ones shown as closed stay with `open_now: false` and are marked "Closed" in the embedded map.
- **Editor:** a **Visitors see it** block in the sign panel (saved with the signs) and in the panel of doors, facilities and points (**Save visibility**), with a live "Open now / Closed now" line in the mall's time zone; faint signs and greyed rows for what visitors do not see; hover cards say it. The title **ISM Map Viewer** now links to the maps list and a back arrow returns to the page before (it replaces the "← Back to maps" text link).
- Checks: `php artisan test --compact` in `map-service` (new `AvailabilityTest`, `VisibilityTest`); `node --test` for `schedule` (new), `annotations`, `graph-tools`, `edit-list`, `view-gizmo` and `visitor-map`. Manual check 49 is new and self-contained; guide 41 describes the new back controls.

## 2026-12-04: QR codes per map: checked signs, colours, names, print and download (ISM-196, D-031)

- **What the user asked:** QR codes under their map; a new or repositioned code marked new or moved until an admin marks it checked, with mark all checked; a default QR background colour for the mall and optional per-code overrides, with the QR target and scan unchanged; a QR detail page with print and download; renaming synced to the map label.
- **Built:** migrations add `checkpoints.qr_background`, `checked_at` and `checked_pose` and a `mall_settings` table (`mall_ref` unique, `qr_background`). Existing codes start **new** (never checked) and white. `CheckpointRegistry` gains the code's pose, its placement (new; moved when another floor, more than 5 cm or 2° from where it was checked; checked), Mark checked, colours (own, else the mall's, else white) and each code's name in a map (its node name, else the package's or point's label). **New address** makes a code new again. A rule refuses colours with less than 10:1 contrast against the black squares. The QR codes page gains **Checked signs** (**Mark all checked** for working codes that are new or moved), **Background colour** for the mall, and per row **Open**, **Print**, **SVG**, **PNG**, **Mark checked**. New page `/admin/maps/{id}/qr-codes/{code}`: the code as large as the page, **Print sign at real size**, **Download SVG** (real size) and **PNG**, **Name**, its own colour (tried before saving), Retire, Reactivate, New address. Renaming names the code's node (`NodeCatalog::rename`), so the 3D editor shows it; renaming a QR node of a mall's published map, on the page or in the editor, renames its scan label at once, and publishing uses the names. `/places` and the embedded map's QR list give the names too. New shared `public/theme/qr.js` draws codes, signs and downloads; the editor's QR rows say new, moved or checked and **Page** opens the code's page.
- Checks: new `QrCodePageTest` (11 tests); `EditorListsTest` now expects the code's page; new `qr.test.mjs` (5); `map-lists.test.mjs` gains placement (4). `php artisan test --compact` in `map-service` passed (251), all eleven JS test files passed, Pint passed. Driven in headless Edge on a copy of the local database: drawing, Mark checked, the mall colour (dark refused in the field), a code's own colour with preview, SVG (21.9 cm with its margin, 18 cm black square) and PNG (about 2000 px) downloads, printing one sign, renaming (heading, sign, editor list), no console errors. Manual check 53 is new; guide 52 follows the new **Page** link.

## 2026-12-04: QR codes, closures, hidden items and Raw map in the 3D editor (ISM-195)

- **What the user asked:** in the 3D editor of a map, view its QR codes, a Raw map button, closures, a check that **Signs and advertisements** shows everything, a hidden catalogue in **Map points and edits**, searchable hidden lists wherever needed, and View options "show hidden also" and "show only hidden" (hidden nodes, ads, shops, facilities and others).
- **Built:** the QR codes page and the Closures page answer JSON to the editor (`Accept: application/json`) and closing answers JSON (a pair that is no walkway: 422 for the editor, the same error under the field on the page). The editor gains **QR codes** and **Closures** sections (searchable; a row goes to the code or walkway; Close… with an optional reason and Reopen, also in the walkway's form), **Hidden from visitors** in Map points and edits (hidden, or outside their hours and hidden then; searchable; **Show**), **Show hidden items too** and **Show only hidden items** in View, **Raw map** above the map, and a **Hidden** filter in the sign list (whose **All** already listed hidden signs; `VisibilityTest` covers the editor receiving them). New plain modules `public/viewer/hidden.js` and `map-lists.js`; graph node dots have their own layer so single nodes can be left out; the editor re-checks opening hours every minute.
- Checks: new `EditorListsTest` (6 tests); new `hidden.test.mjs` (5) and `map-lists.test.mjs` (3); `annotations.test.mjs` gains the Hidden filter (15). `php artisan test --compact` in `map-service` passed (240) and all ten JS test files passed. Driven in headless Edge on a copy of the local database: QR codes, Raw map, hiding a door, hours and a sign, both view options, Show, closing and reopening a walkway, no console errors. Manual check 52 is new.

## 2026-12-04: API keys for chosen maps (ISM-194, D-030)

- **What the user asked:** a map can have several API keys; each key shows the mall it was given to (editable with a pencil), its status, its maps with a link to open them, revoke and re-publish, check boxes for `maps:read` (on by default), `annotations:write` and `graph:write`, the expiry with **Extend**, and the current options; clicking the key copies it; the create form asks for the map, the mall name, the abilities, the expiry and the embedding sites. Chosen: several maps per key; every key granted a map uses the same map.
- **Built:** `api_key_map` grants and `api_keys.reissued_from_id`; `ApiKey::allows()` checked by `AuthenticateApiKey` (by map id, before binding), the mall, QR code and embed link controllers and `EmbedService::session`; `MapPublisher` gives a mall's keys its new published map; the API keys page with maps, rename, abilities, extend, revoke, re-issue and click-to-copy; the Maps page lists the malls given each published map; `api-key:create --map`. "Re-publish" is **Re-issue**: a new key with the same settings, because a stored hash cannot give the old key back and a revoked key must stay refused.
- **Unchanged for existing installs:** keys from before have no grants and still reach every map, so the Smart Mall app keeps working until its key's maps are chosen.
- Checks: new `ApiKeyGrantTest` (14 tests); `AdminTest` and `EmbedTest` give their keys a map. Manual check 51 is new; guide 41 creates its key for the map.

## 2026-12-04: Maps page, .glb import, map QR codes and closures (ISM-193, D-029)

- **What the user asked:** on the map service's Maps page, hide **Points and paths**, import a `.glb` chosen in the file picker (name from the file name, editable, unique; no mall or publish fields), drop the Raw scans card, search the imported maps, move QR codes under their map, and closures per map listing every walkway's start and end. Plan and progress: `map-service/MAP_ADMIN_PLAN.md` (stories ISM-193 to ISM-196 under ISM-184).
- **Built:** `GlbImporter` (a one-floor package around the file, imported by `PackageImporter`), `PATCH /admin/maps/{map}/name`, `?q=` search with live filtering (`public/theme/admin.js`), `/admin/maps/{map}/qr-codes` with `CheckpointRegistry::ensureFor`, `EdgeStatusService::walkways` on the Closures page. The sidebar has three sections. Local PHP upload limits were raised to 64 MB (`upload_max_filesize`, `post_max_size`).
- Checks: new `MapAdminTest` (11 tests); `AdminTest`, `AdminThemeTest`, `CheckpointTest` and `ArDirectionsTest` follow the new pages. Manual check 50 is new; guides 41, 42, 43, 44, 45, 46, 48 and 49 no longer send testers to the removed button, card or page.

## 2026-12-04: ember colours for the map service (ISM-191, D-028)

- **What the user asked:** the colour feel of a screenshot of another web app (near-black, orange glows and accents) for the map service: "keeping everything same … dont change any elemnt, or align ment … just work on color and grading". Scope chosen: the map service only, not the Smart Mall app.
- **Only colours changed:** the `:root` tokens and the colour values of `map-service/public/theme/indoor.css`, the visitor map's `public/embed/embed.css`, and `public/embed/floor-scene.js`, which now takes the raw scan's and the visitor 3D view's background and route colour from `--map-scene` and `--map-walk`. The layouts ask for `color-scheme: dark` and load the stylesheets as new versions. No element, size or alignment changed.
- **Look (D-028):** a near-black warm page lit by orange and red glows, dark see-through cards, warm white text, one orange accent and orange gradients on the brand square, the primary buttons and the current section. The editor's scene is near-black, with orange walkways and junctions, yellow facilities, green doors, light blue QR codes, violet lifts, pink-violet points and a white selection. The embedded map's floor plan is graded dark by a CSS filter, and its route is orange with a glow.
- **Unchanged:** QR codes and printed signs stay black on white, the AR page and the Smart Mall app keep their looks. The editor's label tags, hover card and view gizmo stay white plates with dark text. The editor's `viewer/index.html` still loads `indoor.css?v=1`, so a browser may need Ctrl+F5 once.
- Checks: `AdminThemeTest` gains two tests: WCAG contrast of the colour tokens, and dark browser controls with QR codes still black on white. Both fail on the light theme. On the branch, `php artisan test --compact` in `map-service` passed (177 tests); `node --test` passed for `graph-tools` (9), `visitor-map` (3), `editor-layout` (1), `annotations` (11) and `ar` (13). Viewed in headless Edge: sign-in, Maps, QR codes, Points and paths, API docs, a raw scan, the 3D editor and the embedded map with a route. Manual check 48 is rewritten for the new colours; 41, 43, 44 and 45 name the new map colours.

## 2026-12-04 · AccountsAccess overview layout

The customer account page aligns profile details with a dedicated **Edit profile** action and groups links under **Shopping**, **Account settings**, and **Mall services**. At phone widths the cards stack and profile values can wrap. The account controller tests passed (43 tests). A signed-in Edge check at widths from 320 to 1440 CSS pixels confirmed the layout, link count, and profile link destination. Manual check 02 covers the customer workflow.

## 2026-12-07 · End-to-end visitor map workflow from raw GLB to 2D/3D, routes, and Android WebXR AR

- **Per-floor 2D plans on raw GLB import (`GlbPlanRenderer`, `GlbImporter`):** Every raw `.glb` upload now renders one ceiling-free top-down 2D plan PNG per detected floor (`floors/{CODE}_plan.png`) using the shared `ism-mall-local-v1` `plan_transform` (floor polygons in `#F4F1EA`, horizontal wall slices below the upper-floor cut in `#3A3F47`, downward-facing ceilings omitted). Benchmark on the 21.4 MB, 333,965-triangle `Lsh45` scan: 0.27 s detection + 0.59 s 2D plan rendering for both `G` and `F1`, 84 MB peak memory. Authored Blender packages retain their own declared floors and plans unchanged.
- **Multi-floor connectors in the map editor (`add_connector`):** Added `add_connector` (`stairs`, `elevator`, `escalator`) to `MapGraphEdit`, `MapEditService`, `GraphController`, `end-points.blade.php`, and the 3D editor (`viewer.js`), enabling administrators to link landing nodes on two different floors with undo and rebuild persistence while keeping `connect` strictly same-floor.
- **Visitor 2D/3D/route/AR continuity (`embed.js`, `EmbedService`, `MallMapController`, `ar.js`, `CodeScanner`):** Added clear unavailable-directions messaging on zero-walkway maps while keeping 2D/3D floor switching and zoom active; restricted **View in AR** to active, matching computed routes; added `shop:` and `facility-id:` support across `MallMapController`, `EmbedService::assertPlaceSyntax()`, and `ar.js::placeLabel()`; added explicit camera-permission-denied guidance, `pagehide` XR session release, and `CodeScanner.dispose()`.
- **Checks:** `map-service` PHPUnit (`GlbPlanRendererTest`, `GlbStoreyImportTest`, `MultiFloorWorkflowTest`, `GraphEditTest`, `EmbedTest`, `ArDirectionsTest`, `FloorEditTest`), `map-service` Node/Chromium tests (`visitor-map.test.mjs`, `ar.test.mjs`), Smart Mall `MallMapPageTest`, and `DOCS/maintenance/validate_docs.py` verified; manual guide [57](../guide/TestByYourself/57_visitor_map_glb_to_android_ar.md) added. Real Android ARCore hardware alignment/drift checks remain pending on-site device testing (`adb devices` check recorded in final handoff).

## 2026-12-07: review verification keys from every sale, with copy and QR code (D-035)

The user asked, in a pasted workflow, for a review verification key whenever a buyer purchases and whenever the seller records a sale. Stock should go down with validation, the key should be copyable and shown as a QR code, and existing features should be checked for regressions.

- **Automatic keys:** handing over an order and recording a counter sale now issue one key per sale line (`VerificationCredentialService::issueForPurchase()`). This happens in the same transaction that records the sale, takes the stock out and issues the receipt. A tracked listing without enough stock refuses everything, including the keys. Walk-in sales get unbound keys too (the ERD allows them), and the staff are warned to hand them only to the buyer.
- **Buyer copy:** for a sale with a named buyer, `verification_tokens.buyer_secret` (new migration) keeps the key encrypted with the application key, so the buyer can open it from **Your purchases**. It is cleared when the key is used or revoked, or when the sale is voided or refunded. Lookup stays by digest.
- **Staff screens:** the sale form shows the stock on hand and caps tracked quantities. New keys are shown once on the sale page. Each line then shows the key's state (ready, used, revoked, expired, sale voided or refunded) with **New key**, or **Issue key** for older lines without one. The route `workspace.sales.review-code` became `workspace.sales.review-key`. `SaleService::record()` now returns `DTOs\RecordedSaleData` (the sale and its keys).
- **Sharing:** every shown key has **Copy** (clipboard API, with select-and-copy as a fallback) and a QR code drawn on the server by `App\Core\Services\QrCodeGenerator` (no package or outside service). The QR code opens the product's review page with `#review-key=<key>`; that page fills in the key fields and keeps the key for the browser tab across signing in.
- **Wording:** the screens and messages say "review verification key" / "review key" instead of "purchase code" and "review code"; Bangla strings were renamed and added.
- **Checks:** baseline before the change was 1252 tests with one failure (see below). After the change, `php artisan test --compact` passed 1269 tests with 1266 passing and 3 skipped. New tests are `QrCodeGeneratorTest`, `ReviewKeyLifecycleTest` and new cases in `SaleAndReceiptTest`, `OrderServiceTest` and `OrderWorkflowTest`; `ReturnTest` was adapted to the new return type. The QR encoder was also cross-checked outside the suite: 540 codes covering versions 1 to 20 and all 8 masks decoded with jsQR, and 480 forced-mask matrices were bit-identical to qrcode-generator 1.4.4. A browser check against a throwaway SQLite demo database covered the flow end to end: keys shown once, **Copy** filled the clipboard, both on-screen QR codes decoded from a screenshot to the review link, the link filled the form and removed itself from the address bar, the review was verified, the key became "Used for a review", and a key opened while signed out filled in after signing in. Manual check 60 is new; 09, 10, 22 and 49 were updated.
- **Regression found:** `DemoReviewsSeederTest::test_the_demo_reviews_are_counted_as_simulated_and_keep_the_trend_stories` (uncommitted work on this branch) failed in the baseline. On some calendar days the sales-history seeder's random Phone Fix ratings form a significant decline, for example a frozen 2026-12-06 20:30 UTC or 2026-12-13, so asserting `['Cafe Brew']` was date-dependent. The review demonstrations neither add nor hide a decline on those dates. The test was changed during this session, outside this work, to compare the declines with and without the review demonstrations; it now passes.
- **Not changed:** orders still do not reserve stock between placing and handover; availability is checked at both ends.

## 2026-12-07: unfinished work left in the main folder, checked and completed (ISM-65, ISM-198)

Changes in the main folder that no session had committed were checked, finished and committed. The AR overlay and the companion shop sign came from another AI tool; the ads-and-signs page changes had no recorded author.

- **AR overlay (ISM-65):** the AR page opens on the camera with the floor lane, a fixed destination pin, turn and off-route cues, a corner mini-map, voice guidance and boards for the visible ads and shop signs of the current floor; **⚡ Live 6-DoF AR** starts WebXR tracking (`xr-renderer.js`). `EmbedController::data()` returns `annotations`: placed ads and signs that are visible now, never on a hidden floor, and without unlinked shop signs when the map hides unlinked items. Tests: `ArDirectionsTest`, `HiddenFloorAndViewerLaunchTest`, `ar.test.mjs`, `ar-camera.test.mjs`. Guide 46's summary was rewritten in plain words.
- **Companion shop sign (ISM-198):** a new shop entrance in the 3D editor can add a shop sign over its door (**Also create a shop sign**, height 0.5–5 m, default 2.4 m). The sign is built by `annotations.js` `doorShopSign()` (new, tested in `annotations.test.mjs`) and is an ordinary sign afterwards. Guide 45, steps 5.18–5.20. Since 2026-12-09 an **edited** shop entrance offers the same box (a door saved without a sign can get one later), and the form names any shop sign already within 1.5 m of the door on its floor (`signsAtDoor()`, tested in `annotations.test.mjs`) so a second sign is not added by mistake.
- **Points join the walkway there is now (2026-12-09, D-022 changed):** `MapEditService` places a point's node in edit order but joins it to a walkway only after the later paths and graph changes (`joinWaitingPoints()`); a point that paths already join to its floor's main walkway network (`WalkwayNetwork`, the largest group of the floor's nodes) gets no link of its own, and a point made before a path within 6 m joins that path. `createPath()` now rebuilds the graph. Seen on map Cse321: three doors placed before the paths had no link, and two later points kept links that duplicated a drawn path. Tests in `MapEditTest.php` (`test_a_point_made_before_a_path_joins_that_path_when_it_is_drawn`, `test_a_point_that_a_path_reaches_loses_its_own_link_to_another_walkway`, `test_a_path_between_two_points_only_keeps_them_joined_to_the_walkways`, `test_a_graph_change_on_a_points_link_still_applies_after_a_rebuild`); guide 45, steps 3.5–3.6. Existing maps change at their next edit or `map:rebuild-graph`.
- **A map takes its mall from its key (2026-12-09, D-041):** migration `2026_12_09_060102_add_mall_ref_to_api_keys_table` (`api_keys.mall_ref`, applied to local `ism_map`; Neon is off and not migrated). `MapPublisher::learnMallOfKey()` / `linkMapsOfKey()`, called by `GET /api/v1/key?mall_ref=` (answer gains `mall_ref` and `linked_maps`) and by `ApiKeyIssuer` whenever a key's maps change. Maps page: **Mall** is a list of known malls instead of a typed slug. Tests: `map-service/tests/Feature/KeyMallLinkTest.php` (5), `MapAdminTest`, `AdminTest` and `tests/js/maps-table.test.mjs` updated for the list; guide 55 step 7. The main app is unchanged.
- **Delete an API key (2026-12-09, ISM-194):** a revoked or expired key has a red **Delete** next to **Re-issue** on <http://127.0.0.1:8100/admin/api-keys> (`DELETE /admin/api-keys/{key}`, `ApiKeyIssuer::delete()`); its map grants go with it, a key re-issued from it forgets what it replaced, and its maps stay. An active key is refused ("revoke it first, then delete it"). Test `test_a_revoked_or_expired_key_can_be_deleted_but_an_active_one_cannot` in `ApiKeyGrantTest.php`; guide 51 section 6.
- **Ads and signs in the Smart Mall app (ISM-198):** a **Show / Hide** link on each row, the **Shown** column always shows the schedule beside a **Visible** or **Hidden** badge, and saving sends the change to the map service at once even when no queue worker runs (the queued job stays as the retry when the map service is down). Saving nothing new says so. `MapDisplayAdminTest` now also covers the message for nothing new, and that **Show / Hide** is refused on a removed display, on another mall's display and for other malls' administrators. Guide 58, steps 4.1, 4.4 and 5.1–5.4, plus a refusal row.
- **Restored:** `DOCS/references/erd/README.md` had been deleted and its text written over `DOCS/references/functional/README.md`; both are back as committed.
- **Not done here:** branch `feature/ISM-190-osm-demo-mall` (OpenStreetMap shop import, 5 commits from 2026-11-26) is still not merged; it conflicts with main in 11 files. Real-phone AR checks (guide 46 part B) still need someone on site.


## 2026-12-07: AR page in an app's built-in browser (ISM-65)

Links opened inside Instagram, Facebook, Messenger, WhatsApp, TikTok, Snapchat or LINE, or any other Android WebView, load in the app's own browser, which often refuses the camera and WebXR. The AR page now recognises them from the user agent (`ar-math.js` `inAppBrowser()`). There it does not start the camera on its own, says which app it is in, and offers **Open in Chrome**: an Android intent link to the same AR page in Chrome, falling back to the page itself (`chromeIntentUrl()`). **Enable camera** still lets the visitor try, and the steps work without the camera. Chrome, Chrome Custom Tabs and Samsung Internet are treated as real browsers. QR line-up stays in the page's own code (`BarcodeDetector` and the code's corners), because WebXR offers no image tracking. Tests: `ar.test.mjs` (user agents and the intent link), `ar-camera.test.mjs` (Instagram's browser and Chrome), `ArDirectionsTest`. Guide 46: A3 on a computer with a custom user agent, B5 on the phone, and a refusal row.

## 2026-12-07: AR lines up on any QR code the camera sees (ISM-65)

The user asked that, while the AR camera is on, any QR code it sees is read and the view lined up with it.

- **Camera and compass mode:** the camera picture is searched for QR codes every 0.85 s, as before. A code of this map now lines the view up, not only changes the start. The visitor stands in front of the code looking at it, so the compass is turned to the code's facing plus 180°, corrected for where the code sits in the picture (`ar-math.js` `headingFacingCode()`, `codeCentreX()`; 48° across a portrait picture, 63° across a landscape one). The floor becomes the code's floor and the route starts at the code. Seeing the current start again restarts the guidance from the first step. A QR code that is not on this map says "This QR code is not on this map." once.
- **Live 6-DoF mode:** QR codes were read only while lining up and at floor changes. They are now also read about once a second while guiding (`GUIDING_SCAN_MS`), and a code of the map re-anchors the view with its measured pose, without the blank line-up screen.
- **Both modes:** after lining up on a code, the same code is not used again for 6 s (`QR_REALIGN_MS`), so standing in front of it does not make the view jump.
- **Tests:** `ar.test.mjs` (the heading from a code in the picture), and `ar-camera.test.mjs` (the camera watcher lining up on G-C05, the 6 s pause, the correction at the edge of the picture, back at G-L22, a foreign code reported once, and 6-DoF re-anchoring while guiding with its pause). Guide 46: B6.

## 2026-12-07: map edits save quickly on a far database (ISM-114)

Moving a QR code in the 3D editor did nothing on the map service connected to Neon. Each save rebuilds the map's graph, and the rebuild wrote one row per query: about 450 queries for a QR move on a 77-node map. At about 0.2 s per query to Neon this took longer than PHP's 30 second limit ("Maximum execution time of 30 seconds exceeded" in the map service log), and the transaction rolled back. `MapEditService` now applies points and paths to the graph in memory (`startWork()` / `finishWork()`) and writes their nodes, edges and anchors together, one insert per table. Ids come from the table sequence in blocks on PostgreSQL, and from after the highest id on SQLite. Points and paths are updated with one statement. A graph change still reads and writes the tables, so pending rows are written before it. The same QR move now takes 68 queries. The graph comes out identical: a map with points, paths, doors, a facility, a QR code and graph changes was dumped with the old and new code, on SQLite and on a throwaway local PostgreSQL database. Test: `MapEditTest::test_moving_a_qr_code_on_a_busy_map_writes_the_graph_in_few_queries`; the whole map service suite passes (405 tests). Guide 45: step 21 and a line under "If something looks wrong".

A moved QR code also kept losing its printed size: every save set it back to 18 cm, while G-L22 on Lsh455 is printed at 10 cm, and the AR page measures distance by that size. A move now keeps the size the code has (`MapEditTest::test_moving_a_qr_code_keeps_the_size_it_was_printed_at`; guide 45 step 21).

On request, the QR code G-L22 of Lsh455 (Neon) was moved to the shop-front wall 1.2 m west of the Busy Kids (G-08) door, at (17.136, 4.312), facing the corridor at 108.2°, 1 m high. It is still 10 cm wide and was renamed "Beside Busy Kids entrance". The save took 87 queries and 16.6 s; before this fix it timed out and rolled back. Routes from it to G-08, G-05 and G-01 were checked.

## 2026-12-07: map service works on a local copy of its Neon database (ISM-203)

The user asked to put the map data in the local PostgreSQL and keep both the local and the online copy. The map service's Neon database was copied into a new local database `ism_map` on the project's Docker PostgreSQL: all 37 tables have the same row counts on both sides (300 nodes, 665 edges, 45 points, 11 QR anchors). `map-service/.env` now uses it; the Neon `DB_URL` line is kept, commented out, and the old `.env` is saved in `%USERPROFILE%\ism-db-backups`. Neon stays the online copy and was only read. `tools/database/copy-database.ps1` gained `-App MapService` (reads `map-service/.env`, creates the local database if missing). Its four copy commands are now built with `-f`: Windows PowerShell 5.1 refused to parse the old backtick-quoted line for LocalToNeon, so the script did not run at all. NeonToLocal was run for the map service; LocalToNeon was not, since it overwrites Neon. README "The shared Neon databases" step 3.

## 2026-12-09: AR live tracking and the compass work together (ISM-204)

The user asked to use both AR methods together. Live 6-DoF mode now uses the compass and the camera's own tracking beside the QR code (`map-service/public/ar/ar-math.js`, `ar.js`):

- **A code's real distance.** A code's facing comes out right whatever its printed size, but its distance follows the width on the map, so a code printed at half size was placed twice as far away. The page now measures the distance itself: from a hit test on the wall the code hangs on (`scaleFromWall`, the session already asked for `hit-test`), or from the camera's tracked movement between sightings (`scaleFromMotion`, least squares over one scale). Two wall readings win, then movement, then a scale measured earlier for the same code, then the width on the map. A code that looks more than a fifth off its width on the map is reported once ("G-C02 looks about 9 cm wide, but the map says 18 cm."). In a test, a sign 10 m from a half-size code moved from 2 m off to under 1 cm.
- **A rough start by the compass.** The map has no north, so each QR line-up (in either mode) stores on the phone how the compass sits against the map (`localStorage` `ism-ar-compass:<map id>`, the newest 8 readings, used when younger than 60 days and within 30° of each other). The next live session lines up roughly by it after about a second, before any code is seen, at the start of the route's current floor; the next QR code replaces it. **🧭 Align** still asks for a code. Camera and compass mode starts from the learned turn too, instead of assuming the visitor faces along the route.
- **A drift watch.** After a QR line-up the gap between the tracked heading and the compass should stay the same; when it stays more than 20° off for 4 seconds the page says "The arrows may have drifted. Point the camera at the next QR code." (at most every 30 seconds).

Tests: `tests/js/ar.test.mjs` (27, 7 new) and `tests/js/ar-camera.test.mjs` (8, 1 new, in headless Chrome or Edge). Manual check: guide 46 B7 and two refusals; it needs an ARCore phone and has not been run yet. Whether Chrome sends compass readings during an immersive WebXR session differs by phone; without them live mode waits for a QR code as before.

Tried on a Samsung Galaxy S10 Lite (Android 13, Chrome 158, ARCore 1.57) at the printed G-L22: compass readings keep coming during the WebXR session (about 44 a second) and three line-ups learned turns within 5° of each other. Two faults were found and fixed. Chrome sends no compass reading while the phone does not turn, so a still phone now keeps its last reading (in live mode only while tracking shows it has not turned more than 3°). And live mode drew no lane or arrows and never moved the step card on its own: since the first AR commit `ar.js` called `M.locateOnRoute`, which `ar-math.js` never had (it is `M.locate`), so every live frame stopped with a TypeError. A new test checks that every `M.…` the AR scripts call exists.

On the same phone the step card jumped to "Arrive at Pharma Care" a metre after the start: the page showed the step coming up (`nextStep`) as the current one and never went back. It now shows the step being walked (`currentStep`: the next one from 2 m before it starts), follows the position both ways after a new line-up, and changes only when the position moves into another step, so Next and Prev still work in between. Checked on the phone: lined up at G-L22 0.7 m from the code, "Walk 9 m · Step 2 of 3".

In camera mode the lane then pointed out over the corridor's balcony railing, about 50° wrong: the view turned by the compass, which read 50° differently a few metres apart (steel railing, reinforced concrete). The view now turns by the gyroscope readings Chrome also sends (`deviceorientation`, no north, not pulled by steel), lined up by a QR code or Align; the compass (`deviceorientationabsolute`) only gives the rough start, learns its turn and watches for drift. A phone that sends only compass readings works as before. On the phone both kinds arrive (about 45 a second each).

In camera mode the lane to Lift A then bent left into the corridor wall about 3 m ahead. Camera mode knows the visitor's place only from counted strides, yet it drew the whole route on the floor from that guess, so each later corridor was drawn off by the error. Also, when the step card moved on 2 m before a turn, the counted distance restarted at the turn, so the visitor jumped 2 m forward. Camera mode now draws the lane only to the next turn and 1.5 m past it (`laneLimit`), keeps the counted place when the card moves (the distance from the step's start can be below zero), and live 6-DoF mode still draws the whole floor. Tests: `ar.test.mjs` (30) and `ar-camera.test.mjs` (11). Manual check: guide 46 B8.

## 2026-12-09: the 3D editor's two side panels and zoom at the pointer (ISM-195, D-036)

The single editor sidebar is now two panels (`map-service/public/viewer/index.html`, `sidebar.js`): **Map and tools** on the left and the **Inspector** on the right (the selection, then this map's signs and QR codes, apart from the records the Smart Mall app sends). Each scrolls, resizes and hides on its own; on a phone they are the **Tools** and **Inspector** drawers, one open at a time, smaller while a tool is on. The edit form always opens in the Inspector; the row it came from is outlined.

Zooming follows the pointer (`public/viewer/camera-nav.js`, `viewer.js`): the wheel, a trackpad pinch and a two-finger pinch keep the spot under the pointer or between the fingers in place; a double-click, double-tap or Alt+click turns the view around a spot. The view no longer zooms at the centre while the pointer is near an edge. A double-click while drawing a path now adds one corner, not two.

Checked in headless Chrome against the reference map (read only): a doorway near the right edge with both panels open drifted at most 0.22 px over nine wheel steps in and out; at the left edge with the left panel hidden, 0 px. A staircase landing on G and on F1 (G hidden) was focused exactly (0 m), orbit and pan kept the distance, and Fit returned exactly. Placing a point and picking a label gave the same result before and after a panel was hidden. In phone emulation (390 × 844, touch; not a physical phone), a pinch around an off-centre door held it at 0 px, a tap selected without opening a drawer, and the Inspector then kept the selection and unsaved text. On a throw-away map (SQLite, port 8101): inspecting a QR code, drawing a path, connecting a landing on another floor and placing then inspecting a shop sign each sent exactly one write. Tests: `tests/js/camera-nav.test.mjs` (new), `tests/js/editor-layout.test.mjs` (rewritten for the panels and drawers), `tests/js/graph-tools.test.mjs` (one corner per double-click). Guides 52 (new section 8), 45, 48, 53 and 58 updated. Still to check on a physical phone and a trackpad: pinch feel, double-tap timing and the drawer heights.

## 2026-12-09: the assistant finds passages by other names (ISM-130, D-018)

Branch `feature/ISM-130-assistant-word-groups` (from `main`). Retrieval stays lexical (D-018), but a question now reaches a passage that names the same thing differently in three more ways. **Phrases:** the word list holds two- to four-word names ("rest room", "nursing room", "lost and found", "food court"), read as one term in the question and found in a chunk only where the words stand together (`Vocabulary`, `TermMatcher::holds()`); PostgreSQL proposes such candidates by all of the phrase's words. **Plurals:** a word is also looked up by its stem, so "restrooms" finds "washroom" (before, only the listed spelling did). **The mall's own names:** mall administrators link names on **Words that mean the same** (`/admin/malls/{mall}/assistant/knowledge/words`, new table `assistant_word_groups`, audited); retrieval merges those groups with the fixed list for that mall only. The fixed list grew from 38 to 63 groups, and `FacilityTool` also takes "rest room" and "wash room" as toilets.

Checked: the ChatbotRag tests and the 37 evaluation cases pass on SQLite (351 tests, one PostgreSQL-only test skipped). The full suite passes apart from `ShopDetailTest::test_location_contact_hours_and_directions_icons_have_compact_dimensions`, which also fails on `main` when the PHP on PATH is 8.3 (`Dom\HTMLDocument` needs PHP 8.4). Not run: `composer test:pgsql` (the PostgreSQL search test now also covers phrases) and `assistant:evaluate` on the seeded PostgreSQL database. Manual check: [guide 64](../guide/TestByYourself/64_assistant_words_that_mean_the_same.md).
