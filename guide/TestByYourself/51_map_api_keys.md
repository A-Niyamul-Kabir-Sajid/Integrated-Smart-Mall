# 51 Map service: API keys for chosen maps

**Covers:** EPIC-15, Jira ISM-194, the separate app `map-service/` (decision D-030)
**Automated tests:** `map-service/tests/Feature/ApiKeyGrantTest.php` (a key reads only its maps on every API address, writing keys cannot touch other maps, one key with several maps and several keys sharing one map, keys from before grants, a new map version given to the mall's keys, an open embedded map ending when its map is taken away, creating with maps and a mall name, renaming that keeps maps and key, changing maps and abilities, extending that keeps the key and brings back an expired one, revoke and re-issue, the mall names on the Maps page, the `--map` command option, guests refused), `map-service/tests/Feature/AdminTest.php`, `map-service/tests/Feature/EmbedTest.php`
**Needs:** nothing else; this file is self-contained
**Time:** about 25 minutes

## What you are proving

An administrator gives each mall a key for one or more chosen maps. A key reaches only those maps. Several keys can share a map and all read the same map. In the keys table the administrator:

- renames the mall with the pencil;
- changes the key's maps and abilities;
- extends the expiry and keeps the same key;
- revokes a key and re-issues it as a new key;
- copies a new key with one click.

The Maps page lists, for each published map, the malls given it, in order.

## Setup

1. PHP 8.3 or newer and Composer; Chrome or Edge.
2. In PowerShell at the repository root, start the map service on a throw-away database with two published maps of two malls (the test package of the map service's own tests):

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = (New-TemporaryFile).FullName
php artisan migrate --seed --no-interaction
$pkg = Join-Path $env:TEMP "check51-package"
php -r "require 'vendor/autoload.php'; `$p = Database\Factories\MallMapFactory::pilotPackage(); @mkdir('$pkg/floors', 0777, true); file_put_contents('$pkg/map_package.json', json_encode(`$p)); foreach (`$p['floors'] as `$f) { foreach (['plan.png','graph_preview.png','model.glb'] as `$n) { file_put_contents('$pkg/floors/'.`$f['floor_code'].'_'.`$n, 'x'); } }"
php artisan map:import $pkg --name="North mall map" --mall=north-mall --publish
php artisan map:import $pkg --name="South mall map" --mall=south-mall --publish
php artisan serve --host=127.0.0.1 --port=8100
```

**Expect:** two lines "Imported “North mall map” … (published)" and "Imported “South mall map” … (published)". Keep this window open.

3. In a **second** PowerShell window set `$api = "http://127.0.0.1:8100/api/v1"`.

Account (map service only): `admin@map.test`, password `password`, sign in at <http://127.0.0.1:8100/login>.

## Steps

### 1. Create a key for one map

1. Sign in, open <http://127.0.0.1:8100/admin/api-keys>.

**Expect:** **Create a key** lists both maps with check boxes (each "published" and its mall). Abilities: `maps:read` is already ticked, `annotations:write` and `graph:write` are not.

2. Click **Create key** with no map ticked and Mall name `North Mall`.

**Expect:** "Choose at least one map." No key is created.

3. Tick `North mall map`, Mall name `Nrth Mall` (typo on purpose), Expires after `10`, keep the site `http://127.0.0.1:8000`, **Create key**.

**Expect:** "Key for “Nrth Mall” created. Copy it now: it is shown only once." and **Your new key** with `ism_` plus 40 characters.

4. Click the key.

**Expect:** a short green outline, and the key is on the clipboard (paste it in Notepad). In the second window run `$north = "<paste>"`.

5. Reload the page.

**Expect:** the whole key is gone. The row shows **Nrth Mall** with a pencil, `ism_…` (clicking it copies only that start), **active**, "expires … (… from now)", the map `North mall map` with **published** and **Open map**, and `maps:read` ticked.

### 2. The key reaches only its map

```powershell
$h = @{ Authorization = "Bearer $north" }
(Invoke-RestMethod "$api/maps" -Headers $h).data.name
(Invoke-RestMethod "$api/malls/north-mall" -Headers $h).data.name
try { Invoke-RestMethod "$api/malls/south-mall" -Headers $h } catch { $_.Exception.Response.StatusCode.value__ }
```

**Expect:** `North mall map`, then `North mall map`, then `404`.

### 3. Rename, maps and abilities

1. Click **Nrth Mall**, type `North Mall`, **Save**.

**Expect:** "The key of “Nrth Mall” is now named “North Mall”. Its maps and its key did not change." Run the first two lines of step 2 again: the same answers.

2. Open **Change maps**, tick `South mall map` too, **Save maps**.

**Expect:** "Maps of “North Mall” saved." Both maps are listed. `(Invoke-RestMethod "$api/maps" -Headers $h).data.name` prints both names.

3. Untick every ability and **Save abilities**.

**Expect:** "A key needs at least one ability." Tick `graph:write` with `maps:read`, **Save abilities**. **Expect:** "Abilities of “North Mall” saved."

### 4. Several keys share one map

1. Create another key: tick `North mall map`, Mall name `North Kiosk`, **Create key**. Copy it.
2. Open <http://127.0.0.1:8100/admin/maps>.

**Expect:** under **published** of "North mall map", a numbered list **1. North Mall**, **2. North Kiosk**. "South mall map" lists only **1. North Mall**.

### 5. Extend, revoke and re-issue

1. Back on <http://127.0.0.1:8100/admin/api-keys>, on **North Mall** choose **+30 days** and **Extend**.

**Expect:** "“North Mall” now expires on <today + 40 days>. The key did not change." `Invoke-RestMethod "$api/maps" -Headers $h` still works.

2. Click **Revoke** on **North Mall** and confirm.

**Expect:** **revoked**; the row has no Extend, Change maps or ability boxes; it offers **Re-issue**. `Invoke-RestMethod "$api/maps" -Headers $h` fails with 401. On <http://127.0.0.1:8100/admin/maps>, "North Mall" is gone from both lists.

3. Click **Re-issue** and confirm.

**Expect:** "New key for “North Mall” with the same maps, abilities and sites…" and **Your new key** with a different key. The new row: **active**, both maps, `maps:read` and `graph:write`, "replaces `ism_…`" naming the old start. The old key still answers 401; the new one reads both maps.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| North Kiosk key | `Invoke-RestMethod "$api/malls/south-mall" -Headers @{ Authorization = "Bearer <kiosk key>" }` | 404 |
| North Kiosk key | `Invoke-RestMethod "$api/maps/<id of South mall map>/places" -Headers @{ Authorization = "Bearer <kiosk key>" }` (id from **Open 3D editor**) | 404 "Map not found." |
| North Kiosk key | `Invoke-RestMethod "$api/embed-links" -Method Post -Body @{ mall_ref = "south-mall" } -Headers @{ Authorization = "Bearer <kiosk key>" }` | 404, `reason` `no_map` |
| admin | **Change maps** with no map ticked | "Choose at least one map."; maps unchanged |
| admin | Rename a key to an empty name | refused; the name stays |
| signed out | <http://127.0.0.1:8100/admin/api-keys> | sent to the sign-in page |

## If something looks wrong

- Every call answers 401: the key was copied with a space or line break; copy it again by clicking it.
- A key from before this change shows **all maps**: it reaches every map until you choose its maps with **Change maps**.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
