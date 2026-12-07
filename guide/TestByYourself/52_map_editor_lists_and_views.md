# 52 Map service: QR codes, closures, hidden items and Raw map in the 3D editor

**Covers:** EPIC-15, Jira ISM-195, the separate app `map-service/` (3D editor)
**Automated tests:** `map-service/tests/Feature/EditorListsTest.php` (the walkways and QR codes as JSON for the editor, each code linking to its own page, closing with a reason and reopening, a pair that is no walkway refused for the editor and the Closures page, codes of a map without a mall, guests refused), `map-service/tests/Feature/VisibilityTest.php` (the editor receives hidden and closed signs), `map-service/tests/js/hidden.test.mjs` (what is hidden now, the catalogue, its search and the view options), `map-service/tests/js/map-lists.test.mjs` (QR code and walkway rows and their search), `map-service/tests/js/annotations.test.mjs` (the sign list keeps hidden signs and its **Hidden** filter), `map-service/tests/js/editor-layout.test.mjs` (the map buttons stay clear of the hint)
**Needs:** nothing else; this file is self-contained
**Time:** about 30 minutes

## What you are proving

In the 3D editor of one map an administrator:

- sees the map's **QR codes** (and whether each sign was checked), goes to each one and opens its own page;
- presses **Raw map** to see the 3D model alone and presses it again to bring everything back;
- closes a walkway, lift or escalator in **Closures** (with a reason) and reopens it, from the list or the walkway's own form;
- finds everything visitors do not see now under **Hidden from visitors** (in **Map points and edits**), searches it and shows an item again with **Show**;
- with **Show hidden items too** and **Show only hidden items** in **View**, leaves hidden items out of the drawing or draws only them;
- finds every sign and advertisement in **Signs and advertisements**, hidden ones included, and only the hidden ones under **Hidden**.

## Setup

