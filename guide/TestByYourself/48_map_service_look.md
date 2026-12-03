# 48 Map service look: the light indoor theme

**Covers:** EPIC-15, Jira ISM-191, the separate app `map-service/` (decision D-027, which replaces D-026)
**Automated tests:** `map-service/tests/Feature/AdminThemeTest.php` (every admin page, the sign-in page, a raw scan page and the API docs use the indoor theme and never the cyberpunk one; the sidebar marks the current section; guests see no sidebar; every icon a page uses is in the sprite; the 3D editor uses the theme and the cyberpunk files are gone; printing stays plain; wide tables can be reached by keyboard), `map-service/tests/Feature/EmbedTest.php` (the embedded map loads the theme's colour tokens), `map-service/tests/js/graph-tools.test.mjs` (the editor's scene colours come from the theme tokens, with fallbacks), `map-service/tests/js/editor-layout.test.mjs` and `map-service/tests/js/visitor-map.test.mjs` (browser layout and the translated search box)
**Needs:** nothing else; this file is self-contained
**Time:** about 25 minutes

## What you are proving

Every page of the map service has one light, clean look: a light grey-blue background, white rounded cards with soft shadows, one blue accent and outline icons. Signed-in administrators get a left sidebar of section tiles and a top bar with their address and **Sign out**. The 3D editor draws the map on a light scene with outlined lines and white label tags. The visitor's embedded map has the same look. The cyberpunk theme is gone everywhere, every function still works, and printed QR signs stay black on white.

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

Use floor `G` for all three points. Sign in at <http://127.0.0.1:8100/login>, open <http://127.0.0.1:8100/admin/maps>, click **Points and paths** on "Sample floor" and, in **Add a point**, add three points (each time **Add point**; each answers "… added. Its key is …"):

| What is it | Name | Other fields | x | y |
|---|---|---|---|---|
| Shop entrance | `Phone Fix door` | Shop unit code `G-07`, tick **Main door** | `7.0` | `11.3` |
| Facility | `Washroom` | Facility type `Toilet` | `9.3` | `9.0` |
| QR code | `Pillar by the stairs` | QR code `G-C10`, Facing `180` | `4.2` | `11.6` |

Then click **Sign out** at the top right.

## Steps

### 1. Sign-in

1. Open <http://127.0.0.1:8100/login>.

**Expect:** a light grey-blue page with one white rounded card in the middle and a soft shadow under it. At its top a blue rounded square with a white map pin, **ISM Map Service** and "Indoor maps and routes". Then the heading **Sign in**, the Email and Password fields with rounded borders, and a full-width blue **Sign in** button. No dark background, grid, scanlines or glow anywhere.

2. Sign in with `admin@map.test` and the password `wrong`.

**Expect:** a pale red box with a red left edge holding the error message. Nothing else changes.

3. Sign in with the password `password`.

### 2. Sidebar, top bar and the Maps page

1. You are on <http://127.0.0.1:8100/admin/maps>.

**Expect:**
- on the left, a white sidebar: the blue pin square with **ISM Map Service**, the label **EXPLORE**, then four tiles, each an outline icon, a name and a grey second line: **Maps** "Import, publish and edit", **QR codes** "Checkpoints and signs", **API keys** "Apps and allowed sites", **API docs** "Public reference". **Maps** is pale blue with a blue border and a blue bar on its left; the others are white. At the bottom a grey **3D editor** note;
- at the top, a white bar: "ISM Map Service · **Maps**" on the left, a round person icon with `admin@map.test` and an outlined **Sign out** button on the right;
- the heading **Maps** in dark navy, then white rounded cards with soft shadows: **Raw scans**, **Import a map package** and **Imported maps**;
- "Sample floor" has a green rounded **published** badge with a dot; **Open 3D editor** is filled blue, **Closures** and the other buttons are white with a grey border, **Delete** has red text.

