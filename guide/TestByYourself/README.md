# TestByYourself

Step-by-step manual checks you run yourself in the browser. **Every file stands on its own**: it repeats its own setup, creates the data and accounts it needs, and writes every URL in full, so you can run any one of them without reading another. Each file also names what must be refused and which automatic tests cover the same behaviour.

Every account password is `password`. The app runs at <http://127.0.0.1:8000>.

## Index

| File | Area | Epic |
|---|---|---|
| [00_prerequisites_and_demo_data](00_prerequisites_and_demo_data.md) | Start both apps on Windows, demo accounts and data, limits, reset | EPIC-00 |
| [01_smoke_and_platform](01_smoke_and_platform.md) | Health, security headers, language switch | EPIC-00, 01 |
| [02_accounts_and_sign_in](02_accounts_and_sign_in.md) | Register, sign in, account overview layout, sign out, suspended account | EPIC-02 |
| [03_password_and_profile](03_password_and_profile.md) | Profile edit, password change, password reset | EPIC-02 |
| [04_preferences_and_language](04_preferences_and_language.md) | Language, usual mall, route mode, notification switches | EPIC-02 |
| [05_mall_and_shop_directory](05_mall_and_shop_directory.md) | Mall home, shop search and filters, shop profile icons and opening hours | EPIC-03 |
| [06_product_search_and_compare](06_product_search_and_compare.md) | Product search, offers, comparison | EPIC-04 |
| [07_shop_workspace_catalogue](07_shop_workspace_catalogue.md) | Shop staff manage listings, photos, shared details | EPIC-04 |
| [08_catalogue_csv_import](08_catalogue_csv_import.md) | CSV preview and all-or-nothing import (shop staff) | EPIC-04 |
| [09_issue_purchase_code_seller_side](09_issue_purchase_code_seller_side.md) | Record a sale and issue a one-time purchase code | EPIC-06 |
| [10_verified_reviews_customer](10_verified_reviews_customer.md) | Write reviews, Verified purchase badge, code reuse refused, shop review | EPIC-06, 07 |
| [11_shop_review_inbox_and_replies](11_shop_review_inbox_and_replies.md) | Shop reads reviews and replies publicly | EPIC-07 |
| [12_report_and_moderation](12_report_and_moderation.md) | Report a review, moderation desk decisions; each open report shows who reported it, when and why (desk only) | EPIC-07 |
| [13_access_control_matrix](13_access_control_matrix.md) | Which role may open which page | EPIC-02 and all |
| [14_automated_tests](14_automated_tests.md) | Commands, test map, known gaps | all |
| [15_favourites_saved_items](15_favourites_saved_items.md) | Save shops and offers, Saved page, unavailable items | EPIC-08 |
| [16_shopping_lists](16_shopping_lists.md) | Shopping lists per mall, products and free text, tick off | EPIC-08 |
| [17_language_and_usual_mall](17_language_and_usual_mall.md) | Bangla error messages, usual mall first | EPIC-08 |
| [18_facility_finder_and_admin](18_facility_finder_and_admin.md) | Find facilities by type and floor; mall admins add and edit them | EPIC-09 |
| [19_saved_parking_and_occupancy](19_saved_parking_and_occupancy.md) | Save your parking spot, directions back, simulated free spaces, parking zones | EPIC-09 |
| [20_shop_onboarding_and_staff](20_shop_onboarding_and_staff.md) | Apply for a shop, mall approval or rejection, profile and hours, staff invitations and work functions, suspension | EPIC-10 |
| [21_stock_and_inventory](21_stock_and_inventory.md) | Track stock per listing, history, low-stock alerts, extra product options | EPIC-10 |
| [22_orders_sales_and_receipts](22_orders_sales_and_receipts.md) | Order and collect, accept and hand over, counter sales, review keys, receipts, voids | EPIC-10 |
| [23_returns_and_exchanges](23_returns_and_exchanges.md) | Request, approve, complete returns and exchanges, restock, refunded sales | EPIC-10 |
| [24_promotions_and_coupons](24_promotions_and_coupons.md) | Storewide offers, coupon codes, limits, discounts reaching the sale | EPIC-10 |
| [25_customer_support](25_customer_support.md) | Customer writes to a shop, shop answers, close, isolation | EPIC-10 |
| [26_maintenance_requests](26_maintenance_requests.md) | Shop reports a problem to the mall, mall works it, shop confirms | EPIC-10 |
| [27_mall_admin_tenants_and_floors](27_mall_admin_tenants_and_floors.md) | Mall office creates and edits shops, owners and units, manages floors, mall details, categories and reads the activity log | EPIC-11 |
| [28_announcements_and_events](28_announcements_and_events.md) | Mall notices and events: draft, publish, time windows, public pages | EPIC-11 |
| [29_complaints](29_complaints.md) | Customer complaints: file, assign, resolve or reject, confirm or reopen | EPIC-11 |
| [30_work_orders_and_maintenance_desk](30_work_orders_and_maintenance_desk.md) | Mall maintenance desk, work orders, queues on the admin home, moderation hand-off | EPIC-11 |
| [31_search_demand](31_search_demand.md) | Anonymous search counting, privacy masking, unmet-demand report | EPIC-14 |
| [32_page_views_and_funnel](32_page_views_and_funnel.md) | Shop and product views, staff exclusion, view-to-order funnel | EPIC-14 |
| [33_activity_rollups_retention_and_demo_data](33_activity_rollups_retention_and_demo_data.md) | Daily summaries, retention, labelled demonstration traffic | EPIC-14 |
| [34_sales_dashboards_and_metric_catalogue](34_sales_dashboards_and_metric_catalogue.md) | Shop and mall dashboards, quality flags, date filters, metric catalogue | EPIC-12 |
| [35_sales_forecast_prototype](35_sales_forecast_prototype.md) | Forecast with baselines, evaluation, run id and limits | EPIC-12 |
| [36_monthly_reports_and_exports](36_monthly_reports_and_exports.md) | Monthly reports, summaries from figures, CSV and print, visitor figures in exports | EPIC-12 |
| [37_assistant_knowledge_and_retrieval](37_assistant_knowledge_and_retrieval.md) | Assistant knowledge: written and captured documents, revisions, withdrawal, public versus internal retrieval | EPIC-13 |
| [38_customer_assistant](38_customer_assistant.md) | Visitor welcome and conversation expiry notice, FAQs in English and Bangla, offer cards, budgets, directories, Gemini and quoted fallback | EPIC-13 |
| [39_admin_assistant_safety_and_evaluation](39_admin_assistant_safety_and_evaluation.md) | Administrators' assistant: figures, report drafts, refusals, activity page, audit trail, evaluation run | EPIC-13 |
| [40_blender_map_pipeline](40_blender_map_pipeline.md) | Blender map pipeline: prepare a LiDAR scan, draft the graph, place QR checkpoints and markers, refusals, export the map package | EPIC-05 |
| [41_map_service_and_api_keys](41_map_service_and_api_keys.md) | Separate map service: import a map, shop signs and advertisements in 3D, finishing edits with Done, concurrent save and draft recovery, publish, API keys, the Smart Mall app reading with its key, revoking | EPIC-05 |
| [42_map_graph_checkpoints_and_routes](42_map_graph_checkpoints_and_routes.md) | Map service: navigation graph and refusals, one published map per mall, QR codes and their lifecycle, routes across floors, step-free, nearest facility, several stops, closures | EPIC-05 |
| [43_mall_map_embed_and_docs](43_mall_map_embed_and_docs.md) | Visitor map and QR landing page, searchable directory, 2D plans and 3D floor models, routes, Bangla, closures, signed links, allowed sites, and `/docs` | EPIC-05 |
| [44_real_scan_pilot_map](44_real_scan_pilot_map.md) | Open private raw scans in 3D; the first real iPhone scan as the demo mall's ground floor: prepare, demo markers by script, export without warnings, import, 2D routes and Show on map, the scan in 3D | EPIC-05 |
| [45_map_editor](45_map_editor.md) | Map editor: points (node, shop entrance, facility, QR code) with the resizable, hideable Map and tools and Inspector panels, keys, inspector deletion and live marker-height preview, paths with snapping and merging, changes to the navigation graph with undo, routes in the Smart Mall app, new versions retain edits and deletions, path redraw preserves closures and corner names | EPIC-11 |
| [46_ar_directions](46_ar_directions.md) | AR directions on an Android phone: View in AR, finding the floor, lining up at a QR code by camera or by touch, arrows to the shop, the lift and the next floor, off the route, arriving, the preview on a computer, QR signs printed at real size, revised floor elevations, accuracy record | EPIC-05 |
| [47_ui_refresh](47_ui_refresh.md) | Smart Mall UI refresh: logo, fonts, customer header and phone tab bar, mall home, map page, shop workspace and mall admin shells on every staff page, role-filtered menus, product search, Bangla labels | UI refresh |
| [48_map_service_look](48_map_service_look.md) | Map service look: the light indoor layout (pale grey-blue background, white cards and sidebar, pale-blue active section tile, royal blue primary accent) on the sign-in page, admin pages with the sidebar, raw scans, the API docs, the 3D editor (sky-blue walkways on a light scene, white label tags) and the visitor's embedded map (blue route); phone widths and tool placement; the cyberpunk and ember themes gone; printing stays plain | EPIC-15 |
| [49_map_hide_and_hours](49_map_hide_and_hours.md) | Map service: hide signs, advertisements, shop doors, facilities and points; opening hours (always on, one time, every day, weekly, per day of the week), hide or show as closed outside them, the mall's time zone; what visitors, apps and routes see; the editor's back arrow and title link | EPIC-15 |
| [49_review_demo_data](49_review_demo_data.md) | Every review state on seeded data: verified and revoked badges, replies, open and dismissed reports, hidden and restored reviews, withdrawal, the edit window, the rating trend behind the dashboards | EPIC-07, EPIC-12, EPIC-16 |
| [50_map_admin_maps_page](50_map_admin_maps_page.md) | Map service Maps page: import a `.glb` scan as a draft map (name from the file, editable; a scan with several storeys gets floors G, F1… found from its geometry, each showing only its storey; their code, name and height changed afterwards in the 3D editor), collapsed table rows with Open 3D editor and Edit, expandable row editor with atomic save of name, mall slug, time zone and shop editor mall ID, Cancel and validation recovery under active search, QR codes, Closures, Publish replacement and Delete inside the panel, every walkway on the Closures page with Close and Reopen | EPIC-15 |
| [51_map_api_keys](51_map_api_keys.md) | Map service API keys for chosen maps: grouped Create a key form (recipient, expiry, searchable map selector preserving checked maps, plain-language permissions for all supported abilities, Smart Mall mall ID with sync requirement and validation recovery, allowed embed sites, one-time full-key click/icon copy); single Edit button per collapsed key row with atomic inline editor (preserving saved mall ID, legacy all-maps access, and expiry; Revoke inside expanded panel; Cancel discarding edits), accurate `Key prefix` click/icon copy without ellipsis, fixed top popup flash notices across scroll positions, re-issue in place with inline row confirmation; the malls given each map on the Maps page | EPIC-15 |
| [52_map_editor_lists_and_views](52_map_editor_lists_and_views.md) | Map service 3D editor: the map's QR codes (search, go to, open on the QR codes page), Raw map, Closures (close with a reason and reopen from the list or the walkway form, routes follow), the searchable hidden-items catalogue with Show, View options Show hidden items too and Show only hidden items, the sign list's Hidden filter, the two side panels (Map and tools, Inspector) and the phone drawers, zoom at the pointer or between the fingers and double-click to turn around a spot | EPIC-15 |
| [53_map_qr_codes_per_map](53_map_qr_codes_per_map.md) | Map service QR codes of a map: new, moved and checked signs with Mark checked and Mark all checked, the mall's background colour and a code's own (dark colours refused, addresses unchanged), a code's own page with print at real size and SVG and PNG downloads (also per row), renaming on the page or in the 3D editor (scan label follows), retire, reactivate and new address | EPIC-15 |
| [54_shop_directory_sync](54_shop_directory_sync.md) | Shops on the map: the Smart Mall app attaches its shops to a map (`maps:shops`), the 3D editor's searchable **Shop** selector (Unassigned, no shops yet, two entrances for one shop, several main doors with routes to the nearest, "unit G-101 (not linked)"), the mall-aware **Shop / unit code (optional)** picker on shop signs (per-unit pairs, no-code shops, provisional "+ New (not in mall yet)" codes, preservation of legacy manual codes and unavailable selections, server validation), the owner's five kinds of opening hours with breaks and late nights (also in Bangla), a day closed by suspending the shop, queued sync with retries, late updates ignored, renames keeping assignments, clear and detach keeping the entrance, one mall editing a map's shops while other malls view them, each mall's own key (a view-only key sends nothing), `shops:sync` keys refused for other maps and malls | EPIC-15 |
| [55_mall_map_service_api_key](55_mall_map_service_api_key.md) | Per-mall map-service API key management in Smart Mall admin (**Map service** and **Map ads & signs**): read-only server-side key verification, mall-identity and read-only checks, encrypted storage without secret flashing, live rotation without editing `.env` or restarting workers, explicit disconnect blocking legacy fallback, and role/mall access control | EPIC-15 |
| [56_mall_map_floor_visibility_and_viewer](56_mall_map_floor_visibility_and_viewer.md) | Per-floor visitor map visibility on **Map ads & signs** (hiding a floor excludes it from visitor 2D, 3D, routes, QR, and AR immediately) and signed routing into ISM Map Viewer (`/viewer/index.html?map=<id>`) strictly when the mall's API key has proper configure access | EPIC-15 |
| [57_visitor_map_glb_to_android_ar](57_visitor_map_glb_to_android_ar.md) | End-to-end visitor map workflow from a single raw multi-storey `.glb`: automatic per-floor 2D plans and 3D models with zero walkways, upgrading single-floor imports, authoring QR checkpoints, walkways and multi-floor connectors, 2D/3D route verification, USB `adb reverse` vs HTTPS mobile setup, and live Android Chrome WebXR AR alignment and recovery | EPIC-05, EPIC-15 |
| [58_map_ads_and_signs](58_map_ads_and_signs.md) | Map ads and signs: a mall administrator adds advertisements and shop signs (kind, text, second line, picture, shown all the time, every day or once, hidden) on **Map ads & signs**; the queued sync lists them in the map service's 3D editor, where an administrator places them; later changes reach the placed sign without moving it; **Remove** takes it off every map; another mall, a view-only key and a removed one are refused | EPIC-15 |
| [59_shop_limit_and_demo_content](59_shop_limit_and_demo_content.md) | At most 16 listed shops a mall (its map's shop spaces): approving a 17th is refused until a shop that left is archived; the demo data holds one of every kind of content (notices and events, map ads and signs, favourites, a shopping list, preferences, parking, promotions and coupons, stock, support, a staff invitation, orders in each state, returns, complaints with history) | EPIC-03, EPIC-12 |
| [60_review_verification_keys](60_review_verification_keys.md) | Review verification keys issued with every order handover and counter sale (walk-in too), stock taken out with the sale, the buyer's keys in the account, Copy and QR code, the QR link filling the review form, a new key for a lost one, refusals | EPIC-06, 07, 10 |
| [61_map_test_directions](61_map_test_directions.md) | Map service **Test directions**: routes on published and draft maps in the visitors' own map, framed for signed-in administrators only (no AR links), diagnostics with the graph, each segment's length and time, the lifts and escalators taken, and why a place cannot be reached (a closed lift, one-way escalators); drafts still refused to visitors and API keys | EPIC-15 |
| [62_set_my_location](62_set_my_location.md) | Set My Location: scan a QR location sign (camera or photo) on the mall home, map or assistant page; the place checked by the map service and kept for the browser session, per mall; its floor and time; Scan again, Clear, View on map; directions start there unless the address names a start; another mall's, retired and non-location codes refused with the place kept; the camera only while the scan window is open; not live tracking | EPIC-05 |
| [63_location_aware_assistant](63_location_aware_assistant.md) | Location-aware assistant: "near me" questions in English and Bangla (nearest shops, nearest washroom, a product near me) answered as usual plus a **Near your location** section ranked by the walking distance the map service measures from the QR code set with Set My Location; **Get directions** from that code; **Currently unreachable** with a closed lift; **Distance unavailable** for places the map does not have; no location asks for one and the question is answered again by itself; the map service down still answers, without distances | EPIC-13, EPIC-05 |
| [64_assistant_words_that_mean_the_same](64_assistant_words_that_mean_the_same.md) | Assistant retrieval by other names: two-word names (rest room, nursing room), plurals, the mall's own word groups (add, change, remove, refusals) | EPIC-13 |

## Helpers

| Script | Run with | Does |
|---|---|---|
| [scripts/show-links.php](scripts/show-links.php) | `php artisan tinker guide/TestByYourself/scripts/show-links.php` | Prints every full URL and id (shops, workspaces, CSV import, listings, products, moderation desk, assistant pages, existing reviews). Read-only. |
| [scripts/issue-purchase-code.php](scripts/issue-purchase-code.php) | `PRODUCT` and `OPTION` (or `LISTING_ID`) set, then `php artisan tinker guide/TestByYourself/scripts/issue-purchase-code.php` | Plays the seller: records a sale and prints a one-time purchase code, until the sales screen exists |
| [scripts/add-draft-shop.php](scripts/add-draft-shop.php) | `php artisan tinker guide/TestByYourself/scripts/add-draft-shop.php` | Adds the draft shop Tech Galaxy (no unit) to the demo mall and prints its id, for the checks that a draft shop stays hidden; the seed has none. Running it twice changes nothing. |
| [scripts/make-storey-scans.php](scripts/make-storey-scans.php) | In `map-service`: `php artisan tinker ..\guide\TestByYourself\scripts\make-storey-scans.php` | Writes `Two storeys.glb` (two corridors in one mesh, floors at 0 m and 3.4 m) and `Small corner.glb` (too little to detect floors) into `tools/blender/work/manual50/` for guide 50. Writes files only. |
| [scripts/ar-preview-link.php](scripts/ar-preview-link.php) | In `map-service`: `php artisan tinker ..\guide\TestByYourself\scripts\ar-preview-link.php` (optional `MALL`, `FROM_CODE`, `TO`, `LINK_LANG`) | Prints a signed link (15 minutes) to the AR directions page with `#preview`, for checking it on a computer. Read-only. |
| [scripts/use-test-map-units.php](scripts/use-test-map-units.php) | `php artisan tinker guide/TestByYourself/scripts/use-test-map-units.php` | Moves Cafe Brew, Gadget Hub and Book Nook onto the Blender test mall's units G-101, G-201 and 1-105 so the assistant's "near me" answers can be measured (guide 63); safe to run twice; demo data only |

CSV test files: [samples/good.csv](samples/good.csv), [samples/bad.csv](samples/bad.csv), [samples/wrongheader.csv](samples/wrongheader.csv).

## Suggested order

- **Quick sanity check (15 min):** 02, 05, 06.
- **The verified-review story:** 10, then 11, 12 (each works alone).
- **Before a release:** everything, then 14.

## Rules for adding to this folder

1. Every implemented slice adds or updates a file here, in the same change as its automatic tests ([guide rule](../README.md)).
2. Copy [_TEMPLATE.md](_TEMPLATE.md). Name the file `NN_area_in_snake_case.md` with the next free number, and add it to the index above and to the test map in [14](14_automated_tests.md).
3. **A file must be self-contained.** Never write "do file NN first". Put the setup commands, the accounts, the data creation (extra accounts, purchase codes, reviews) and the id lookup inside the file itself. If a screen for a step does not exist yet, add or reuse a helper script in `scripts/` and call it from the file.
4. **Write every URL in full** (`http://127.0.0.1:8000/...`). For ids that change, tell the reader which line of `show-links.php` output to copy.
5. Every step states the account, the exact URL or button, the input and the expected result. Include what must be refused and what must not be saved.
6. Never write real purchase codes, passwords of real people or other secrets into these files. Demo accounts only.
7. When behaviour changes, change the steps. A guide that no longer matches the app is worse than none.
8. Record your run in the **Result** block (date, tester, pass or fail).
