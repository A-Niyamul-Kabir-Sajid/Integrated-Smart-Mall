# 18 Facility finder and facility administration

**Covers:** EPIC-09 ISM-92 (ISM-93, ISM-94) and ISM-98 (ISM-99), MallShopDirectory facilities, ParkingFacilities screens, MapsNavigation (facility sync) and the map service's facilities (step 5), decisions D-013 and D-033
**Automated tests:** `tests/Feature/Modules/MallShopDirectory/Services/FacilityServiceTest.php`, `tests/Feature/Modules/ParkingFacilities/FacilityAdminTest.php`, `tests/Feature/Modules/ParkingFacilities/FacilityFinderTest.php`, `tests/Feature/Security/RouteProtectionTest.php`, `tests/Feature/Modules/MapsNavigation/FacilitySyncTest.php`; map service: `map-service/tests/Feature/FacilitySyncApiTest.php`, `map-service/tests/js/map-lists.test.mjs`
**Needs:** nothing else; this file is self-contained
**Time:** about 10 minutes, 40 with step 5 (the map)

## What you are proving

Anyone can find washrooms, prayer rooms, information desks, exits, ATMs and lifts by type and floor, including whether they are step-free or temporarily closed. Mall administrators, and only they, add and edit facilities; a facility can only sit on an active floor of its own mall. Each facility added or changed is sent to the map service once it is saved; an administrator places it on a node of its floor in the 3D editor, and only a placed, open facility is a route destination.

## Setup