2. Point at **Closures**. **Expect:** it turns pale blue with blue text.
3. Press Tab until a button is focused. **Expect:** a soft blue ring around it.
4. Look at the **Imported maps** table. **Expect:** grey capital column titles on a pale strip; each row's dividing line runs straight across all four columns; the mall field and **Set mall** stay on one line.

### 3. Raw scans

1. In **Raw scans** on <http://127.0.0.1:8100/admin/maps>, find the tile **Look check 48.glb** with a blue cube icon. Point at it. **Expect:** it turns pale blue.
2. Click it. **Expect:** <http://127.0.0.1:8100/admin/scans/Look%20check%2048.glb> opens; **Maps** is still the current tile in the sidebar; the heading is the file name, with "Back to maps"; under it a rounded panel shows the floor in 3D on a light background. "Drag to rotate. Scroll or pinch to zoom." appears once it has loaded.
3. Drag in the panel. **Expect:** the floor turns.

### 4. The other pages

1. Click **Maps**, then **Points and paths** on "Sample floor". In **Node names**, type Node `G-N0001`, Name `Atrium`, **Save name**.

**Expect:** a pale green box with a green left edge: "Node G-N0001 is now called “Atrium”." The fields are white with rounded borders and get a blue ring when you click into them. The keys of the three points are purple monospace text on a pale pink background with a dashed edge.

2. Click **QR codes** in the sidebar, then **API keys**.

**Expect:** each tile becomes the pale blue current one in turn, and the top bar names the page. On QR codes, the code `G-C10` under "Mall niagara-city-mall" is a black code on white in a thin rounded frame. On API keys, "Look check 48" is listed.

3. Click **API docs**. **Expect:** <http://127.0.0.1:8100/docs> opens in the same look, with **API docs** as the current tile.

### 5. The 3D editor

1. On <http://127.0.0.1:8100/admin/maps> click **Open 3D editor**.

**Expect:**
- the side panel on a light background: **ISM Map Viewer** with the blue pin square, then white rounded cards (**Add in 3D**, **Map now**, **View** and the others) with small grey capital titles;
- the 3D view on a light grey-blue background with a pale grid, the scan in its own colours;
- the walkways as blue lines with a white outline, and the short links of the three points as dashed purple lines;
- the nodes as coloured dots on small white halos: blue junctions, green **Phone Fix door**, orange **Washroom**; the QR code `G-C10` as a blue square on the wall;
- the labels as white rounded tags with a soft shadow, a dot in the colour of what they name and dark text: **Atrium** over `G-N0001`, **Phone Fix door** with "Shop entrance · <key>" below it;
- at the top right a white floating card with **3D**, **Top** and **Fit**; at the bottom left a white pill "Drag to orbit · right-drag to pan · scroll to zoom". No scanlines or vignette.

2. Select floor **G**, click **Top**, then click the **Atrium** dot.

**Expect:** the dot is ringed in dark navy and the panel shows **Atrium** in dark navy with its details.

3. Click **＋ Path**. **Expect:** a white hint pill with a blue left edge at the top. Click two corners on the floor: blue corners joined by an outlined blue line. Press Esc.
4. Turn the view with the mouse. **Expect:** smooth movement. After you let go, nothing keeps moving: the editor draws only when something changes.

### 6. The visitor's embedded map

1. In a second PowerShell window, ask for an embed link with the key you copied (replace `ism_...`):

```powershell
$key = "ism_..."
(Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8100/api/v1/embed-links -Headers @{ Authorization = "Bearer $key" } -Body @{ mall_ref = "niagara-city-mall" }).data.url
```

2. Open the printed address in the browser within 15 minutes.

**Expect:** a light page with three white rounded panels: at the top the blue pin square, "Indoor navigation", **Sample floor**, and a rounded search box "Find a destination" with a magnifier; on the left **Directory** as white tiles, then **From**, **To**, **Step-free** and a full-width blue **Show route**; on the right the map with white floating controls (floor pills at the top left, the selected floor blue; **2D** and **3D** in a white card at the top right; **+**, **−** and **Fit** in a white card at the bottom right).

