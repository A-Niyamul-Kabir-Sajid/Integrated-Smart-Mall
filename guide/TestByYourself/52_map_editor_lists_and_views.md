# 52 Map service: QR codes, closures, hidden items and Raw map in the 3D editor

**Covers:** EPIC-15, Jira ISM-195, the separate app `map-service/` (3D editor)
**Automated tests:** `map-service/tests/Feature/EditorListsTest.php` (the walkways and QR codes as JSON for the editor, each code linking to its own page, closing with a reason and reopening, a pair that is no walkway refused for the editor and the Closures page, codes of a map without a mall, guests refused), `map-service/tests/Feature/VisibilityTest.php` (the editor receives hidden and closed signs), `map-service/tests/js/hidden.test.mjs` (what is hidden now, the catalogue, its search and the view options), `map-service/tests/js/map-lists.test.mjs` (QR code and walkway rows and their search), `map-service/tests/js/annotations.test.mjs` (the sign list keeps hidden signs and its **Hidden** filter), `map-service/tests/js/editor-layout.test.mjs` (the map buttons stay clear of the hint; the two side panels and the phone drawers keep every control once, in order, reachable and collapsible), `map-service/tests/js/camera-nav.test.mjs` (zoom at the pointer near both edges of the map within 0.5 px, zoom limits, never zooming at the origin, the spot the view turns around, double-tap timing), `map-service/tests/js/graph-tools.test.mjs` (a double-click while drawing a path adds one corner)
**Needs:** nothing else; this file is self-contained
**Time:** about 50 minutes

## What you are proving

In the 3D editor of one map an administrator:

- sees the map's **QR codes** (and whether each sign was checked), goes to each one and opens its own page;
- presses **Raw map** to see the 3D model alone and presses it again to bring everything back;
- closes a walkway, lift or escalator in **Closures** (with a reason) and reopens it, from the list or the walkway's own form;
- finds everything visitors do not see now under **Hidden from visitors** (in **Map points and edits**), searches it and shows an item again with **Show**;
- with **Show hidden items too** and **Show only hidden items** in **View**, leaves hidden items out of the drawing or draws only them;
- finds every sign and advertisement in **Signs and advertisements**, hidden ones included, and only the hidden ones under **Hidden**;
- works with the tools on the left (**Map and tools**) and what is selected on the right (**Inspector**), hides either side, and on a phone opens them as two drawers, one at a time;
- zooms at the spot under the mouse or between two fingers, and double-clicks (or double-taps) a spot to turn the view around it, without selecting, placing or saving anything.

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
2. In the right panel (**Inspector**) click the **QR codes** pill under its title.

**Expect:** **QR CODES (4)** with `1-C01`, `1-C02`, `G-C01`, `G-C02`. Each row says where it hangs, its floor, **active** and whether its sign was checked, for example `G-C01` "Pillar P3 north row, south face · floor G · active · new: not checked yet" (in orange until the sign is checked on the QR codes page), with the buttons **Details** and **Page**, and the line "Click a code to go to it. **Page** opens one code to print, download, rename or colour it. QR codes page: check new and moved signs, retire or give a code a new address."

3. Type `lift` in **Search code, place, floor…**.

**Expect:** **(2 of 4)**: `G-C02` and `1-C01` ("Side corridor, west wall by the lift"). Type `nothing like it`. **Expect:** "No QR code matches “nothing like it”." Clear the box.

4. Click the row `G-C01`.

**Expect:** the view flies to the code, the row gets a blue outline and the node form opens at the top of the **Inspector** under **Selected** ("Pillar P3 north row, south face", "G-C01 · QR code spot · floor G", its walkways and "Apps route here with … `checkpoint:<12 letters>`").

5. Click **Page** on `G-C02`.

**Expect:** a new tab opens the page of that code, <http://127.0.0.1:8100/admin/maps/<map id>/qr-codes/G-C02>: **QR code G-C02: Side corridor, west wall by the lift** with the code as large as the page. Close the tab. (The link **QR codes page** under the list opens the page of all the map's codes.)

### 2. Raw map

1. Above the map (top right) click **Raw map**.

**Expect:** the button stays highlighted and only the 3D scan is drawn: no walkways, node dots, labels, points, QR squares, signs or grid, and no highlight of the open form. The bottom line says "Raw map: the 3D model alone. Click Raw map again to show everything." Dragging and zooming still work. Clicking where a node was opens nothing.