1. Docker Desktop running; in the project folder `docker compose up -d`.
2. `php artisan migrate:fresh --seed` (clean demo database; **deletes local data**).
3. `npm run build`.
4. `php artisan serve` and keep it running (<http://127.0.0.1:8000>).

PHP too old (">= 8.4.1" error)? Use `C:\Users\Shomik\.php\8.5\php.exe artisan ...`.

Accounts (password `password`), sign in at <http://127.0.0.1:8000/login>: `mall.admin@demo.test` (Niagara City Mall administrator), `customer@demo.test`, `owner@demo.test`.

### Create the data this file needs

Nothing beyond the demo seed: floors B1 (Basement Parking), G and F1 with eleven facilities, one of them (Baby Care Room) temporarily closed.

## Steps

### 1. Find facilities as a guest

1. Signed out, open <http://127.0.0.1:8000/malls/niagara-city-mall> and press **Facilities** in the header.

**Expect:** <http://127.0.0.1:8000/malls/niagara-city-mall/facilities> lists facilities grouped by floor (Basement Parking, Ground Floor, First Floor). Each shows its type, a "Step-free" badge when accessible, and a short location note (e.g. Washroom "Behind the Food Court entrance"). Baby Care Room shows **Temporarily closed**.

### 2. Filters

1. Type **Toilet** → **Filter**. **Expect:** only the two Washrooms (G and F1).
2. Clear the type, Floor **First Floor** → **Filter**. **Expect:** only First Floor facilities.
3. Tick **Step-free only** with Floor First Floor. **Expect:** the Prayer Room disappears (it is not step-free).
4. Clear filters, tick **Open only**. **Expect:** Baby Care Room disappears.
5. Open <http://127.0.0.1:8000/malls/niagara-city-mall/facilities?type=casino>. **Expect:** refused (redirect back with an error), no crash.

### 3. Keyboard and screen reader

1. Press Tab from the top of the facilities page.

**Expect:** focus moves through the header, Type, Floor, the two checkboxes and **Filter** in order; every control has a visible label.

### 4. Administer facilities

1. Sign in as `mall.admin@demo.test`, open <http://127.0.0.1:8000/account>.

**Expect:** under "Malls you administer", Niagara City Mall has **Facilities** and **Review moderation**.

2. Press **Facilities** (<http://127.0.0.1:8000/admin/malls/...ID.../facilities>).

**Expect:** a table of all eleven facilities and below it **Parking zones** (B1-A, B1-B).

3. Press **Add facility**: Name `Second ATM`, Type **ATM**, Floor First Floor, Where exactly `Next to Book Nook`, tick Step-free, press **Add facility**.

**Expect:** "Second ATM was added." and the row in the table. On the customer page (step 1 URL) it appears under First Floor.

4. Press **Edit** on Second ATM, choose Status **Archived**, press **Save facility**.

**Expect:** the row is greyed out as Archived and it disappears from the customer page.

### 5. Facilities on the map (ISM-94, D-033)

This step needs the map service. Prepare it first; it uses its own throw-away database and does not touch your other data.

**Window 1** (repository root): `php artisan tinker guide/TestByYourself/scripts/show-links.php` and note `MALL_ID` (the line `Mall id`).

**Window 2: the map service (port 8100).** Port 8100 must be free.

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = (New-TemporaryFile).FullName
php artisan migrate --seed --no-interaction
$pkg = Join-Path $env:TEMP "check18-package"
php -r "require 'vendor/autoload.php'; `$p = Database\Factories\MallMapFactory::pilotPackage(); @mkdir('$pkg/floors', 0777, true); file_put_contents('$pkg/map_package.json', json_encode(`$p)); foreach (`$p['floors'] as `$f) { foreach (['plan.png','graph_preview.png','model.glb'] as `$n) { file_put_contents('$pkg/floors/'.`$f['floor_code'].'_'.`$n, 'x'); } }"
php artisan map:import $pkg --name="Facility check map" --mall=niagara-city-mall --publish
$map = php artisan tinker --execute 'echo App\Models\MallMap::where("name", "Facility check map")->value("id");'
"MAP_ID $map"
php artisan api-key:create "Niagara City Mall" --ability=maps:read --ability=facilities:sync --map=$map --mall-id=<MALL_ID>
php artisan api-key:create "Reader only" --ability=maps:read --map=$map
php artisan serve --host=127.0.0.1 --port=8100
```

Replace `<MALL_ID>`. **Expect:** "Imported …", `MAP_ID`, and two keys starting with `ism_`, shown once: note them as `SYNC_KEY` and `READ_KEY`. The map has floors `G` and `1`; a facility on the Smart Mall floor `G` can be placed on it.

**Window 1 again.** Add to `.env` (remove them after the check), then `php artisan config:clear` and restart `php artisan serve`:

```text
MAP_SERVICE_URL=http://127.0.0.1:8100
MAP_SERVICE_KEY=<READ_KEY>
MAP_SERVICE_KEYS=<MALL_ID>=<SYNC_KEY>
QUEUE_CONNECTION=database
```

**Window 3:** `php artisan queue:work --tries=6` at the repository root; keep it open.

**Window 4 (API calls):**

```powershell
$api = "http://127.0.0.1:8100/api/v1"
$sync = @{ Authorization = "Bearer <SYNC_KEY>"; Accept = "application/json" }
$read = @{ Authorization = "Bearer <READ_KEY>"; Accept = "application/json" }
$map = "<MAP_ID>"
```

Map service account: `admin@map.test`, password `password`, at <http://127.0.0.1:8100/login>.

1. Sign in to the map service, open <http://127.0.0.1:8100/admin/maps>. Click **Edit** on "Facility check map", write `<MALL_ID>` in **Shop editor mall ID**, and click **Save changes**.

**Expect:** "Saved settings for “Facility check map”: shop editor set to <MALL_ID> (shops and entrances kept).". This mall now edits the map's directory: shops and facilities.

2. Window 1: `php artisan maps:register niagara-city-mall --only=facilities`.

**Expect:** "Mall “Niagara City Mall”, id <MALL_ID>" and a table of the mall's facilities that are not archived (Second ATM from step 4 is not there), each `attached to 1 map`. Run it again: each says `already on 1 map`. Nothing is listed twice.

3. As `mall.admin@demo.test`, on the facilities page of step 4.2 press **Add facility**: Name `Map Check Washroom`, Type **Toilet**, Floor Ground Floor, tick Step-free, **Add facility**.

**Expect:** "Map Check Washroom was added." and window 3 shows one `SyncFacilityToMapService` job DONE. Window 4: `(Invoke-RestMethod "$api/maps/$map/facilities" -Headers $sync).data | Where-Object name -eq 'Map Check Washroom' | Select-Object facility_id, floor_code, placement` shows floor `G` and `not_placed`. Note its id as `CHECK_ID`.

4. Not placed yet, so it is no destination: `Invoke-RestMethod "$api/maps/$map/routes?from=node:G-C01&to=facility-id:<CHECK_ID>" -Headers $read`.

**Must be refused:** 422, `reason` `unknown_place`.

5. On the Maps page click **Open 3D editor** on "Facility check map". In the sidebar, **Mall facilities** lists every registered facility with its type, floor, status and "not placed: link it to a node on floor …"; the count says how many are still to place. Type `map check` in its search box: only Map Check Washroom stays.

6. In **Map points and edits**, choose **All**, type `G-N0002` and click its row. In the node panel, **Facility** offers **None** and the facilities of floor G only. Choose **Map Check Washroom, toilet**, click **Save facility**.

**Expect:** "G-N0002: Map Check Washroom placed here. Its walkways did not change." Its row in **Mall facilities** now says "placed at G-N0002". The route call of step 4 now answers with a route whose last stop is `G-N0002`.

7. Smart Mall app: **Edit** Map Check Washroom, Status **Temporarily closed**, **Save facility**. **Expect:** a job DONE in window 3; the editor row (reload the editor) says "temporarily closed · placed at G-N0002"; the route call answers 422 `closed`. Set Status **Open** again and save: the route works again.

8. **Edit** it again, Floor **First Floor**, save. **Expect:** after the job, the editor row says "moved to floor F1: place it again" and the route call answers 422 `unknown_place`: visitors are not sent to the old floor. Set Floor **Ground Floor** again and save: the row says "placed at G-N0002" again (the link was kept) and the route works.

9. In the editor open `G-N0002`, choose **None** under **Facility**, **Save facility**. **Expect:** "G-N0002: Map Check Washroom unlinked. The node and its walkways stay." The node and its walkways are still drawn; the row says "not placed"; the route call answers 422 `unknown_place`.

10. Clean up step 5: remove the four `.env` lines, `php artisan config:clear`, stop windows 2 and 3. The throw-away map database goes with window 2.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| guest | the admin URL from step 4.2 | redirected to sign in |
| `customer@demo.test` | the admin URL from step 4.2 | **403 Forbidden** |
| `owner@demo.test` | the admin URL from step 4.2 | **403 Forbidden** (shop owners do not administer the mall) |
| `mall.admin@demo.test` | on Add facility, change the Floor option value with F12 to an id of another mall's floor (or any random UUID) | "The floor belongs to another mall.", nothing saved |
| Window 4, `READ_KEY` (step 5) | `Invoke-RestMethod "$api/facilities/x-1" -Method Put -Headers $read -ContentType 'application/json' -Body (@{ name = 'Fake'; facility_type = 'toilet'; floor_code = 'G'; is_accessible = $true; status = 'open'; location_note = $null; version = 1 } \| ConvertTo-Json)` | 403 `missing_ability`; nothing listed |
| Window 4, `SYNC_KEY` (step 5) | `Invoke-RestMethod "http://127.0.0.1:8100/admin/maps/$map/facilities/<CHECK_ID>/node" -Method Put -Headers $sync -ContentType 'application/json' -Body '{"node_code":"G-N0001"}'` | 401: no key can place a facility; only a signed-in administrator in the 3D editor |
| Window 4, `SYNC_KEY` (step 5, while it is placed) | `Invoke-RestMethod "$api/maps/$map/facilities/<CHECK_ID>" -Method Delete -Headers $sync` | 409 `still_linked`: unlink it in the editor first |

## If something looks wrong

- No **Facilities** link in the header: run `npm run build` and hard-reload.
- Step 5: nothing reaches the map service? Is window 3's worker running, did you run `php artisan config:clear` after editing `.env`, and is `MAP_SERVICE_KEYS` the mall id `show-links.php` prints? `maps:register` saying "on no map: the mall edits no map yet" means step 5.1 was skipped.
- A failed job: `php artisan queue:failed` lists it, `php artisan queue:retry all` sends it again.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
