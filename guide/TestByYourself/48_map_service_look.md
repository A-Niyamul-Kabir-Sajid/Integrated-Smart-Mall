# 48 Map service look: the light indoor layout

**Covers:** EPIC-15, Jira ISM-191, the separate app `map-service/` (decision D-027, which replaces D-026)
**Automated tests:** `map-service/tests/Feature/AdminThemeTest.php` (every admin page, the sign-in page, a raw scan page and the API docs use the indoor theme and never the cyberpunk one; the sidebar marks the current section; guests see no sidebar; every icon a page uses is in the sprite; the 3D editor uses the theme and the cyberpunk files are gone; printing stays plain; wide tables can be reached by keyboard; the light colours pass the contrast checks; pages ask the browser for light controls; QR codes stay black on white), `map-service/tests/Feature/EmbedTest.php` (the embedded map loads the theme's colour tokens), `map-service/tests/js/graph-tools.test.mjs` (the editor's scene colours come from the theme tokens, with fallbacks), `map-service/tests/js/editor-layout.test.mjs` and `map-service/tests/js/visitor-map.test.mjs` (browser layout and the translated search box)
**Needs:** nothing else; this file is self-contained
**Time:** about 25 minutes

## What you are proving

Every page of the map service shares one clean, light indoor look: a pale grey-blue background (`#eef3f9`), crisp white rounded cards with soft shadows, royal blue (`#2563eb`) primary buttons, a white left sidebar of outline icon tiles (with the active section highlighted in pale blue `#e8f0fe`), and a solid white top bar with the signed-in address and **Sign out**. Nothing is see-through or blurred (no glass effect): the top bar, notices and the editor's floating cards are solid. The 3D editor draws the map on a matching pale grey-blue scene with sky-blue walkways and white label tags. The visitor's embedded map uses the same light indoor tokens, with white panels and a blue route. The dark ember and cyberpunk palettes are gone everywhere, every function still works, and QR codes and printed QR signs stay black on white.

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

Use floor `G` for all three points. Sign in at <http://127.0.0.1:8100/login>, open <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on "Sample floor", copy the map id after `map=` in the address bar and open `http://127.0.0.1:8100/admin/maps/<map id>/end-points` (the **Points and paths** page) and, in **Add a point**, add three points (each time **Add point**; each answers "… added. Its key is …"):

| What is it | Name | Other fields | x | y |
|---|---|---|---|---|
| Shop entrance | `Phone Fix door` | Shop unit code `G-07`, tick **Main door** | `7.0` | `11.3` |
| Facility | `Washroom` | Facility type `Toilet` | `9.3` | `9.0` |
| QR code | `Pillar by the stairs` | QR code `G-C10`, Facing `180` | `4.2` | `11.6` |

Then click **Sign out** at the top right.

## Steps

### 1. Sign-in

1. Open <http://127.0.0.1:8100/login>.

**Expect:** a pale grey-blue page (`#eef3f9`) with one crisp white rounded card in the middle with a soft border and shadow. At its top a royal blue square with a white map pin, **ISM Map Service** in deep navy (`#0b2a5b`) and "Indoor maps and routes" in slate-grey. Then the heading **Sign in**, white Email and Password fields with crisp grey borders, and a solid royal blue **Sign in** button with white text. No dark background, ember glows, grid or scanlines anywhere. If the browser fills in saved credentials, the fields stay light.

2. Sign in with `admin@map.test` and the password `wrong`.

**Expect:** a soft red banner (`#fdecec`) with dark red text above the card holding the error message. Nothing else changes.

3. Sign in with the password `password`.

### 2. Sidebar, top bar and the Maps page

1. You are on <http://127.0.0.1:8100/admin/maps>.

**Expect:**
- on the left, a white sidebar: the royal blue pin square with **ISM Map Service**, the label **EXPLORE**, then three outlined icon tiles: **Maps** "Import, QR codes, closures", **API keys** "Apps and allowed sites", **API docs** "Public reference". **Maps** is highlighted in pale blue (`#e8f0fe`) with blue icon and text; the others are white tiles with thin grey borders. At the bottom a soft grey-blue **3D editor** note with a blue cube icon;
- at the top, a white translucent bar: "ISM Map Service · **Maps**" on the left, a pale blue circle user icon with `admin@map.test` and an outlined **Sign out** button on the right;
- the heading **Maps** in deep navy, then white rounded cards: **Import a map** and **Imported maps**;
- "Sample floor" has a soft green **published** badge; **Open 3D editor** is a solid royal blue button and **Edit** is a white outlined button. Opening **Edit** reveals the light settings panel with **Save changes**, **Cancel**, **QR codes**, **Closures**, **Unpublish**, and red-outlined **Delete**.

