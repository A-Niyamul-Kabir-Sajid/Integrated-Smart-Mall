# 50 Map service: Maps page, expandable row editor, .glb import with floor detection, map QR codes and closures

**Covers:** EPIC-15, Jira ISM-193, the separate app `map-service/` (decision D-030)
**Automated tests:** `map-service/tests/Feature/MapAdminTest.php` (`.glb` import as a draft with floor G and no walkways, wrong files and taken names refused with nothing stored, collapsed row showing only Open 3D editor and Edit without rename pencil or individual Set buttons, expandable row editor with atomic four-field save, validation failure leaving all stored values unchanged and reopening only that row with attempted values and active search preserved, preserving untouched defaults and shop-editor ownership on name-only saves, shop-editor handover preserving shops and entrances, search, the old QR codes page leading to Maps, each map's own codes, addresses for a draft map of a mall, every walkway on the closures page, closing from the list, closure search), `map-service/tests/js/maps-table.test.mjs` (headless browser check at desktop 1360 px and mobile 390 px: expand/collapse, Cancel restoring saved values without submitting, focus management into panel / first invalid field / back to Edit, client-side filtering hiding paired editor rows, secondary actions not submitting pending settings), `map-service/tests/Feature/AdminTest.php` (package folders no longer imported on the page, publish replacement warning and delete confirmation), `map-service/tests/Feature/AdminThemeTest.php` (the sidebar without a QR codes section), `map-service/tests/Feature/GlbStoreyImportTest.php` (a two-storey scan uploaded becomes floors G and F1 whose downloaded models hold only their own storey and together the whole scan, a point placed on F1 keeps F1 and its height after reloading, one-storey and inconclusive scans stay one floor G with their own messages, an analysis error still imports, a failure writing the floor models imports nothing and leaves no files, a Blender package keeps its declared floors), `map-service/tests/Unit/StoreyDetectorTest.php` (ceilings, tables and shelves, stairs and landings and a roof are not storeys; storeys of unequal height; node transforms, centimetre models and mirroring read in world space; sparse, split-level, wall-less, scattered, Draco and cut-short files inconclusive with a reason), `map-service/tests/Unit/GlbFloorSplitterTest.php` (every triangle in exactly one storey, original positions, materials, texture and valid bounds kept), `map-service/tests/Feature/FloorEditTest.php` (a detected floor gets a new code, name and height and its points, paths, signs, graph, QR codes and lift stops follow; codes swapped one floor at a time; a published map changes the name only; bad values and a failed rebuild change nothing; unknown floors and guests refused), `map-service/tests/js/floor-editor.test.mjs` (the Floor details form's checks and its note on what moves)
**Needs:** nothing else; this file is self-contained
**Time:** about 45 minutes

## What you are proving

On the Maps page an administrator:

- imports a `.glb` file chosen in the file picker as a draft map. The map's name fills itself from the file name and can be changed;
- imports one `.glb` that holds two storeys and gets floors **G** and **F1** automatically, at the heights of their floors: choosing **G** or **F1** in the 3D editor shows only that storey, **All floors** shows the whole scan, and a point placed on **F1** stays on **F1**. A scan with too little geometry is still imported, as one floor **G**, with a message that detection was inconclusive;
- changes a detected floor's code, name and height in the 3D editor (**View** → **Floor details**). The points on it follow; a published map's floors change their name only;
- scans a clean **Imported maps** table where each collapsed row shows the map name, selectable full map ID, draft/published status, mall slug (or **No mall**), contents summary, and exactly two visible actions: **Open 3D editor** and **Edit** (no rename pencil and no always-visible **Set mall**, **Set time zone**, or **Set shop editor** controls);
- clicks **Edit** to expand a full-width settings panel directly beneath that map, reviews or updates **Map name**, **Mall slug**, **Time zone**, and **Shop editor mall ID** in one atomic **Save changes** request, or clicks **Cancel** to restore saved values and return focus to **Edit** without sending a request;
- sees validation failures reopen only that row with attempted values, inline errors beside the invalid fields, focus moved to the first invalid field, active search preserved, and zero partial saves;
- reaches **QR codes**, **Closures**, **Publish** / **Unpublish** (with replacement warning), and **Delete** (with confirmation) inside the expanded panel without submitting pending settings edits;
- searches the imported maps with client-side filtering keeping expanded panels paired to their parent rows;
- uses the **Closures** page, which lists every walkway of the map by its start and end node, with **Close** and **Reopen**.

