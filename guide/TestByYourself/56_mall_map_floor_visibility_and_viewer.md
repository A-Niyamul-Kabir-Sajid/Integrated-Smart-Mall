# 56 Visitor map floor visibility and 3D ISM Map Viewer routing

**Covers:** per-floor visitor map visibility (hiding a floor such as the 4th floor so its 2D plan, 3D model, routes, QR starting points, and AR directions become unavailable immediately) and routing a mall administrator from Smart Mall into the separate map service's 3D ISM Map Viewer (`/viewer/index.html?map=<id>`) only when the mall has proper API access
**Needs:** nothing else; this file is self-contained
**Time:** about 15 minutes

## Setup

Run these commands from the Smart Mall project root (`d:\Codes\KUET PROJECTS\3 2 SyStem\Integrated Smart Mall`):

1. Start Smart Mall at `http://127.0.0.1:8000` with `MAP_SERVICE_URL=http://127.0.0.1:8100` in `.env`, run migrations, and verify demo data:
   ```powershell
   php artisan migrate
   php artisan serve --host=127.0.0.1 --port=8000
   ```
2. In a second terminal, start the map service at `http://127.0.0.1:8100`:
   ```powershell
   cd map-service
   php artisan migrate
   php artisan serve --host=127.0.0.1 --port=8100
   ```
3. Find the target mall's ID and public slug (read-only):
   ```powershell
   php artisan tinker --execute="App\Modules\MallShopDirectory\Models\Mall::query()->get(['mall_id','name','slug'])->each(fn(\$m)=>dump(\$m->toArray()));"
   ```
   Copy the mall's `mall_id` (`<MALL_ID>`) and `slug` (`<MALL_SLUG>`), for example Niagara City Mall.
4. Accounts used (password `password` for Smart Mall demo accounts):
   - Mall administrator for `<MALL_ID>` (e.g. `malladmin@smartmall.test` or the demo mall admin in `demo-logins.txt`)
   - A regular customer account (e.g. `customer@smartmall.test`)
   - Map service administrator at `http://127.0.0.1:8100/login` (to issue disposable test API keys; never write real keys into guides or commits)

## Checks

### 1. Hide a floor on Map ads & signs and verify 2D, 3D, routes, QR, and AR become unavailable

1. Sign in to Smart Mall at `http://127.0.0.1:8000/login` as the mall administrator for `<MALL_ID>`.
2. Open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`.
   - Confirm the **Map service connection** card shows **Test connection** (without an extra **Open Map service page** button).
   - Once a mall API key is connected (with 1 or multiple maps/buildings such as Map 1 with 3 floors, Map 2 with 2 floors, Map 3 with 2 floors), confirm **Connected maps & buildings** displays one card per map showing each map's **Configure map in 3D Viewer** button, **Add ad or sign**, and **Visitor map floor visibility** with the actual **floor names from that map**.
3. Uncheck one floor on a specific map (for example, the 4th floor or `F1` on Map 2) and click **Save floor visibility**.
   - **Expected:** A dismissible (`×`) green confirmation toast floats pinned at the top of the screen naming the hidden floor (visible regardless of scroll position), and that floor's badge changes to **Hidden · 3D & AR unavailable** only on that map (leaving another map's floor with the same code untouched).
4. Open the visitor map at `http://127.0.0.1:8000/malls/<MALL_SLUG>/map` (no server restart or config clear).
   - **Expected:**
     - If multiple published maps are granted to the mall's API key, a **Map** switcher bar lets the visitor switch between them.
     - Selecting a starting point on one map and an ending point on another map prompts: **Connect two map feature is not implemented yet.**
     - An **AR navigation** button is visible in the map toolbar (and inside the embedded map). Only choosing **To** (destination) is required (`From` is optional): clicking **AR navigation** on a desktop/non-Android browser reports **AR navigation is only available in Chrome on an Android phone (WebAR)**; on an Android phone with Chrome WebAR, it opens the WebAR navigation session immediately.
     - The hidden floor's button in the floor switcher and Floors list is disabled and labeled **Unavailable (3D & AR off)**.
     - Inside the embedded map frame, the hidden floor does not appear in the floor tabs, directory, 2D plan, or 3D model switcher; routes and AR directions to the hidden floor are unavailable.
5. If the map has an active QR checkpoint on the hidden floor, open `http://127.0.0.1:8000/malls/<MALL_SLUG>/map/qr/<QR_SLUG>`.
   - **Expected:** Smart Mall does not start directions on the hidden floor and shows the notice **That floor is currently unavailable on the visitor map. Choose another floor or location.**
6. Return to `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`, re-check the hidden floor, and click **Save floor visibility**.
   - **Expected:** The floor returns immediately to **Visible to visitors (2D, 3D & AR)** and becomes available again on `http://127.0.0.1:8000/malls/<MALL_SLUG>/map`.

### 2. Route to ISM Map Viewer only when the mall has proper API access

