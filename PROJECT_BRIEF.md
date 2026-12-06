# Integrated Smart Mall: Project Brief

Snapshot of `main` at commit `a15028b` (2026-11-25), based on reading the code. "Not found" means nothing in the repository shows it.

## 1. Summary

A browser-based platform for shopping malls (KUET CSE 3200 project, "3 2 SyStem"). One Laravel backend serves three audiences:

- **Shoppers:** directory, product search and comparison, favourites, lists, parking-spot saver, facility finder, verified reviews, AI assistant, and an indoor map with routes and WebAR.
- **Shop owners:** catalogue with CSV import, stock, orders, sales, returns, coupons, support, analytics.
- **Mall administrators:** tenants, announcements, complaints, work orders, moderation, reports.

Indoor maps live in a separate **map service**, built from iPhone LiDAR scans by an offline Blender pipeline.

**Maturity:** advanced prototype, near a feature-complete MVP. It runs locally on seeded demo data. There is no hosting, no payments, simulated parking, and one real scanned floor with demo markers.

## 2. Tech stack

| Layer | Technology (version) |
|---|---|
| Backend | PHP `^8.3` (CI: 8.5), Laravel 13 (locked v13.34.0); two apps: main and `map-service/` |
| Frontend | Blade, Tailwind CSS 4.3.5, Vite 8.3.7; no SPA |
| Maps / AR | 2D: hand-written SVG. 3D and AR: three.js 0.170.0 (CDN), WebXR `immersive-ar` + `camera-access`, `BarcodeDetector` |
| Database | PostgreSQL 17 (main, Docker); SQLite (map service, tests) |
| AI | Optional Google Gemini (`gemini-3.5-flash-lite`); template fallback; PostgreSQL full-text retrieval |
| Map authoring | Blender 5.3.0 + numpy (`tools/blender/ism_map.py`) |
| Tests / CI | PHPUnit 12.5, `node --test`, Blender test; GitHub Actions (SQLite + PostgreSQL) |
| Hosting / mobile | Hosting not found (local, ports 8000/8100). No native app; AR only in Chrome on Android |
| Languages | English, Bangla |

## 3. Folder structure

```
app/Modules/                13 domain modules (Models, Services, Http, Routes, Contracts)
  MallShopDirectory         malls, floors, shops, units, hours, facilities
  ProductsCatalogue         products, shop listings, search, compare
  PurchaseVerification      purchases, hashed review credentials
  ReviewsModeration         reviews, reports, moderation
  FavouritesPreferences     favourites, lists, user preferences
  ParkingFacilities         parking zones, saved spot, facility finder
  ShopOwnerOperations       shop workspace (stock, orders, returns, promotions)
  MallOwnerAdmin            tenants, complaints, work orders
  AnalyticsReports          dashboards, reports; Algorithms/ (regression, Holt-Winters, k-means)
  ChatbotRag                knowledge, retrieval, assistant tools, Gemini
  MapsNavigation            HTTP gateway to the map service, map page
  AccountsAccess, SharedPlatform   users/roles; audit, notifications, events
database/                   35 migrations, demo seeders
map-service/                separate Laravel app (maps, graph, QR, routing)
  app/Services/Routing/     RouteGraph, RoutePlanner, PlaceResolver
  public/embed|viewer|ar/   2D map, 3D editor, WebXR AR
tools/blender/              LiDAR-to-map pipeline and sample packages
tests/, guide/TestByYourself/   139 PHPUnit files; 46 manual test scripts
DOCS/                       PRD, decisions D-001 to D-024, progress, open questions
```

## 4. Architecture

- **Between modules:** contracts (`DirectoryLookup`, `CatalogueLookup`, `MapServiceGateway`) and events.
- **Main app to map service:** JSON API v1 with an API key that stays on the server.
- **Map in the browser:** an iframe opened from a signed link, using a session token.
- **Sensors and beacons:** not found.

```mermaid
flowchart LR
  QR[(Printed QR)] -->|camera opens URL| UI
  subgraph Browser
    UI[Blade pages]
    EMB[2D map iframe]
    AR[AR page]
  end
  UI --> APP[Main app :8000] --> PG[(PostgreSQL)]
  APP -->|API key| MS[map-service :8100]
  APP -.->|optional| GEM[Gemini]
  UI -->|signed link| EMB -->|token| MS
  EMB -->|new tab| AR -->|token| MS
  MS --> SQ[(SQLite + GLB/PNG)]
  BL[Blender pipeline] -->|map_package.json| MS
```

## 5. Indoor navigation

### Position

There is no continuous positioning. The start point comes from one of three places:

