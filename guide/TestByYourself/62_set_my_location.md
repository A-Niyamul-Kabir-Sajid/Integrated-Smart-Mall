# 62 Set My Location: scan a QR sign so directions start where you are

**Covers:** EPIC-05 Maps & Navigation, Jira ISM-205, `app/Modules/MapsNavigation` (Set My Location) and the separate app `map-service/` (it checks each scanned code)
**Automated tests:** `tests/Feature/Modules/MapsNavigation/VisitorLocationTest.php` (a sign sets the place the map service names, only the code's slug is sent, the slug alone is read, codes that are no location sign refused without asking the map service, another mall's code, unknown, retired and hidden-floor codes refused with the place kept, the map service down changes nothing, scan again replaces and Clear removes, each mall keeps its own place, the map starts there unless the address names a start, a place no longer on the map is forgotten, opening a sign's address sets the place, the card on the mall, map and assistant pages, every hook the scanner uses, 20 scans a minute), `tests/Feature/Modules/MapsNavigation/MallMapPageTest.php` (the map page and QR landing), `tests/Feature/Security/RouteProtectionTest.php` (the location address is public by decision), `tests/js/location-scanner.test.mjs` (in a browser: the camera reads a code, stops and the card updates; an older answer that comes late is never shown and the page then shows what the server kept; a refusal keeps the place; a dropped connection changes nothing; Clear; Cancel lets the camera go; no camera offers the photo)
**Needs:** nothing else; this file is self-contained
**Time:** about 30 minutes

## What you are proving

A visitor (signed in or not) presses **Set my location** on the mall's home page, map page or assistant page and scans the QR code on a location sign, with the camera or from a photo. The Smart Mall app asks the map service where that code hangs and keeps it as the visitor's place in that mall for this browser session. The card shows the place, its floor and when it was set. It is **not live tracking**: it stays until the visitor scans again or presses **Clear**. The map's directions start there. A code of another mall, an unknown or retired code, or anything that is not a location sign is refused with a reason, and the place set before stays. The camera runs only while the scan window is open.

## Setup

1. PHP 8.3 or newer, Composer, Node, Chrome or Edge, and Blender 4.2 or newer at `C:\Program Files\Blender Foundation\Blender 5.3\blender.exe` (if missing: `winget install --id BlenderFoundation.Blender`). A webcam is optional (step 3).
2. In PowerShell, in the project folder, build the two-floor test mall with QR codes, shops, a lift and an escalator (the Blender pipeline's own test, about 15 seconds):

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
Remove-Item -Recurse -Force tools/blender/work/manual62 -ErrorAction SilentlyContinue
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep tools/blender/work/manual62
```

**Expect:** `66 passed, 0 failed`.

3. Map service, in the project folder (`migrate:fresh` **deletes the map service's own data**). The same mall is imported a second time for another mall, `other-mall`, so you have a code that belongs elsewhere:

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { copy .env.example .env; php artisan key:generate }
php artisan migrate:fresh --seed --force
php artisan map:import ../tools/blender/work/manual62/package --name="Test mall" --mall=niagara-city-mall --publish
php artisan map:import ../tools/blender/work/manual62/package --name="Other mall" --mall=other-mall --publish
php artisan api-key:create "Smart Mall app" --ability=maps:read --origin=http://127.0.0.1:8000
cd ..
```

**Expect:** two `Imported … (published)` lines and a key starting `ism_` (shown once).

4. Smart Mall app, in the project folder (`migrate:fresh` **deletes local data**): in `.env` set `MAP_SERVICE_URL=http://127.0.0.1:8100` and `MAP_SERVICE_KEY=<the ism_ key>`, then:

```powershell
php artisan config:clear
php artisan migrate:fresh --seed
npm install
npm run build
```

5. Start both, each in its own PowerShell window, and keep them open:
   - in `map-service`: `php artisan serve --host=127.0.0.1 --port=8100`
   - in the project folder: `php artisan serve` (<http://127.0.0.1:8000>)

6. Check the connection: `php artisan maps:service-check`. **Expect:** "Connected. Published maps:" with "Test mall".

Accounts: none for visitors. Map service administrator: `admin@map.test`, password `password`, at <http://127.0.0.1:8100/login>.

### Create the data this file needs: QR pictures

1. Sign in at <http://127.0.0.1:8100/login> as `admin@map.test`, open <http://127.0.0.1:8100/admin/maps> and click **QR codes** on "Test mall".
2. On the rows `G-C01` ("Pillar P3 north row, south face", ground floor), `1-C01` ("Side corridor, west wall by the lift", first floor) and `1-C02` click **PNG** (in the row's actions) and keep the three files. Each code's address is `http://127.0.0.1:8000/malls/niagara-city-mall/map/qr/<12 letters and digits>`.
3. On `1-C02` click **Retire** (confirm). Its PNG now shows a retired code.
4. Back on <http://127.0.0.1:8100/admin/maps>, click **QR codes** on "Other mall" and download the **PNG** of its `G-C01`. Its address has `/malls/other-mall/`.

You now have four pictures: G-C01, 1-C01, retired 1-C02, and the other mall's G-C01.

## Steps

### 1. The card, not set

1. In a new private window open <http://127.0.0.1:8000/malls/niagara-city-mall>.

**Expect:** under the four quick links a card **Your location**: "Not set. Scan a QR location sign so directions start where you are.", the note "This is where you scanned, not live tracking. It stays until you scan again or clear it." and one button **Set my location**. No **View on map**, no **Clear**.

2. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map> and <http://127.0.0.1:8000/malls/niagara-city-mall/assistant>.

**Expect:** the same card: on the map page inside **Directions**, on the assistant page above **Try asking**. The map's first step says "Start at your nearest checkpoint."

### 2. Set it from a photo of the sign

1. On the mall home page press **Set my location**.

**Expect:** a window **Scan a location sign** with the camera picture (the browser asks for the camera the first time; allow or refuse, both are fine here), "Point the camera at the QR code on a location sign.", **Take a photo instead** and **Cancel**.

2. Click **Take a photo instead** and choose the G-C01 picture.

**Expect:** the window closes and the camera light (if any) goes off. The card says "Checking the QR code…", then "Your location is set to Pillar P3 north row, south face.", and shows **Pillar P3 north row, south face, floor G**, "Set at <the time now>", and the buttons **Scan again**, **View on map** and **Clear**.

3. Reload the page.

**Expect:** the card still shows the same place and time (it is kept for this browser session).

### 3. Optional: with the camera

Needs a webcam. Open the G-C01 or 1-C01 picture on your phone (or print it) so the camera can see it.

1. Press **Scan again**, allow the camera, and hold the code in front of it at 20–40 cm.

**Expect:** within a second or two the window closes by itself, the browser's camera indicator goes off, and the card shows that code's place. Press **Scan again** and then **Cancel** without showing a code: the window closes and the camera indicator goes off at once.

If the browser refuses the camera, the window says "Camera access was refused. Allow the camera, or take a photo of the QR code instead." On a phone opening the app by a plain `http://` network address (not `127.0.0.1`), browsers give no camera at all and the window says "The camera is not available here. Take a photo of the QR code instead." **Take a photo instead** then opens the phone's camera app.

### 4. Directions start where you are

1. Click **View on map**.

**Expect:** the map page with the first step "Start at Pillar P3 north row, south face." and, in the map, **From** set to that QR code.

2. In the map choose **To** "Shop 1-105" and press **Show route**.

**Expect:** a route from the ground-floor QR code up to shop 1-105, with its distance and time in **Directions**.

3. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map?to=unit:G-101> (no start in the address).

**Expect:** the route to G-101 starts at "Pillar P3 north row, south face" by itself.

4. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map?from=unit:G-201&to=unit:G-101>.

**Expect:** this time the route starts at G-201: a start written in the address wins. Your saved place is unchanged (the card still shows Pillar P3).

### 5. Replace it, and a new place moves the map at once

1. Stay on the map page. In the card press **Scan again**, **Take a photo instead**, and choose the 1-C01 picture.

**Expect:** the card shows **Side corridor, west wall by the lift, floor 1** with the new time, and the map's **From** switches to that code without reloading the page.

### 6. Refused scans keep your place

With 1-C01 set, on any of the three pages:

1. **Scan again** → **Take a photo instead** → the other mall's G-C01 picture.

**Expect:** "This QR code belongs to another mall." The card still shows Side corridor, floor 1.

2. **Scan again** → **Take a photo instead** → the retired 1-C02 picture.

**Expect:** "This QR code is no longer in use. Scan another location sign." The card still shows Side corridor, floor 1.

3. **Scan again** → **Take a photo instead** → any picture without a QR code (a screenshot of the desktop, for example).

**Expect:** the window stays open and says "No QR code was found in the photo. Try again closer to the sign." Nothing was sent; the card is unchanged.

4. Stop the map service (Ctrl+C in its window). **Scan again** → **Take a photo instead** → the G-C01 picture.

**Expect:** "The map is not available right now. Please try again in a few minutes." The card still shows Side corridor, floor 1. Start the map service again (`php artisan serve --host=127.0.0.1 --port=8100`).

### 7. Scanning the sign with the phone's own camera app

1. Copy the address of `G-C01` from the map service's **QR codes** page and open it in the same browser (this is what a phone's camera app does with the printed sign).

**Expect:** the map page starting at Pillar P3, and the card now shows **Pillar P3 north row, south face, floor G**: opening a sign's address sets your place too.

### 8. Clear

1. Press **Clear** on the card.

**Expect:** "Your location is cleared.", the card says "Not set…", only **Set my location** is left. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map?to=unit:G-101>: the map has no start and the first step says "Start at your nearest checkpoint."

2. In Bangla: switch the language to বাংলা (header) and set the place again from the G-C01 picture.

**Expect:** the card reads **আপনার অবস্থান**, the place with "তলা G", and the buttons **আবার স্ক্যান করুন**, **মানচিত্রে দেখুন**, **মুছুন**.

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Visitor | A photo of the other mall's sign (step 6) | "This QR code belongs to another mall."; the place set before stays |
| Visitor | A photo of a retired sign (step 6) | "This QR code is no longer in use…"; the place stays |
| Visitor, in the browser console (F12) of a mall page | `fetch('/malls/niagara-city-mall/location', {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': JSON.parse(document.querySelector('[data-my-location-config]').textContent).csrf}, body: JSON.stringify({code: 'https://example.com/'})}).then(r => r.json()).then(console.log)` | `reason: "not_a_location_code"`, the message "This is not a Smart Mall location code…" and `data` = the place you had |
| Visitor, same console | the same with `body: JSON.stringify({code: '{"x": 12.5, "y": 3}'})` or `{code: 'node:G-N0001'}` | Refused the same way: coordinates and graph nodes from the browser are never accepted |
| Visitor, same console | the same without `X-CSRF-TOKEN` | `419`: refused, nothing changed |
| Visitor | A second private window (a new session) | The card says "Not set": the place belongs to the browser session that set it |
| Visitor | More than 20 scans within a minute | `429 Too Many Requests` until the minute is over |

A floor hidden on the visitor map (mall administration, **Map ads & signs**) refuses its signs with "That floor is currently unavailable on the visitor map…"; this needs a connected per-mall key and is checked by the automated test.

## If something looks wrong

- The card is missing on a page: run `npm run build` (the scanner is its own script, `resources/js/my-location.js`) and reload.
- Every scan says "The map is not available right now": the map service is not running on port 8100, or `MAP_SERVICE_URL` / `MAP_SERVICE_KEY` are wrong; run `php artisan config:clear` and `php artisan maps:service-check`.
- "This QR code is not known": the picture comes from an older map service database (before `migrate:fresh`); download the PNGs again.
- The camera picture is black in the window: another program holds the camera; use **Take a photo instead**.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
