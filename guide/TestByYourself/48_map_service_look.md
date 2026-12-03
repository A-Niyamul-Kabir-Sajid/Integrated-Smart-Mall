# 48 Map service look: the cyberpunk theme of the administrator screens

**Covers:** EPIC-15, Jira ISM-191, the separate app `map-service/` (decision D-026)
**Automated tests:** `map-service/tests/Feature/AdminThemeTest.php` (every admin page and the sign-in page use the theme, the API docs do not, the 3D editor and the stylesheet are served, printing stays plain, and wide tables can be reached by keyboard)
**Needs:** nothing else; this file is self-contained
**Time:** about 20 minutes

## What you are proving

The map service's administrator screens (sign-in, Maps, Points and paths, Closures, QR codes, API keys and the 3D editor) have the cyberpunk look: a dark grid, neon cyan and magenta, cut corners and glowing edges. The 3D editor draws the map in neon. Every function still works. The public API documentation keeps its plain look, and printed QR signs stay black on white.

## Setup

1. Install PHP 8.3 or newer, Composer, Blender 4.2 or newer, and Chrome or Edge with WebGL. The viewer and QR generator load pinned scripts from jsDelivr.
2. In PowerShell at the repository root, generate the two-floor synthetic mall from the tracked Blender test, then start the service with a disposable database. Use a free port 8100 for this guide.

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
php artisan serve --host=127.0.0.1 --port=8100 --no-reload
```

Keep the last command running. Account: `admin@map.test`, password `password`.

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

**Expect:** a near-black page with a faint purple grid and fine scanlines; in the middle a dark card with a cyan corner bracket at the top left and a magenta one at the bottom right; the heading **// ISM MAP SERVICE** in glowing cyan capitals; a cyan **SIGN IN** button with cut corners.

2. Sign in with `admin@map.test` and the password `wrong`.

**Expect:** a red box with a bright left edge: the error message. Nothing else changes.

3. Sign in with the password `password`.

### 2. Maps page

1. You are on <http://127.0.0.1:8100/admin/maps>.

**Expect:** a dark header with **ISM MAP SERVICE** in cyan and a blinking magenta `_`, and **MAPS** in the menu lit cyan with a line under it. The heading **// MAPS** glows; card titles such as **IMPORT A MAP PACKAGE** are magenta capitals; "Sample floor" has a green glowing **PUBLISHED** badge; the buttons are outlined in cyan (**OPEN 3D EDITOR** filled cyan, **DELETE** red).

2. Move the mouse over **CLOSURES**. **Expect:** it lights up with white glowing text.
3. Press Tab until a button is focused. **Expect:** a yellow ring inside the button.
4. Look at the table. **Expect:** each row's dividing line runs straight across all four columns.

### 3. The other pages

1. Click **Points and paths** on "Sample floor". In **Node names**, type Node `G-N0001`, Name `Atrium`, **SAVE NAME**.

**Expect:** a green box with a bright left edge: "Node G-N0001 is now called “Atrium”." The forms have dark fields that glow cyan when you click into them.

2. Open <http://127.0.0.1:8100/admin/checkpoints> (QR codes) and <http://127.0.0.1:8100/admin/api-keys> (API keys).

**Expect:** the same look; on QR codes, the code `G-C10` under "Mall niagara-city-mall" has a cyan glowing frame around its image.

### 4. The 3D editor

1. On <http://127.0.0.1:8100/admin/maps> click **OPEN 3D EDITOR**.

**Expect:**
- a near-black 3D view with a purple grid and magenta centre lines, the scan in its own colours;
- the walkways as glowing cyan lines, and the short links of the three points as dashed magenta lines;
- the nodes as glowing dots: cyan junctions; the points as thin light beams with glowing heads: green for **Phone Fix door**, orange for **Washroom**; the QR code `G-C10` as a glowing blue square on the wall;
- labels on dark plates with cut corners and a neon edge in the colour of what they name: **Atrium** over `G-N0001`, **Phone Fix door** with "Shop entrance · <key>" below it;
- fine scanlines over the view;
- the side panel dark with cyan corner brackets, magenta section titles, and the counts in glowing cyan digits.

2. Select floor **G**, click **TOP**, then click the **Atrium** dot.

**Expect:** the dot glows yellow and the panel shows **Atrium** in glowing yellow with its details.

3. Click **＋ PATH**. **Expect:** a yellow-edged hint bar at the top. Click two corners on the floor: glowing cyan corners joined by a glowing line. Press Esc.
4. Turn the view with the mouse. **Expect:** smooth movement. After you let go, nothing keeps moving: the editor draws only when something changes.

### 5. Phone width

1. On <http://127.0.0.1:8100/admin/maps> press F12, switch on the device toolbar and choose a width of 390.

**Expect:** the page fits the phone. Scroll inside the Imported maps table to reach its Contents column and actions. As `admin@map.test`, open <http://127.0.0.1:8100/admin/checkpoints> and scroll its table to the QR column. The image for `G-C10` must be visible. Open <http://127.0.0.1:8100/docs> and use Tab to focus the API endpoints table. Scroll it with the arrow keys to read the Answer column. The whole page must stay within the viewport. Signing out must redirect the checkpoints page to sign-in. Covered by `map-service/tests/Feature/AdminThemeTest.php`.

### 6. Printing

1. Open <http://127.0.0.1:8100/admin/checkpoints> and click **Print signs at real size**; look at the print preview, then cancel.

**Expect:** one white page per active code, including `G-C10`, with the black code and its text: no grid, no scanlines, no glow, no coloured frame.

## Things that must be refused

The theme must not reach pages outside the administrator screens.

| Where | Try | Expect |
|---|---|---|
| public API docs | open <http://127.0.0.1:8100/docs> | the plain look as before: no grid, rounded cards, no glowing headings |
| printing | the print preview of the QR codes page (**Print this page**) | black on white, as before |

## If something looks wrong

- The old look on an admin page: the browser kept an old copy of the stylesheet; press Ctrl+F5.
- The 3D view stays black: WebGL is off in the browser (Chrome: `chrome://gpu`).
- Lines look thin or blurry on a very old graphics card: the glowing lines need WebGL; the editor still works.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____

### Phone authoring controls

As the signed-in map administrator at <http://127.0.0.1:8100/admin/maps>, open the sample map in the editor. In browser device emulation, check widths **320** and **390** with height **844**. With the sidebar scrolled to the top, **Add in 3D** and **Point** must be reachable. Choose **Point**, then **Path**. Expect the full hint below the 3D, Top and Fit buttons and all three buttons clickable. Open the map's **Points and paths** page and use **Node names** in the section links. It must jump to the naming form. At desktop width, expect the hint alongside the view controls. AdminThemeTest verifies the section links. Automated layout coverage uses tests/js/editor-layout.test.mjs in the map service (installed Chrome or Edge, or set CHROME_BIN).