2. Click **Raw map** again.

**Expect:** everything is back as before, and the bottom line reads "Drag to orbit · right-drag to pan · scroll to zoom at the pointer · double-click a spot to turn around it".

### 3. Closures

1. In the left panel (**Map and tools**) click the **Closures** pill.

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

**Expect:** the view goes to the lift and the form **Lift, escalator or stairs** opens at the top of the **Inspector** (the row stays outlined) with "closed now: Lift maintenance" and a **Reopen** button. Click **Reopen** in that form.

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
6. Click the door's row. **Expect:** the view goes to the door and its form opens at the top of the **Inspector**, with **Hide this door from visitors** ticked.

### 5. Show hidden items too, Show only hidden items

1. In **View**, untick **Show hidden items too**.

**Expect:** the door's and the toilets' dots and labels and the "Hidden sale" panel disappear from the map; everything else stays. This is what visitors see.

2. Tick **Show only hidden items**.

**Expect:** **Show hidden items too** is ticked again and greyed. Only three things are drawn on the scan: the dot and label of the door, those of "Toilets G West", and the faint "Hidden sale" panel. No walkways, other nodes or QR squares.

3. Untick **Show only hidden items**. **Expect:** everything is drawn again, hidden items faint or plain as before.

### 6. Signs and advertisements, hidden ones included

1. In the **Inspector** click the **Signs & ads** pill.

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

### 8. Two side panels, phone drawers and zoom at the pointer

Use a desktop browser window at least 1280 px wide for steps 1 to 9.

**Mouse and trackpad:** drag with the left button to orbit; drag with the right button (or Shift+drag) to pan; turn the wheel, or pinch on a trackpad, to zoom at the spot under the pointer; double-click a spot to turn the view around it (only while no **＋** tool is on); Alt+click (Option+click on a Mac) does the same in any mode; **Fit** shows the whole map. **Touch:** drag one finger to orbit; drag two fingers to pan; pinch to zoom at the spot between the fingers; double-tap a spot to turn around it (only while no tool is on).

1. Reload the editor (F5).

**Expect:** three columns. On the left **Map and tools**: the title with the back arrow, the map's name, the save line, then the pills **Add in 3D**, **View**, **Points & graph**, **Closures**, **Package** and those sections in that order. In the middle the map. On the right the **Inspector**: the pills **Selected**, **Signs & ads**, **QR codes** (and **Mall shops**, **Mall facilities**, **Mall ads & signs** when the map's mall sends them), then **Selected** ("Nothing selected. Click a node, door, QR code, walkway, point, sign or advertisement on the map, or **Details** or **Edit** on a row."), then the heading **ON THIS MAP** ("Placed and kept in the map service.") over **Signs & ads** and **QR codes**, and **FROM SMART MALL** ("Records the Smart Mall app keeps; you place them here.") over the mall sections. Each section and each form appears only once.

2. Scroll the left panel to the bottom, then click the **QR codes** pill in the **Inspector**.

**Expect:** only the **Inspector** scrolls, to **QR codes**, which opens; the left panel stays at the bottom.

3. Click the button at the top left of the map (its tooltip is "Hide map and tools").

**Expect:** the left panel is gone and the map reaches the left edge; the button stays, now "Show map and tools". Click the button at the top right ("Hide selection and mall content"). **Expect:** the map fills the window and both buttons can still be clicked; **3D**, **Top** and **Fit** move clear of them. Click both buttons again. **Expect:** both panels come back at their earlier widths; what was typed in an open form is still there.

4. Drag the line between the left panel and the map to the right, then click it and press the left arrow key a few times.

**Expect:** the panel grows and shrinks between about 15 % and 40 % of the window; the map stays sharp and its labels stay on their dots. Hover a door: its card names the door under the pointer.

5. Click **Fit**. Turn the view (left-drag) until the door of unit **G-101** sits near the right edge of the map, beside the **Inspector**. Put the pointer on that door and turn the wheel 10 notches towards you (zoom in), then 10 notches back.

**Expect:** the door stays under the pointer the whole time, within about 10 px (the automated test holds it within 0.5 px); the view does not jump, flip or change floor, and nothing gets selected or saved ("Saved …" does not appear). Put the pointer over the **Inspector** and turn the wheel. **Expect:** the **Inspector** scrolls; the map does not move.

6. Hide the left panel (step 3). Turn the view until the door of unit **G-201** is near the left edge of the map and repeat step 5 there. **Expect:** the same. Show the left panel again.

