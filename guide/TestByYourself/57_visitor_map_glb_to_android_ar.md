# 57 Visitor map workflow: one GLB to 2D, 3D, routes, and Android WebXR AR

**Covers:** EPIC-05 / EPIC-15, `app/Modules/MapsNavigation`, and `map-service/` (`GlbImporter`, `GlbPlanRenderer`, `MapEditService`, `EmbedController`, `ar.js`)
**Automated tests:** `map-service/tests/Unit/GlbPlanRendererTest.php`, `map-service/tests/Feature/FloorPlanSyncTest.php`, `map-service/tests/Feature/GlbStoreyImportTest.php`, `map-service/tests/Feature/MultiFloorWorkflowTest.php`, `map-service/tests/Feature/GraphEditTest.php`, `map-service/tests/Feature/EmbedTest.php`, `map-service/tests/Feature/ArDirectionsTest.php`, `map-service/tests/Feature/AdminThemeTest.php`, `map-service/tests/Feature/MapRenameApiTest.php`, `map-service/tests/js/visitor-map.test.mjs`, `map-service/tests/js/ar.test.mjs`, `tests/Feature/Modules/MapsNavigation/MallMapPageTest.php`, `tests/Feature/Modules/MallOwnerAdmin/MapRenameTest.php`, and `tests/Feature/WebFaviconTest.php`
**Needs:** nothing else; this file is self-contained. Part B (live phone AR) also needs an ARCore-supported Android phone with Chrome and Google Play Services for AR, a USB cable, a printer, and tape.
**Time:** about 25 minutes on desktop; +30 minutes with an Android phone.

## What you are proving

1. Uploading **one** raw multi-storey `.glb` scan creates distinct floors (`G`, `F1`…) with both 3D floor models **and** aligned, ceiling-free 2D floor plans derived from the same geometry.
2. Visitors can immediately explore the published map in **2D** and **3D** by floor without any drawn walkways, without camera permission, and without any separately uploaded floor-plan image, preserving the selected floor and destination across view toggles.
3. Once an administrator places an active QR checkpoint, draws connected walkways (and an explicit stair or lift connector between floor landings for two storeys), and links a destination, visitors see the 2D/3D route; on a supported Android Chrome phone, **View in AR** launches the top-level WebXR page, anchors at the printed QR sign, renders floor-aligned arrows along the real corridor, and recovers cleanly from errors and exit.

## Setup

Use disposable SQLite databases so existing maps, keys, and editor work stay untouched.

1. In `map-service/`, create a throw-away SQLite database, generate the disposable two-storey test scan (`Two storeys.glb`), create a key for `niagara-city-mall`, and start the map service on port `8100`:

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$mapDb = (New-TemporaryFile).FullName
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = $mapDb
$env:DB_URL = "sqlite:///" + ($mapDb -replace '\\', '/')
php artisan config:show database.connections.sqlite
php artisan migrate --seed --no-interaction
php artisan tinker ..\guide\TestByYourself\scripts\make-storey-scans.php
php artisan api-key:create "Smart Mall Niagara" --ability=maps:read --origin=http://127.0.0.1:8000
php artisan serve --host=127.0.0.1 --port=8100
```

**Expect:** `config:show` prints `driver .. sqlite` and a temporary database path. Copy the printed `ism_...` API key. `make-storey-scans.php` writes `tools/blender/work/manual50/Two storeys.glb`.

2. In a second PowerShell window at the repository root, start the Smart Mall app with `MAP_SERVICE_URL=http://127.0.0.1:8100` and `MAP_SERVICE_KEY=<the ism_ key>` in `.env` (or on a throw-away SQLite database):

