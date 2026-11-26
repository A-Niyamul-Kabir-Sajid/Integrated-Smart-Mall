# 47 Real shops from OpenStreetMap and the Niagara City Mall map from a two-floor scan

**Covers:** EPIC-16 Demo Data & Bulk Import, Jira ISM-190 (`app/Modules/MallShopDirectory`: `mall:osm-fetch`, `mall:demo-import`), the map service's route names and map labels, `tools/blender/samples/split_scan_floors.py` and `niagara_two_floor_markers.py` (decision D-025)
**Automated tests:** `tests/Feature/Modules/MallShopDirectory/OsmDemoMallTest.php`, `map-service/tests/Feature/RouteApiTest.php`, `map-service/tests/js/embed-labels.test.mjs`
**Needs:** nothing else; this file is self-contained. Part B needs the stand-in scan `tools/blender/work/scans/2 floor with stairs demo.glb`. Scans are not in git, so get the file from the project owner.
**Time:** part A about 10 minutes; part B about 20 minutes.

## What you are proving

The demo Niagara City Mall gets 28 real shop names, from Bashundhara City, Dhaka (OpenStreetMap). They go on its own floors, read like a real directory and credit OpenStreetMap. The mall keeps its name, address and own shops. Anyone with the repository gets the same shops from the file in `database/demo/osm/`, without calling OpenStreetMap.

The mall's map comes from a two-floor scan:
- QR codes, the Main Stairs, a door for every shop and the mall's facilities;
- routes that name the shops ("Arrive at Shoilo.");
- map labels that never pile up.

## Setup