1. Install PHP 8.3 or newer, Composer, Blender 4.2 or newer, and Chrome or Edge with WebGL.
2. In PowerShell at the repository root, build the two-floor synthetic mall from the tracked Blender test, import it into the map service on a throw-away database and start it on port 8100:

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
$work = "tools/blender/work/check52-$([guid]::NewGuid())"
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep $work
if ($LASTEXITCODE -ne 0) { throw "Blender package check failed" }
$package = (Resolve-Path "$work/package").Path
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = (New-TemporaryFile).FullName
php artisan migrate --seed --no-interaction
php artisan map:import $package --name="Editor mall" --mall=niagara-city-mall --publish
php artisan api-key:create "Editor reader" --ability=maps:read
php artisan serve --host=127.0.0.1 --port=8100 --no-reload
```

**Expect:** "Imported “Editor mall” … (published)" and a key starting with `ism_` (shown once). Keep this window open. In a **second** PowerShell window:

```powershell
$h = @{ Authorization = "Bearer ism_...the Editor reader key..." }
$api = "http://127.0.0.1:8100/api/v1"
```

Account (map service only): `admin@map.test`, password `password`, sign in at <http://127.0.0.1:8100/login>.

The mall has four QR codes (`G-C01`, `G-C02`, `1-C01`, `1-C02`), the shop doors of units `G-101`, `G-201` and `1-105`, the facility "Toilets G West", the **Central Lift** and the **East Escalator Up**.

## Steps

### 1. The map's QR codes

1. Sign in, open <http://127.0.0.1:8100/admin/maps> and click **Open 3D editor** on "Editor mall".
2. Scroll the left panel to **QR codes**.

**Expect:** **QR CODES (4)** with `1-C01`, `1-C02`, `G-C01`, `G-C02`. Each row says where it hangs, its floor, **active** and whether its sign was checked, for example `G-C01` "Pillar P3 north row, south face · floor G · active · new: not checked yet" (in orange until the sign is checked on the QR codes page), with the buttons **Details** and **Page**, and the line "Click a code to go to it. **Page** opens one code to print, download, rename or colour it. QR codes page: check new and moved signs, retire or give a code a new address."

3. Type `lift` in **Search code, place, floor…**.

**Expect:** **(2 of 4)**: `G-C02` and `1-C01` ("Side corridor, west wall by the lift"). Type `nothing like it`. **Expect:** "No QR code matches “nothing like it”." Clear the box.

4. Click the row `G-C01`.

**Expect:** the view flies to the code and the node form opens under the row ("Pillar P3 north row, south face", "G-C01 · QR code spot · floor G", its walkways and "Apps route here with … `checkpoint:<12 letters>`").

5. Click **Page** on `G-C02`.

**Expect:** a new tab opens the page of that code, <http://127.0.0.1:8100/admin/maps/<map id>/qr-codes/G-C02>: **QR code G-C02: Side corridor, west wall by the lift** with the code as large as the page. Close the tab. (The link **QR codes page** under the list opens the page of all the map's codes.)

### 2. Raw map

1. Above the map (top right) click **Raw map**.

**Expect:** the button stays highlighted and only the 3D scan is drawn: no walkways, node dots, labels, points, QR squares, signs or grid, and no highlight of the open form. The bottom line says "Raw map: the 3D model alone. Click Raw map again to show everything." Dragging and zooming still work. Clicking where a node was opens nothing.

2. Click **Raw map** again.

**Expect:** everything is back as before, and the bottom line reads "Drag to orbit · right-drag to pan · scroll to zoom".

### 3. Closures

1. Scroll to **Closures**.

**Expect:** **CLOSURES (0 CLOSED OF …)**, the sentence "Close a walkway, lift or escalator for a while: routes go around it at once. Reopen it when it is clear.", a search box, the buttons **All** (pressed) and **Closed**, and one row per walkway named by both ends (names first, codes in brackets), each with **Close…**.

2. Type `central lift`.

**Expect:** the rows touching the Central Lift; the lift itself reads "floors 1–G · 5.0 m · Central Lift · open".

3. On the lift row click **Close…**. A browser box asks "Close … ? Routes go around it at once." with a reason. Click **Cancel**.

**Must be refused (nothing happens):** the row still says **open** and the count is still 0 closed.

4. Click **Close…** again, type `Lift maintenance` and click **OK**.

**Expect:** the message "Both directions between … closed; routes now go around.", the row in orange "… · closed: Lift maintenance" with **Reopen**, the heading **(1 CLOSED OF …)**, and the lift's line in 3D grey and dashed. Click **Closed**: only this row is listed. Click **All**.

5. In the second PowerShell window:

```powershell
(Invoke-RestMethod -Headers $h "$api/malls/niagara-city-mall/routes?from=node:G-C01&to=node:1-C01").data.steps.instruction
```

**Expect:** no step says "Take Central Lift" (the route takes the escalator up instead).

6. Click the lift row itself (not its button).

**Expect:** the view goes to the lift and the form **Lift, escalator or stairs** opens under the row with "closed now: Lift maintenance" and a **Reopen** button. Click **Reopen** in that form.

**Expect:** "Both directions between … open again.", the form stays open and now offers **Close…**, the row says **open**, the heading **(0 CLOSED OF …)**. Run the PowerShell line of step 5 again: a step says "Take Central Lift up to First floor".

7. At the bottom of the section click **Closures page**. **Expect:** a new tab with the same walkways on <http://127.0.0.1:8100/admin/maps> → **Closures** of "Editor mall", none closed.

### 4. Hidden items

1. In **Map points and edits**, type `G-101` in **Search code, key, name, floor, unit…** and click **Details** on the door of unit G-101. In its form, tick **Hide this door from visitors** and click **Save visibility**.

**Expect:** "…: Hidden from visitors."

2. Search `toilets` and click **Details** on "Toilets G West". Set **Shown → Weekly**, tick only a day that is **not today** (in Dhaka), keep **Outside its hours → Hide it**, and click **Save visibility**.

**Expect:** "Toilets G West (…): Closed now · hidden from visitors · <day> 10:00–22:00."

3. Click **＋ Shop sign** and click a wall on the ground floor. In **Selected** set **Text** to `Hidden sale`, tick **Hide this sign from visitors**, wait for "Saved … item(s)" and click **Done**.
4. Clear the search box and scroll to **HIDDEN FROM VISITORS** (below **Graph changes**).

**Expect:** **(3)** rows:

| Row | Second line | Buttons |
|---|---|---|
| Hidden sale | Shop sign · floor G · hidden by an administrator | **Show**, **Details** |
| the door of G-101 | Shop door · … · floor G · hidden by an administrator | **Show**, **Details** |
| Toilets G West | Facility · … · floor G · outside its hours, hidden then (<day> 10:00–22:00) | **Details** only |

5. Type `outside` in **Search hidden signs, ads, doors, facilities, points…**. **Expect:** only "Toilets G West", **(1 of 3)**. Type `door`. **Expect:** only the door. Clear the box.
6. Click the door's row. **Expect:** the view goes to the door and its form opens under the row with **Hide this door from visitors** ticked.

### 5. Show hidden items too, Show only hidden items

1. In **View**, untick **Show hidden items too**.

**Expect:** the door's and the toilets' dots and labels and the "Hidden sale" panel disappear from the map; everything else stays. This is what visitors see.

2. Tick **Show only hidden items**.

**Expect:** **Show hidden items too** is ticked again and greyed. Only three things are drawn on the scan: the dot and label of the door, those of "Toilets G West", and the faint "Hidden sale" panel. No walkways, other nodes or QR squares.

3. Untick **Show only hidden items**. **Expect:** everything is drawn again, hidden items faint or plain as before.

### 6. Signs and advertisements, hidden ones included

1. Scroll to **SIGNS AND ADVERTISEMENTS**.

**Expect:** the filter buttons **All**, **Shop signs**, **Advertisements**, **Hidden**. Under **All** the list holds every sign, "Hidden sale" too ("sign · G · hidden").

2. Click **Hidden**. **Expect:** only "Hidden sale". Choose the floor `Floor 1`. **Expect:** "Nothing on this floor is hidden from visitors now." Choose **All floors** and click **All**.
3. Type `hidden` in **Search text, unit, node, floor…**. **Expect:** "Hidden sale". Clear the box.

### 7. Show again

1. In **Hidden from visitors** click **Show** on "Hidden sale".

**Expect:** the row is gone at once, **(2)**, the sign is drawn solid again, and soon after the top left says "Saved … item(s) at …".

2. Click **Show** on the door of G-101.

**Expect:** "…: Open now · always on." and the row is gone: **(1)**; only "Toilets G West" is left (it has opening hours, so it has no **Show**). In PowerShell:

```powershell
(Invoke-RestMethod -Headers $h "$api/malls/niagara-city-mall").data.places.units.unit_code
```

**Expect:** `G-101` is listed again.

3. Reload the editor (F5). **Expect:** the hidden list still holds only "Toilets G West" (both **Show** changes were saved).

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| signed out | <http://127.0.0.1:8100/admin/maps/<map id>/closures> with the header `Accept: application/json`: `Invoke-RestMethod "http://127.0.0.1:8100/admin/maps/<map id>/closures" -Headers @{ Accept = "application/json" }` (map id from the editor's address after `map=`) | 401 |
| signed out | the same with `/qr-codes` | 401 |
| admin | **Close…** then **Cancel** in the browser box | nothing closes |
| admin | Close a walkway whose end was removed meanwhile (open the editor in two tabs, remove a node in one with **✎ Graph**, then **Close…** a walkway of that node in the other) | the red line in **Closures** "… or … is not a node of this map." / "No walkway joins … and …."; nothing closes |
| admin | **Show** on a facility that is only outside its hours | not offered: change its hours in its form instead |

## If something looks wrong

- The **QR codes** and **Closures** sections are missing: the editor was opened without `?map=` (from a package folder). Open it from **Open 3D editor** on the Maps page.
- A code says "no address yet: give the map a mall": the map has no mall. Open **Edit** on the Maps page, set **Mall slug**, and click **Save changes**.
- The new buttons or sections do not show: the browser kept the old editor. Reload with Ctrl+F5.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
