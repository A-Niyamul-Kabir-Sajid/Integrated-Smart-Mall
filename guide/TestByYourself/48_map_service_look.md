# 48 Map service look: the indoor layout in ember colours

**Covers:** EPIC-15, Jira ISM-191, the separate app `map-service/` (decision D-027, which replaces D-026, in the colours of decision D-028)
**Automated tests:** `map-service/tests/Feature/AdminThemeTest.php` (every admin page, the sign-in page, a raw scan page and the API docs use the indoor theme and never the cyberpunk one; the sidebar marks the current section; guests see no sidebar; every icon a page uses is in the sprite; the 3D editor uses the theme and the cyberpunk files are gone; printing stays plain; wide tables can be reached by keyboard; the colours are dark and pass the contrast checks; pages ask the browser for dark controls; QR codes stay black on white), `map-service/tests/Feature/EmbedTest.php` (the embedded map loads the theme's colour tokens), `map-service/tests/js/graph-tools.test.mjs` (the editor's scene colours come from the theme tokens, with fallbacks), `map-service/tests/js/editor-layout.test.mjs` and `map-service/tests/js/visitor-map.test.mjs` (browser layout and the translated search box)
**Needs:** nothing else; this file is self-contained
**Time:** about 25 minutes

## What you are proving

Every page of the map service has one dark, warm look ("ember"): a near-black background lit by soft orange and red glows from the top right and bottom left corners, dark rounded cards that let the glow show through, warm white text, one orange accent, orange gradients on the brand square, the main buttons and the current section, and outline icons. The layout is unchanged: signed-in administrators get a left sidebar of section tiles and a top bar with their address and **Sign out**. The 3D editor draws the map on a near-black scene with orange walkways and white label tags. The visitor's embedded map has the same look, with the route in orange. The cyberpunk theme is gone everywhere, every function still works, and QR codes and printed QR signs stay black on white.

## Setup

1. Install PHP 8.3 or newer, Composer, Blender 4.2 or newer, and Chrome or Edge with WebGL. The viewer, the embedded map's 3D view and the QR generator load pinned scripts from jsDelivr.
2. In PowerShell at the repository root, generate the two-floor synthetic mall from the tracked Blender test. Then prepare the service with a disposable database, a raw scan and an API key for the embedded map, and start it. Use a free port 8100 for this guide.

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
$work = "tools/blender/work/check48-$([guid]::NewGuid())"
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep $work
if ($LASTEXITCODE -ne 0) { throw "Blender package check failed" }
$package = (Resolve-Path "$work/package").Path
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = (New-TemporaryFile).FullName
php artisan migrate --seed --no-interaction
php artisan map:import $package --name="Sample floor" --mall=niagara-city-mall --publish
New-Item -ItemType Directory -Force storage/app/private/scans | Out-Null
Copy-Item "$package/floors/G_model.glb" "storage/app/private/scans/Look check 48.glb"
php artisan api-key:create "Look check 48" --ability=maps:read --origin=http://127.0.0.1:8000
php artisan serve --host=127.0.0.1 --port=8100 --no-reload
```

Copy the key that `api-key:create` prints (it starts with `ism_`); it is shown once. Keep the last command running. Account: `admin@map.test`, password `password`.

### Create the data this file needs

Use floor `G` for all three points. Sign in at <http://127.0.0.1:8100/login>, open <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on "Sample floor", copy the map id after `map=` in the address bar and open `http://127.0.0.1:8100/admin/maps/<map id>/end-points` (the **Points and paths** page; the Maps page no longer links it) and, in **Add a point**, add three points (each time **Add point**; each answers "… added. Its key is …"):

| What is it | Name | Other fields | x | y |
|---|---|---|---|---|
| Shop entrance | `Phone Fix door` | Shop unit code `G-07`, tick **Main door** | `7.0` | `11.3` |
| Facility | `Washroom` | Facility type `Toilet` | `9.3` | `9.0` |
| QR code | `Pillar by the stairs` | QR code `G-C10`, Facing `180` | `4.2` | `11.6` |

Then click **Sign out** at the top right.

## Steps

### 1. Sign-in

1. Open <http://127.0.0.1:8100/login>.

**Expect:** a near-black page with a faint orange glow in the top right and a red one in the bottom left, and one dark rounded card in the middle with a thin warm edge and a shadow under it. At its top an orange gradient square with a white map pin, **ISM Map Service** in warm white and "Indoor maps and routes" in a muted beige. Then the heading **Sign in**, the Email and Password fields as dark boxes with rounded warm-brown borders, and a full-width **Sign in** button in an orange gradient (darker orange on the left, lighter on the right) with white text and a soft orange glow. No light background, grid or scanlines anywhere. If the browser fills in a saved address and password, the fields stay dark (not grey-blue or yellow).