1. PHP 8.3 or newer, Composer, Node, Docker Desktop, Chrome or Edge; for part B Blender 4.2 or newer at `C:\Program Files\Blender Foundation\Blender 5.3\blender.exe` (if missing: `winget install --id BlenderFoundation.Blender`).
2. Smart Mall app, in the project folder (`migrate:fresh` **deletes local data**): `docker compose up -d`, `php artisan migrate:fresh --seed`, `npm run build`.
3. Map service, in `map-service` (`migrate:fresh` **deletes the map service's own data**):

```powershell
composer install
if (-not (Test-Path .env)) { copy .env.example .env; php artisan key:generate }
php artisan migrate:fresh --seed --force
php artisan api-key:create "Smart Mall app" --ability=maps:read --origin=http://127.0.0.1:8000
```

Put the printed `ism_` key in the project's `.env` as `MAP_SERVICE_KEY` (with `MAP_SERVICE_URL=http://127.0.0.1:8100`) and run `php artisan config:clear` in the project folder.

4. Start both, each in its own PowerShell window: in `map-service` `php artisan serve --host=127.0.0.1 --port=8100`; in the project folder `php artisan serve`.

Accounts: visitors need none. Map service administrator: `admin@map.test`, password `password`, at <http://127.0.0.1:8100/login>.

## Part A: real shops in the Niagara City Mall

### A1. Add them

1. In the project folder: `php artisan mall:demo-import database/demo/osm/bashundhara-city.json --into=niagara-city-mall`

**Expect:** `Added 28 shops to Niagara City Mall (1 with opening hours), on its own floors.` and a line ending `data © OpenStreetMap contributors (ODbL)`.

2. Open <http://127.0.0.1:8000/malls/niagara-city-mall>.

**Expect:**
- The mall is still **Niagara City Mall**, with its own shops (Cafe Brew, Fresh Mart …) and the new ones (Aarong, Apex, Bata, Shoilo, STAR Cineplex, The Food Hall …).
- There is no "demo" text and no other mall's name.
- Real names are kept as OpenStreetMap writes them, including its spellings ("Dimond World").

3. Open the shop **Shoilo**.

**Expect:** "Shoilo is a clothing store on the First Floor. Source: © OpenStreetMap contributors.", phone +8801868980900, unit F1-09, opening hours Wednesday to Monday 10:00–20:00 (Tuesday closed).

4. Open **Busy Kids**.

**Expect:** "Busy Kids is a toy shop on the Ground Floor. …", unit G-08: imported ground-floor units continue after the mall's own G-01 to G-07. No imported shop is in Basement Parking (Apple Gadgets, below ground in OpenStreetMap, is on the Ground Floor).

### A2. Again, take off, and fetch again

1. Run the A1 command again.

**Expect:** `Niagara City Mall already has shops from this import. Add --fresh to replace them.` Nothing changes.

2. `php artisan mall:demo-import database/demo/osm/bashundhara-city.json --into=niagara-city-mall --remove`

**Expect:**
- The command prints `Took 28 imported shops of Niagara City Mall off the site (archived).`
- The imported shops are gone from the mall page; the mall's own 14 shops stay.

Run the A1 command again to bring them back (new units continue after the old ones).

3. Optional, needs the internet: `php artisan mall:osm-fetch --osm=way/24448713 --out=storage/app/osm-check.json`

**Expect:** `Saved Bashundhara City (way/24448713) with 28 places …`. If the public Overpass servers are busy, the command tries the next server and finally prints "The Overpass servers did not answer (they are often busy; try again in a few minutes)". It never says "no mall" for a busy server.

## Part B: the Niagara City Mall map from the two-floor scan

### B1. Build the map

In PowerShell, in the project folder:

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
$work = "tools/blender/work/niagara-2floor"
Remove-Item -Recurse -Force $work -ErrorAction SilentlyContinue; New-Item -ItemType Directory $work | Out-Null
& $blender -b --factory-startup --python tools/blender/samples/split_scan_floors.py -- "tools/blender/work/scans/2 floor with stairs demo.glb" 2.9 $work/G.glb $work/F1.glb
& $blender -b --factory-startup -P tools/blender/ism_map.py -- prepare --blend $work/mall.blend --scan $work/G.glb --floor G --elevation 0 --name "Ground Floor"
& $blender -b --factory-startup -P tools/blender/ism_map.py -- prepare --blend $work/mall.blend --scan $work/F1.glb --floor F1 --elevation 3.36 --name "First Floor" --yaw-deg 6.9478 --keep-xy --offset 6.0849,5.5611
& $blender -b --factory-startup -P tools/blender/ism_map.py -- draft-graph --blend $work/mall.blend --floor G
& $blender -b --factory-startup -P tools/blender/ism_map.py -- draft-graph --blend $work/mall.blend --floor F1
& $blender -b $work/mall.blend --factory-startup --python-exit-code 1 -P tools/blender/samples/niagara_two_floor_markers.py
& $blender -b --factory-startup -P tools/blender/ism_map.py -- export --blend $work/mall.blend --out $work/package
```

**Expect:**
- `[split] lower: 88559 faces` and `[split] upper: 208822 faces`.
- Ground floor prepare: `rotating 6.95 deg`.
- First floor prepare: `floor detected at z=3.331 m`.
- Draft graphs: `draft graph G: 3 vertices` and `draft graph F1: 4 vertices`.
- Markers: four `[niagara] … on the wall` lines and `55 markers placed and saved`.
- Export: `valid` with no `warning`, and `{'floors': 2, 'nodes': 94, 'edges': 186, 'checkpoints': 4, 'shop_entrances': 42, 'facility_anchors': 7, 'connectors': 1}`.

### B2. Publish it and name the shops

```powershell
cd map-service
php artisan map:import ../tools/blender/work/niagara-2floor/package --name="Niagara City Mall" --mall=niagara-city-mall --publish
cd ..
$env:OUT = "$env:TEMP\niagara-units.json"; php artisan tinker guide/TestByYourself/scripts/export-unit-names.php
cd map-service
$env:UNITS = "$env:TEMP\niagara-units.json"; php artisan tinker ..\guide\TestByYourself\scripts\map-shop-signs.php
cd ..
php artisan maps:service-check
```

**Expect:**
- `Imported “Niagara City Mall” … (published)` and `Floors: G, F1 · graph: 94 nodes, 186 edges`.
- `42 units of Niagara City Mall written to …`, then `42 shop signs added to Niagara City Mall`.
- The check lists "Niagara City Mall" with floors G, F1.

### B3. Route across the floors

1. Sign in at <http://127.0.0.1:8100/login> as `admin@map.test`, open <http://127.0.0.1:8100/admin/checkpoints> and open the address of **G-C01** ("Ground Floor, entrance corridor").

**Expect:** the Smart Mall Map page: "You are at: Ground Floor, entrance corridor", tabs **Ground Floor** and **First Floor**, and the frame titled "Niagara City Mall".

2. In the frame choose To "Shoilo (F1-09)", click **Show route**.

**Expect:**
- About "1 min · 16 m · Ground Floor → First Floor".
- Steps: Start at Ground Floor, entrance corridor. · Walk 8 m. · Turn right and walk 3 m. · Take Main Stairs up to First Floor. · Walk 1 m. · **Arrive at Shoilo.**

3. Look at the Ground Floor plan, then click **+** three times.

**Expect:**
- At full view the labels do not overlap ("You are here", "Information Desk", "ATM Corner", a few shop names, "↑ First Floor"); the many doors along the corridor show only as dots.
- After zooming in, more shop names appear (Apex, Illiyeen, Style Avenue …), still without overlapping, at the same text size.

4. Click **First Floor**.

**Expect:** the route ends at the red dot with "Shoilo" readable beside it; QR codes at both ends of the corridor.

5. In the frame choose To "Nearest: Toilet" and **Show route**.

**Expect:** the steps end "Arrive at the nearest toilet." on the Ground Floor ("Washroom (Ground Floor)").

## Things that must be refused

| Who | Try | Expect |
|---|---|---|
| (terminal) | `php artisan mall:demo-import database/demo/osm/bashundhara-city.json --into=no-such-mall` | "There is no mall no-such-mall." |
| (terminal) | `php artisan mall:demo-import database/demo/osm/missing.json` | "There is no file …" |
| (terminal) | `php artisan mall:osm-fetch --osm=node/5` | "Give the mall as way/<id> or relation/<id> …" |
| (terminal, with `APP_ENV=production` in `.env`) | any `mall:demo-import` | "Demo data is not imported in production." (set it back to `local`) |
| (terminal) | `--remove` with `--into=niagara-city-mall` | only imported shops are archived; Cafe Brew and the mall's other own shops stay |

## If something looks wrong

- **`mall:osm-fetch` says the servers did not answer:** the public Overpass servers are often busy; try later. The file in `database/demo/osm/` already has the data.
- **No `2 floor with stairs demo.glb`:** part B cannot run; part A works alone.
- **"Shop F1-09" instead of "Shoilo" in a route:** step B2's signs were not added; run its last two commands again.
- **Printed QR codes:** G-C01 and G-C02 keep their addresses when the map is replaced; F1-C01 and F1-C02 are new and must be printed (QR codes page, **Print signs at real size**).

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
