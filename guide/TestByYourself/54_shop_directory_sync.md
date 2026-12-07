# 54 Shops on the map: directory sync, entrance assignment and shared opening hours

**Covers:** EPIC-15, Jira ISM-197, decisions D-032 and D-033: MallShopDirectory (shop hours), ShopOwnerOperations (the owner's hours form), MapsNavigation (sync to the map service) and the separate app `map-service/` (attached shops, the 3D editor's **Shop** selector, the `shops:sync` API)
**Automated tests:** Smart Mall app: `tests/Feature/Modules/MallShopDirectory/Services/ShopScheduleTest.php` (the shared schedule contract, saved weekly hours converted), `ShopDirectoryVersionTest.php` (versions raised and announced after commit), `OpeningStatusServiceTest.php`, `ShopOpeningHoursTest.php`, `tests/Feature/Modules/MallShopDirectory/Models/OpeningScheduleMigrationTest.php`, `tests/Feature/Modules/ShopOwnerOperations/ShopProfileTest.php` (the five types and refusals), `tests/Feature/Modules/MallShopDirectory/Http/ShopDetailTest.php`, `MallHomeTest.php`, `tests/Feature/Modules/MapsNavigation/ShopSyncTest.php` (queued sync, retries, late jobs, refusals, a view-only key, the gateway, `maps:shops`, registering approved and activated shops, `maps:register`), `MallMapPageTest.php` (each mall's own key). Map service: `map-service/tests/Feature/ShopSyncApiTest.php`, `ShopEntranceEditorTest.php`, `ShopSignPickerTest.php`, `ApiKeyGrantTest.php`, `map-service/tests/Unit/ScheduleContractTest.php`, `map-service/tests/js/schedule.test.mjs`, `map-lists.test.mjs`, `annotations.test.mjs` and `editor-layout.test.mjs`
**Needs:** nothing else; this file is self-contained
**Time:** about 60 minutes

## What you are proving

- The Smart Mall app attaches its mall's shops to a map of the map service. Each shop is known by its stable id; names and unit codes are only labels.
- An approved shop is registered by itself: it appears in the 3D editor's **Shop** list before it has an entrance, but only on a map its mall edits. A shop detached on purpose stays off until it is attached again, and `maps:register` sends the existing shops and is safe to run twice.
- In the 3D editor a shop entrance gets its shop from a searchable **Shop** list of the attached shops, or stays **Unassigned**. An empty list says so. Several entrances can share a shop and several can be its main door; a route to the shop goes to whichever door is nearest. An old entrance with only a unit code shows "unit G-101 (not linked)" and keeps working.
- In the 3D editor's **Selected** panel, when **Kind** is **Shop sign**, **Shop / unit code (optional)** offers **No shop linked**, one entry per shop-and-unit pair from the map's designated mall directory (including shops with no placed entrance yet, and explicit "No unit code" entries for shops without a code, with no cross-mall leak), and **+ New (not in mall yet)** for provisional unit codes. Choosing a shop copies its name from the Smart Mall app into the sign's **Text**; changing the selection keeps the second line, placement, colours, visibility, schedule and tied node; legacy manual codes and unavailable selections survive unrelated edits.
- One mall edits a map's shop list; another mall's key given the same map only views it, until the map service's administrator hands the list over. Each mall of the Smart Mall app uses its own key, and that key's abilities decide whether the mall only views its map or also sends its shops.
- A shop owner keeps opening hours in one of five forms (always, one time, every day, weekly, each day its own), up to four intervals a day, or none (closed). After the save, a queued job sends the name, unit codes, hours, time zone and a version to the map service, which works out open or closed when visitors ask.
- Renames and new hours keep the assignments; retries, repeats and late, older updates do no harm; clearing and detaching keep the entrance and its walkways; keys without `shops:sync`, for other maps or for a mall that does not edit the map are refused. A closure on one date is the mall suspending the shop. The hours form speaks Bangla.

## Setup

You need three PowerShell windows at the repository root, plus a fourth for API calls. PHP 8.3 or newer, Composer, Node, Docker Desktop and Chrome or Edge. Port 8100 must be free: stop any map service already running there.

### Window 1: the Smart Mall app (port 8000)

1. Docker Desktop running; `docker compose up -d`.
2. `php artisan migrate:fresh --seed` (clean demo database; **deletes local data**).
3. `npm run build`.
4. `php artisan tinker guide/TestByYourself/scripts/show-links.php` and note:
   - `MALL_ID`: the line `Mall id`;
   - `CAFE_ID`: the id after `Cafe Brew [active] id`;
   - `FOOD_ID`: the id after `Food Court [active] id`.

PHP too old (">= 8.4.1" error)? Use `C:\Users\Shomik\.php\8.5\php.exe artisan ...`.

### Window 2: the map service (port 8100) on a throw-away database

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = (New-TemporaryFile).FullName
php artisan migrate --seed --no-interaction
$pkg = Join-Path $env:TEMP "check54-package"
php -r "require 'vendor/autoload.php'; `$p = Database\Factories\MallMapFactory::pilotPackage(); @mkdir('$pkg/floors', 0777, true); file_put_contents('$pkg/map_package.json', json_encode(`$p)); foreach (`$p['floors'] as `$f) { foreach (['plan.png','graph_preview.png','model.glb'] as `$n) { file_put_contents('$pkg/floors/'.`$f['floor_code'].'_'.`$n, 'x'); } }"
php artisan map:import $pkg --name="Sync mall map" --mall=niagara-city-mall --publish
php artisan map:import $pkg --name="Other mall map" --mall=other-mall --publish
$map = php artisan tinker --execute 'echo App\Models\MallMap::where("name", "Sync mall map")->value("id");'
$other = php artisan tinker --execute 'echo App\Models\MallMap::where("name", "Other mall map")->value("id");'
"MAP_ID $map"; "OTHER_MAP_ID $other"
php artisan api-key:create "Niagara City Mall" --ability=maps:read --ability=shops:sync --map=$map --mall-id=<MALL_ID> --origin=http://127.0.0.1:8000
php artisan api-key:create "Reader only" --ability=maps:read --map=$map
php artisan api-key:create "Other mall" --ability=shops:sync --map=$map --mall-id=other-mall
php artisan serve --host=127.0.0.1 --port=8100
```

Replace `<MALL_ID>` with the id from window 1. **Expect:** two "Imported …" lines, `MAP_ID` and `OTHER_MAP_ID`, and three keys starting with `ism_`, each shown once; the first also prints "Smart Mall app mall: <MALL_ID>". Note them as `SYNC_KEY` (Niagara's own key, it may view and send shops), `READ_KEY` (may only view) and `OTHER_KEY` (another mall's key for the same map). Keep this window open.

The map has three shop entrances from its package, none linked to a shop: `E-G-101` (unit G-101, main door) and `E-G-101-B` (unit G-101, side door) on floor G, and `E-1-205` (unit 1-205, main door) on floor 1.

### Back in window 1

1. Add these lines to `.env` (remove them after the check):

```text
MAP_SERVICE_URL=http://127.0.0.1:8100
MAP_SERVICE_KEY=<READ_KEY>
MAP_SERVICE_KEYS=<MALL_ID>=<SYNC_KEY>
QUEUE_CONNECTION=database
```

`MAP_SERVICE_KEYS` gives Niagara City Mall its own key; `MAP_SERVICE_KEY` serves malls without one and never sends shops.

2. `php artisan config:clear`, then `php artisan serve` and keep it running (<http://127.0.0.1:8000>).

### Window 3: the queue worker

`php artisan queue:work --tries=6` in the repository root. Keep it open: each shop change shows a line for `App\Modules\MapsNavigation\Listeners\SyncShopToMapService`.

### Window 4: API calls

```powershell
$api = "http://127.0.0.1:8100/api/v1"
$sync = @{ Authorization = "Bearer <SYNC_KEY>"; Accept = "application/json" }
$read = @{ Authorization = "Bearer <READ_KEY>"; Accept = "application/json" }
$otherMall = @{ Authorization = "Bearer <OTHER_KEY>"; Accept = "application/json" }
$map = "<MAP_ID>"; $otherMap = "<OTHER_MAP_ID>"; $cafe = "<CAFE_ID>"; $food = "<FOOD_ID>"
```

Accounts: Smart Mall app `owner@demo.test` (owner of Cafe Brew) and `mall.admin@demo.test` (administrator of Niagara City Mall), password `password`, sign in at <http://127.0.0.1:8000/login>. Map service `admin@map.test`, password `password`, sign in at <http://127.0.0.1:8100/login>.

## Steps

### 1. A map with no shops yet

1. Sign in to the map service, open <http://127.0.0.1:8100/admin/maps> and click **Open 3D editor** on "Sync mall map".
2. In **Map points and edits**, choose **All**, type `E-G-101` in its search box and click the row `E-G-101` (or click the label **Unit G-101 main door** over the map).

**Expect:** the node's panel says "Shop entrance of unit G-101 (not linked), main door". Its **Shop** field has a list with only **Unassigned**, the note "No shops attached to this map. The Smart Mall app attaches them; until then the entrance stays Unassigned." and "Now: unit G-101 (not linked). Its code stays, so unit:G-101 links keep working. Choose its shop to link it." No shop was guessed from the code.

3. Click **Save shop**.

**Expect:** "E-G-101: unit G-101 (not linked). Its place and walkways did not change." Nothing else changes.

### 2. Attach the mall's shops from the Smart Mall app

1. In a new window at the repository root: `php artisan maps:shops attach <MAP_ID> niagara-city-mall`.

**Expect:** "Mall “Niagara City Mall”, id <MALL_ID>" and a table of 16 shops (every listed shop), each `attached` and `created`.

2. Run the same command again.

**Expect:** the same 16 shops, each `already attached` and `unchanged`. Nothing is duplicated.

3. `php artisan maps:shops list <MAP_ID> niagara-city-mall`.

**Expect:** "This mall edits this map's shops." (the first mall to attach became the editor), then the 16 shops with unit codes, hours (for example Cafe Brew "Every day 08:00–23:00", Food Court "Every day 11:00–15:00, 17:00–23:30", Pharma Care "Always open", Sports Zone "No opening hours (closed)"), version 1 and 0 entrances.

### 3. Assign entrances in the 3D editor

1. Reload the editor page and open `E-G-101` again as in step 1.

**Expect:** a search box "Search shops by name or code" and a list: **Unassigned**, then the 16 shops by name with their codes, such as "Book Nook (F1-01)" and "Cafe Brew (G-01)".

2. Type `cafe` in the search box, choose **Cafe Brew (G-01)**, click **Save shop**.

**Expect:** "E-G-101: Cafe Brew (G-01). Its place and walkways did not change." The panel now says "Shop entrance of “Cafe Brew”, unit G-101 (main door)", the label over the map reads **Cafe Brew main door**, and its **Visitors see it** block shows "Opening hours: Every day 08:00–23:00 · from the shop “Cafe Brew” in the Smart Mall app".

3. Open `E-G-101-B`, choose **Cafe Brew (G-01)**, **Save shop**.

**Expect:** the label **Cafe Brew door**: two entrances for one shop are allowed.

4. Click **＋ Point**, set **What is it** to **Shop entrance**, click a floor spot of floor G about a metre from the label **Cafe Brew main door** (`E-G-101`, by its walkway), give the **Name** `Food Court gate`, choose **Food Court (F1-05, F1-06)** in **Shop**, tick **Main door**, save. Hover **Main door** first: its tip says "A shop may have several main doors: a route goes to whichever of its doors is nearest."

**Expect:** the point is saved and joins the nearest walkway; its row ends with "Food Court (F1-05, F1-06), main door".

5. Add a second point the same way, `Food Court back gate`, **Food Court**, **Main door** ticked, this time about a metre from the label **Cafe Brew door** (`E-G-101-B`, the other side of the floor).

**Expect:** it is saved too: a shop may have two main doors. Both rows end with "Food Court (F1-05, F1-06), main door". Note each gate's node code from its panel (`P-…`) as `GATE_1` (the first) and `GATE_2`.

6. Leave `E-1-205` as it is.

**Expect:** it still says "unit 1-205 (not linked)".

### 4. Visitors see the synced shop

1. Window 4:

```powershell
(Invoke-RestMethod "$api/malls/niagara-city-mall" -Headers $read).data.places.shops | Format-Table name, codes, entrances, open_now, hours, place
```

**Expect:** rows for Cafe Brew (2 entrances, `shop:<CAFE_ID>`) and Food Court (2 entrances), each with its hours and whether it is open at your local time in Asia/Dhaka. No shop without an entrance is listed.

2. `Invoke-RestMethod "$api/malls/niagara-city-mall/routes" -Method Post -Headers $read -ContentType 'application/json' -Body (@{ from = 'unit:1-205'; to = "shop:$cafe" } | ConvertTo-Json)`

**Expect:** a route (`total`, `steps`) ending at a Cafe Brew entrance. `to = 'unit:G-101'` still works too.

3. The nearest of two main doors:

```powershell
foreach ($start in 'node:E-G-101', 'node:E-G-101-B') { (Invoke-RestMethod "$api/malls/niagara-city-mall/routes" -Method Post -Headers $read -ContentType 'application/json' -Body (@{ from = $start; to = "shop:$food" } | ConvertTo-Json)).data.to[0].node_code }
```

**Expect:** two different codes: `GATE_1` from `E-G-101` and `GATE_2` from `E-G-101-B`. The same place, `shop:<FOOD_ID>`, stands for both doors, and each route goes to the nearer one.

4. In Chrome open <http://127.0.0.1:8000/malls/niagara-city-mall/map> (signed out). The page asks for its map with Niagara's own key (`SYNC_KEY`).

**Expect:** the embedded map's **From** and **To** lists have a **Shops** group with "Cafe Brew (G-01)" and "Food Court (F1-05, F1-06)", and unit 1-205, which no shop is linked to, by its code.

### 5. The owner's opening hours, five types

1. Sign in as `owner@demo.test`, open `http://127.0.0.1:8000/workspace/shops/<CAFE_ID>/profile`.

**Expect:** **Opening hours** with "Now: Every day 08:00–23:00." and the choices **Closed (no opening hours)**, **Always open**, **One time only**, **Every day**, **Weekly, on chosen days**, **Each day its own hours**. **Every day** is chosen and only its part is shown, with Opens 1 `08:00`, Closes 1 `23:00` and **Add an interval**.

2. Choose **Closed (no opening hours)**, **Save opening hours**.

**Expect:** "The opening hours were saved." and "Now: Closed (no opening hours)." Within a few seconds window 3 shows `SyncShopToMapService` … DONE.

3. Window 4: repeat the `places.shops` command from step 4.1.

**Expect:** Cafe Brew is gone from the list (its doors are hidden while closed, the map's default). `(Invoke-RestMethod "$api/malls/niagara-city-mall" -Headers $read).data.places.unplaced_shops | Select-Object name` does **not** list Cafe Brew: it is still on the map, only closed. In Chrome, <http://127.0.0.1:8000/malls/niagara-city-mall/map> does not show Cafe Brew as "Not on map yet".

**Must be refused:** the route of step 4.2 to `shop:<CAFE_ID>` answers 422 with `reason` `closed` and the message "Cafe Brew is closed or hidden now." (by name, never `shop:<CAFE_ID>`); with `to = 'unit:G-101'` it says "Cafe Brew (G-101) is closed or hidden now.".

4. In the editor, open `E-G-101`. **Expect:** "Opening hours: No opening hours (closed) · from the shop “Cafe Brew” in the Smart Mall app" and "Closed now · hidden from visitors". Set **Outside its hours** to **Show it as closed**, **Save visibility**; do the same on `E-G-101-B`. Repeat step 4.1.

**Expect:** Cafe Brew is listed again with `open_now` False and hours "No opening hours (closed)". The map's own setting stays the map's.

5. Back on the profile page choose **Always open**, save. **Expect:** "Now: Always open." and, after the worker's line, Cafe Brew `open_now` True and "Always open" in step 4.1.

6. Choose **Every day**, Opens 1 `11:00`, Closes 1 `15:00`, **Add an interval**, Opens 2 `17:00`, Closes 2 `01:00`, save.

**Expect:** "Now: Every day 11:00–15:00, 17:00–01:00." (a closing time before the opening time runs past midnight). The editor's door panel says the same hours after a reload.

7. Choose **Weekly, on chosen days**, tick **Friday** and **Saturday**, Opens 1 `15:00`, Closes 1 `23:00`, save. **Expect:** "Now: Fri, Sat 15:00–23:00."

8. Choose **One time only**, From `2026-12-10 09:00`, Until `2026-12-12 21:00`, save. **Expect:** "Now: Only 2026-12-10 09:00 – 2026-12-12 21:00." The public page <http://127.0.0.1:8000/malls/niagara-city-mall/shops/cafe-brew> says "Only 2026-12-10 09:00 – 2026-12-12 21:00. Closed at other times." instead of a week table.

9. Choose **Each day its own hours**: Monday 10:00–21:00; Friday 11:00–15:00 and (**Add an interval**) 18:00–02:00; leave the other days empty; save. **Expect:** "Now: Mon 10:00–21:00 · Fri 11:00–15:00, 18:00–02:00."

### 6. A rename keeps the assignments

1. On the same profile page set **Shop name** to `Cafe Brew & Bakery`, **Save profile**.
2. After the worker's line, reload the editor.

**Expect:** the labels **Cafe Brew & Bakery main door** and **Cafe Brew & Bakery door** on the same two entrances; the **Shop** list shows "Cafe Brew & Bakery (G-01)"; step 4.1 lists the new name with the same `shop:<CAFE_ID>`. No entrance lost its shop.

### 7. Retries, repeats and late updates

1. In window 2 press Ctrl+C (the map service stops). On the profile page choose **Always open**, save.

**Expect:** the page saves at once ("The opening hours were saved."). Window 3 shows the job failing (the map service is not reachable) and waiting to try again.

2. Start the map service again in window 2 with `php artisan serve --host=127.0.0.1 --port=8100` (the same window keeps the throw-away database). Wait about a minute.

**Expect:** window 3 shows the job tried again and DONE (it tries again after 10 s, then 1 min, 5 min, 15 min and 1 h); step 4.1 shows Cafe Brew & Bakery "Always open".

3. Window 4, send an older version by hand:

```powershell
$old = @{ name = 'Old name'; codes = @('G-01'); schedule = $null; timezone = 'Asia/Dhaka'; version = 1 } | ConvertTo-Json
(Invoke-RestMethod "$api/shops/$cafe" -Method Patch -Headers $sync -ContentType 'application/json' -Body $old).details
```

**Expect:** `stale`. The name and hours do not change (check with step 4.1).

4. Run `php artisan maps:shops list <MAP_ID> niagara-city-mall` in the repository root and note Cafe's version. Send the same details again with that version (name `Cafe Brew & Bakery`, `schedule = @{ type = 'always' }`). **Expect:** `unchanged`.

### 8. Clear and detach keep the entrance

1. In the editor open `E-G-101-B`, choose **Unassigned**, **Save shop**.

**Expect:** "E-G-101-B: unit G-101 (not linked). Its place and walkways did not change." The node stays where it was with its walkways.

2. Window 4: `Invoke-RestMethod "$api/maps/$map/shops/$cafe" -Method Delete -Headers $sync`

**Must be refused:** 409 (PowerShell shows it as an error with the answer) with `reason` `still_assigned` and `entrances` naming `E-G-101`. Cafe stays attached.

3. `Invoke-RestMethod "$api/maps/$map/entrances/E-G-101/shop" -Method Delete -Headers $sync` and then `php artisan maps:shops detach <MAP_ID> niagara-city-mall --shop=cafe-brew` in the repository root.

**Expect:** the first answers the entrance with `shop_id` empty and `unit_code` G-101; the second prints "Detached Cafe Brew & Bakery." In the editor `E-G-101` says "unit G-101 (not linked)" again and the walkways are unchanged; `unit:G-101` routes still work.

### 9. Hours in Bangla, and a closed day

1. Signed in as `owner@demo.test`, open `http://127.0.0.1:8000/workspace/shops/<CAFE_ID>/profile` and click **বাং** in the top bar.

**Expect:** the hours part reads "দোকান কখন খোলা থাকে?" with the choices "বন্ধ (খোলার সময় নেই)", "সব সময় খোলা", "শুধু একবার", "প্রতিদিন", "প্রতি সপ্তাহে, বেছে নেওয়া দিনে" and "প্রতিটি দিনের আলাদা সময়", the line starting "এখন:", and the button "আরেকটি সময়সীমা যোগ করুন". No English is left in that part.

2. Choose **প্রতিদিন**, **খোলে 1** `10:00`, **বন্ধ হয় 1** empty, click **খোলার সময় সংরক্ষণ**.

**Must be refused:** "খোলা ও বন্ধ দুটো সময়ই দিন, অথবা সারিটি খালি রাখুন।" Then **সব সময় খোলা**, save: "খোলার সময় সংরক্ষণ করা হয়েছে।" Click **EN** to switch back.

3. A weekly day off: choose **Each day its own hours**, give every day except Friday `10:00`–`20:00`, leave Friday empty, save. **Expect:** "Now:" lists every day but Fri.

4. A closure on one date. Step 8 detached Cafe, so attach it again in the repository root: `php artisan maps:shops attach <MAP_ID> niagara-city-mall --shop=cafe-brew` (**Expect:** Cafe Brew & Bakery `attached`). Sign out, sign in as `mall.admin@demo.test`, open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/shop-applications`. Under **Shops in the mall**, next to Cafe Brew & Bakery, write the reason `Closed for the holiday`, click **Suspend**.

**Expect:** Cafe Brew & Bakery shows "Suspended". After window 3's worker line, `php artisan maps:shops list <MAP_ID> niagara-city-mall` shows Cafe "No opening hours (closed)". Click **Reactivate** (the next day in real use; now, for the check): after the worker line the list shows the hours of 9.3 again.

### 10. One mall edits the shop list, another mall only views it

1. Window 4: `$list = Invoke-RestMethod "$api/maps/$map/shops" -Headers $otherMall; $list.editor_mall_id; $list.data.Count`

**Expect:** `<MALL_ID>` and 13, the same shops `maps:shops list` shows: the other mall's key reads the same list.

2. `Invoke-RestMethod "$api/maps/$map/entrances/<GATE_1>/shop" -Method Delete -Headers $otherMall`

**Must be refused:** 403 with `reason` `not_editor` ("Mall <MALL_ID> edits the shops of this map; this key may only view them. …"). The gate keeps Food Court (check in the editor).

3. In the map service open <http://127.0.0.1:8100/admin/maps> and click **Edit** on "Sync mall map". Under **Shop editor mall ID**, the hint says "Shops edited by Niagara City Mall; other malls view them" (the names of the mall's keys). Write `other-mall` in **Shop editor mall ID** and click **Save changes**.

**Expect:** "Saved settings for “Sync mall map”: shop editor set to other-mall (shops and entrances kept)." `php artisan maps:shops list <MAP_ID> niagara-city-mall` now starts with "Mall other-mall edits this map's shops; this mall only views them." and still lists the shops; `php artisan maps:shops attach <MAP_ID> niagara-city-mall --shop=cafe-brew` prints "The API key lacks permission for this request: Mall other-mall edits the shops of this map; this key may only view them. …" and changes nothing.

4. Click **Edit** on "Sync mall map", write `<MALL_ID>` in **Shop editor mall ID** again, and click **Save changes**. **Expect:** "Saved settings for “Sync mall map”: shop editor set to <MALL_ID> (shops and entrances kept).", and `maps:shops list` says "This mall edits this map's shops." again.

### 11. A mall whose key may only view

1. In window 1 change the `.env` line to `MAP_SERVICE_KEYS=<MALL_ID>=<READ_KEY>`, run `php artisan config:clear`, and restart window 3's worker (Ctrl+C, `php artisan queue:work --tries=6`).
2. As `owner@demo.test`, change Cafe's hours on its profile page to **Always open** and save.

**Expect:** window 3 shows the job DONE, not FAILED, and `php artisan queue:failed` lists nothing new: the mall's key only views, so nothing is sent. `php artisan maps:shops list <MAP_ID> niagara-city-mall` (reading the list needs `shops:sync` too) prints "The API key lacks permission for this request: This API key may not do this (needs shops:sync)."

3. Put the line back to `MAP_SERVICE_KEYS=<MALL_ID>=<SYNC_KEY>`, `php artisan config:clear`, restart the worker.

### 12. Registering: an approved shop reaches the map by itself (D-033)

Before this step the map's shop list is edited by Niagara City Mall (step 10.4) and window 1 uses `SYNC_KEY` again (step 11.3).

1. Sign out, sign in as `customer@demo.test`, click **Open a shop** (<http://127.0.0.1:8000/account/shop-applications/create>). Mall `Niagara City Mall`, name `Register Check Books`, any category, contact `01712345678`. Click **Send application**.

**Expect:** the application is pending. Window 3 shows no new job, and `php artisan maps:shops list <MAP_ID> niagara-city-mall` does not list Register Check Books: a pending shop is not sent.

2. Sign out, sign in as `mall.admin@demo.test`. The demo mall already has 16 open or temporarily closed shops, the most it may have, so first open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/shops`, click **Edit** next to `Sports Zone`, write `Moved out of the mall` in **Reason for archiving** and click **Archive the shop** (window 3 shows a job for Sports Zone; that is expected). Then open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/shop-applications`. Next to `Register Check Books` click **Approve**.

**Expect:** window 3 shows one `SyncShopToMapService` job DONE. `php artisan maps:shops list <MAP_ID> niagara-city-mall` now lists Register Check Books with 0 entrances. Note its shop id as `NEW_ID`. Reload the 3D editor and open `E-1-205` as in step 1: its **Shop** list offers **Register Check Books**. Nothing was placed, so a route to it is refused: window 4, `Invoke-RestMethod "$api/maps/$map/routes?from=node:G-C01&to=shop:<NEW_ID>" -Headers $read` gives 422 `unknown_place`.

3. In the editor choose **Register Check Books** for `E-1-205`, click **Save shop**. **Expect:** "E-1-205: Register Check Books …", and the route call of step 2 now answers with a route ending at `E-1-205`. Then choose **Unassigned** for `E-1-205` and click **Save shop** again, so the next step can detach the shop.

4. Detach it on purpose. Window 4: `Invoke-RestMethod "$api/maps/$map/shops/<NEW_ID>" -Method Delete -Headers $sync` (no output, 204). Then send every active shop again: in the repository root run `php artisan maps:register niagara-city-mall`.

**Expect:** a table of the mall's active shops. Register Check Books says `on no map; kept off 1 map it was detached from`; the shops attached in step 2 say `already on 1 map`. `maps:shops list` still does not list Register Check Books: a shop taken off on purpose stays off.

5. Run `php artisan maps:register niagara-city-mall` a second time.

**Expect:** the same table: nothing is attached twice, and `maps:shops list` shows the same number of shops as before.

6. Bring it back explicitly: `php artisan maps:shops attach <MAP_ID> niagara-city-mall --shop=register-check-books`. **Expect:** `attached`. Run `php artisan maps:register niagara-city-mall` again: Register Check Books now says `already on 1 map`.

7. A grant alone is not enough. Open <http://127.0.0.1:8100/admin/maps>, click **Edit** on "Sync mall map", write `other-mall` in **Shop editor mall ID**, and click **Save changes**. Run `php artisan maps:register niagara-city-mall`.

**Expect:** every shop says `already on 1 map` and nothing new is attached; a shop approved now would show `on no map: the mall edits no map yet (Set shop editor on the map service's Maps page)`. Open **Edit** on "Sync mall map", write `<MALL_ID>` in **Shop editor mall ID** again, and click **Save changes**.

### 13. Mall-aware shop picker on shop signs in the 3D editor

1. Signed in as `admin@map.test` at <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on "Sync mall map" (`http://127.0.0.1:8100/viewer/index.html?map=<MAP_ID>`). Click **＋ Shop sign**, click a wall on floor G, set **Text** to `Food Hall North`, **Second line** to `Level 1`, change **Tied to node** to `G-N0002`, and change **Background** to `#112233`.
2. Open **Shop / unit code (optional)** and use its search box (for example type `food`).

**Expect:** **No shop linked** first, one choice per shop-and-unit pair for Niagara City Mall's synced shops (such as **Food Court — F1-05** and **Food Court — F1-06**, and **Register Check Books — No unit code** with no fabricated code), and **+ New (not in mall yet)** last. No shop synced under `other-mall` appears.

3. Pick an unplaced shop (a synced shop with no entrance on the map, such as **Book Nook — F1-01** or **Food Court — F1-06**), wait for "Saved …", and reload the page. Re-select the sign.

**Expect:** as soon as you pick the shop, **Text** changes from `Food Hall North` to the shop's name in the Smart Mall app (`Book Nook` or `Food Court`), and the sign in 3D shows it. After reloading, the exact same shop-and-unit choice and that **Text** are restored, **Second line** (`Level 1`), **Tied to node** (`G-N0002`) and **Background** (`#112233`) are unchanged, and no entrance was placed for that shop.

4. Using keyboard navigation (Tab to **Shop / unit code (optional)**, Arrow keys to **+ New (not in mall yet)**), verify **New shop unit code** appears and receives focus. Type `bad code!` first (**Expect:** inline validation message and nothing invalid saved), then type `f1-205`, wait for "Saved …", and reload the page.

**Expect:** the sign restores with **Manual unit code — F1-205** (uppercased), no Smart Mall shop was created or attached, and all unrelated fields survived. Choose **Food Court — F1-06** to replace the provisional code, wait for save and reload (**Expect:** **Food Court — F1-06** restored, **Text** `Food Court`, and all other fields kept). Then choose **No shop linked**, wait for save and reload (**Expect:** **No shop linked**, optional association stays empty while **Text** (still `Food Court`), **Second line** and **Tied to node** remain intact). A manual unit code (**+ New**) never changes **Text**.

5. Unrelated edit preservation and unavailable/empty states:
   - On a sign with an older free-text manual unit code (e.g. `G 01`) or a previously linked shop whose mall editor later changes to `other-mall` (via **Edit** on <http://127.0.0.1:8100/admin/maps>), reload the editor, change only **Text colour**, wait for save and reload. **Expect:** the exact stored unit code or unavailable selection survives untouched and remains editable.
   - Temporarily clear **Shop editor mall ID** on <http://127.0.0.1:8100/admin/maps> and reload the editor (**Expect:** the field explains that the map has no designated mall yet and keeps **+ New (not in mall yet)** working); set **Shop editor mall ID** back to `<MALL_ID>` afterwards.
   - With DevTools blocking `/admin/maps/<MAP_ID>/shops` (failed lookup), reload the editor and select an existing linked sign (**Expect:** a warning explains that the directory failed to load, the existing selection is not erased, and **+ New (not in mall yet)** remains available).

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Window 4, `READ_KEY` (no `shops:sync`) | `Invoke-RestMethod "$api/maps/$map/shops/$cafe" -Method Put -Headers $read -ContentType 'application/json' -Body $old` | 403 `missing_ability`; nothing attached |
| Window 4, `SYNC_KEY` | the same `PUT` on `$otherMap` | 404: the key has no grant for that map |
| Window 4, `READ_KEY` | `Invoke-RestMethod "$api/shops/$cafe" -Method Put -Headers $read -ContentType 'application/json' -Body $old` (register) | 403 `missing_ability`; nothing attached |
| Window 4, `OTHER_KEY` | `Invoke-RestMethod "$api/shops/another-shop" -Method Put -Headers $otherMall -ContentType 'application/json' -Body $old` (register) | 200 with `maps: []` and `attached: []`: other-mall edits no map, so nothing reaches Sync mall map |
| Window 4, `OTHER_KEY` (mall `other-mall`) | `Invoke-RestMethod "$api/maps/$map/shops/someone-else" -Method Put -Headers $otherMall -ContentType 'application/json' -Body $old` | 403 `not_editor`: Niagara edits this map's shops; nothing attached |
| Window 4, `SYNC_KEY` | `Invoke-RestMethod "$api/maps/$map/entrances/E-1-205/shop" -Method Put -Headers $sync -ContentType 'application/json' -Body (@{ shop_id = 'not-attached-shop' } | ConvertTo-Json)` | 422 `not_attached`; E-1-205 stays not linked |
| Window 4, `SYNC_KEY` | `PATCH $api/shops/$cafe` with `schedule = @{ type = 'daily'; opens = '10:00'; closes = '10:00' }` | 422, `errors.schedule` "The opening and closing times must differ …" |
| `admin@map.test` | <http://127.0.0.1:8100/admin/api-keys>, create a key with `shops:sync` and no mall id | "A key with shops:sync needs the Smart Mall app mall id it serves."; no key |
| `admin@map.test` | <http://127.0.0.1:8100/admin/maps>, **Edit** → **Shop editor mall ID** with `not a mall id!` → **Save changes** | "A mall id is 1 to 64 letters, …"; the editor stays |
| `admin@map.test` | `http://127.0.0.1:8100/admin/maps/<MAP_ID>/end-points`, **Add a point**: What is it `Shop entrance`, Name `Unit door`, Shop unit code `G-101`, **Main door** ticked, Floor `G`, x `21`, y `3` | "Unit G-101 already has a main door on this map. …"; no point added (a door without a shop keeps one main door per unit) |
| `admin@map.test` | `PUT http://127.0.0.1:8100/admin/maps/<MAP_ID>/annotations` with a shop sign carrying a cross-mall `shop_id`, a mismatched `shop_id`/`unit_code` pair, a fabricated `unit_code` for a shop with no codes, or a malformed provisional code (`BAD CODE!`) | 422 validation error; nothing saved |
| `owner@demo.test` | Hours form, **Every day**, Opens 1 `10:00` and Closes 1 empty | "Enter both an opening and a closing time, or leave the row empty."; the saved hours stay |
| `owner@demo.test` | **Every day** 10:00–15:00 and 14:00–20:00 | "The hours of … overlap: 10:00–15:00 and 14:00–20:00."; nothing saved, nothing sent |
| `owner@demo.test` | **Weekly, on chosen days** with no day ticked | "Choose at least one day of the week." |
| `owner@demo.test` | **One time only** ending before it starts | "The end must be after the start." |
| `owner@demo.test` | `http://127.0.0.1:8000/workspace/shops/<FOOD_ID>/profile` (not their shop) | 403 |

## If something looks wrong

- Nothing reaches the map service: is window 3's worker running, and did you run `php artisan config:clear` (and restart the worker) after editing `.env`? The mall id in `MAP_SERVICE_KEYS` must be the one `maps:shops` prints, and its key needs `shops:sync`.
- `maps:shops` says "Mall … has no map service key of its own": the `MAP_SERVICE_KEYS` line is missing or has another mall id.
- 401 from the map service: the key was mistyped or the throw-away database was replaced (each new `New-TemporaryFile` starts empty); create the keys again.
- A failed job: `php artisan queue:failed` lists it, `php artisan queue:retry all` sends it again.

## Clean up

Remove the four lines from `.env`, `php artisan config:clear`, stop the three windows. Signed in as `owner@demo.test` in English, nothing else needs undoing: the throw-away map database goes with window 2.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