2. Sign in with `admin@map.test` and the password `wrong`.

**Expect:** a dark red box with a red left edge holding the error message in light pink. Nothing else changes.

3. Sign in with the password `password`.

### 2. Sidebar, top bar and the Maps page

1. You are on <http://127.0.0.1:8100/admin/maps>.

**Expect:**
- on the left, a dark sidebar: the orange gradient pin square with **ISM Map Service**, the label **EXPLORE**, then three tiles, each an outline icon, a name and a beige second line: **Maps** "Import, QR codes, closures", **API keys** "Apps and allowed sites", **API docs** "Public reference". **Maps** is an orange gradient tile with white text and a soft orange glow; the others are dark with a thin warm-brown edge. At the bottom a dark **3D editor** note with an orange cube icon;
- at the top, a dark see-through bar: "ISM Map Service · **Maps**" on the left, a round dark-orange person icon with `admin@map.test` and a dark outlined **Sign out** button on the right;
- the heading **Maps** in warm white, then dark rounded cards that let the background glow through: **Import a map** and **Imported maps**;
- "Sample floor" has a dark green rounded **published** badge with a light green dot and text; **Open 3D editor** is an orange gradient button, **Closures** and the other buttons are dark with a warm-brown border, **Delete** has light red text.

2. Point at **Closures**. **Expect:** it turns dark orange-brown with light orange text.
3. Press Tab until a button is focused. **Expect:** a soft orange ring around it.
4. Look at the **Imported maps** table. **Expect:** beige capital column titles on a slightly lighter strip; each row's dividing line runs straight across all four columns; the mall field and **Set mall** stay on one line.

### 3. Raw scan page

1. The Maps page no longer lists raw scans. Open the scan page directly.
2. Open <http://127.0.0.1:8100/admin/scans/Look%20check%2048.glb>. **Expect:** it opens; **Maps** is still the current tile in the sidebar; the heading is the file name, with "Back to maps"; under it a rounded panel shows the floor in 3D on a near-black background. "Drag to rotate. Scroll or pinch to zoom." appears once it has loaded.
3. Drag in the panel. **Expect:** the floor turns.

### 4. The other pages

1. Open the **Points and paths** page of "Sample floor" (`http://127.0.0.1:8100/admin/maps/<map id>/end-points`, the id from **Open 3D editor**). In **Node names**, type Node `G-N0001`, Name `Atrium`, **Save name**.

**Expect:** a dark green box with a green left edge and light green text: "Node G-N0001 is now called “Atrium”." The fields are dark with rounded borders and get an orange ring when you click into them. The keys of the three points are pink-violet monospace text on a dark purple background with a dashed edge.

2. Click **Maps**, then **QR codes** on "Sample floor", then **API keys** in the sidebar.

**Expect:** **Maps** stays the current tile on the QR codes page and **API keys** becomes it on API keys; the top bar names the page. On QR codes, the code `G-C10` is still a black code on white in a thin rounded frame (a phone must be able to scan it). On API keys, "Look check 48" is listed.

3. Click **API docs**. **Expect:** <http://127.0.0.1:8100/docs> opens in the same look, with **API docs** as the current tile.

### 5. The 3D editor

1. On <http://127.0.0.1:8100/admin/maps> click **Open 3D editor**.

**Expect:**
- the side panel on the dark glowing background: **ISM Map Viewer** with the orange gradient pin square, then dark see-through rounded cards (**Add in 3D**, **Map now**, **View** and the others) with small beige capital titles; ticked boxes are orange;
- the 3D view on a near-black warm background with a dark brown grid, the scan in its own colours;
- the walkways as orange lines with a dark outline, and the short links of the three points as dashed pink-violet lines;
- the nodes as coloured dots on small dark halos: orange junctions, green **Phone Fix door**, yellow **Washroom**; the QR code `G-C10` as a light blue square on the wall;
- the labels still as white rounded tags with a dot in the colour of what they name and dark text: **Atrium** over `G-N0001`, **Phone Fix door** with "Shop entrance · <key>" below it;
- at the top right a dark floating card with **3D**, **Top** and **Fit**; at the bottom left a dark pill "Drag to orbit · right-drag to pan · scroll to zoom". No scanlines or vignette.

2. Select floor **G**, click **Top**, then click the **Atrium** dot.

**Expect:** the dot is ringed in white and the panel shows **Atrium** in warm white with its details.

3. Click **＋ Path**. **Expect:** a dark hint pill with an orange left edge at the top. Click two corners on the floor: orange corners joined by an outlined orange line. Press Esc.
4. Turn the view with the mouse. **Expect:** smooth movement. After you let go, nothing keeps moving: the editor draws only when something changes.

### 6. The visitor's embedded map

1. In a second PowerShell window, ask for an embed link with the key you copied (replace `ism_...`):

