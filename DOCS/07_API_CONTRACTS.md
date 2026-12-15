# API and module contracts

No application API is declared implemented by this guide. The detailed [proposed contracts](references/functional/DOC/integration/CONTRACTS.md), individual feature guides and [integration scenarios](references/functional/DOC/integration/SCENARIOS.md) provide starting requirements.

Their M01-M12 IDs refer to **catalogue sections**. Translate through [the module map](05_MODULE_MAP.md); do not reuse their old data-owner assignments without checking [conflicts](CONFLICTS.md) and [ERD table ownership](references/erd/DOC/03-database/TABLE-OWNERSHIP.md).

For every new service/API contract record:

- Owning application module, callers, command/query/event name, and version.
- Inputs, output shape, canonical identifiers, validation and pagination.
- Authentication, shop/mall scope and authorization at the protected operation.
- Errors, failure behavior, transaction boundaries, concurrency and idempotency.
- Event timing, retries, stale/cache behavior and integration evidence.

Priority flows: directory -> navigation destination; shop operation -> recorded purchase -> token redemption -> review evidence; catalogue/reviews -> customer assistant; domain records -> analytics; admin command -> validated map publication.

Do not infer event execution order from a list of listeners. Required atomic behavior belongs in a defined transaction; independent reactions can use Laravel events/jobs with deliberate after-commit behavior.

Naming, DTO and event conventions plus the allowed cross-module dependencies are defined in [module contracts and dependency rules](11_MODULE_CONTRACTS.md).

## Recorded contracts

### Shop directory sync to the map service (ISM-197, D-032)

- **Owner and callers.** The map service (`map-service/`, `App\Http\Controllers\Api\ShopController`) owns the endpoints, entrance positions and assignments. The Smart Mall app's MapsNavigation module calls them (`MapServiceGateway::syncShop`, `attachShop`, `detachShop`, `mapShops`; listener `SyncShopToMapService`; command `php artisan maps:shops`). MallShopDirectory owns the data sent (shop id, name, unit codes, `opening_schedule`, `directory_version`) and dispatches `ShopDirectoryChanged(shopId, mallId, version)` after commit. Version 1 of the API, under `/api/v1`.
- **Identity and scope.** Shops are identified by the Smart Mall app's shop id (UUID), scoped to the mall id the key names (`api_keys.mall_id`). Names and unit codes are labels only. Ability `shops:sync` (never implied by others); every call checks the key's mall (403 `no_mall` when it has none) and its granted maps (404 for any other map). A key with several maps is accepted. A key without the ability gets 403 `{reason: missing_ability, ability}`: in the Smart Mall app each mall's own key (`MAP_SERVICE_KEYS=mall-id=key,…`) may only view (`maps:read`) or also sync (`shops:sync`).
- **One editor per map.** A map has one shop list, edited by one mall (`mall_maps.shop_editor_mall_id`): the first mall to change it, or the mall an administrator chose with **Set shop editor** on the Maps page. Attach, assign, clear and detach by any other mall answer 403 `not_editor` and take nothing; listing stays open to every `shops:sync` key granted the map. The editor attaches its own mall's shops and assigns, clears and detaches any shop of the list (also ones left by an earlier editor). Visitors of every key granted the map see the same shops.
- **Operations.**

| Method and path | Body | Answer |
|---|---|---|
| `GET /maps/{map}/shops` | | `{data: [shop], editor_mall_id}` attached to the map |
| `GET /maps/{map}/entrances` | | `{data: [{node_code, floor_code, name, unit_code, main_door, point_key, shop_id, shop_name, assignment}], editor_mall_id}`; every main door of a shop has `main_door: true` |
| `PUT /maps/{map}/shops/{shopId}` | details | 201 `{data: shop, attached: true, details}` the first time, 200 `attached: false` after; 403 `not_editor` when another mall edits the map's shops |
| `PATCH /shops/{shopId}` | details | `{data: shop, details, maps: [map ids]}` for every attached map of the key; 404 `not_attached` when none; it never attaches |
| `PUT /maps/{map}/entrances/{node}/shop` | `{shop_id}` | `{data: entrance}`; 422 `not_attached` for a shop not on this map, 422 `not_an_entrance` |
| `DELETE /maps/{map}/entrances/{node}/shop` | | `{data: entrance}` with `shop_id: null`; the entrance and its walkways stay |
| `DELETE /maps/{map}/shops/{shopId}` | | 204, also when not attached; 409 `still_assigned` with `entrances` while any is assigned |