```powershell
php artisan config:clear
php artisan migrate:fresh --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

3. Verify the connection from the repository root:

```powershell
php artisan maps:service-check
```

**Expect:** `Connected. Published maps:` (none yet until you publish your map).

Accounts:
- Map service administrator: `admin@map.test` / `password` at <http://127.0.0.1:8100/login>
- Smart Mall mall administrator (if configuring per-mall key in UI): sign in at <http://127.0.0.1:8000/login> (see `guide/TestByYourself/55_mall_map_service_api_key.md`)
- Visitors need no account.

## Steps

### 1. Upload one multi-storey GLB and publish with zero walkways

1. Sign in at <http://127.0.0.1:8100/login> as `admin@map.test` / `password` to open <http://127.0.0.1:8100/admin/maps>.
2. In **Import a map**, choose `tools/blender/work/manual50/Two storeys.glb` (or a **copy** of your multi-storey scan, e.g. `Lsh45 copy.glb`), name it `Two storey check`, and click **Import**.

**Expect:** `Imported “Two storey check” as a draft with 2 floors: G and F1. Open it in the 3D editor to draw its walkways.` The row shows **draft**, floors `G, F1`, and `0 nodes · 0 walkways · 0 QR codes`.

> **Upgrading an older single-floor import:** An earlier import that stored the entire two-storey building under `G` is never overwritten in place. Import the raw `.glb` scan again under a **new name**, verify both detected floors (`G` and `F1`), recreate or verify walkways/checkpoints/connectors on the new draft, and publish it when ready.

3. Click **Edit** on `Two storey check`, set **Mall slug** to `niagara-city-mall`, and click **Save changes**.
4. Open **Edit** again and click **Publish** (confirm **OK**).
5. Open <http://127.0.0.1:8100/admin/api-keys>, click **Edit** on `Smart Mall Niagara`, ensure `Two storey check` is checked (or all-maps access is granted) and **Embedded map allowed on** includes `http://127.0.0.1:8000`, and save.

### 2. Visitor 2D & 3D exploration with zero walkways (desktop, no camera)

1. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map> in Chrome without signing in and without granting camera permission.

**Expect:**
- No camera permission prompt appears.
- The embedded map opens on **Ground floor** in **2D** view showing the rendered top-down plan of floor `G` (beige floor interior with dark grey walls and open doorways; no ceiling covering the corridor and no upper-floor bleed).
- Summary and steps say `Directions are not available yet. You can explore the 2D and 3D floor views.`
- There is **no** straight-line route drawn and **no** **View in AR** button.

2. Click **3D**, drag to orbit, and inspect the lower storey. Then click **First floor**.

**Expect:** The view switches cleanly to `F1` in 3D, isolating the upper storey. Click **2D**: the view returns to `First floor` in 2D (selected floor is preserved), showing `F1`'s top-down plan, and automatically checks the map service so any updated 2D plan generated from the 3D `.glb` (or map name/destination edit) appears without reloading the whole page. Zoom with **+**, **−**, **Fit**, wheel, or drag.

> **Existing GLB imports without 2D plans:** If you connect an older GLB import whose `floors/` folder only contains `.glb` models (such as an earlier two-floor `Lsh45` package), opening the visitor 2D view automatically generates and caches aligned `floors/{CODE}_plan.png` images from each floor's 3D `.glb` on first load, and regenerates them automatically whenever a floor `.glb` file or floor code/height changes (without overwriting authored Blender plans).

### 2b. Mall admin renames the map

1. Sign in to Smart Mall as the mall administrator for `niagara-city-mall` and open <http://127.0.0.1:8000/admin/malls/niagara-city-mall/map-displays>.
2. Ensure the mall's connected API key has editor/sync permissions (such as `shops:sync` or `displays:sync`) and owns the published map. Under the connected map card, expand **Rename map**, change **Map name** (for example to `Niagara Grand Atrium`), and click **Save name**.
3. Open or switch back to <http://127.0.0.1:8000/malls/niagara-city-mall/map> (or toggle **3D** → **2D** on an already-open tab).

**Expect:** Smart Mall confirms `Map renamed to “Niagara Grand Atrium”.`, updates the connected map heading immediately, and the visitor map heading updates to `Niagara Grand Atrium`.

### 3. Author the minimum navigable route (QR checkpoint, walkways, destination, connector)

1. On <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on `Two storey check`.
2. Switch **View → Floor** to **G · Ground floor**. Click **＋ Path**, click along the ground-floor corridor (for example `(2, -1.5)`, `(12, -1.5)`, `(22, -1.5)`), and click **Finish path**.
3. Click **＋ QR code**, click a wall face near `(2, -1.5)`, enter code `G-C01` and name `Ground Entrance QR`, verify **Height** is `1.4`, and click **Save QR code**.
4. Switch **View → Floor** to **F1 · First floor**. Click **＋ Path**, click along the first-floor corridor (for example `(12, -1.5)`, `(22, -1.5)`), and click **Finish path**.
5. Click **＋ Point**, click on `F1` near `(22, -1.5)`, choose `Shop entrance`, enter Name `Upper Shop Door`, Unit code `F1-201`, tick **Main door**, and click **Save point**.
6. Reload the 3D editor (`F5`), select **F1 · First floor**, and confirm `Upper Shop Door` remains on `F1` at `F1`'s height.
7. **Verify disconnected cross-floor refusal:** Open <http://127.0.0.1:8000/malls/niagara-city-mall/map>, choose **From** `Ground Entrance QR (G)`, **To** `Shop F1-201`, and click **Show route**.