7. Click **Fit**. Zoom in at the **Central Lift** on the ground floor until its dot is clear of other labels, then double-click the lift's dot.

**Expect:** in about a quarter of a second the view glides to look at the lift from about 8 m (never closer than 1.5 m or further than 12 m), keeping the direction you looked from; the bottom line says "The view now turns around that spot. Fit shows the whole map again." Left-drag: the view turns around the lift, which stays in the middle. Right-drag towards the door of G-101: the map slides, the distance stays. Click **Fit**: the whole map again, exactly as before step 7.

8. In **View** choose the floor **Floor 1** only, so the ground floor is hidden. Repeat step 7 with the **Central Lift** on Floor 1. Then zoom with the pointer over empty space beside the building.

**Expect:** step 7's results on Floor 1; the hidden ground floor never catches the zoom or the double-click; zooming over empty space moves straight towards or away from the middle of the view (never to a corner of the scene) and the floor choice stays **Floor 1**. Choose **All floors**.

9. Click **＋ Point** and double-click on the floor. **Expect:** one point form in the **Inspector** and the view does not turn. Click **Cancel**. Click **＋ Path**, double-click on the floor, then click a second spot a few metres away. **Expect:** the path counter shows 2 corners (the double-click added one), the path is not finished and the view did not turn. Press Escape. With **＋ Point** on, Alt+click a spot. **Expect:** the view turns around it and no point form opens.

10. Open Chrome's device toolbar (F12, then Ctrl+Shift+M), choose a phone 390 × 844 with touch, and reload.

**Expect:** the map fills the screen above a bar with **Tools** and **Inspector**; no panel is open. Tap **Tools**: the tools rise as a drawer over the lower part of the map. Tap **Inspector**: the tools close and the **Inspector** opens (only one drawer at a time). Tap **Inspector** again: it closes.

11. With no drawer open, tap the door of unit G-101 on the map.

**Expect:** no drawer opens; a small dot appears on **Inspector**. Tap **Inspector**: the door's form is there. Add ` test` at the end of its name field (do not save it), tap **Inspector** to close it, tap it again. **Expect:** the same door, with ` test` still typed. Clear ` test` again.

12. Open **Tools** and tap **＋ Point**. **Expect:** the drawer shrinks to about a third of the screen so the map above it can still be tapped. Press **Cancel** in the form.

13. Close the drawers. Put the door of G-101 to the left of the middle of the screen and pinch outwards and inwards with two fingers around it (in the device toolbar hold Shift and drag to pinch). **Expect:** the door stays between your fingers. Double-tap the **Central Lift**'s dot. **Expect:** the view turns around the lift as in step 7; no point is placed.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| signed out | <http://127.0.0.1:8100/admin/maps/<map id>/closures> with the header `Accept: application/json`: `Invoke-RestMethod "http://127.0.0.1:8100/admin/maps/<map id>/closures" -Headers @{ Accept = "application/json" }` (map id from the editor's address after `map=`) | 401 |
| signed out | the same with `/qr-codes` | 401 |
| admin | **Close…** then **Cancel** in the browser box | nothing closes |
| admin | Close a walkway whose end was removed meanwhile (open the editor in two tabs, remove a node in one with **✎ Graph**, then **Close…** a walkway of that node in the other) | the red line in **Closures** "… or … is not a node of this map." / "No walkway joins … and …."; nothing closes |
| admin | **Show** on a facility that is only outside its hours | not offered: change its hours in its form instead |
| admin | turn the wheel with the pointer over a side panel | the panel scrolls; the map does not zoom |
| admin | double-click the floor while **＋ Point** or **＋ Path** is on | the view does not turn; one point form or one path corner, never two |
| admin | zoom, double-click or pinch on the map with a form open | nothing is selected, placed, moved, saved or deleted; the form keeps what was typed |
| admin (phone) | tap the map with both drawers closed | no drawer opens; only the dot on **Inspector** shows something was selected |

## If something looks wrong

- The **QR codes** and **Closures** sections are missing: the editor was opened without `?map=` (from a package folder). Open it from **Open 3D editor** on the Maps page.
- A code says "no address yet: give the map a mall": the map has no mall. Open **Edit** on the Maps page, set **Mall slug**, and click **Save changes**.
- The new buttons or sections do not show: the browser kept the old editor. Reload with Ctrl+F5.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
