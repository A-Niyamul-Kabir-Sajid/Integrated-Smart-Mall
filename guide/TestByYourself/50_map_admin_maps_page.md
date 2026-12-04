# 50 Map service: Maps page, .glb import, map QR codes and closures

**Covers:** EPIC-15, Jira ISM-193, the separate app `map-service/` (decision D-030)
**Automated tests:** `map-service/tests/Feature/MapAdminTest.php` (`.glb` import as a draft with floor G and no walkways, wrong files and taken names refused with nothing stored, rename, the row's links without Points and paths, search, the old QR codes page leading to Maps, each map's own codes, addresses for a draft map of a mall, every walkway on the closures page, closing from the list, closure search), `map-service/tests/Feature/AdminTest.php` (package folders no longer imported on the page), `map-service/tests/Feature/AdminThemeTest.php` (the sidebar without a QR codes section)
**Needs:** nothing else; this file is self-contained
**Time:** about 20 minutes

## What you are proving

On the Maps page an administrator:

- imports a `.glb` file chosen in the file picker as a draft map. The map's name fills itself from the file name and can be changed;
- renames a map by clicking its name, and names stay unique;
- searches the imported maps;
- reaches each map's **QR codes** and **Closures** from its row. There is no **Points and paths** button, no **Raw scans** card and no **QR codes** sidebar section;
- uses the **Closures** page, which lists every walkway of the map by its start and end node, with **Close** and **Reopen**.

## Setup

1. PHP 8.3 or newer, Composer, and Blender 4.2 or newer at `C:\Program Files\Blender Foundation\Blender 5.3\blender.exe` (if missing: `winget install --id BlenderFoundation.Blender`). Chrome or Edge.
2. In PowerShell at the repository root, make a small test scan and a map package from it:

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
$work = "tools/blender/work/manual50"
Remove-Item -Recurse -Force $work -ErrorAction SilentlyContinue
& $blender -b --factory-startup -P tools/blender/ism_map.py -- make-test-scan --out $work
& $blender -b --factory-startup -P tools/blender/ism_map.py -- prepare --blend $work/mall.blend --scan $work/test_scan_G.glb --floor G --elevation 0 --name "Ground floor"
& $blender -b --factory-startup -P tools/blender/ism_map.py -- draft-graph --blend $work/mall.blend --floor G
& $blender -b --factory-startup -P tools/blender/ism_map.py -- export --blend $work/mall.blend --out $work/package
Copy-Item "$work/test_scan_G.glb" "$work/Atrium scan.glb"
Set-Content "$work/not a model.glb" "this is text, not a 3D model"
Set-Content "$work/notes.txt" "plain text"
```

**Expect:** the last Blender line says `package written to ...manual50\package`. The folder `tools/blender/work/manual50` now holds `Atrium scan.glb`, `not a model.glb` and `notes.txt`.

3. Start the map service on a throw-away database, with one map imported from the package (it has walkways and QR codes), in a **second** PowerShell window:

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = (New-TemporaryFile).FullName
php artisan migrate --seed --no-interaction
php artisan map:import ../tools/blender/work/manual50/package --name="Corridor" --mall=check50-mall --publish
php artisan serve --host=127.0.0.1 --port=8100
```

Keep this window open. The PHP settings must accept uploads of the scan: `php -r "echo ini_get('upload_max_filesize'), ' ', ini_get('post_max_size');"` should print `64M 64M` (raise both in `php.ini` and restart the service if not).

Account (map service only): `admin@map.test`, password `password`, sign in at <http://127.0.0.1:8100/login>.

## Steps

### 1. The page and the sidebar

1. Sign in at <http://127.0.0.1:8100/login> as `admin@map.test` / `password`.

**Expect:** <http://127.0.0.1:8100/admin/maps>. The sidebar has three sections: **Maps**, **API keys**, **API docs** (no **QR codes**). The page has two cards: **Import a map** and **Imported maps**. There is no **Raw scans** card and no package folder list.

2. Look at the row of "Corridor".

**Expect:** columns **Name**, **Status**, **Contents**, **Actions**. Status: **published**, "mall check50-mall". Actions: **Open 3D editor**, **QR codes**, **Closures**, **Unpublish**, **Delete**. There is **no** **Points and paths** button. Under the name: the map id, the **Set mall** and **Set time zone** fields.