**Expect:** No straight line across floors; an error message explains there is no open route (`There is no open route from Ground Entrance QR to Shop F1-201.`), and **View in AR** stays hidden.

8. Return to the 3D editor (`All floors`), click **✎ Graph**, click the landing node on `G` near `(12, -1.5)`, expand **Connect to another floor (stairs / lift)**, choose `Lift / elevator (step-free)` (or `Stairs`), enter Name `Central Lift`, click **Pick landing on other floor…**, and click the landing node on `F1` near `(12, -1.5)`.

**Expect:** A violet dashed connector line joins the `G` and `F1` landings and appears in **Graph changes** with **Edit** and **Undo**.

### 4. Verify 2D/3D route calculation and landmark alignment (desktop)

1. Reload <http://127.0.0.1:8000/malls/niagara-city-mall/map>.
2. Choose **From** `Ground Entrance QR (G)`, **To** `Shop F1-201`, and click **Show route**.

**Expect:**
- Route summary shows distance and minutes (`Ground floor → First floor`).
- On **Ground floor** in **2D**, the blue route leads along the `G` walkway to the lift landing with a purple **↑ First floor** link; clicking it switches to **First floor**, where the route continues from the `F1` landing to the red destination marker at `Shop F1-201`.
- Toggle **3D** and **2D** and confirm the selected floor (`First floor`) and destination (`unit:F1-201`) stay selected, and the blue route tube aligns with the 3D floor corridors.
- Pick two recognizable landmarks per floor (e.g. corridor ends and doorways) and verify the QR marker, landings, and shop entrance sit at the exact same corridor positions in 2D and 3D.
- On desktop, **View in AR** stays hidden.

### 5. Mobile reachability setup (choose one path)

#### Path A: Local USB Android testing (`adb reverse`)

> **Important:** On an Android phone, `http://127.0.0.1:8000` and `http://127.0.0.1:8100` refer to **the phone itself**, not your computer, unless USB port forwarding is configured. Do **not** use a plain `http://192.168.x.x` LAN address: Chrome only enables WebXR `immersive-ar` and camera access in a **secure context** (`https://` or `http://127.0.0.1`).

1. Enable **USB debugging** on the Android phone and connect it to the computer via USB.
2. Run:

```powershell
adb devices
adb reverse tcp:8000 tcp:8000
adb reverse tcp:8100 tcp:8100
```

3. Verify from Chrome on the phone that both <http://127.0.0.1:8000/malls/niagara-city-mall/map> and <http://127.0.0.1:8100/docs> load cleanly. (Re-run both `adb reverse` commands if the USB cable is disconnected.)

#### Path B: Public HTTPS deployment

1. Deploy Smart Mall and `map-service` behind valid HTTPS origins (e.g. `https://mall.example.com` and `https://maps.example.com`).
2. Set `MAP_SERVICE_URL=https://maps.example.com` and the mall's API key (never exposed to browser code) in Smart Mall.
3. On <http://127.0.0.1:8100/admin/api-keys> (or production `/admin/api-keys`), ensure **Embedded map allowed on** lists `https://mall.example.com`, and verify `APP_URL` / QR base URL resolves over HTTPS from mobile data/Wi-Fi.

### 6. Print/mount the QR checkpoint and run live Android WebXR AR (Part B)

1. In the map service admin at <http://127.0.0.1:8100/admin/maps>, open **Edit** on `Two storey check` → **QR codes** → open `G-C01` and click **Print sign at real size**.
2. Print at **100% / Actual size** (not "Fit to page"). Measure the black square with a ruler: it must be **18 cm** (±2 mm).
3. Tape the sign upright on a wall at **1.40 m** from the floor to the square's centre, facing the open room/corridor to match the yaw saved in step 3.3.
4. On the Android phone in **Chrome**, open the QR code's Smart Mall address (`http://127.0.0.1:8000/malls/niagara-city-mall/map/qr/<slug>`).
5. Choose **To** `Shop F1-201` (or a same-floor shop) and tap **Show route**.

**Expect:** **View in AR** appears beside **Show route**.

6. Tap **View in AR**.