```powershell
$key = "ism_..."
(Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8100/api/v1/embed-links -Headers @{ Authorization = "Bearer $key" } -Body @{ mall_ref = "niagara-city-mall" }).data.url
```

2. Open the printed address in the browser within 15 minutes.

**Expect:** a near-black page with faint orange glows and three dark see-through rounded panels: at the top the orange gradient pin square, "Indoor navigation", **Sample floor** in warm white, and a dark rounded search box "Find a destination" with a magnifier; on the left **Directory** as dark tiles, then **From**, **To**, **Step-free** and a full-width orange gradient **Show route** with a soft glow; on the right the map on a near-black floor with dark floating controls (floor pills at the top left, the selected floor orange; **2D** and **3D** in a dark card at the top right, the chosen one in dark orange; **+**, **−** and **Fit** in a dark card at the bottom right). The floor plan is a dark warm-brown shape, a little lighter than the background, with the place names in light text on dark halos.

3. Type `G-07` in the search box and click the tile that remains. **Expect:** it turns dark orange with an orange left bar and light orange text, and **To** shows it. Choose any QR code in **From** and click **Show route**.

**Expect:** a line with an orange dot at the top of the map panel, for example "1 min · 12 m · Ground floor"; an orange route with a soft orange glow on the map, from a green start dot to a red end dot; under the map the steps, each with its number in orange in a dark orange circle.

4. Click **3D**. **Expect:** the floor model on a near-black background with the orange route. Click **2D** to return.
5. Press F12, switch on the device toolbar and choose a width of 390. Reload the address. **Expect:** the panels stack: the search box under the name, **Directory** folded, the map tall enough to use; nothing is cut off at the right.

### 7. Phone width of the administrator screens

1. On <http://127.0.0.1:8100/admin/maps> press F12, switch on the device toolbar and choose a width of 390.

**Expect:** the sidebar becomes a band at the top: the name, then the three sections as rounded pills (names only); the top bar shows the address and **Sign out**. The page fits the phone. Scroll inside the **Imported maps** table to reach its Contents column and actions. Open the **QR codes** page of "Sample floor" and scroll its table to the QR column: the image for `G-C10` must be visible. Open <http://127.0.0.1:8100/docs> and use Tab to focus the API endpoints table; scroll it with the arrow keys to read the Answer column. The whole page must stay within the viewport.

### 8. Phone authoring controls

In browser device emulation, open the 3D editor of "Sample floor" at widths **320** and **390** with height **844**. With the sidebar scrolled to the top, **Add in 3D** and **＋ Point** must be reachable. Choose **＋ Point**, then **＋ Path**. **Expect:** the full hint below the **3D**, **Top** and **Fit** buttons and all three buttons clickable. Open the map's **Points and paths** page and use **Node names** in the section links: it must jump to the naming form. At desktop width, expect the hint alongside the view controls. Run `node --test tests/js/editor-layout.test.mjs` in `map-service` (installed Chrome or Edge, or set `CHROME_BIN`): it measures the same at 320, 390 and 1360 pixels.

### 9. Printing

1. Open the **QR codes** page of "Sample floor" (on <http://127.0.0.1:8100/admin/maps>) and click **Print signs at real size**; look at the print preview, then cancel.

**Expect:** one white page per active code, including `G-C10`, with the black code and its text: no sidebar, top bar, shadows, coloured badges or frame.

## Things that must be refused

| Where | Try | Expect |
|---|---|---|
| signed out | open <http://127.0.0.1:8100/docs> in a private window | the dark look with no sidebar and no **Sign out**; nothing of the admin screens |
| signed out | open <http://127.0.0.1:8100/admin/scans/Look%20check%2048.glb> in a private window | sent to sign-in; the scan is not shown |
| the old theme | open <http://127.0.0.1:8100/theme/cyberpunk.css> | 404 Not Found: the cyberpunk stylesheet no longer exists |
| framing | the embed address from step 6 inside a page of another site (any origin except `http://127.0.0.1:8000`) | the browser refuses to show it in the frame |
| printing | the print preview of the QR codes page (**Print this page**) | black on white, no sidebar or top bar |

## If something looks wrong

- The light look or the cyberpunk look on a page, or white text on a light panel in the 3D editor: the browser kept an old copy of the stylesheet; press Ctrl+F5.
- Icons missing in the sidebar: `public/theme/icons.svg` was not served; open <http://127.0.0.1:8100/theme/icons.svg> to check.
- The 3D view stays empty: WebGL is off in the browser (Chrome: `chrome://gpu`).
- The embed address says the link is no longer valid: it lasts 15 minutes; run step 6.1 again.

## Clean up

Delete `map-service/storage/app/private/scans/Look check 48.glb` and the `tools/blender/work/check48-…` folder.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