## Setup

1. PHP 8.3 or newer, Composer, and Blender 4.2 or newer at `C:\Program Files\Blender Foundation\Blender 5.3\blender.exe` (if missing: `winget install --id BlenderFoundation.Blender`). Chrome or Edge.
2. In PowerShell at the repository root, make a small disposable test scan and a map package from it:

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

**Expect:** the last Blender line says `package written to ...manual50\package`. The folder `tools/blender/work/manual50` now holds `Atrium scan.glb`, `not a model.glb` and `notes.txt`. (`make-test-scan` moves each floor as a phone scan would, so the floor of `Atrium scan.glb` is 1.37 m above the file's origin.)

3. Start the map service on a throw-away SQLite database (all publish, shop-editor handover, and delete checks below run only on this disposable data), with one published map imported from the package, in a **second** PowerShell window:

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$db = (New-TemporaryFile).FullName
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = $db
$env:DB_URL = "sqlite:///" + ($db -replace '\\', '/')
php artisan config:show database.connections.sqlite
php artisan migrate --seed --no-interaction
php artisan map:import ../tools/blender/work/manual50/package --name="Corridor" --mall=check50-mall --publish
php artisan tinker ..\guide\TestByYourself\scripts\make-storey-scans.php
php artisan serve --host=127.0.0.1 --port=8100
```

**Expect:** `config:show` prints `driver .. sqlite` and a `database` inside your temporary folder. **Stop here if it shows another database**: `.env` may name a shared database in `DB_URL`, and `migrate --seed` would empty it. `DB_URL` is set too because the sqlite connection reads it before `DB_DATABASE`. The script prints `Wrote …Two storeys.glb (1776 triangles)` and `Wrote …Small corner.glb`.

Keep this window open. The PHP settings must accept uploads of the scan: `php -r "echo ini_get('upload_max_filesize'), ' ', ini_get('post_max_size');"` should print `64M 64M` (raise both in `php.ini` and restart the service if not).

Account (map service only): `admin@map.test`, password `password`, sign in at <http://127.0.0.1:8100/login>.

## Steps

### 1. The page, sidebar, and collapsed row

1. Sign in at <http://127.0.0.1:8100/login> as `admin@map.test` / `password`.

**Expect:** <http://127.0.0.1:8100/admin/maps>. The sidebar has three sections: **Maps**, **API keys**, **API docs** (no **QR codes**). The page has two cards: **Import a map** and **Imported maps**. There is no **Raw scans** card and no package folder list.

2. Look at the collapsed row of "Corridor".

**Expect:** columns **Name**, **Status**, **Contents**, **Actions**. Under **Name**: `Corridor` (no pencil icon) and its full selectable map ID, with no inline **Set mall**, **Set time zone**, or **Set shop editor** inputs. Under **Status**: **published**, "mall `check50-mall`". Under **Actions**: exactly two visible buttons — **Open 3D editor** (orange primary) and **Edit** (dark outlined). **QR codes**, **Closures**, **Unpublish**, and **Delete** are not shown until **Edit** is opened. There is no **Points and paths** button.

### 2. Import a .glb file

1. In **Import a map** click the file field and choose `tools/blender/work/manual50/Atrium scan.glb`.

**Expect:** **Map name** fills itself with `Atrium scan` (the file name without `.glb`).

2. Click into **Map name**, change it to `Atrium`, click **Import**.

**Expect:** "Imported “Atrium” as a draft with one floor: G. Open it in the 3D editor to draw its walkways." The new collapsed row "Atrium" shows **draft**, **No mall**, floors **G** · **0** nodes · **0** walkways · **0** QR codes, and only **Open 3D editor** and **Edit**.

3. Click **Open 3D editor** on "Atrium".

**Expect:** the 3D editor shows the scanned corridor and no walkways or points. **View** → **Floor** offers **All floors** and **G · Ground floor (1.37 m)**: the height of the scan's floor, found from its geometry, so points stand on it. Go back to <http://127.0.0.1:8100/admin/maps>.

### 3. Expandable row editor, Cancel, defaults, and atomic save

1. Click **Edit** on "Atrium" (the second/top row).

**Expect:** a full-width panel opens directly below "Atrium" with heading **Edit Atrium**, the full selectable Map ID, four labeled fields in two columns (**Map name**, **Mall slug**, **Time zone**, **Shop editor mall ID**), **Save changes** and **Cancel**, and a separate lower action bar with **QR codes**, **Closures**, **Publish**, and **Delete**. Keyboard focus moves into the **Map name** field. **Time zone** is blank with placeholder `Asia/Dhaka (default)` and hint explaining it is inheriting the service default. **Shop editor mall ID** is blank with a hint distinguishing it from the map ID and explaining that the first mall to attach a shop claims the list automatically. "Corridor" stays collapsed.

2. Change **Map name** to `Atrium draft`, type `temp-mall` in **Mall slug**, then click **Cancel**.

**Expect:** no request is sent; the panel collapses, focus returns to "Atrium"'s **Edit** button, and reopening **Edit** shows the original saved values (`Atrium` and blank **Mall slug**).

3. Press Tab through the collapsed table rows.

**Expect:** Tab moves only across visible collapsed controls (**Open 3D editor**, **Edit**) and never enters hidden fields of collapsed panels.

4. Open **Edit** on "Atrium", change **Map name** to `Atrium hall` while leaving **Mall slug**, **Time zone**, and **Shop editor mall ID** blank, and click **Save changes**.

**Expect:** green confirmation "Saved settings for “Atrium hall”: renamed from “Atrium”." Reopen **Edit** on "Atrium hall": **Mall slug** is still blank (**No mall**), **Time zone** is still blank (inheriting `Asia/Dhaka (default)`), and **Shop editor mall ID** is still unset. "Corridor" is completely untouched.

5. Open **Edit** on "Atrium hall", change **Map name** to `Atrium wing`, **Mall slug** to `check50-mall`, **Time zone** to `Europe/London`, and **Shop editor mall ID** to `disposable-mall-01`, and click **Save changes**.

**Expect:** all four settings save in one request; "Atrium wing" shows `mall check50-mall` in the table, and reopening **Edit** shows `Europe/London` and `disposable-mall-01` (with the full ID readable and selectable).

6. Hand over the shop editor: in **Edit** on "Atrium wing", change **Shop editor mall ID** to `disposable-mall-02` and click **Save changes** (then clear it back to blank and click **Save changes**).

**Expect:** confirmation notes the shop editor handover (preserving existing shops and entrances) and then clearing it back to automatic first-attachment behavior.

### 4. Atomic validation failure and active search preservation

1. In the search box above the table type `Atrium` and press **Search**.

**Expect:** the address ends in `?q=Atrium` and only "Atrium wing" is listed.

2. Open **Edit** on "Atrium wing", change **Map name** to `Corridor` (already taken) and **Time zone** to `Asia/Tokyo`, and click **Save changes**.

**Expect:** address stays `?q=Atrium`, the editor for "Atrium wing" reopens automatically with an inline error "Another map already has this name." beside **Map name**, focus lands on **Map name**, both attempted values (`Corridor` and `Asia/Tokyo`) remain in the inputs, and the **Import a map** form's **Map name** stays blank. Click **Cancel**: saved values (`Atrium wing`, `Europe/London`) are restored — nothing was saved.

3. Repeat with a valid new **Map name** (`Atrium valid`) and an invalid **Time zone** (`Mars/Olympus`), then click **Save changes**.

**Expect:** validation fails on **Time zone**, focus moves to **Time zone**, and clicking **Cancel** confirms the map name is still `Atrium wing` (atomic rollback).

4. Click **Clear** to show both maps again. Open **Edit** on "Atrium wing", then type `Corridor` in the search box without pressing **Search**.

**Expect:** while typing, both "Atrium wing" and its open editor panel hide immediately so the panel never appears beneath "Corridor". Clear the search box: "Atrium wing" and its open panel return directly beneath "Atrium wing".

5. Type `nothing like this` and press **Search**. **Expect:** "No map matches “nothing like this”." Click **Clear**.

### 5. Secondary actions inside Edit: QR codes, Closures, Publish replacement, and Delete

1. Open **Edit** on "Atrium wing", type `Unsaved edit` in **Map name**, then click **Publish**.

**Expect:** the browser confirmation asks `Publish Atrium wing for mall check50-mall? Corridor goes back to draft.` Click **Cancel** in the confirmation dialog, then click **Publish** again and confirm **OK**. "Atrium wing" becomes **published**, "Corridor" returns to **draft**, and the unsaved `Unsaved edit` name was **not** submitted (the map is still named `Atrium wing`).

2. Open <http://127.0.0.1:8100/admin/checkpoints>.

**Expect:** you land on <http://127.0.0.1:8100/admin/maps>.

3. Open **Edit** on "Corridor" and click **QR codes**.

**Expect:** **QR codes: Corridor** lists this map's codes, each with a black-on-white QR picture, **active**, its floor and an address like `http://127.0.0.1:8000/malls/check50-mall/map/qr/<12 letters and digits>`. **Maps** stays the current tile in the sidebar.

4. Go back, open **Edit** on "Atrium wing", clear **Mall slug** and **Save changes**, then reopen **Edit** and click **QR codes**.

**Expect:** "No QR codes in this map yet." and a **no mall** note explaining that a code's address belongs to a mall.

5. Go back to <http://127.0.0.1:8100/admin/maps>, open **Edit** on "Corridor", and click **Closures**.

**Expect:** **Walkways of this map** says how many there are ("… in all") and lists each one: **Start** and **End** node codes, an **open** badge, its floor, length, "both ways" or "one way", and a **Close** button. Click **Close** on the first row (**Expect:** "Both directions between … and … closed; routes now go around." and **Reopen**), filter by its start code, then click **Reopen** (**Expect:** "… open again.").

6. Open **Edit** on "Atrium wing" and click **Closures**. **Expect:** "This map has no walkways yet. Draw them in the 3D editor."

7. Resize the browser window to a mobile width (around `390 px`), open **Edit** on "Atrium wing".

**Expect:** the four settings fields stack into a single column, long IDs wrap or fit cleanly inside their fields without breaking the layout, and all buttons stay tappable.

8. At the bottom of **Edit** on the disposable "Atrium wing" map, click **Delete**.

**Expect:** confirmation asks `Delete Atrium wing and all its signs, advertisements, points and paths?`. Click **Cancel** first (map stays), then click **Delete** and confirm **OK** (**Expect:** "Deleted “Atrium wing”." and only "Corridor" remains).

### 6. One .glb with two storeys becomes floors G and F1

1. In **Import a map** choose `tools/blender/work/manual50/Two storeys.glb`, keep the name `Two storeys`, click **Import**. Do not click anything else.

**Expect:** within a few seconds, "Imported “Two storeys” as a draft with 2 floors: G and F1. Open it in the 3D editor to draw its walkways." The row shows **draft** and floors **G, F1** · **0** nodes · **0** walkways · **0** QR codes: no walkways, stairs or lifts are made up.

2. Click **Open 3D editor** on "Two storeys". Open **View** → **Floor**.

**Expect:** **All floors**, **G · Ground floor (0 m)** and **F1 · First floor (3.4 m)**. **Map now** says **2** floors. With **All floors** both corridors show, one above the other, in their original places.

3. Choose **G · Ground floor (0 m)**.

**Expect:** only the lower corridor: its floor and its walls, without the slab above it (the cut runs 0.5 m under the upper floor), so you can look into it from above.

4. Choose **F1 · First floor (3.4 m)**.

**Expect:** only the upper corridor, at the same place and height as under **All floors**; the lower corridor is gone.

5. With **F1** chosen, click **＋ Point**, click on the upper corridor's floor, type the name `Upper corridor check`, and save it.

**Expect:** the point's marker stands on the upper floor. In the **Points** list its row says floor **F1** and height 1.5 m above the floor.

6. Choose **G**, then **F1** again, then reload the page (F5) and open **View** → **Floor** → **F1**.

**Expect:** under **G** the point is not shown; under **F1** it is, in the same place; after reloading the row still says **F1**.

7. Back on <http://127.0.0.1:8100/admin/maps>, import `tools/blender/work/manual50/Small corner.glb` with its own name.

**Expect:** "Imported “Small corner” as a draft with one floor, G. Automatic floor detection was inconclusive: too little level floor was found (1.0 m²). Open it in the 3D editor to draw its walkways." In its 3D editor the floor list is **All floors** and **G · Ground floor (0 m)**: the scan is kept whole, as before.

### 7. Optional: your own two-storey scan

Only with a scan of your own (for example the Lsh45 scan); keep the file out of Git. Import it with **Import a map** under a **new name**. A map imported before floor detection is never changed; importing the file again under a new name is how an older scan gets its floors.

**Expect:** for a scan with two clear storeys the message lists **G and F1**, the floor list shows the height of each walking surface (the Lsh45 scan of 6 December 2026 gave G at −0.02 m and F1 at 3.27 m), **G** shows the lower storey and **F1** the upper one. Walls that cross the cut are cut along their triangles, so their edge is a little ragged. If the message says detection was inconclusive, read the reason: a scan of only a stair, a split level or a mezzanine is left whole on purpose.

### 8. Change a detected floor's code, name and height

Use the "Two storeys" draft from step 6, with its point "Upper corridor check" on **F1**. Floor detection names floors by their order (**G**, **F1**…). Here you give them the codes and names your mall uses.

1. Open its 3D editor. In **View** → **Floor** choose **All floors**.

**Expect:** no **Floor details** under the selector: it is there only when one floor is chosen.

2. Choose **F1 · First floor (3.4 m)** and open **Floor details**.

**Expect:** **Code** `F1`, **Name** `First floor`, **Height of the walking surface (m)** `3.4`, a **Save floor** button.

3. Change **Code** to `L1`, **Name** to `Upper corridor level` and **Height** to `3.5`. Do not save yet.

**Expect:** a note under the fields says that points, paths, QR codes, lift stops and signs on this floor move to the new code, and that facilities placed on it show as moved in the Smart Mall app until the app's floor codes match this map's again. It also says that points, the graph and QR codes move to the new height, while the 3D model and the signs on its walls stay.

4. Click **Save floor**.

**Expect:** the map reloads by itself, with **L1 · Upper corridor level (3.5 m)** chosen. The status line says "Saved floor L1 · Upper corridor level (3.5 m). Facilities placed on it show as moved in the Smart Mall app until the app’s floor codes match this map’s again." Only the upper corridor shows. The marker of "Upper corridor check" is still on it, 10 cm higher than before. In the **Points** list its row says floor **L1**. The **Floor** list is **All floors**, **G · Ground floor (0 m)**, **L1 · Upper corridor level (3.5 m)**.

5. Reload the page (F5) and choose **L1** again.

**Expect:** the same floor, name and height, and the point is still on **L1**.

6. Choose **G**, set **Code** to `l1` (lower case) and click **Save floor**.

**Expect:** a red line under the fields, "This map already has a floor L1."; nothing saved, the list unchanged.

7. Set **Code** back to `G`, clear **Name** and click **Save floor**.

**Expect:** "Give the floor a name of 1 to 60 characters."; nothing saved. Put back `Ground floor`, change nothing else and click **Save floor**: "Nothing to save: the code, name and height are as they are."

8. On <http://127.0.0.1:8100/admin/maps> click **Edit** on "Two storeys" → **Publish**. Open its 3D editor, choose **L1** and open **Floor details**.

**Expect:** **Code** and **Height** are greyed out. A line says the map is published, so only the name can change. Change **Name** to `Level 1` and click **Save floor**: "Saved floor L1 · Level 1 (3.5 m)." Then on the Maps page click **Edit** → **Unpublish** on "Two storeys".

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| admin | **Import a map** with `tools/blender/work/manual50/notes.txt` (choose "All files" in the picker) | the browser or the page says "Choose a .glb file."; no new map |
| admin | **Import a map** with `not a model.glb` | "This is not a binary glTF 2 file (.glb)."; no new map |
| admin | **Import a map** with `Atrium scan.glb` and the name `Corridor` | "Another map already has this name."; no new map |
| admin | **Import** without choosing a file | the browser asks for a file; nothing is imported |
| admin | **Edit** → **Save changes** with duplicate **Map name**, invalid **Mall slug** (`Not A Slug`), invalid **Time zone** (`Mars/Olympus`), or invalid **Shop editor mall ID** (`not a mall id!`) alongside other valid edits | inline error beside the invalid field, focus moved there, zero fields saved |
| admin | **Floor details** with **Code** `F 1`, or **Height** `high` or `5000` | "A floor code is 1 to 20 letters, digits or hyphens…" or "The floor height is a number of metres between -100 and 1000."; nothing saved |
| admin | On a **published** map, send a new code or height for a floor anyway (for example from the browser console: `fetch('/admin/maps/<map id>/floors/G', {method:'PATCH', headers:{'Content-Type':'application/json', Accept:'application/json', 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1])}, body: JSON.stringify({floor_code:'B1', name:'Ground floor', elevation_m:0})}).then(r => r.json()).then(console.log)`) | HTTP 422 "The code and height of a published map’s floor cannot change: apps, routes and printed QR signs use them. Change the name only, or unpublish the map first."; nothing changed |
| signed out | <http://127.0.0.1:8100/admin/maps>, <http://127.0.0.1:8100/admin/maps/{id}/qr-codes>, or `PATCH /admin/maps/{id}` | sent to the sign-in page; nothing changed |

## If something looks wrong

- "The file did not arrive …" or a blank error after Import: PHP's `upload_max_filesize` or `post_max_size` is below the file size. Raise both to `64M` in `php.ini` and restart `php artisan serve`.
- The 3D editor of the imported map is empty: the file is a valid `.glb` with no visible mesh. Try `test_scan_G.glb` from the setup.
- "The scan has 2 floors, but their models could not be written. Nothing was imported …": the floor models could not be saved (for example a full disk). No map and no files were kept; import it again.
- A two-storey scan comes in as one floor with "inconclusive": the reason names what was missing. Compressed (Draco or meshopt) `.glb` files and point clouds cannot be analysed; export the scan uncompressed as a triangle mesh and import it again under a new name.
- `make-storey-scans.php` fails with `Class "Tests\Fixtures\GlbBuilder" not found`: run `composer install` (with the dev packages) in `map-service`.
- No **Floor details** under **Floor**: choose one floor (not **All floors**), and reload with Ctrl+F5 if the browser kept an older `viewer.js`. It is only there for maps opened from the Maps page, not for a package folder.
- **Save floor** says signs are still being saved: wait for "Saved" next to the map name, then click **Save floor** again.
- Clicking **Edit** does nothing: the browser kept an older `admin.js`. Reload with Ctrl+F5.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
