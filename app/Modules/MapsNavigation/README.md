# MapsNavigation

Versioned floor maps, QR checkpoints, the navigation graph, routing and AR coordination.

- Namespace: `App\Modules\MapsNavigation`
- Jira: EPIC-05 Maps & Navigation
- Requirements, business rules and ERD: [DOCS/modules/MapsNavigation/README.md](../../../DOCS/modules/MapsNavigation/README.md)
- Folder layout and coupling rules: [app/Modules/README.md](../README.md)

## Status

The map, its navigation graph, QR codes, routes, the embedded map and AR directions live in the separate map service (`map-service/`, decisions D-020, D-021 and D-023). This module holds the client (`Contracts/MapServiceGateway`, adapter `Adapters/HttpMapServiceGateway`) and the visitor pages `/malls/{mall}/map` and `/malls/{mall}/map/qr/{slug}`. Their iframe allows `xr-spatial-tracking`, so the embedded map can offer **View in AR** on Android phones. Progress is recorded in [DOCS/PROGRESS.md](../../../DOCS/PROGRESS.md).

**Shops on the map (ISM-197, D-032, D-033).** `Listeners\SyncShopToMapService` (queued; 6 tries, waits 10 s to 1 h) reacts to MallShopDirectory's `ShopDirectoryChanged` after commit: it reads the shop with `DirectoryLookup::mapDetails` when it runs and sends its name, unit codes, opening schedule, time zone and version. An active shop is registered (`PUT /api/v1/shops/{id}`): the map service also attaches it to the maps whose shop list the mall edits, except maps it was detached from on purpose, so an approved shop appears in the 3D editor before it has an entrance. Any other shop is only updated (`PATCH /api/v1/shops/{id}`, no hours) on the maps it is on. Both use the shop's mall's own key from `MAP_SERVICE_KEYS` (`mall-id=key,…`, a map-service key made for that mall id). That key's abilities decide what the mall may do: with `maps:read` only, the mall views its map and nothing is sent (`missing_ability` is done, not a failure); with `shops:sync` its shops are kept in step. The visitor map pages also use the mall's own key (`MapServiceGateway::forMall`); malls without one use `MAP_SERVICE_KEY`, which never sends shops. Older versions are skipped, a shop on no map is done, refusals fail at once and outages are retried. One mall edits a map's shop list; `maps:shops list` says which, and other malls only view it. `php artisan maps:shops attach|detach|list <map id> <mall slug> [--shop=slug]` attaches the mall's listed shops to a map with their current details (an explicit attach also undoes an earlier detach). `php artisan maps:register <mall slug> [--only=shops]` registers the mall's existing active shops once a map is connected; running it again changes nothing. Entrances are assigned to shops in the map service's 3D editor. Contract: [DOCS/07_API_CONTRACTS.md](../../../DOCS/07_API_CONTRACTS.md).