1. **Manual pick:** the map's "Where are you?" list, or `?from=` / `?to=` in the URL.
2. **QR scan:** a code opens `/malls/{mall}/map/qr/{slug}`. `MallMapController::qr` asks the map service, and `CheckpointRegistry::resolve($slug)` returns the start place `checkpoint:<slug>`. The code holds only a random slug.
3. **AR line-up (once):** `code-scanner.js` reads the code from the camera frame, and `estimateCodePose` (`ar-math.js`) averages 6 sightings taken from at most 1.2 m. The other way is holding the phone against the code (`alignByTouch`). After that, WebXR tracking takes over:
   - off route after 4 m for 3 s;
   - arrived within 2 m;
   - after a lift, the visitor lines up again on the new floor.

BLE, Wi-Fi, IMU/dead reckoning: **not found.**

### Map representation

- **Per floor:** a LiDAR mesh (GLB) and a plan PNG, in metres (z up).
- **Directed graph** (map service tables):
  - `map_nodes`: x, y, z, `node_type`, `is_accessible`.
  - `map_edges`: `length_m`, `expected_seconds`, `is_accessible`, `status`.
  - `map_connectors`: elevator, escalator or stairs, with `map_connector_stops` per floor.
  - Anchors for shop entrances (`unit_code`), facilities and QR poses.
- **Drafting:** `draft_graph()` in `ism_map.py` builds a walkable grid (10 cm cells, 0.35 m clearance). It thins the grid to a skeleton (Zhang-Suen) and traces polylines. A person then tidies them in Blender.
- **Edits:** stored in `map_graph_edits` and replayed onto each new map version.
- **Floors:** multiple floors are supported. Each mall has one published map.

### Pathfinding

`RouteGraph::cheapestPath()` runs **Dijkstra** with a binary heap (`SplPriorityQueue`):

- It accepts several sources and targets, so it finds the nearest shop entrance or the nearest facility of a type.
- Ties are broken by node code, so results are deterministic.
- The graph is reloaded on every request, so closures apply at once.

```php
foreach ($this->adjacency[$node] ?? [] as $edge) {
    if (! $edge['open'] || isset($settled[$next = $edge['to']])) { continue; }
    if ($stepFree && (! $edge['accessible'] || ...)) { continue; }
    $candidate = $distance + ($cost === 'distance' ? $edge['length'] : $edge['seconds']);
    if (! isset($best[$next]) || $candidate < $best[$next] - 1e-9) { /* relax, push */ }
}
```

**Edge weights** (time is the default cost; distance is an option):

| Edge | Time |
|---|---|
| Walk | length ÷ 1.2 m/s |
| Elevator | 30 s wait + rise ÷ 1.0 m/s |
| Escalator | length ÷ 0.5 m/s, one direction |
| Stairs | rise ÷ 0.4 + run ÷ 1.2 |

**Options:**

- **Step-free:** skips edges and nodes that are not accessible.
- **Multi-stop:** visits stops in the given order, without optimising it.
- **Closures:** set by administrators or with `PATCH /edges`.

### How the route is shown

- **Route data:** `RoutePlanner::plan()` returns path points, total metres and minutes, the floors, and text steps such as "Turn left and walk 12 m." or "Take East Lift A up to First floor." A turn is 30° or more.
- **2D map:** an SVG route over the plan, with floor switching, in English or Bangla. It refreshes every 60 s.
- **AR:** floor chevrons on Android Chrome; other phones get the 2D map.
- **3D viewer:** administrators only.

## 6. Data models

| Area | Main tables (key fields) |
|---|---|
| Directory | `malls` (slug, timezone), `floors` (code, elevation_m), `shops`, `shop_units` (unit_code), `facilities` (facility_type, is_accessible) |
| Catalogue | `products`, `product_variants`, `shop_products` (price, availability) |
| Accounts | `users`, `roles`, memberships, `user_preferences` (route_mode, ar_preferred, personalization_opt_in) |
| Trust | `purchases`, `verification_tokens` (token_digest), `reviews` (rating, status), `review_reports` |
| Operations | `listing_stocks`, `shop_orders` (pickup_code), `shop_returns`, `shop_promotions`, `complaints`, `work_orders` |
| Parking | `parking_zones` (capacity), `parking_locations` (bay per user) |
| Analytics / AI | `activity_*_events`, `activity_daily_summaries`, `knowledge_chunks`, `chat_messages` |
| Map service | `mall_maps`, `map_nodes`, `map_edges`, `map_connectors`, `checkpoints` (public_slug), `annotations` (sign or ad, 3D pose), `api_keys` |

## 7. API endpoints / main functions

**Map service API v1** (needs an API key):

