# MapsNavigation

## Responsibility

Versioned maps, checkpoints, graph routing and AR coordination. Source folder: [app/Modules/MapsNavigation](../../../app/Modules/MapsNavigation/).

Status: the map, its navigation graph, QR checkpoints, routes and the embedded map live in the separate map service (decisions D-020 and D-021); this module keeps no tables. Maps are prepared offline in Blender ([tools/blender/README.md](../../../tools/blender/README.md), decision D-019; how to scan: [tools/blender/SCANNING.md](../../../tools/blender/SCANNING.md)) and imported into [map-service/](../../../map-service/README.md), whose public API documentation is at `/docs` on the service.

This module: `Contracts/MapServiceGateway` (maps, package, annotations, `mall()`, `checkpoint()`, `route()`, `distances()`, `embedLink()`; adapter `Adapters/HttpMapServiceGateway`, configuration `services.map_service`, check command `php artisan maps:service-check`) and `Http/Controllers/MallMapController` with the public pages `/malls/{mall}/map` (the embedded map in an iframe from a signed link) and `/malls/{mall}/map/qr/{slug}` (the address printed in QR codes). The embedded map offers **View in AR** on Android phones: the map service's AR directions page (decision D-023) opens in its own tab, lines the phone up at a QR code (then optionally **Connect to Wall**, decision D-037) and draws the route on the floor; the iframe allows `xr-spatial-tracking` for it. Manual checks: [guide 42](../../../guide/TestByYourself/42_map_graph_checkpoints_and_routes.md), [guide 43](../../../guide/TestByYourself/43_mall_map_embed_and_docs.md) and [guide 46](../../../guide/TestByYourself/46_ar_directions.md) (AR directions).

Map-service administrators try routes before and after publishing on **Test directions** (`/admin/maps/{id}/directions` in the map service, decision D-038): the visitors' own embedded map with an administrator's session token, and optional diagnostics from the same route engine (graph summary, each segment, the connectors taken, why a place cannot be reached). It is not part of the Smart Mall app and adds nothing to the gateway. Manual check: [guide 61](../../../guide/TestByYourself/61_map_test_directions.md).

Visitors set where they are with **Set My Location** (ISM-205, decision D-039): they scan a QR location sign on the mall home, map or assistant page; the place the map service names is kept in their session, one per mall, and is the start of directions until they scan again or clear it. It is not live tracking, and the browser never sends coordinates. Manual check: [guide 62](../../../guide/TestByYourself/62_set_my_location.md).

`Services\VisitorDistanceService` measures how far places are from that place (ISM-206, decision D-040), by asking the map service. The visitors' assistant uses it for "near me" questions. Manual check: [guide 63](../../../guide/TestByYourself/63_location_aware_assistant.md).

## Read before implementation

Start with [the reading order](../../00_START_HERE.md) and [task checklist](../../IMPLEMENTATION_CHECKLIST.md).

### Detailed functional requirements

- [Catalogue section 03: indoor maps navigation](../../references/functional/DOC/modules/03_indoor_maps_navigation/GUIDE.md), including its completion checks.
- [Catalogue section 10: mall owner administration](../../references/functional/DOC/modules/10_mall_owner_administration/GUIDE.md), including its completion checks.

Historical feature guides may assign data to a dashboard module. Translate their ownership through the current module map and ERD table ownership; their old source-layout instructions are not the current code layout.

### Data and business rules

- 04-maps-navigation: [overview](../../references/erd/DOC/05-modules/04-maps-navigation/README.md), [business rules](../../references/erd/DOC/05-modules/04-maps-navigation/BUSINESS-RULES.md), [dictionary](../../references/erd/DOC/05-modules/04-maps-navigation/DATA-DICTIONARY.md), [ERD](../../references/erd/DOC/05-modules/04-maps-navigation/ERD.md).

Read [table ownership](../../references/erd/DOC/03-database/TABLE-OWNERSHIP.md) and [database guidance](../../06_DATABASE_GUIDE.md).

## Dependencies and checks

Related modules: MallShopDirectory, ParkingFacilities, MallOwnerAdmin, ChatbotRag. Review their contracts and authorization boundaries before changing shared behavior.

Relevant [open questions](../../CONFLICTS.md): C-07 (target devices decided by D-019; QR start points and routes built by D-021; AR directions built by D-023, the wall line-up by D-037; the alignment accuracy still has to be measured on site with guide 46). The ERD domain 04 tables listed below are owned by the map service, not this module (D-021). [API guidance](../../07_API_CONTRACTS.md) applies before defining cross-module inputs, outputs and events.

Use the source guides' completion checks and [test guidance](../../09_TESTING.md); record actual results in [progress](../../PROGRESS.md). Keep business logic in Services and add patterns only when justified.