2. Point at **Edit** (or **Closures** inside the opened panel). **Expect:** it gets a pale blue tint (`#e8f0fe`) with blue border and text.
3. Press Tab until a button is focused. **Expect:** a soft blue focus ring around it.
4. Look at the **Imported maps** table. **Expect:** muted uppercase column titles on a soft blue-grey strip; each row's dividing line runs straight across all four columns; opening **Edit** displays a two-column form on desktop and a single column on narrow screens.

### 3. Raw scan page

1. Open <http://127.0.0.1:8100/admin/scans/Look%20check%2048.glb>. **Expect:** it opens; **Maps** is still the current tile in the sidebar; the heading is the file name, with "Back to maps"; under it a rounded panel shows the floor in 3D on a pale grey-blue background (`#eef3f9`). "Drag to rotate. Scroll or pinch to zoom." appears once it has loaded.
2. Drag in the panel. **Expect:** the floor turns.

### 4. The other pages

1. Open the **Points and paths** page of "Sample floor" (`http://127.0.0.1:8100/admin/maps/<map id>/end-points`). In **Node names**, type Node `G-N0001`, Name `Atrium`, **Save name**.

**Expect:** a soft green banner (`#e6f6ec`) with dark green text: "Node G-N0001 is now called “Atrium”." The fields are white with rounded borders and get a blue focus ring when clicked. The point keys appear in magenta monospace text on a pale magenta chip with a dashed border.

2. Click **Maps**, then **QR codes** on "Sample floor", then **API keys** in the sidebar.

**Expect:** **Maps** stays the current tile on the QR codes page and **API keys** becomes it on API keys; the top bar names the page. On QR codes, `G-C10` is black on white in a thin rounded frame. On API keys, "Look check 48" is listed with pale-blue hover states on map chips and rows.

3. Click **API docs**. **Expect:** <http://127.0.0.1:8100/docs> opens in the same light indoor look, with **API docs** as the current tile.

### 5. The 3D editor

1. On <http://127.0.0.1:8100/admin/maps> click **Open 3D editor**.

**Expect:**
- the side panel on the pale grey-blue background: **ISM Map Viewer** with the royal blue pin square, then one white rounded card per section (**Add in 3D**, **Map now**, **View** and the others). Each card has its own header row: a small icon tile tinted in the section's colour (blue plus for **Add in 3D**, grey cube for the package, eye for **View**, red circle for **Closures**, green storefront for **Mall shops**, amber “i” for **Mall facilities**, violet megaphone for **Mall ads and signs**), the section name in dark bold sentence case, its count in grey, and an arrow at the right that points down when the card is open and right when it is closed. A line separates the header from the card's content. There are no coloured pills or stripes. Ticked boxes are blue;
- the 3D view on a pale grey-blue background (`#eef3f9`) with a soft blue-grey grid, the scan in its own colours;
- the walkways as sky-blue lines with white outlines, and the short links of the three points as dashed magenta lines;
- the nodes as coloured dots with white casings: sky-blue junctions, green **Phone Fix door**, orange **Washroom**; the QR code `G-C10` as a royal blue square on the wall;
- the labels as white rounded tags with a dot in the colour of what they name and dark ink text: **Atrium** over `G-N0001`, **Phone Fix door** with "Shop entrance · <key>" below it;
- at the top right a white floating card with **3D**, **Top** and **Fit**; at the bottom left a white pill "Drag to orbit · right-drag to pan · scroll to zoom at the pointer · double-click a spot to turn around it". Both are solid white: the scan does not show through them.

Click the header row of **View** anywhere (icon, name or arrow). **Expect:** the card closes to its header and the arrow points right; the header turns a shade darker under the pointer. Click it again: the card opens and the arrow points down. Press Tab until the header of **View** is focused (a blue outline round the header) and press Enter: it closes and opens the same way.

2. Select floor **G**, click **Top**, then click the **Atrium** dot.

**Expect:** the dot is ringed in dark navy (`#0f172a`) and the panel shows **Atrium** with its details.

3. Click **＋ Path**. **Expect:** a white hint pill with a royal blue left bar at the top. Click two corners on the floor: corners joined by a white-outlined sky-blue line. Press Esc.
4. Turn the view with the mouse. **Expect:** smooth movement. After you let go, nothing keeps moving: the editor draws only when something changes.

### 6. The visitor's embedded map

1. In a second PowerShell window, ask for an embed link with the key you copied (replace `ism_...`):