| Endpoint | Purpose |
|---|---|
| `GET /maps`, `/maps/{id}` | Published maps and their package |
| `GET /maps/{id}/places` | Places that can be routed to |
| `GET\|POST /maps/{id}/routes`, `/malls/{ref}/routes` | Plan a route (`from`, `to[]`, `step_free`, `cost`) |
| `GET /checkpoints/{slug}` | QR slug to start place |
| `GET /closures`, `PATCH /edges` | Read or set closures |
| `/maps/{id}/annotations` (CRUD) | Shop signs and ads in 3D |
| `POST /embed-links` | Signed iframe link |

**Main app:** about 258 server-rendered routes and no JSON API. The key ones:

- `/malls/{mall}/map` and `/malls/{mall}/map/qr/{slug}`
- `/malls/{mall}/products` and `/malls/{mall}/products/compare`
- `/malls/{mall}/shops`
- `/account/...`, `workspace/shops/{shop}/...` and `/admin/malls/{mall}/...`

## 8. Features status

| Feature | Status | Where |
|---|---|---|
| Accounts, directory, catalogue, compare | done | `AccountsAccess`, `MallShopDirectory`, `ProductsCatalogue` |
| Verified reviews, moderation | done | `PurchaseVerification`, `ReviewsModeration` |
| Shop operations, mall admin | done | `ShopOwnerOperations`, `MallOwnerAdmin` |
| Analytics and forecasting | done (simulated data) | `AnalyticsReports` |
| AI assistant | done (keyword retrieval) | `ChatbotRag` |
| LiDAR-to-graph pipeline | done | `tools/blender/ism_map.py` |
| Routing, QR, closures, 2D map, map editor | done | `map-service` |
| WebAR directions | partial (no real-phone test) | `map-service/public/ar` |
| Signs and ads in AR | planned | not found |
| Parking occupancy | stub (simulated) | `SimulatedOccupancyFeed` |
| Route back to a parked car | planned | not found |
| Personal recommendations | planned (opt-in stored only) | not found |
| Payments, POS | not found | not found |

## 9. Known gaps & limitations

- No TODO or FIXME markers in the code; gaps are listed in `DOCS/PROGRESS.md`.
- **Positioning:** one QR line-up, no re-localisation, AR accuracy unmeasured.
- **Map data:** one real floor, so no lifts on real data; route steps in English only.
- **Facilities:** the main app's `facilities` and the map's facility anchors are linked by name only.
- **Assistant:** its "directions" open shop pages, not map routes (`NavigationHandoff`). No embeddings.
- **Unused data:** `route_mode` and `ar_preferred` are stored but unused.
- **Map service:** every map-service account is an administrator. three.js comes from a CDN.
- **Simulated data:** analytics and forecasts run on simulated history.
- **Mobile layout:** pages are wider than a 390 px phone.
- **Not found:** crowd density, footfall sensing, evacuation routing.

## 10. How to run

```bash
# Main app: PHP 8.3+, Composer, Node 22, Docker
composer install && cp .env.example .env   # set DB_PASSWORD
php artisan key:generate && docker compose up -d
php artisan migrate:fresh --seed && npm install && npm run build
composer run dev                           # port 8000

# Map service (in map-service/)
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --seed                 # admin@map.test / password
php artisan serve --port=8100
php artisan map:import ../tools/blender/work/sample/package --name=Sample --mall=niagara-city-mall --publish
# Create a key at /admin/api-keys; set MAP_SERVICE_URL and MAP_SERVICE_KEY in the main .env

# Tests
php artisan test                           # in each app
```

## 11. Extension points

| Module | Natural plug-in point |
|---|---|
| Crowd density | Scale `expected_seconds` in `RouteGraph::load()`. `EdgeStatusService` and `PATCH /edges` already push live edge state. Counts could go through the `VisitorActivity` event. |
| Recommendations | Favourites, lists and `activity_view_events` via `CatalogueLookup`. Show them in the assistant's `ProductTool` (`message_recommendations` exists). |
| Parking | Replace `SimulatedOccupancyFeed`. Anchor zones as map points so a saved spot can be routed to. |
| Evacuation | Route to `facility-type:exit` (many targets); closures model blocked corridors. |
| AR | `public/ar/`. Signs and ads already have 3D poses; every QR could correct drift. |
| BLE, Wi-Fi or PDR positioning | Add a place kind to `PlaceResolver::KINDS` (for example `xy:floor,x,y`, snapped to the nearest node). |
| Chatbot | Add a tool in `ToolRouter`. Point `NavigationHandoff` at `/malls/{mall}/map?to=unit:…`. Add embeddings as a `ChunkSearch` implementation. |