1. On the map service (`http://127.0.0.1:8100/admin/api-keys`), issue a disposable **view-only** key with `maps:read` only, granted your mall's map, and allowed origin `http://127.0.0.1:8000`.
2. In Smart Mall (`http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`), paste the view-only key under **Map service connection** and click **Test and connect** (or **Replace key**).
   - **Expected:** Under **3D map configuration (ISM Map Viewer)**, the **Configure map in 3D Viewer** button is not shown; instead, a note explains that view-only or shared keys cannot open the 3D editor.
3. On `http://127.0.0.1:8100/admin/api-keys`, edit that disposable key (or create a new disposable key) to set **Smart Mall mall ID** = `<MALL_ID>`, grant your mall's map, keep allowed origin `http://127.0.0.1:8000`, and enable at least one configure/sync permission (`displays:sync`, `shops:sync`, `facilities:sync`, `annotations:write`, or `graph:write`). Ensure the map's shop editor is either unassigned or set to `<MALL_ID>`.
4. In Smart Mall (`http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`), connect or re-test the key so Smart Mall verifies the updated permissions.
   - **Expected:** **Configure map in 3D Viewer** appears under **3D map configuration (ISM Map Viewer)**.
5. Sign out of the map service admin (`http://127.0.0.1:8100/logout`) so your browser has NO map-service admin login.
6. Back in Smart Mall on `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`, click **Push shops & facilities to map**.
   - **Expected:** A floating green toast reports how many shops, facilities, and ads/signs were pushed to the map service (if the mall is not connected or lacks sync abilities, the button is disabled).
7. Click **Add ad or sign** on `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays/create`:
   - Leave **Attach to shop (optional)** on **Mall advertisement / general (not attached to a shop)** for a mall advertisement (shows **Mall advertisement** in the table), OR pick a shop of the mall to create a **Shop advertisement** (shows **Shop advertisement** + the shop's name in the table).
8. Back on `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`, click **Configure map in 3D Viewer**.
   - **Expected:**
     - Smart Mall requests a short-lived signed launch link server-side and opens `http://127.0.0.1:8100/viewer-launch/<MAP_ID>?...` in a new tab, redirecting directly to `http://127.0.0.1:8100/viewer/index.html?map=<MAP_ID>`.
     - The 3D ISM Map Viewer loads your mall's map package in standalone mode: **no back button**, **no clickable title link**, and **no map-service admin page links** (even if you were also signed in to port 8100).
     - Your pushed shops and facilities appear under **Mall facilities** and the shop pickers; selecting an **Advertisement** in the 3D Viewer lets you pick either **Mall advertisement (no shop)** or any synced mall shop (**Shop advertisement**).
     - Edit controls strictly match your API key's permissions (for example, `displays:sync` enables Mall ads & signs placement, `shops:sync` enables shop entrance assignment, `facilities:sync` enables facility placement, `annotations:write` enables adding/editing signs & ads, and `graph:write` enables points, paths, QR codes, closures, and graph edits). Any disallowed edit endpoint is also refused with HTTP `403`.

### 3. What must be refused

1. When the mall has no per-mall API key connected (Disconnected, Not connected, or Shared fallback), confirm **Add ad or sign**, **Configure map in 3D Viewer**, and **Save floor visibility** (plus floor checkboxes) are all **disabled/unclickable** on `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`.
2. Paste a shortened 12-character `Key prefix` (e.g. `ism_UE9Cwvpj` copied from an existing row on `http://127.0.0.1:8100/admin/api-keys`) into **Map service API key** and click **Test and connect**.
   - **Expected:** Rejected with a clear explanation that it is a shortened 12-character key prefix rather than the full 44-character API key shown once at creation.
3. While holding a scoped 3D Map Viewer session on port 8100 (without logging in to `/login`), try opening `http://127.0.0.1:8100/admin/api-keys` and `http://127.0.0.1:8100/admin/maps`.
   - **Expected:** Both redirect to `http://127.0.0.1:8100/login` (strictly refused).
4. In another browser session, sign in to Smart Mall as a regular customer (`customer@smartmall.test`) or an admin of another mall, and open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`.
   - **Expected:** HTTP `403 Forbidden`. Submitting `PUT /admin/malls/<MALL_ID>/map-displays/floors` or `POST /admin/malls/<MALL_ID>/map-displays/viewer` is also refused with `403`.
5. Revoke the disposable API key on `http://127.0.0.1:8100/admin/api-keys`, then reload `http://127.0.0.1:8100/viewer/index.html?map=<MAP_ID>`.
   - **Expected:** The viewer immediately loses access (`401`) and cannot read or save changes to the map.

## Automated tests covering this guide

- Smart Mall: `tests/Feature/Modules/MallOwnerAdmin/MapFloorVisibilityAndViewerTest.php`
- Map service: `map-service/tests/Feature/HiddenFloorAndViewerLaunchTest.php`

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