3. Type `G-07` in the search box and click the tile that remains. **Expect:** it turns pale blue with a blue left bar and **To** shows it. Choose any QR code in **From** and click **Show route**.

**Expect:** a line with a blue dot at the top of the map panel, for example "1 min · 12 m · Ground floor"; a blue route on the map; under the map the steps, each with its number in a pale blue circle.

4. Click **3D**. **Expect:** the floor model on a light background with the blue route. Click **2D** to return.
5. Press F12, switch on the device toolbar and choose a width of 390. Reload the address. **Expect:** the panels stack: the search box under the name, **Directory** folded, the map tall enough to use; nothing is cut off at the right.

### 7. Phone width of the administrator screens

1. On <http://127.0.0.1:8100/admin/maps> press F12, switch on the device toolbar and choose a width of 390.

**Expect:** the sidebar becomes a band at the top: the name, then the four sections as rounded pills (names only); the top bar shows the address and **Sign out**. The page fits the phone. Scroll inside the **Imported maps** table to reach its Contents column and actions. Open <http://127.0.0.1:8100/admin/checkpoints> and scroll its table to the QR column: the image for `G-C10` must be visible. Open <http://127.0.0.1:8100/docs> and use Tab to focus the API endpoints table; scroll it with the arrow keys to read the Answer column. The whole page must stay within the viewport.

### 8. Phone authoring controls

In browser device emulation, open the 3D editor of "Sample floor" at widths **320** and **390** with height **844**. With the sidebar scrolled to the top, **Add in 3D** and **＋ Point** must be reachable. Choose **＋ Point**, then **＋ Path**. **Expect:** the full hint below the **3D**, **Top** and **Fit** buttons and all three buttons clickable. Open the map's **Points and paths** page and use **Node names** in the section links: it must jump to the naming form. At desktop width, expect the hint alongside the view controls. Run `node --test tests/js/editor-layout.test.mjs` in `map-service` (installed Chrome or Edge, or set `CHROME_BIN`): it measures the same at 320, 390 and 1360 pixels.

### 9. Printing

1. Open <http://127.0.0.1:8100/admin/checkpoints> and click **Print signs at real size**; look at the print preview, then cancel.

**Expect:** one white page per active code, including `G-C10`, with the black code and its text: no sidebar, top bar, shadows, coloured badges or frame.

## Things that must be refused

| Where | Try | Expect |
|---|---|---|
| signed out | open <http://127.0.0.1:8100/docs> in a private window | the indoor look with no sidebar and no **Sign out**; nothing of the admin screens |
| signed out | open <http://127.0.0.1:8100/admin/scans/Look%20check%2048.glb> in a private window | sent to sign-in; the scan is not shown |
| the old theme | open <http://127.0.0.1:8100/theme/cyberpunk.css> | 404 Not Found: the cyberpunk stylesheet no longer exists |
| framing | the embed address from step 6 inside a page of another site (any origin except `http://127.0.0.1:8000`) | the browser refuses to show it in the frame |
| printing | the print preview of the QR codes page (**Print this page**) | black on white, no sidebar or top bar |

## If something looks wrong

- The dark or cyberpunk look on a page: the browser kept an old copy; press Ctrl+F5.
- Icons missing in the sidebar: `public/theme/icons.svg` was not served; open <http://127.0.0.1:8100/theme/icons.svg> to check.
- The 3D view stays empty: WebGL is off in the browser (Chrome: `chrome://gpu`).
- The embed address says the link is no longer valid: it lasts 15 minutes; run step 6.1 again.

## Clean up

Delete `map-service/storage/app/private/scans/Look check 48.glb` and the `tools/blender/work/check48-…` folder.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
