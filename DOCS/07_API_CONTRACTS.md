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
- **Identity and scope.** Shops are identified by the Smart Mall app's shop id (UUID), scoped to the mall id the key names (`api_keys.mall_id`). Names and unit codes are labels only. Ability `shops:sync` (never implied by others); every call checks the key's mall (403 `no_mall` when it has none) and its granted maps (404 for any other map). A key with several maps is accepted.
- **Operations.**

| Method and path | Body | Answer |
|---|---|---|
| `GET /maps/{map}/shops` | | `{data: [shop]}` attached to the map |
| `GET /maps/{map}/entrances` | | `{data: [{node_code, floor_code, name, unit_code, main_door, point_key, shop_id, shop_name, assignment}]}` |
| `PUT /maps/{map}/shops/{shopId}` | details | 201 `{data: shop, attached: true, details}` the first time, 200 `attached: false` after; 409 `other_mall` when the map holds another mall's shops |
| `PATCH /shops/{shopId}` | details | `{data: shop, details, maps: [map ids]}` for every attached map of the key; 404 `not_attached` when none; it never attaches |
| `PUT /maps/{map}/entrances/{node}/shop` | `{shop_id}` | `{data: entrance}`; 422 `not_attached` for a shop not on this map, 422 `not_an_entrance` |
| `DELETE /maps/{map}/entrances/{node}/shop` | | `{data: entrance}` with `shop_id: null`; the entrance and its walkways stay |
| `DELETE /maps/{map}/shops/{shopId}` | | 204, also when not attached; 409 `still_assigned` with `entrances` while any is assigned |

- **Details.** `{name (1–160), codes (list of unit codes, up to 20, or null), schedule (required key: object or null), timezone (IANA), version (integer ≥ 1)}`. `schedule` null means no opening hours (closed); otherwise `{type: always}`, `{type: once, start, end}` (`YYYY-MM-DDTHH:MM`), `{type: daily, opens, closes}`, `{type: weekly, days: [0–6, 0 Sunday], opens, closes}` or `{type: per_day, hours: {"0".."6": {opens, closes}}}`; any day's `opens, closes` may be `intervals: [{opens, closes}, …]` (at most 4, sorted, not overlapping). A closing time before the opening time runs past midnight; such an interval is the day's last and ends before the next day's first. Times are wall-clock times in `timezone`. Holiday exceptions are not modelled. The fixture `map-service/tests/Fixtures/schedule-contract.json` holds the accepted and refused schedules and the expected open or closed times; both apps run it.
- **Versions and idempotency.** `details` in the answer is `created`, `updated` (higher version), `unchanged` (same version) or `stale` (lower; ignored). Attach and update are safe to repeat; a late, older update never overwrites a newer one. The Smart Mall app raises `shops.directory_version` in the transaction of the change.
- **Delivery.** After commit, a queued listener (6 tries, waits 10 s, 1 min, 5 min, 15 min, 1 h) reads the shop when it runs and sends `PATCH /shops/{shopId}` with the key of the shop's mall (`MAP_SERVICE_SYNC_KEYS=mall-id=key,…`). It skips a version older than the shop's current one, treats `not_attached` as done, fails at once on 401, 403, 404 and 422 (recorded in `failed_jobs`) and retries outages and 429. A shop that is not active is sent with `schedule: null`. Malls without a key are not synced.
- **Reading.** The map service works out open or closed when it reads, from the schedule and time zone; an entrance's own hide and "outside hours: hide or show as closed" settings stay. Linked entrances are routed to with `shop:<shopId>` (and `unit:<code>` for the shop's codes) and named after the shop in places and the embedded map.
- **Errors.** 401 key, 403 ability or `no_mall`, 404 map not granted or `not_attached`, 409 `other_mall` or `still_assigned`, 422 validation (`errors.schedule` with the schedule rule broken). Evidence: map-service `tests/Feature/ShopSyncApiTest.php`, `ShopEntranceEditorTest.php`, `tests/Unit/ScheduleContractTest.php`; Smart Mall app `tests/Feature/Modules/MapsNavigation/ShopSyncTest.php`, `tests/Feature/Modules/MallShopDirectory/Services/ShopScheduleTest.php`, `ShopDirectoryVersionTest.php`; manual check [guide 54](../guide/TestByYourself/54_shop_directory_sync.md).
