# 61 Map service: Test directions on published and draft maps

**Covers:** EPIC-15, Jira ISM-204, the separate app `map-service/` (Maps page **Test directions**, the tester page, its diagnostics)
**Automated tests:** `map-service/tests/Feature/DirectionsTesterTest.php` (guests refused, the Maps page link, the visitors' viewer in the frame with an administrator's token and no AR, a draft opens for administrators only and a visitor's key token still refuses it, the token is tied to its map, ends with the administrator, cannot be altered and expires, diagnostics give the planner's own route with each segment adding up to the total, the graph summary, step-free by the lift, and the reason a place cannot be reached: closed walkways, only non-step-free connectors, only one-way walkways, separate parts; an unknown place and bad input), `map-service/tests/js/directions-test.test.mjs` (the panel describes each route posted by the frame, ignores a slower older answer and messages from other windows, explains a refusal, remembers the switch), `map-service/tests/js/visitor-map.test.mjs` (the visitors' map itself)
**Needs:** nothing else; this file is self-contained
**Time:** about 25 minutes

## What you are proving

A signed-in map-service administrator opens **Test directions** for any map, published or draft, and asks for routes in the very map visitors get. The routes come from the visitors' route engine; nothing is saved. With **Show diagnostics** on, the page lists the graph (nodes, floors, walkways open and closed, lifts and escalators, QR codes), every segment of the route with its length and time, the connectors taken and, when a place cannot be reached, why. Drafts stay private: visitors and API keys still cannot open them, and the tester offers no AR link.

## Setup

1. Install PHP 8.3 or newer, Composer, Blender 4.2 or newer (`winget install --id BlenderFoundation.Blender` if missing), and Chrome or Edge.
2. In PowerShell at the repository root, build the two-floor test mall from the tracked Blender test, import it twice into the map service on a throw-away database (once published, once as a draft) and start it on port 8100:

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
Remove-Item -Recurse -Force tools/blender/work/manual61 -ErrorAction SilentlyContinue
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep tools/blender/work/manual61
if ($LASTEXITCODE -ne 0) { throw "Blender package check failed" }
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = "$env:TEMP\check61.sqlite"
Set-Content $env:DB_DATABASE ""
php artisan migrate --seed --no-interaction
php artisan map:import ../tools/blender/work/manual61/package --name="Tester mall" --mall=check61-mall --publish
php artisan map:import ../tools/blender/work/manual61/package --name="Tester draft" --mall=check61-draft
php artisan api-key:create "Guide 61 reader" --ability=maps:read
php artisan serve --host=127.0.0.1 --port=8100 --no-reload
```

**Expect:** the Blender test ends with `66 passed, 0 failed`; `Imported “Tester mall” as <id> (published).` and `Imported “Tester draft” as <id>` (no "published"), each with `Floors: G, 1 · graph: 38 nodes, 77 edges`; a key starting with `ism_` (shown once, keep it). Keep this window open. The throw-away database is `%TEMP%\check61.sqlite`; your normal map-service database is not touched.

Account (map service only): `admin@map.test`, password `password`, sign in at <http://127.0.0.1:8100/login>.

The mall: QR codes `G-C01` "Pillar P3 north row, south face" and `G-C02` on the ground floor, `1-C01` "Side corridor, west wall by the lift" and `1-C02` on the first floor; shops `G-101`, `G-201` and `1-105`; the **Central Lift** (step-free, both ways) and the **East Escalator Up** (up only, not step-free).

## Steps

### 1. Open the tester from the Maps page

1. Sign in at <http://127.0.0.1:8100/login> as `admin@map.test` / `password` and open <http://127.0.0.1:8100/admin/maps>.
2. Open the row of "Tester mall" (**Edit**) and look at its buttons.

**Expect:** a **Test directions** button next to **Closures**. Copy the map's id (the code under its name) and that of "Tester draft"; below they are `<MALL>` and `<DRAFT>`.

3. Click **Test directions** on "Tester mall".

**Expect:** the page **Test directions: Tester mall** at `http://127.0.0.1:8100/admin/maps/<MALL>/directions`, the visitors' map in a frame (From, To, **Step-free**, **Show route**, the floor plan), and a **Diagnostics** card with an unticked **Show diagnostics** and the hint "Choose From and To in the map and press Show route…". No draft notice. The map has **no AR Navigation** button, even after a route is shown.

### 2. A route with diagnostics

1. Tick **Show diagnostics**.
2. In the frame choose From **Pillar P3 north row, south face (G)** (under QR codes) and To **Shop 1-105**, leave **Step-free** off, and press **Show route**.

**Expect:** the map draws the route up the escalator. Under **Diagnostics**:

- **Graph:** Map `published`; Nodes `38 (Ground floor (G): 23 · First floor (1): 15)`; Nodes without walkways `0`; Walkway records `77 open, 0 closed (one per direction)`; Lifts, escalators, stairs `Central Lift (elevator), East Escalator Up (escalator)`; QR codes placed `4`.
- **Route:** `Pillar P3 north row, south face → Shop 1-105: 71.5 m, 67 s, by time; floors G, 1.` and `Takes: East Escalator Up (escalator, G → 1)`.
- A table **11 segments** with columns #, From node, To node, Floor, Length, Time, Step-free, Connector. Row 8 is `G-X-East-Escalator-Up → 1-X-East-Escalator-Up`, floor `G → 1`, `6.4 m`, `13 s`, step-free `no`, connector `East Escalator Up`. Every other row is step-free `yes` with no connector. The lengths add up to 71.5 m (within rounding).

3. The same route in the visitors' own words: the frame's step list says the same total distance and floors.

### 3. Step-free goes by the lift

1. In the frame tick **Step-free** and press **Show route**.

**Expect:** the route now takes the lift. **Route:** `Pillar P3 north row, south face → Shop 1-105: 45.8 m, 69 s, by time, step-free; floors G, 1.`, `Takes: Central Lift (elevator, G → 1)`, **11 segments**; row 6 is `G-X-Central-Lift → 1-X-Central-Lift`, `5.0 m`, `35 s`, step-free `yes`, connector `Central Lift`.

2. Untick **Show diagnostics**.

**Expect:** the diagnostics disappear; the map keeps working. Reload the page: **Show diagnostics** stays unticked. Tick it again and reload: it stays ticked (the choice is remembered in this browser).

### 4. A closed lift, and why the place cannot be reached

1. In a new tab open <http://127.0.0.1:8100/admin/maps/<MALL>/closures>, type `Central` in the search box, and click **Close** on the row whose Start and End are `G-X-Central-Lift` and `1-X-Central-Lift` (in either order).

**Expect:** the lift is listed under **Closed now** (both directions).

2. Back on the tester tab, open <http://127.0.0.1:8100/admin/maps/<MALL>/directions?from=checkpoint:G-C01&to=unit:1-105&step_free=1>.

**Expect:** the frame opens with From, To and **Step-free** already set and asks for the route itself. The map says there is no route. **Diagnostics → No route:** `There is no open step-free route from Pillar P3 north row, south face to Shop 1-105. (unreachable)` and the reasons:

- `From Pillar P3 north row, south face the routes reach 23 of 38 nodes, on floor G; Shop 1-105 is not among them.`
- `Closed walkways block every way there. Closed on the edge of what is reached: G-X-Central-Lift → 1-X-Central-Lift (Central Lift).`

The graph now says `75 open, 2 closed`.

3. In the frame untick **Step-free** and press **Show route**.

**Expect:** a route again, by the escalator (71.5 m, `Takes: East Escalator Up`).

4. Open <http://127.0.0.1:8100/admin/maps/<MALL>/directions?from=checkpoint:1-C01&to=unit:G-101> (going down; the escalator only goes up).

**Expect:** **No route:** `There is no open route from Side corridor, west wall by the lift to Shop G-101. (unreachable)`, `From Side corridor, west wall by the lift the routes reach 15 of 38 nodes, on floor 1; …` and `Closed walkways block every way there. Closed on the edge of what is reached: 1-X-Central-Lift → G-X-Central-Lift (Central Lift).`

5. On the Closures tab click **Reopen** on the lift, then reload the tester tab.

**Expect:** a route down by the lift: `Side corridor, west wall by the lift → Shop G-101: 46.2 m, 69 s, by time; floors 1, G.`, `Takes: Central Lift (elevator, 1 → G)`.

### 5. A draft map, for administrators only

1. Open <http://127.0.0.1:8100/admin/maps/<DRAFT>/directions>.

**Expect:** **Test directions: Tester draft**, the grey badge **draft** and "Visitors cannot open this map. Only signed-in administrators can test it here." Choose From **Shop G-101**, To **Shop 1-105**, press **Show route**: the route draws, and the diagnostics (if ticked) say Map `draft` and `Shop G-101 → Shop 1-105: …`.

2. In the PowerShell window that is free (open a second one in `map-service` if needed), ask the API for the draft with the reader key:

```powershell
curl.exe -s -o NUL -w "%{http_code}`n" -H "Authorization: Bearer ism_...the Guide 61 reader key..." http://127.0.0.1:8100/api/v1/maps/<DRAFT>
curl.exe -s -o NUL -w "%{http_code}`n" -H "Authorization: Bearer ism_...the Guide 61 reader key..." http://127.0.0.1:8100/api/v1/maps/<MALL>
```

**Expect:** `404` for the draft and `200` for the published map: the tester did not publish anything.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Signed out (use a private window) | <http://127.0.0.1:8100/admin/maps/<MALL>/directions> | Sent to the sign-in page |
| Signed out | <http://127.0.0.1:8100/admin/maps/<DRAFT>/directions/viewer> | Sent to the sign-in page; the draft map is not shown |
| Signed out | <http://127.0.0.1:8100/admin/maps/<MALL>/directions/diagnostics?from=checkpoint:G-C01&to[]=unit:1-105> | Sent to the sign-in page; no graph or route data |
| `admin@map.test` | In the browser console of the tester tab: `fetch('/admin/maps/<MALL>/directions/diagnostics?to[]=unit:1-105', {headers: {Accept: 'application/json'}}).then(r => r.status)` | `422`: a request without From is refused and no route is worked out |
| `admin@map.test` | <http://127.0.0.1:8100/admin/maps/<MALL>/directions?from=checkpoint:G-C01&to=unit:Z-999> with diagnostics on | **No route:** `unit:Z-999 is not on this map. (unknown_place)` and no list of reasons |
| `admin@map.test` | In the tester, look for **AR Navigation** after any route | Not there: the tester gives no AR links |
| A visitor with the reader key | `curl.exe` on `/api/v1/maps/<DRAFT>` (step 5) | `404`: drafts stay private |

## If something looks wrong

- The frame stays empty or says the map has expired: the page was open for more than two hours. Reload it.
- **Show diagnostics** says "The diagnostics could not be loaded (419)" or sends you to sign in: your sign-in expired. Sign in again and reload.
- "429 Too Many Requests" on the diagnostics: more than 60 in a minute. Wait one minute.
- Numbers differ slightly from the ones above: the Blender test mall was changed. The segment lengths must still add up to the route's total, and the step-free route must still take the Central Lift.
- `migrate` asks to create the database: the `Set-Content` line did not run in the same window; run the setup block again.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
