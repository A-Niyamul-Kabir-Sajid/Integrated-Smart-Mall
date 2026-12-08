# 53 Map service: checking, colouring, naming, printing and downloading a map's QR codes

**Covers:** EPIC-15, Jira ISM-196, the separate app `map-service/` (QR codes page of a map, a code's own page, the 3D editor's QR list)
**Automated tests:** `map-service/tests/Feature/QrCodePageTest.php` (new until checked, still checked within 5 cm and 2°, moved when a later map places it elsewhere or on another floor, Mark all checked only for working codes, a new address makes a code new again, the mall colour and a code's own colour with the address and scan unchanged, dark or malformed colours refused, colours and checks refused without an address, renaming on the page and in the editor renames the node, the point of a code placed in the editor and the scan label, a draft's names reach scans when published, the code page with print and download, guests refused), `map-service/tests/Feature/EditorListsTest.php` (the editor's **Page** link opens the code's page), `map-service/tests/js/qr.test.mjs` (readable colours, the SVG at real size, the PNG, file names), `map-service/tests/js/map-lists.test.mjs` (the editor's rows say new, moved or checked)
**Needs:** nothing else; this file is self-contained
**Time:** about 35 minutes

## What you are proving

On the QR codes page of one map, and on the page of each code, an administrator:

- sees whether each printed code was checked where the map places it: **new** (never checked), **moved** (a later map places it elsewhere) or **checked**, and marks one code or all of them checked;
- gives every code of the mall a light background colour and one code its own colour; codes stay readable (dark colours are refused) and keep their address, so printed codes keep working;
- opens a code on a page of its own with the code as large as the page, prints its sign at real size and downloads it as SVG (real size) and PNG, also from each row;
- renames a code there, and sees the name in the 3D editor and in the scan answer; renaming it in the 3D editor shows on the page too;
- still retires, reactivates and gives a code a new address.

## Setup

1. Install PHP 8.3 or newer, Composer, Blender 4.2 or newer, and Chrome or Edge.
2. In PowerShell at the repository root, build the two-floor synthetic mall from the tracked Blender test, import it into the map service on a throw-away database and start it on port 8100:

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
$work = "tools/blender/work/check53-$([guid]::NewGuid())"
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep $work
if ($LASTEXITCODE -ne 0) { throw "Blender package check failed" }
$package = (Resolve-Path "$work/package").Path
$package | Set-Content "$env:TEMP\check53-package.txt"
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = "$env:TEMP\check53.sqlite"
Set-Content $env:DB_DATABASE ""
php artisan migrate --seed --no-interaction
php artisan map:import $package --name="QR mall" --mall=check53-mall --publish
php artisan api-key:create "QR reader" --ability=maps:read
php artisan serve --host=127.0.0.1 --port=8100 --no-reload
```

**Expect:** "Imported “QR mall” … (published)" and a key starting with `ism_` (shown once). Keep this window open. In a **second** PowerShell window, from the `map-service` folder:

```powershell
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = "$env:TEMP\check53.sqlite"
$package = Get-Content "$env:TEMP\check53-package.txt"
$h = @{ Authorization = "Bearer ism_...the QR reader key..." }
$api = "http://127.0.0.1:8100/api/v1"
```

Account (map service only): `admin@map.test`, password `password`, sign in at <http://127.0.0.1:8100/login>.

The mall has four QR codes: `G-C01` "Pillar P3 north row, south face", `G-C02` and `1-C01` "Side corridor, west wall by the lift", and `1-C02` "Pillar P2 north row, south face", each printed 18 cm wide.

## Steps

### 1. New codes

1. Sign in, open <http://127.0.0.1:8100/admin/maps> and click **QR codes** on "QR mall".

**Expect:** **QR codes: QR mall** with two cards: **Checked signs** ("4 working codes are new or moved." and **Mark all checked**) and **Background colour** ("Every code of mall `check53-mall` prints on this colour …", a colour box, **Save colour**, "now white"). Below, four rows. Each has the badges **active**, **new** and **floor …**, the sentence "Not checked yet: hang it where the map places it, then mark it checked.", its address `http://127.0.0.1:8000/malls/check53-mall/map/qr/<12 letters and digits>`, "on #ffffff", a QR picture on white and the buttons **Open**, **Print**, **SVG**, **PNG**, **Mark checked**, **Retire**, **New address**.

2. On the row `G-C01` click **Mark checked**.

**Expect:** "QR code G-C01 is checked: it hangs where this map places it.", the row's badge **checked** (green), no **Mark checked** on that row, and "3 working codes are new or moved."

3. Click **Mark all checked** and then **Cancel** in the browser box.

**Must be refused (nothing happens):** still "3 working codes are new or moved."

4. Click **Mark all checked** and **OK**.

**Expect:** "3 QR codes marked checked: 1-C01, 1-C02, G-C02.", every row **checked**, "Every working code of this map is checked." and **Mark all checked** greyed out.

### 2. A later map places a code elsewhere

1. In the second window, make a copy of the package with the sign of `G-C01` half a metre further along its wall, and import it as a new published version of the mall:

```powershell
$moved = "$env:TEMP\check53-moved"
Remove-Item -Recurse -Force $moved -ErrorAction SilentlyContinue
Copy-Item -Recurse $package $moved
$json = Get-Content "$moved\map_package.json" -Raw | ConvertFrom-Json
$code = $json.checkpoints | Where-Object { $_.checkpoint_code -eq "G-C01" }
$code.qr.x_m = [double]$code.qr.x_m + 0.5
$json | ConvertTo-Json -Depth 100 | Set-Content "$moved\map_package.json" -Encoding utf8
php artisan map:import $moved --name="QR mall v2" --mall=check53-mall --publish
```

**Expect:** "Imported “QR mall v2” … (published)".

2. Open <http://127.0.0.1:8100/admin/maps> and click **QR codes** on "QR mall v2".

**Expect:** `G-C01` has the badge **moved** and "Checked on <today>, <time>; the map now places it 0.50 m away. Check the sign, then mark it checked." and **Mark checked**. The other three rows say **checked**. "1 working code is new or moved."

3. Click **Mark checked** on `G-C01`. **Expect:** it is **checked**.
4. Open the QR codes of the **first** map "QR mall" again (from **Maps**). **Expect:** there `G-C01` is now **moved** (0.50 m): the sign was checked where the newer map places it. Do not mark it.

### 3. Background colour of the mall and of one code

Use the QR codes page of "QR mall v2" from here on.

1. In **Background colour**, choose a strong red (`#ff0000`) in the colour box.

**Expect:** under the field, in red: "Too dark: contrast 5.2:1, phones need at least 10:1. Choose a lighter colour."

2. Click **Save colour** anyway.

**Must be refused:** the red message "Choose a lighter colour: #ff0000 has a contrast of 5.2:1 with the black squares, and phones need at least 10:1 to read a code reliably." and still "now white".

3. Choose a light cream (`#fff4d6`; the field says "Contrast … :1 with the black squares: phones read it.") and click **Save colour**.

**Expect:** "QR codes of mall check53-mall print on #fff4d6 (codes with their own colour keep it). Addresses are the same: codes already printed keep working.", every QR picture on cream, each row "on #fff4d6 (the mall's colour)" and a **White again** button. The QR codes page of "QR mall" shows cream too.

4. Note the address of `G-C02` (the part after `/qr/`), then in the second window:

```powershell
$slug = "<the 12 letters and digits of G-C02>"
Invoke-RestMethod -Headers $h "$api/checkpoints/$slug" | ConvertTo-Json -Depth 5
```

**Expect:** `checkpoint_code` `G-C02`, `label` "Side corridor, west wall by the lift", `start` `checkpoint:<slug>`. Keep the window.

### 4. The page of one code

1. On the row `G-C02` click **Open**.

**Expect:** <http://127.0.0.1:8100/admin/maps/<map id>/qr-codes/G-C02>: the heading **QR code G-C02: Side corridor, west wall by the lift**, the code as large as the page on cream, **Print sign at real size**, **Download SVG**, **Download PNG**, and the cards **Where it hangs** (**active**, **checked**, "Checked on …", floor G, centre 1.40 m above the floor, facing …°, the black square 18 cm wide, the address, "#fff4d6 (the mall's colour)"), **Name**, **Background colour** and **Address**.

2. In **Background colour** of this page choose light blue `#e0f7ff`.

**Expect:** the large code turns light blue at once (not yet saved). Click **Save colour**. **Expect:** "QR code G-C02 prints on #e0f7ff. Its address is the same: codes already printed keep working." and "#e0f7ff (its own colour)". Run the PowerShell line of step 3.4 again: the same answer as before.

3. Click **Download SVG**. **Expect:** a file `qr-check53-mall-G-C02.svg`. Open it in the browser: the code on light blue with a wide light-blue border. Print it at 100 % (or open it in a drawing program): the black square is 18 cm wide.
4. Click **Download PNG**. **Expect:** `qr-check53-mall-G-C02.png`, about 2000 × 2000 pixels, on light blue.
5. Scan the code on the screen with a phone camera. **Expect:** it reads `http://127.0.0.1:8000/malls/check53-mall/map/qr/<the same slug>`.
6. Click **Print sign at real size**. **Expect:** the print preview has **one** page: the code on light blue, **G-C02**, its name and "Printed at 100 %, the black square is 18 cm wide …". Cancel the print.
7. Click **Use the mall's colour**. **Expect:** "QR code G-C02 prints on the mall's colour again." and the code on cream.

### 5. Print, download, and manage from the row Actions menu

1. Click **All QR codes of QR mall v2** at the top. Confirm each row shows only two buttons (**Open** and **Actions ▾**).
2. On the row `1-C02`, open **Actions ▾** and click **Print**.

**Expect:** a print preview of one page with only `1-C02`. Cancel. **Print signs at real size** still gives four pages, one per code.

3. Open **Actions ▾** on row `1-C02` and click **Download SVG** and **Download PNG**. **Expect:** `qr-check53-mall-1-C02.svg` and `.png`, on cream. Opening another row's **Actions ▾** closes the first menu, and pressing **Escape** closes an open menu.

### 6. Rename a code

1. Open the page of `G-C02` again (its code in the row is a link). In **Name** type `Stairs landing, east wall` and click **Save name**.

**Expect:** "QR code G-C02 is now called “Stairs landing, east wall”.", the heading with the new name, and the address unchanged. In PowerShell, the line of step 3.4: `label` is now "Stairs landing, east wall", `checkpoint_code` and `start` the same.

2. Click **Open the 3D editor** and, in the right panel (**Inspector**), click the **QR codes** pill under its title.

**Expect:** the row `G-C02` "Stairs landing, east wall · floor G · active · checked". Rows read "· active · checked"; **Page** on a row opens that code's own page in a new tab.

3. In the editor click the row `1-C01`; in its node form type `Lift lobby, west wall` and click **Save name**. Reload the QR codes page of "QR mall v2". **Expect:** `1-C01` is "Lift lobby, west wall".
4. Back on the page of `G-C02`, empty **Name** and click **Save name**. **Expect:** "QR code G-C02 is now called “Side corridor, west wall by the lift”." (the name from the map package).

### 7. Retire, reactivate, new address, and delete

1. On the page of `G-C02` click **Retire**.

**Expect:** "QR code G-C02 is retired; scanning it now says so.", the badge **retired**, no picture, no print or download buttons and no **Mark checked**, and **Reactivate**. PowerShell step 3.4 now fails with 410 and `reason` `retired`.

2. Click **Reactivate**. **Expect:** "QR code G-C02 works again.", the code back, still **checked**.
3. Click **New address** and **OK** in the browser box.

**Expect:** "QR code G-C02 has a new address. Print it again (the old code no longer works) and mark it checked once it hangs.", a new address, the badge **new**. PowerShell step 3.4 with the old slug: 404.

4. Return to **All QR codes of QR mall v2**, open **Actions ▾** on row `1-C02`, click **Delete**, and confirm **OK**.

**Expect:** "Deleted QR code 1-C02 from “QR mall v2”." Row `1-C02` is removed from the list and stays removed after reloading the page. (Cancelling the confirmation dialog leaves the row untouched.)

### 8. A map without a mall

1. In the second window: `php artisan map:import $package --name="QR loose"` (no mall, draft).
2. Open **QR codes** of "QR loose" on the Maps page.

**Expect:** the **no mall** note, no **Checked signs** or **Background colour** card, rows with **no address** and only **Open** and **Actions ▾** (containing only **Delete**). **Open** on `G-C01` says "This code gets its printed address when the map has a mall" and offers no print, download or colour.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| signed out | <http://127.0.0.1:8100/admin/maps/<map id>/qr-codes/G-C01> | the sign-in page |
| signed out | `Invoke-WebRequest -Method Post "http://127.0.0.1:8100/admin/maps/<map id>/qr-codes/check-all"` | fails with 419 (no session); reload the QR codes page signed in: nothing is marked |
| admin | **Save colour** with `#ff0000`, `#808080` or another mid or dark colour | "Choose a lighter colour: … at least 10:1 …"; the colour stays |
| admin | **Mark all checked** then **Cancel** | nothing is marked |
| admin | **Mark checked** on a retired code | not offered (the server also refuses: "… is retired: reactivate it before you check it.") |
| admin | empty name on a code placed in the 3D editor (**＋ QR code**) | "… a point always has a name."; the name stays |
| admin | colour, check or print on a map without a mall | not offered: open **Edit** on the Maps page and set **Mall slug** first |

## If something looks wrong

- The QR pictures say "QR library not loaded": the page could not reach `cdn.jsdelivr.net`. Connect to the internet and reload.
- The print is smaller or larger than 18 cm: the printer scaled it. Choose "Actual size" or 100 % and no "Fit to page".
- The colours or buttons are missing: the browser kept the old page script. Reload with Ctrl+F5.
- A code stays **moved** after **Mark checked**: you marked it on another map of the mall. A sign is checked against the map you mark it on.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
