# 58 Map ads and signs: kept in the Smart Mall app, placed in the 3D editor

**Covers:** EPIC-15, Jira ISM-198, decision D-033: MallOwnerAdmin (the **Map ads & signs** pages, the sync job), MapsNavigation (the client, `maps:register --only=displays`) and the separate app `map-service/` (the `displays:sync` API, the 3D editor's **Mall ads and signs** list)
**Automated tests:** Smart Mall app: `tests/Feature/Modules/MallOwnerAdmin/MapDisplayAdminTest.php` (add, change, picture replace and remove, nothing new to save, **Show / Hide**, remove, a removed or another mall's display refused, another mall's display not found, roles, validation, rollback sends nothing, queued with retries, the job's outcomes, sent right away without a queue worker, saved and queued when the map service is down, `maps:register --only=displays`). Map service: `map-service/tests/Feature/DisplaySyncApiTest.php` (register, versions, listing on the maps the mall edits, detach and keep off, remove, placing in the editor, content from the app, pictures, refusals), `map-service/tests/js/map-lists.test.mjs` (the editor's rows and search)
**Needs:** nothing else; this file is self-contained
**Time:** about 40 minutes

## What you are proving

- A mall administrator keeps the mall's advertisements and shop signs in the Smart Mall app: kind, text, a second line, a picture, when it is shown (all the time, every day between two times, or once between two moments) and whether it is hidden.
- After each save (add, edit, 1-click **Show / Hide**, or remove), Smart Mall pushes the updated content to the map service right away (with the queued retry job as fallback if the map service is briefly unreachable). The map service lists the ad or sign on the maps the mall edits. It is not on the map until an administrator places it in the 3D editor; visitors see nothing of an ad or sign that is not placed.
- The **Shown** column always displays both the visibility badge (**Visible** or **Hidden**) and the saved schedule so schedule edits are visible immediately even on hidden displays.
- In the 3D editor the administrator chooses where it stands, its size and colours; its text, picture, hours and hidden state stay as the Smart Mall app says, and later changes in the app reach the placed sign without moving it.
- **Remove** takes it off every map, placed or not. The record stays in the app and can no longer be changed.
- Another mall's administrator cannot see or change it; a key without `displays:sync` cannot send ads or signs; no key can place one.

## Setup

You need three PowerShell windows at the repository root, plus a fourth for API calls. PHP 8.3 or newer, Composer, Node, Docker Desktop and Chrome or Edge. Port 8100 must be free: stop any map service already running there.

### Window 1: the Smart Mall app (port 8000)

1. Docker Desktop running; `docker compose up -d`.
2. `php artisan migrate:fresh --seed` (clean demo database; **deletes local data**).
3. `npm run build`.
4. `php artisan tinker guide/TestByYourself/scripts/show-links.php` and note `MALL_ID` (the line `Mall id`).

PHP too old (">= 8.4.1" error)? Use `C:\Users\Shomik\.php\8.5\php.exe artisan ...`.

### Window 2: the map service (port 8100) on a throw-away database

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$db = (New-TemporaryFile).FullName
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = $db
$env:DB_URL = "sqlite:///" + $db.Replace('\', '/')
php artisan tinker --execute 'echo DB::connection()->getDriverName();'
php artisan migrate --seed --no-interaction
$pkg = Join-Path $env:TEMP "check58-package"
php -r "require 'vendor/autoload.php'; `$p = Database\Factories\MallMapFactory::pilotPackage(); @mkdir('$pkg/floors', 0777, true); file_put_contents('$pkg/map_package.json', json_encode(`$p)); foreach (`$p['floors'] as `$f) { foreach (['plan.png','graph_preview.png','model.glb'] as `$n) { file_put_contents('$pkg/floors/'.`$f['floor_code'].'_'.`$n, 'x'); } }"
php artisan map:import $pkg --name="Ads check map" --mall=niagara-city-mall --publish
$map = php artisan tinker --execute 'echo App\Models\MallMap::where("name", "Ads check map")->value("id");'
"MAP_ID $map"
php artisan api-key:create "Niagara City Mall" --ability=maps:read --ability=displays:sync --map=$map --mall-id=<MALL_ID> --origin=http://127.0.0.1:8000
php artisan api-key:create "Reader only" --ability=maps:read --map=$map
php artisan serve --host=127.0.0.1 --port=8100
```

Replace `<MALL_ID>` with the id from window 1. The `$env:DB_…` lines point the map service at a new temporary SQLite file; `DB_URL` must be set too, because a `DB_URL` in `map-service/.env` would otherwise win. **The `tinker` line must print `sqlite`.** If it prints anything else, stop and close the window: the next line would write to that database. **Expect:** "Imported …", `MAP_ID`, and two keys starting with `ism_`, each shown once. Note them as `SYNC_KEY` (may send ads and signs) and `READ_KEY` (may only view). Keep this window open.

### Back in window 1

1. Add these lines to `.env` (remove them after the check):

```text
MAP_SERVICE_URL=http://127.0.0.1:8100
MAP_SERVICE_KEY=<READ_KEY>
MAP_SERVICE_KEYS=<MALL_ID>=<SYNC_KEY>
QUEUE_CONNECTION=database
```

2. `php artisan config:clear`, then `php artisan storage:link` (the pictures are on the public disk; "already exists" is fine), then `php artisan serve` and keep it running (<http://127.0.0.1:8000>).

### Window 3: the queue worker

`php artisan queue:work --tries=6` in the repository root. Keep it open: each change shows a line for `App\Modules\MallOwnerAdmin\Listeners\SyncMapDisplayToMapService`.

### Window 4: API calls

```powershell
$api = "http://127.0.0.1:8100/api/v1"
$sync = @{ Authorization = "Bearer <SYNC_KEY>"; Accept = "application/json" }
$read = @{ Authorization = "Bearer <READ_KEY>"; Accept = "application/json" }
$map = "<MAP_ID>"
$body = @{ kind = 'advertisement'; text = 'Fake'; subtitle = $null; picture = $null; schedule = $null; hidden = $false; version = 1 } | ConvertTo-Json
```

Accounts (password `password`):

- Smart Mall app, at <http://127.0.0.1:8000/login>: `mall.admin@demo.test` (administers Niagara City Mall), `owner@demo.test` and `customer@demo.test`.
- Map service, at <http://127.0.0.1:8100/login>: `admin@map.test`.

### Create the data this file needs

1. A picture: any PNG, JPEG or WebP under 950 KB and at most 4096 × 4096 pixels, saved as `sale.png` on your desktop. A second one saved as `sale2.png`. And a text file renamed to `notes.png` (for a refusal).
2. The map must name its mall as the one that edits it. Sign in to the map service as `admin@map.test`, open <http://127.0.0.1:8100/admin/maps>, click **Edit** on "Ads check map", write `<MALL_ID>` in **Shop editor mall ID** and click **Save changes**. **Expect:** "Saved settings for “Ads check map”: shop editor set to <MALL_ID> …".

## Steps

### 1. Add an advertisement with a picture

1. Sign in to the Smart Mall app as `mall.admin@demo.test`. In the admin sidebar under **Operations** click **Map ads & signs** (the address is `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays`).
2. Click **Add ad or sign**. Kind **Advertisement**, Text `Winter sale`, Second line `Level 1, all week`, Picture `sale.png`, Shown **All the time**, leave **Hide it from visitors** unticked. Click **Save ad or sign**.

**Expect:** back on the list, "“Winter sale” was added. Place it on the map in the map service's 3D editor." The row shows the picture, `Winter sale` with its second line, **Advertisement** and **All the time**. Window 3 shows one `SyncMapDisplayToMapService` job DONE.

3. Window 4: `(Invoke-RestMethod "$api/maps/$map/displays" -Headers $sync).data | Select-Object display_id, kind, text, placement, version`.

**Expect:** one row: `advertisement`, `Winter sale`, `not_placed`, version `1`. Note `display_id` as `AD_ID`.

### 2. Not placed means visitors see nothing

1. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map> in a private window (no sign-in).

**Expect:** the map loads; there is no "Winter sale" anywhere on it.

### 3. Place it in the 3D editor

1. As `admin@map.test` on <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on "Ads check map".
2. In the right panel (**Inspector**), under **FROM SMART MALL**, open **Mall ads & signs**. **Expect:** the heading says "(1 to place of 1)" and the row reads "Winter sale — advertisement · with picture · not placed: choose it and click a wall or the floor".
3. Type `winter` in its search box: the row stays. Type `zzz`: "No ad or sign matches “zzz”." Clear the box.
4. Click the row, then click a wall or the floor of floor G.

**Expect:** a sign appears where you clicked with the text and picture; the **Selected** panel shows the note "From the Smart Mall app: its kind, text, second line, picture, hours and hidden state are changed there…", and the text, second line, picture and visibility fields cannot be edited. The delete button reads **Unplace**.

5. Change its size or colours and click **Save**. **Expect:** saved; the row now says "placed as ann-… on floor G" and the heading "(0 to place of 1)".
6. Window 4: run the call of step 1.3 again. **Expect:** `placement` is `placed`. Reload the visitor map of step 2: **Winter sale** is shown with its picture.

### 4. Change it in the Smart Mall app; the placement stays

1. Back in the Smart Mall app, click **Edit** on Winter sale. Text `Winter sale -30%`, Shown **Every day, from** `10:00` **to** `21:00`, **Replace the picture** with `sale2.png`. Click **Save ad or sign**.

**Expect:** "“Winter sale -30%” was saved and synced to the map."; the row says "Every day 10:00–21:00" and shows the new picture; a job DONE in window 3. Window 4 (step 1.3's call) shows version `2`, still `placed`.

2. Reload the 3D editor. **Expect:** the placed sign shows the new text and picture **in the same place, with your size and colours**; the row shows "Every day 10:00–21:00".
3. Reload the visitor map. Between 10:00 and 21:00 (the mall's time zone) it shows "Winter sale -30%"; outside those hours it is not shown.
4. Edit it again and click **Save ad or sign** without changing anything. **Expect:** "No changes to save for “Winter sale -30%”.", **no** new job in window 3, the version stays `2`.
5. Edit it, tick **Remove the picture**, save. **Expect:** the row shows no picture; after the job, the sign in the editor has none either (version `3`).
6. Edit it, Text `Winter Sale: up to 30% off every day this week`, save, and reload the 3D editor. **Expect:** after the job (version `4`) the poster shows the whole text over several lines in smaller letters; no word is left out and no line ends in "…".
7. Edit it again, Text `Winter sale -30%`, save. **Expect:** after the job (version `5`) the poster reads "Winter sale -30%" in large letters again.

### 5. Hide it

1. Edit it, tick **Hide it from visitors (it keeps its place on the map)**, save.

**Expect:** the **Shown** column shows a **Hidden** badge next to the schedule, still "Every day 10:00–21:00". The editor row says "hidden in the Smart Mall app" and the sign keeps its place; the visitor map no longer shows it. Untick it and save: the badge reads **Visible** and the sign is shown again.

2. On the list, click **Hide** in the Winter sale row (next to **Edit**).

**Expect:** "“Winter sale -30%” is now hidden from visitors."; the badge reads **Hidden** and the link now reads **Show**. Reload the 3D editor and the visitor map: the editor row says "hidden in the Smart Mall app", the visitor map no longer shows it. Window 4 (step 1.3's call) shows the version one higher.

3. Click **Show**. **Expect:** "“Winter sale -30%” is now visible on the map."; the badge reads **Visible**, the link **Hide**, and the visitor map shows it again (within its hours).

4. Stop the map service in window 2 (Ctrl+C; keep the window and its database). Click **Hide** again.

**Expect:** "“Winter sale -30%” is now hidden from visitors. Map sync is queued and will retry automatically." The row says **Hidden** at once; window 3 shows the job failing and waiting to retry. Start the map service again in window 2 with `php artisan serve --host=127.0.0.1 --port=8100`: the job's next try (it waits 10 s, then 1 min, then 5 min between tries) is DONE and the editor row says "hidden in the Smart Mall app". Click **Show** to bring it back.

### 6. A shop sign shown once

1. **Add ad or sign**: Kind **Shop sign**, Text `Gadget Hub`, Shown **Only from** tomorrow `09:00` **until** the day after `18:00`, **Save ad or sign**.

**Expect:** the row shows **Shop sign** and the date range. In the editor (reload), **Mall ads and signs** says "(1 to place of 2)" and lists Gadget Hub as "shop sign · <start> – <end> · not placed …". Leave it unplaced.

### 7. Register the existing ones again (safe to repeat)

1. Window 1: `php artisan maps:register niagara-city-mall --only=displays`.

**Expect:** "Mall “Niagara City Mall”, id <MALL_ID>" and a table **Ad or sign / Id / Result** with both, each `already on 1 map`. Run it again: the same; nothing is listed twice and the placement does not move.

### 8. Remove

1. In the Smart Mall app, **Edit** Winter sale -30%, scroll to **Remove from the maps**, click **Remove** and confirm.

**Expect:** "“Winter sale -30%” was removed from the maps."; its row is greyed out as **Removed** with today's date and has no Edit link. After the job, the sign is gone from the 3D editor (reload) and from the visitor map; **Mall ads and signs** lists only Gadget Hub. Window 4 (step 1.3's call) lists only Gadget Hub.

2. Open `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays/<AD_ID>/edit`. **Expect:** **404 Not Found**: a removed ad or sign can no longer be changed.

### 9. Clean up

Remove the four `.env` lines, `php artisan config:clear`, stop windows 2 and 3. The throw-away map database goes with window 2.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| guest | `http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays` | redirected to sign in |
| `customer@demo.test` | the same URL | **403 Forbidden** |
| `owner@demo.test` | the same URL | **403 Forbidden** (shop owners do not administer the mall) |
| `mall.admin@demo.test` | `http://127.0.0.1:8000/admin/malls/<another mall's id>/map-displays` (ids from `show-links.php`) | **403 Forbidden** |
| `mall.admin@demo.test` | Click **Hide** on a removed ad or sign: there is no **Hide** or **Show** link on its row; sending the form by hand (`POST http://127.0.0.1:8000/admin/malls/<MALL_ID>/map-displays/<AD_ID>/visibility` from DevTools after step 8) | "This ad or sign was removed and can no longer be changed. Add a new one."; nothing sent to the map service |
| `mall.admin@demo.test` | **Add ad or sign** with an empty Text, or Text of 61 characters, or a Second line of 81 | the field's error; nothing saved, no job |
| `mall.admin@demo.test` | **Add ad or sign** with Picture `notes.png` (text, not a picture) | "The picture must be a PNG, JPEG or WebP image of at most 4096 × 4096 pixels."; nothing saved |
| `mall.admin@demo.test` | Shown **Every day, from** `10:00` **to** `10:00` | "The closing time must differ from the opening time." |
| `mall.admin@demo.test` | Shown **Only from** a moment **until** an earlier one | "The end must come after the start." |
| Window 4, `READ_KEY` | `Invoke-RestMethod "$api/displays/x-1" -Method Put -Headers $read -ContentType 'application/json' -Body $body` | 403 `missing_ability`; nothing listed |
| Window 4, `SYNC_KEY` | after step 8: `Invoke-RestMethod "$api/displays/<AD_ID>" -Method Put -Headers $sync -ContentType 'application/json' -Body $body` | 409 `removed`: a removed ad or sign does not come back |
| Window 4, `SYNC_KEY` | while Gadget Hub is placed (place it first as in step 3): `Invoke-RestMethod "$api/maps/$map/displays/<its display_id>" -Method Delete -Headers $sync` | 409 `still_placed`: unplace it in the editor first |
| Window 4, no key | `Invoke-RestMethod "$api/maps/$map/displays"` | 401 |

## If something looks wrong

- No **Map ads & signs** in the sidebar: run `npm run build` and hard-reload.
- No job in window 3: is the worker running, did you run `php artisan config:clear` after editing `.env`, and is `MAP_SERVICE_KEYS` the mall id `show-links.php` prints?
- The 3D editor's **Mall ads and signs** list is empty after a job DONE: step 2 of "Create the data" (the map's **Shop editor mall ID**) was skipped. Set it, then run step 7.
- Pictures missing on the list page: `php artisan storage:link`.
- A failed job: `php artisan queue:failed` lists it; `php artisan queue:retry all` sends it again.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