- **Details.** `{name (1–160), codes (list of unit codes, up to 20, or null), schedule (required key: object or null), timezone (IANA), version (integer ≥ 1)}`. `schedule` null means no opening hours (closed); otherwise `{type: always}`, `{type: once, start, end}` (`YYYY-MM-DDTHH:MM`), `{type: daily, opens, closes}`, `{type: weekly, days: [0–6, 0 Sunday], opens, closes}` or `{type: per_day, hours: {"0".."6": {opens, closes}}}`; any day's `opens, closes` may be `intervals: [{opens, closes}, …]` (at most 4, sorted, not overlapping). A closing time before the opening time runs past midnight; such an interval is the day's last and ends before the next day's first. Times are wall-clock times in `timezone`. A weekly day off is a day without hours; a closure on one date is the shop suspended by the mall (sent as `schedule: null`). The fixture `map-service/tests/Fixtures/schedule-contract.json` holds the accepted and refused schedules and the expected open or closed times; both apps run it.
- **Versions and idempotency.** `details` in the answer is `created`, `updated` (higher version), `unchanged` (same version) or `stale` (lower; ignored). Attach and update are safe to repeat; a late, older update never overwrites a newer one. The Smart Mall app raises `shops.directory_version` in the transaction of the change.
- **Delivery.** After commit, a queued listener (6 tries, waits 10 s, 1 min, 5 min, 15 min, 1 h) reads the shop when it runs and sends `PATCH /shops/{shopId}` with the shop's mall's own key (`MAP_SERVICE_KEYS=mall-id=key,…`). It skips a version older than the shop's current one, treats `not_attached` and `missing_ability` (a key that only views) as done, fails at once on other 401, 403, 404 and 422 answers (recorded in `failed_jobs`) and retries outages and 429. A shop that is not active is sent with `schedule: null`. Malls without their own key are not synced, and `MAP_SERVICE_KEY` never sends shops.
- **Reading.** The map service works out open or closed when it reads, from the schedule and time zone; an entrance's own hide and "outside hours: hide or show as closed" settings stay. Linked entrances are routed to with `shop:<shopId>` (and `unit:<code>` for the shop's codes) and named after the shop in places and the embedded map. A shop may have several entrances and several main doors; a route goes to whichever is nearest from the start.
- **Errors.** 401 key, 403 `missing_ability`, `no_mall` or `not_editor`, 404 map not granted or `not_attached`, 409 `still_assigned`, 422 validation (`errors.schedule` with the schedule rule broken). Evidence: map-service `tests/Feature/ShopSyncApiTest.php`, `ShopEntranceEditorTest.php`, `tests/Unit/ScheduleContractTest.php`; Smart Mall app `tests/Feature/Modules/MapsNavigation/ShopSyncTest.php`, `MallMapPageTest.php`, `tests/Feature/Modules/MallShopDirectory/Services/ShopScheduleTest.php`, `ShopDirectoryVersionTest.php`; manual check [guide 54](../guide/TestByYourself/54_shop_directory_sync.md).

### Map service API key capability check (`GET /api/v1/key`)

- **Owner and callers.** The map service (`map-service/`, `App\Http\Controllers\Api\KeyController@show`) owns the read-only capability check. Smart Mall's `MapsNavigation` (`MapServiceGateway::inspectKey`, `MapServiceConnectionService`) calls it server-side against `MAP_SERVICE_URL` with redirects disabled when a mall administrator tests, connects, or replaces a mall's API key.
- **Authentication and scope.** Any active API key (`Authorization: Bearer ism_...` or `X-Api-Key: ism_...`) is accepted regardless of abilities; missing, unknown, revoked, or expired keys receive `401`. Returns only the caller's own metadata (`prefix`, `name`, `mall_id`, `abilities`, `allowed_origins`, `expires_at`, `map_scope`, `granted_maps_count`, `editable_maps_count`) and never the raw key, hash, or ungranted maps.
- **Optional `?mall_ref=<slug>`.** Validated as `[a-z0-9][a-z0-9-]*` (422 otherwise). Since D-041 (2026-12-09) the check also has one effect: the key remembers the slug as its mall's (`mall_ref` in the answer), and every map explicitly given to the key that has no mall yet is linked to that mall first (a published one stays published and becomes the mall's published map; `linked_maps` lists the names linked by this call, usually none). Maps that already have a mall and keys from before grants (they reach every map) are never changed. It also adds `mall_map` (`mall_ref`, `status`: `ready`, `no_origins`, `draft_only`, `no_published_map`, or `missing_maps_read`; `visitor_ready`; `published_map` when published and granted). Ungranted draft or published maps report `no_published_map` without revealing their existence.
- **Evidence.** `map-service/tests/Feature/KeyCapabilityApiTest.php`, `map-service/tests/Feature/KeyMallLinkTest.php` (D-041), `tests/Feature/Modules/MallOwnerAdmin/MapServiceConnectionTest.php`, and [guide 55](../guide/TestByYourself/55_mall_map_service_api_key.md).