**Expect:** A top-level map-service tab opens (`/embed/maps/<id>/ar?...`), showing the destination, route distance/time, **Start AR**, and **Back to the map**. No API key (`ism_`) appears in the URL or page source. In desktop/mobile browser tabs (after hard refresh `Ctrl+F5` if cached), Smart Mall pages (`http://127.0.0.1:8000`) display the teal shopping-bag mall icon and ISM Map Service tabs (`http://127.0.0.1:8100`) display the blue map-pin icon.

7. Tap **Start AR** and tap **Allow** when Chrome asks for camera permission.
8. Move the phone slowly pointing at the floor until the blue ring appears (`Floor found.`), then point the camera at the mounted `G-C01` QR sign from ~0.5 m slightly to one side (or hold the phone flat against the sign and tap **Align**).

**Expect:**
- After 6 stable sightings (or touch align), a blue square frame anchors onto the printed QR sign, and pulsing blue floor arrows appear along the corridor direction toward the destination/lift.
- **Turning the phone in place** rotates the camera view naturally without dragging or rotating the anchored route away from the corridor.
- Walking to the lift triggers the multi-floor banner (`Take Central Lift up to First floor. Then line up at a QR code on First floor.`).
- Tapping **Exit** ends the WebXR session and releases camera/XR resources; tapping **Back to the map** returns to the 2D/3D map.

### 7. Recovery checks on Android

1. **Permission denied:** Deny camera permission in Chrome site settings for `127.0.0.1:8100` and tap **Start AR**. **Expect:** Clear message explaining camera access was denied and offering **Back to the map** for 2D directions; page stays usable.
2. **Unreadable / foreign QR:** Point the camera at a QR code belonging to another map or random text. **Expect:** `This QR code is not on this map.` and no anchor change.
3. **Tracking loss:** Cover the camera lens for ~3 seconds during active AR. **Expect:** `Tracking lost. Move the phone slowly and point it at the floor.` appears and clears once tracking recovers; **Re-align** remains available.
4. **Expired link:** Wait > 15 minutes (or tamper with `signature=` in the AR URL) and open it. **Expect:** HTTP 403 (`This AR link is no longer valid. Go back to the map and tap View in AR again.`).

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Visitor (desktop) | Open <http://127.0.0.1:8000/malls/niagara-city-mall/map> and compute a route | No **View in AR** button on desktop; browsing 2D/3D works without camera access |
| Visitor | Open <http://127.0.0.1:8000/malls/niagara-city-mall/map> on a zero-walkway published map | 2D and 3D views work; directions show unavailable state; no straight-line route |
| Map admin | Try connecting `G` and `F1` with `Connect two nodes` (`connect`) instead of `Add stairs / lift between floors` | Refused (`A walkway joins two nodes of the same floor…`) |
| Map admin | Try adding `Add stairs / lift between floors` (`add_connector`) between two nodes on the same floor, or a `both`-way escalator | Refused with clear validation error |
| Mall admin (read-only key) | Open `/admin/malls/niagara-city-mall/map-displays` with a `maps:read`-only key and attempt **Rename map** | Control disabled (`Requires editor or sync permissions for this map.`); direct `PATCH` returns validation error (`missing_ability`) |
| Mall admin (duplicate name) | Submit a map name already used by another map in map-service | Redirects back with `Another map already has this name.` in **Rename map**; original name stays unchanged |
| Admin of another mall | Submit `PATCH /admin/malls/niagara-city-mall/map-displays/maps/<id>/name` while signed in as another mall's admin | HTTP 403 Forbidden |
| Visitor (phone) | Open `http://192.168.x.x:8000/malls/niagara-city-mall/map` over Wi-Fi without HTTPS or `adb reverse` | **View in AR** is absent (not a secure context) |
| Visitor | Point AR camera at a QR code from a different map | `This QR code is not on this map.` and route does not anchor |

## If something looks wrong

- **503 "The map is not available right now":** Run `php artisan maps:service-check`; verify the key in `.env` (or mall **Map service** settings) is active, granted to the published map, and allows `http://127.0.0.1:8000`.
- **Phone cannot reach `127.0.0.1:8000` or `:8100`:** Re-run `adb reverse tcp:8000 tcp:8000` and `adb reverse tcp:8100 tcp:8100`.
- **No **View in AR** button on Android:** Ensure you opened `http://127.0.0.1:8000` (secure context), are using Chrome on an ARCore-supported phone with Google Play Services for AR installed, and have computed an active route (`Show route`).

## Result

Date: ____  Tester: ____  Device / Chrome version: ____  Pass / Fail: ____  Notes: ____