### 2. Import a .glb file

1. In **Import a map** click the file field and choose `tools/blender/work/manual50/Atrium scan.glb`.

**Expect:** **Map name** fills itself with `Atrium scan` (the file name without `.glb`).

2. Click into **Map name**, change it to `Atrium`, click **Import**.

**Expect:** "Imported “Atrium” as a draft. Open it in the 3D editor to draw its walkways." The new row "Atrium": **draft**, "no mall", floors **G** · **0** nodes · **0** walkways · **0** QR codes.

3. Click **Open 3D editor** on "Atrium".

**Expect:** the 3D editor shows the scanned corridor, floor **G**, and no walkways or points. Go back to <http://127.0.0.1:8100/admin/maps>.

### 3. Rename and unique names

1. Click the name **Atrium** (a pencil follows it).

**Expect:** it turns into a field with **Save** and **Cancel**, and the text is selected. **Cancel** brings the name back unchanged.

2. Click it again, type `Corridor`, **Save**.

**Expect:** a red message "Another map already has this name."; the name stays **Atrium**.

3. Click it again, type `Atrium hall`, **Save**.

**Expect:** "“Atrium” is now called “Atrium hall”."

### 4. Search

1. In the search box above the table type `hall`.

**Expect:** while you type, only "Atrium hall" stays. Clear the box: both rows come back.

2. Type `check50`, press **Search**.

**Expect:** the address ends in `?q=check50` and only "Corridor" is listed. **Clear** shows both again.

3. Search `nothing like this`. **Expect:** "No map matches “nothing like this”."

### 5. QR codes of a map

1. Open <http://127.0.0.1:8100/admin/checkpoints>.

**Expect:** you land on <http://127.0.0.1:8100/admin/maps>.

2. Click **QR codes** on "Corridor".

**Expect:** the page **QR codes: Corridor** lists this map's codes, each with a black-on-white QR picture, **active**, its floor and an address like `http://127.0.0.1:8000/malls/check50-mall/map/qr/<12 letters and digits>`. **Maps** stays the current tile in the sidebar.

3. Go back and click **QR codes** on "Atrium hall".

**Expect:** "No QR codes in this map yet." and a **no mall** note explaining that a code's address belongs to a mall.

### 6. Closures, map by map

1. Back on <http://127.0.0.1:8100/admin/maps>, click **Closures** on "Corridor".

**Expect:** the card **Walkways of this map** says how many there are ("… in all") and lists each one: **Start** and **End** node codes (with names where they have one), an **open** badge, its floor, length and "both ways" or "one way", and a **Close** button.

2. Click **Close** on the first row.

**Expect:** "Both directions between … and … closed; routes now go around." The row now shows **closed** and **Reopen**. **Closed now** lists the walkway.

3. Type the start code of that walkway in the search box. **Expect:** only walkways that touch that node remain. Click **Reopen** on it. **Expect:** "… open again." and the badge is **open**.

4. Open **Closures** on "Atrium hall". **Expect:** "This map has no walkways yet. Draw them in the 3D editor."

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| admin | **Import a map** with `tools/blender/work/manual50/notes.txt` (choose "All files" in the picker) | the browser or the page says "Choose a .glb file."; no new map |
| admin | **Import a map** with `not a model.glb` | "This is not a binary glTF 2 file (.glb)."; no new map |
| admin | **Import a map** with `Atrium scan.glb` and the name `Corridor` | "Another map already has this name."; no new map |
| admin | **Import** without choosing a file | the browser asks for a file; nothing is imported |
| signed out | <http://127.0.0.1:8100/admin/maps> and <http://127.0.0.1:8100/admin/maps/{id}/qr-codes> (id from the 3D editor address) | sent to the sign-in page |

## If something looks wrong

- "The file did not arrive …" or a blank error after Import: PHP's `upload_max_filesize` or `post_max_size` is below the file size. Raise both to `64M` in `php.ini` and restart `php artisan serve`.
- The 3D editor of the imported map is empty: the file is a valid `.glb` with no visible mesh. Try `test_scan_G.glb` from the setup.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