### Set My Location (ISM-205, D-039)

- **Owner and callers.** MapsNavigation owns the visitor's place (`Services\VisitorLocationService`, session key `maps.visitor_location.<mall id>`) and the visitor endpoints (`Http\Controllers\VisitorLocationController`). Callers: the card `x-my-location` (mall home, map and assistant pages) through `resources/js/location-scanner.js`; MapsNavigation's own map page (`MallMapController`); other modules read it with `VisitorLocationService::current(Mall): ?array` (query, no side effects).
- **Endpoints** (web routes, session and CSRF, public by decision, `throttle:map-location` 20 a minute per user or IP):

| Method and path | Body | Answer |
|---|---|---|
| `GET /malls/{mall}/location` | | `{data: place or null}` |
| `POST /malls/{mall}/location` | `{code: string ≤ 500}` the scanned text: `…/malls/{mall}/map/qr/{slug}` (http or https) or the slug `[a-z0-9]{1,24}` | 200 `{message, data: place}`; 422 `{message, reason, data: the place still kept}` with `reason` `not_a_location_code`, `other_mall`, `unknown`, `retired`, `no_map` or `floor_hidden`; 503 `reason: unavailable` when the map service cannot answer; 422 `errors.code` for a missing or too long code |
| `DELETE /malls/{mall}/location` | | `{message, data: null}` |

- **Place.** `{label, text ("<label>, floor <code>"), checkpoint_code, floor_code, start ("checkpoint:<slug>", a route place), set_at (ISO 8601), set_at_label, map_url}`. `current()` returns the stored form `{slug, checkpoint_code, label, floor_code, start, map_id, set_at}`.
- **Trust and failure.** The slug is resolved with the mall's own key through `MapServiceGateway::checkpoint()`; the answer's `mall_ref` must be the mall's slug and its floor must not be hidden. Nothing else from the browser is used. Every refusal and failure leaves the stored place unchanged. A repeat of the same scan stores the same place with a new time. The session belongs to the browser; there is no table and nothing is shared between visitors or malls.
- **Evidence.** `tests/Feature/Modules/MapsNavigation/VisitorLocationTest.php`, `tests/js/location-scanner.test.mjs`, [guide 62](../guide/TestByYourself/62_set_my_location.md).

### Walking distances (ISM-206, D-040)

- **Owner and callers.** The map service owns the calculation (`map-service/`, `App\Http\Controllers\Api\DistanceController`, `RoutePlanner::distances()`). Smart Mall's MapsNavigation calls it (`MapServiceGateway::distances`) for `Services\VisitorDistanceService::fromVisitor(Mall, list<place>)`, which ChatbotRag's `NearbyPlaces` uses for "near me" answers.
- **Endpoints** (key ability `maps:read`, read-only; `GET` and `POST` do the same):

| Method and path | Input | Answer |
|---|---|---|
| `GET\|POST /api/v1/malls/{mall}/distances` | `from` one place; `to` 1 to 50 places; `step_free` (default false); `cost` `time` (default) or `distance`; `hidden_floors` floor codes | 200 `{data: {map_id, mall_ref, cost, step_free, from, results, computed_at}}` |
| `GET\|POST /api/v1/maps/{id}/distances` | the same | the same for one map |

- **Results.** One entry per place: `{place, label, status, message, length_m, seconds, minutes, node_code, floor_code}`. `status` is `ok`, `unreachable` (no open walkway), `closed`, `floor_hidden` or `unknown_place`; the figures are null unless it is `ok`. They are the figures `routes` gives for that one place. One bad place never fails the others; only an unusable `from` is a 422.
- **`fromVisitor()`** returns `{status, location, results keyed by place, computed_at}` with `status` `ok`, `no_location`, `stale_location` or `unavailable`. The start is always the place kept in the session (D-039), never request input. It sends the floors hidden from visitors, splits more than 50 places into several calls and does not retry a connection failure. An unknown start clears the saved place (`stale_location`); this is its only side effect.
- **Evidence.** `map-service/tests/Feature/DistanceApiTest.php`, `tests/Feature/Modules/ChatbotRag/Http/NearbyAssistantTest.php`, `tests/Feature/Modules/ChatbotRag/Services/NearbyIntentTest.php`, `tests/js/assistant-nearby.test.mjs`, [guide 63](../guide/TestByYourself/63_location_aware_assistant.md).
