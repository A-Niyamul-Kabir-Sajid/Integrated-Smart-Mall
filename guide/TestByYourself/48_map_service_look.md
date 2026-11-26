# 48 Map service look: the cyberpunk theme of the administrator screens

**Covers:** EPIC-15, Jira ISM-191, the separate app `map-service/` (decision D-026)
**Automated tests:** `map-service/tests/Feature/AdminThemeTest.php` (3: every admin page and the sign-in page use the theme, the API docs do not, the 3D editor and the stylesheet are served, printing stays plain)
**Needs:** nothing else; this file is self-contained
**Time:** about 20 minutes

## What you are proving

The map service's administrator screens (sign-in, Maps, Points and paths, Closures, QR codes, API keys and the 3D editor) have the cyberpunk look: a dark grid, neon cyan and magenta, cut corners and glowing edges. The 3D editor draws the map in neon. Every function still works. The public API documentation keeps its plain look, and printed QR signs stay black on white.

## Setup

1. PHP 8.3 or newer, Composer, and Chrome or Edge (WebGL).
2. Map service (`migrate:fresh` **deletes the map service's own data**). In PowerShell, in the project folder:

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { copy .env.example .env; php artisan key:generate }
php artisan migrate:fresh --seed --force
php artisan map:import ../tools/blender/work/sample/package --name="Sample floor" --mall=niagara-city-mall --publish
php artisan serve --host=127.0.0.1 --port=8100
```

Keep the last command running. Account: `admin@map.test`, password `password`.

### Create the data this file needs

The sample floor is one walkway along x ≈ 2 m from y 0 to 14 m. Sign in at <http://127.0.0.1:8100/login>, open <http://127.0.0.1:8100/admin/maps>, click **Points and paths** on "Sample floor" and, in **Add a point**, add three points (each time **Add point**; each answers "… added. Its key is …"):

| What is it | Name | Other fields | x | y |
|---|---|---|---|---|
| Shop entrance | `Phone Fix door` | Shop unit code `G-07`, tick **Main door** | `3.5` | `6` |
| Facility | `Washroom` | Facility type `Toilet` | `0.8` | `9` |
| QR code | `Pillar by the stairs` | QR code `G-C10`, Facing `180` | `3.2` | `4` |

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

2. Click **TOP**, then click the **Atrium** dot.

**Expect:** the dot glows yellow and the panel shows **Atrium** in glowing yellow with its details.

3. Click **＋ PATH**. **Expect:** a yellow-edged hint bar at the top. Click two corners on the floor: glowing cyan corners joined by a glowing line. Press Esc.
4. Turn the view with the mouse. **Expect:** smooth movement. After you let go, nothing keeps moving: the editor draws only when something changes.

### 5. Phone width

1. On <http://127.0.0.1:8100/admin/maps> press F12, switch on the device toolbar and choose a width of 390.

**Expect:** no sideways scrolling; the menu and the buttons wrap onto more lines; the third table column hides as before.

### 6. Printing

1. Open <http://127.0.0.1:8100/admin/checkpoints> and click **Print signs at real size**; look at the print preview, then cancel.

**Expect:** one white page for `G-C10` with the black code and its text: no grid, no scanlines, no glow, no coloured frame.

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
