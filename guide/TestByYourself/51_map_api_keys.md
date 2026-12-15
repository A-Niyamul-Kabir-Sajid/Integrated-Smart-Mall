# 51 Map service: API keys for chosen maps

**Covers:** EPIC-15, Jira ISM-194, the separate app `map-service/` (decision D-030)
**Automated tests:** `map-service/tests/Feature/ApiKeyGrantTest.php` (a key reads only its maps on every API address, writing keys cannot touch other maps, one key with several maps and several keys sharing one map, keys from before grants, a new map version given to the mall's keys, an open embedded map ending when its map is taken away, creating with maps and a mall name, redesigned Create a key sections, all supported abilities rendered with plain-language descriptions, mall ID required for mall-scoped sync abilities and full validation recovery restoring entered values and selections, one-time Copy API key disclosure, single Edit button per collapsed row with atomic inline editor, mall ID persistence and validation against final abilities without cross-row leakage, legacy "all maps" retention on rename, expiry preservation, accurate `Key prefix` copy labeling without ellipsis, revoke inside expanded panel and re-issue in place, deleting only a revoked or expired key (grants removed, maps kept), fixed top flash toast popup, the mall names on the Maps page, the `--map` command option, guests refused), `map-service/tests/js/api-keys-form.test.mjs` (headless browser checks at 1360 px and 390 px: top-row layout, map search preserving checked maps and empty state, live mall ID requirement badge preserving entered UUID, full-key and key-prefix click/icon/keyboard copy with `"Select and copy manually"` failure fallback, single Edit toggle, Cancel restoring saved values and focus, legacy all-maps scope toggle, re-issued row pairing, and fixed top flash toast popup while scrolled), `map-service/tests/Feature/AdminTest.php`, `map-service/tests/Feature/EmbedTest.php`
**Needs:** nothing else; this file is self-contained
**Time:** about 25 minutes

## What you are proving

An administrator gives each mall a key for one or more chosen maps. A key reaches only those maps. Several keys can share a map and all read the same map. In the keys table the administrator:

- opens one inline editor per row via a single **Edit** button to update recipient name, Smart Mall mall ID (persisting saved values), expiry, map grants (preserving legacy **all maps** unless narrowed), permissions, and allowed embed sites in one atomic save, or **Cancel** to discard unsaved edits;
- revokes a key from inside its expanded panel and re-issues it so the previous API key works again without creating a new key, with status/error notices popping up pinned to the top of the screen regardless of scroll position;
- copies a full 44-character API key on demand while signed in as a map-service administrator (via the **Your new key** card or an existing row's **API key** chip / compact copy icon, fetched over an authenticated endpoint so raw secrets never sit in page HTML), or copies a legacy hash-only row's **Key prefix** without ellipsis and can generate a fresh copyable full key inside **Edit**;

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

### 1. Create a key for one map (and check form layout, search, permissions, and validation)

1. Sign in, open <http://127.0.0.1:8100/admin/api-keys>.

**Expect:** **Create a key** flows cleanly top to bottom:
- top two-column row: **Recipient name** and **Expires after (days)** (with hint "Leave empty to create a key with no expiry.");
- full-width **Maps this key can use** with **Search maps** directly above aligned rows showing map name, **Published**/**Draft** badge, and mall slug;
- **Permissions** section with one row per supported ability (`maps:read`, `annotations:write`, `graph:write`, `shops:sync`, `facilities:sync`, `displays:sync`), each showing a plain-language label, its `<code>` token, and a short description distinguishing `annotations:write` ("Manage signs and advertisements") from `displays:sync` ("Sync mall displays"). Only `maps:read` is checked by default;
- **Smart Mall mall ID** directly below permissions with lookup instructions (`Account → Malls you administer → Facilities`) and an `Optional for selected permissions` badge;
- full-width **Allowed embed sites** textarea defaulting to `http://127.0.0.1:8000`;
- right-aligned **Create key** button in the footer (no dense explanatory paragraph below it).

2. Test map search preserving selections: tick both `North mall map` and `South mall map`, type `North` in **Search maps** (**Expect:** only `North mall map` is visible), then type `nothing` (**Expect:** "No maps match your search."). Clear **Search maps** (**Expect:** both maps remain checked). Uncheck both maps, type `North Mall` in **Recipient name**, and click **Create key**.

**Expect:** inline error "Choose at least one map." beside **Maps this key can use**, no key created, and `North Mall` stays in **Recipient name**.

3. Test mall-scoped sync permissions & validation recovery: tick `North mall map` and `South mall map`, tick **Sync mall facilities** (`facilities:sync`) and **Sync mall displays** (`displays:sync`).

**Expect:** the badge on **Smart Mall mall ID** switches to `Required for facilities:sync, displays:sync`. Type a sample UUID (for example `01a24c63-c05f-71dd-ae7c-ea0bd70741a5`) into **Smart Mall mall ID**, untick both sync permissions (**Expect:** badge returns to `Optional for selected permissions` and your entered UUID is **preserved**), then clear **Smart Mall mall ID** and tick **Sync mall shops** (`shops:sync`) and try submitting with an invalid value like `not an id!`.

**Expect:** inline error beside **Smart Mall mall ID**; recipient, maps, permissions, expiry, and origins all stay restored. Clear **Smart Mall mall ID**, untick `shops:sync` and `South mall map` so only `North mall map` and `maps:read` are checked.

4. Enter **Recipient name** `Nrth Mall` (typo on purpose), **Expires after (days)** `10`, keep `http://127.0.0.1:8000` in **Allowed embed sites**, and click **Create key**.

**Expect:** "Key for “Nrth Mall” created. Copy it now: it is shown only once." and **Your new key** with `ism_` plus 40 characters and a **Copy API key** button.

5. Click either the key text or the compact copy-icon button beside it (`Copy API key`).

**Expect:** a status line announces "API key copied to clipboard.", and the exact full key is on the clipboard (paste it in Notepad). In the second window run `$north = "<paste>"`. (Never commit or screenshot real keys.)

6. Reload the page (and also resize to ~`390 px` mobile width to check that fields stack cleanly in reading order with no horizontal overflow).

**Expect:** the **Your new key** banner disappears and the raw 44-character key is not present in the page HTML source. Each collapsed row in **Keys** shows:
- recipient name (`Nrth Mall`), `Mall ID: none` (or the full saved mall ID for sync keys), and for keys created or regenerated with encrypted storage: **API key:** `ism_…` with a compact copy-icon button directly beside it — clicking either fetches the encrypted full 44-character key for the signed-in admin, copies it to the clipboard, and announces **API key copied to clipboard.** without opening the editor (legacy hash-only keys created before encryption show **Key prefix:** without ellipsis, copy the prefix with **Prefix copied**, and offer **Generate new full key** inside **Edit**);
- **active** status and "expires … (… from now)", clickable map pill `North mall map` with **published** (opens the 3D editor directly), `maps:read` chip, and embed sites summary;
- **exactly one `Edit` button** in **Actions** (no separate rename pencil, mall ID pencil, `Extend expiry`, `Change maps`, `Edit abilities`, `Edit origins`, or `Revoke` button in the collapsed row).

### 2. The key reaches only its map

```powershell
$h = @{ Authorization = "Bearer $north" }
(Invoke-RestMethod "$api/maps" -Headers $h).data.name
(Invoke-RestMethod "$api/malls/north-mall" -Headers $h).data.name
try { Invoke-RestMethod "$api/malls/south-mall" -Headers $h } catch { $_.Exception.Response.StatusCode.value__ }
```

**Expect:** `North mall map`, then `North mall map`, then `404`.

### 3. Single inline Edit panel: Mall ID persistence, atomic save, and Cancel

1. Create a second disposable sync key: **Recipient name** `North Sync`, tick `North mall map`, tick `maps:read` and `shops:sync`, enter **Smart Mall mall ID** `01a24c63-c05f-71dd-ae7c-ea0bd70741a5`, and click **Create key**. Reload so both `Nrth Mall` (no mall ID) and `North Sync` (saved mall ID) appear in **Keys**.
2. Click **Edit** on `North Sync`.
   - **Expect:** **Smart Mall mall ID** shows the complete saved value `01a24c63-c05f-71dd-ae7c-ea0bd70741a5`. Change **Recipient name** to `Temp Name`, clear **Smart Mall mall ID**, and click **Cancel**. Reopen **Edit** on `North Sync`.
   - **Expect:** **Cancel** collapsed the row, returned focus to **Edit**, and discarded unsaved edits — `North Sync` and its complete saved Mall ID are restored.
3. Clear **Smart Mall mall ID** while `shops:sync` stays checked and click **Save changes**.
   - **Expect:** only `North Sync` reopens with an inline error on **Smart Mall mall ID**; `Nrth Mall` stays collapsed with its own values untouched; reloading confirms `North Sync` still has its previously saved Mall ID and settings (no partial save).
4. Click **Edit** on `Nrth Mall`.
   - **Expect:** **Smart Mall mall ID** is empty with placeholder `Full mall ID`. Change **Recipient name** to `North Mall`, filter **Search maps** inside the editor while ticking `South mall map` too (checked maps stay selected while filtered), tick `graph:write`, keep **Expiry** on `Keep current (...)`, and click **Save changes**.

**Expect:** a floating confirmation banner pops up at the top of the screen ("Settings for “North Mall” saved. The API key did not change.") even if you were scrolled down. Both maps are listed, expiry did not change, and `(Invoke-RestMethod "$api/maps" -Headers $h).data.name` prints both names.

5. Open **Edit** on `North Mall`, untick every permission, and click **Save changes**.
   - **Expect:** inline error "A key needs at least one ability."; nothing saved. Click **Cancel**.

### 4. Several keys share one map

1. Create another key: tick `North mall map`, Mall name `North Kiosk`, **Create key**. Copy it.
2. Open <http://127.0.0.1:8100/admin/maps>.

**Expect:** under **published** of "North mall map", a numbered list **1. North Mall**, **2. North Sync**, **3. North Kiosk**. "South mall map" lists **1. North Mall**.

### 5. Extend, revoke (inside Edit), top popup toast, and re-issue

1. Back on <http://127.0.0.1:8100/admin/api-keys>, click **Edit** on **North Mall**, choose **Extend +30 days** under **Expiry**, and click **Save changes**.

**Expect:** "Settings for “North Mall” saved. The API key did not change." pops up at the top of the viewport, expiry moves forward by 30 days, and `Invoke-RestMethod "$api/maps" -Headers $h` still works.

2. Scroll down to **North Mall**, click **Edit**, scroll to the bottom danger section inside the expanded panel, click **Revoke**, and confirm.

**Expect:** the green notice `Key “North Mall” revoked. Apps using it are refused from now on.` pops up fixed at the top of the viewport (dismissible with `×`) even while scrolled down. The row shows **revoked** and offers **Edit** (name only, without reactivating) and **Re-issue**. `Invoke-RestMethod "$api/maps" -Headers $h` fails with 401.

3. Click **Re-issue** and confirm.

**Expect:** no new key row is created and no **Your new key** card appears at the top of the page. Directly below the **North Mall** row in **Keys**, a confirmation message reads "Key “North Mall” re-issued. The previous API key (`ism_…`) is active again with the same maps, abilities and sites." The same row returns to **active** with both maps, `maps:read` and `graph:write`, and the previous key (`$north`) works again on both maps. Typing another mall's name in **Search keys** hides the row, its inline confirmation message, and its editor row together.

### 6. Delete a revoked key

1. On <http://127.0.0.1:8100/admin/api-keys>, look at the **North Kiosk** row (active). **Expect:** it offers **Edit** only, no **Delete**: an active key cannot be deleted.
2. Click **Edit** on **North Kiosk**, click **Revoke** in the danger section and confirm. **Expect:** the row shows **revoked** and offers **Edit**, **Re-issue** and a red **Delete**.
3. Click **Delete**. **Expect:** a confirmation "Delete the key of North Kiosk (`ism_…`…) for good? It can no longer be re-issued. Its maps are kept." Click **Cancel**: the row is still there. Click **Delete** again and confirm.

**Expect:** the notice "Key “North Kiosk” (`ism_…`…) deleted. Its maps are kept." pops up at the top; the row is gone from **Keys**; on <http://127.0.0.1:8100/admin/maps> "North mall map" still exists and its numbered list no longer names **North Kiosk**. The deleted key answers 401 on `Invoke-RestMethod "$api/maps" -Headers @{ Authorization = "Bearer <kiosk key>" }`.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| North Kiosk key | `Invoke-RestMethod "$api/malls/south-mall" -Headers @{ Authorization = "Bearer <kiosk key>" }` | 404 |
| North Kiosk key | `Invoke-RestMethod "$api/maps/<id of South mall map>/places" -Headers @{ Authorization = "Bearer <kiosk key>" }` (click **South mall map** to open the 3D editor and copy its `map=` id) | 404 "Map not found." |
| North Kiosk key | `Invoke-RestMethod "$api/embed-links" -Method Post -Body @{ mall_ref = "south-mall" } -Headers @{ Authorization = "Bearer <kiosk key>" }` | 404, `reason` `no_map` |
| admin | **Change maps** with no map ticked | "Choose at least one map."; maps unchanged |
| admin | Rename a key to an empty name | refused; the name stays |
| signed out | <http://127.0.0.1:8100/admin/api-keys> | sent to the sign-in page |
| signed out | `POST http://127.0.0.1:8100/admin/api-keys/<id>/copy` (`Accept: application/json`) | 401 Unauthorized |
| admin | `DELETE http://127.0.0.1:8100/admin/api-keys/<id of North Mall>` while it is active (for example from the browser console with the page's CSRF token) | "“North Mall” is still active: revoke it first, then delete it."; the key keeps working |
| signed out | `DELETE http://127.0.0.1:8100/admin/api-keys/<id>` | sent to the sign-in page; nothing deleted |

## If something looks wrong

- Every call answers 401: the key was copied with a space or line break; copy it again by clicking it.
- A key from before this change shows **all maps**: it reaches every map until you choose its maps with **Change maps**.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