```powershell
$key = "ism_..."
(Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8100/api/v1/embed-links -Headers @{ Authorization = "Bearer $key" } -Body @{ mall_ref = "niagara-city-mall" }).data.url
```

2. Open the printed address in the browser within 15 minutes.

**Expect:** a pale grey-blue page with three crisp white rounded panels: at the top the royal blue pin square, "Indoor navigation", **Sample floor** in deep navy, and a rounded search box "Find a destination" with a magnifier; on the left **Directory** as soft light tiles, then **From**, **To**, **Step-free** and a solid royal blue **Show route** button; on the right the map on a pale grey-blue floor (`#eef3f9`) with floating white controls (floor pills at the top left, the selected floor solid blue; **2D** and **3D** in a white card at the top right, the chosen one pale blue; **+**, **−** and **Fit** in a white card at the bottom right). The floor plan renders in its natural light colours with labels on white halos.

3. Type `G-07` in the search box and click the tile that remains. **Expect:** it turns pale blue (`#e8f0fe`) with blue text, and **To** shows it. Choose any QR code in **From** and click **Show route**.

**Expect:** a route summary bar with a blue dot at the top of the map panel, for example "1 min · 12 m · Ground floor"; a crisp royal blue route on the map, from a green start dot to a red end dot; under the map the steps, each numbered in royal blue inside a pale-blue circle.

4. Click **3D**. **Expect:** the floor model on a pale grey-blue background (`#eef3f9`) with the blue route. Click **2D** to return.
5. Press F12, switch on the device toolbar and choose a width of 390. Reload the address. **Expect:** the panels stack: the search box under the name, **Directory** folded, the map tall enough to use; nothing is cut off at the right.

### 7. Phone width of the administrator screens

1. On <http://127.0.0.1:8100/admin/maps> press F12, switch on the device toolbar and choose a width of 390.

**Expect:** the sidebar becomes a white band of rounded pills at the top (the active pill in pale blue); the top bar shows the address and **Sign out**. The page fits the phone. Scroll inside the **Imported maps** table to reach its Contents column and actions. Open the **QR codes** page of "Sample floor" and scroll its table to the QR column: the image for `G-C10` must be visible. Open <http://127.0.0.1:8100/docs> and use Tab to focus the API endpoints table; scroll it with the arrow keys to read the Answer column.

### 8. Phone authoring controls

In browser device emulation, open the 3D editor of "Sample floor" at widths **320** and **390** with height **844**. The map fills the screen above a bar with **Tools** and **Inspector**. Tap **Tools**: with that drawer at the top, **Add in 3D** and **＋ Point** must be reachable. Choose **＋ Point**, then **＋ Path**. **Expect:** the full hint below the **3D**, **Top** and **Fit** buttons and all three buttons clickable. Open the map's **Points and paths** page and use **Node names** in the section links: it must jump to the naming form. At desktop width, expect the hint alongside the view controls. Run `node --test tests/js/editor-layout.test.mjs` in `map-service`.

### 9. Printing

1. Open the **QR codes** page of "Sample floor" (on <http://127.0.0.1:8100/admin/maps>) and click **Print signs at real size**; look at the print preview, then cancel.

**Expect:** one white page per active code, including `G-C10`, with the black code and its text: no sidebar, top bar, shadows, coloured badges or frame.

## Things that must be refused

| Where | Try | Expect |
|---|---|---|
| signed out | open <http://127.0.0.1:8100/docs> in a private window | the light indoor look with no sidebar and no **Sign out**; nothing of the admin screens |
| signed out | open <http://127.0.0.1:8100/admin/scans/Look%20check%2048.glb> in a private window | sent to sign-in; the scan is not shown |
| the old theme | open <http://127.0.0.1:8100/theme/cyberpunk.css> | 404 Not Found: the cyberpunk stylesheet no longer exists |
| framing | the embed address from step 6 inside a page of another site (any origin except `http://127.0.0.1:8000`) | the browser refuses to show it in the frame |
| printing | the print preview of the QR codes page (**Print this page**) | black on white, no sidebar or top bar |

## If something looks wrong

- The dark ember look or unstyled elements on a page: the browser kept a cached stylesheet; press Ctrl+F5.
- Icons missing in the sidebar: `public/theme/icons.svg` was not served; open <http://127.0.0.1:8100/theme/icons.svg> to check.
- The 3D view stays empty: WebGL is off in the browser (Chrome: `chrome://gpu`).
- The embed address says the link is no longer valid: it lasts 15 minutes; run step 6.1 again.

## Clean up

Delete `map-service/storage/app/private/scans/Look check 48.glb` and the `tools/blender/work/check48-…` folder.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
