# 63 Location-aware assistant: "near me" answers ranked by real walking distance

**Covers:** EPIC-13 with EPIC-05, Jira ISM-206, `app/Modules/ChatbotRag` (the "Near your location" section), `app/Modules/MapsNavigation` (`VisitorDistanceService`, the gateway's `distances`) and the separate app `map-service/` (`/api/v1/malls/{mall}/distances`)
**Automated tests:** `tests/Feature/Modules/ChatbotRag/Http/NearbyAssistantTest.php` (a general question never asks the map; nearest shops ranked by measured time with directions from the saved place; the nearest facility among every open one; a mixed question keeps its usual answer; the model gets the question without the location words; Bangla; unreachable and unmeasured places get no figure; hidden floors sent; no location asks for one and the question waits; only the latest answer waits; a place no longer on the map is cleared; the map service down or unreachable, asked once; nothing to measure, no section; the administrators' assistant never reads a visitor's place; the page hooks), `tests/Feature/Modules/ChatbotRag/Services/NearbyIntentTest.php` (general, relative and mixed questions in English and Bangla), `tests/js/assistant-nearby.test.mjs` (in a browser: **Set my location** opens the scanner, a new place asks the latest question again once, never an older one, never while a question is sending), `map-service/tests/Feature/DistanceApiTest.php` (every distance equals the route the routes endpoint gives, by time and distance, step-free on and off, with closures, a hidden floor and nodes that are not step-free; each place its own status; validation, keys, drafts, the API docs)
**Needs:** nothing else; this file is self-contained
**Time:** about 30 minutes

## What you are proving

A visitor asks the assistant something about where they are: "Which shops are nearest?", "Where is the nearest washroom?", "Where can I buy a phone charger near me?", or in Bangla "আমার কাছে কোন দোকান আছে?". The assistant answers as usual and adds a **Near your location** section: the places the answer found, ranked by the walking time the map service measures from the QR code the visitor set with **Set my location**. Each figure is the same route the map draws, through open walkways, lifts and escalators only. **Get directions** opens the map from that QR code to the place. A place the map cannot reach now says **Currently unreachable**; a place the map does not have says **Distance unavailable**. No figure is ever guessed, and no AI model is ever asked for one. Without a set location the assistant asks the visitor to scan a sign and then answers the same question again by itself. When the map service is down the answer still comes, without distances.

## Setup

1. PHP 8.3 or newer, Composer, Node, Chrome or Edge, and Blender 4.2 or newer at `C:\Program Files\Blender Foundation\Blender 5.3\blender.exe` (if missing: `winget install --id BlenderFoundation.Blender`).
2. In PowerShell, in the project folder, build the two-floor test mall with QR codes, three shop units (G-101 and G-201 on the ground floor, 1-105 on the first floor), a lift and an up escalator (the Blender pipeline's own test, about 15 seconds):

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
Remove-Item -Recurse -Force tools/blender/work/manual63 -ErrorAction SilentlyContinue
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep tools/blender/work/manual63
```

**Expect:** `66 passed, 0 failed`.

3. Map service, in the project folder (`migrate:fresh` **deletes the map service's own data**):

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { copy .env.example .env; php artisan key:generate }
php artisan migrate:fresh --seed --force
php artisan map:import ../tools/blender/work/manual63/package --name="Test mall" --mall=niagara-city-mall --publish
php artisan api-key:create "Smart Mall app" --ability=maps:read --origin=http://127.0.0.1:8000
cd ..
```

**Expect:** `Imported “Test mall” … (published)` and a key starting `ism_` (shown once).

4. Smart Mall app, in the project folder (`migrate:fresh` **deletes local data**): in `.env` set `MAP_SERVICE_URL=http://127.0.0.1:8100`, `MAP_SERVICE_KEY=<the ism_ key>` and `ASSISTANT_DRIVER=template`, then:

```powershell
php artisan config:clear
php -d memory_limit=1G artisan migrate:fresh --seed
npm install
npm run build
```

5. Start both, each in its own PowerShell window, and keep them open:
   - in `map-service`: `php artisan serve --host=127.0.0.1 --port=8100`
   - in the project folder: `php artisan serve` (<http://127.0.0.1:8000>)

6. Check the connection: `php artisan maps:service-check`. **Expect:** "Connected. Published maps:" with "Test mall".

Accounts: none for visitors (use a private browser window). Map service administrator: `admin@map.test`, password `password`, at <http://127.0.0.1:8100/login>.

### Create the data this file needs

1. Put three demo shops on the test map's units. In the project folder:

```powershell
php artisan tinker guide/TestByYourself/scripts/use-test-map-units.php
```

**Expect:** `Cafe Brew : unit G-101`, `Gadget Hub : unit G-201`, `Book Nook : unit 1-105`. The other 13 demo shops keep codes the test map does not have, so the map cannot measure them.

2. QR pictures: sign in at <http://127.0.0.1:8100/login> as `admin@map.test`, open <http://127.0.0.1:8100/admin/maps>, click **QR codes** on "Test mall", and on the rows `G-C01` ("Pillar P3 north row, south face", ground floor) and `1-C01` ("Side corridor, west wall by the lift", first floor) click **PNG** and keep the two files.

## Steps

The assistant page is <http://127.0.0.1:8000/malls/niagara-city-mall/assistant>. Type each question into **Your question** and press **Ask**. Distances are rounded to whole metres and minutes are rounded up.

### 1. Without a location the assistant asks for one, then answers by itself

1. In a new private window open the assistant page and ask `Which shops are nearest?`.

**Expect:** the answer "Set your location first: scan the QR code on the nearest location sign, and I will list the shops nearest to you." Above it a **Near your location** section: "Set your location to see which of these places are nearest to you. Scan the QR code on the nearest location sign.", a **Set my location** button and "Once your location is set, I will answer this question again." No distance and no **Get directions** anywhere.

2. In that section press **Set my location**.

**Expect:** the page scrolls to the **Your location** card and its scan window opens.

3. Click **Take a photo instead** and choose the G-C01 picture.

**Expect:** the card shows **Pillar P3 north row, south face, floor G**, and without you typing anything the page sends `Which shops are nearest?` again and reloads with the new answer: "Here are the shops nearest to you, measured along the mall's walkways." and a **Near your location** section headed "Walking distances from Pillar P3 north row, south face, floor G, set at <the time now>." listing, in this order:

| Shop | Detail | Distance |
|---|---|---|
| Gadget Hub | Ground Floor, unit G-201 | 19 m · about 1 min walk |
| Cafe Brew | Ground Floor, unit G-101 | 20 m · about 1 min walk |
| Book Nook | First Floor, unit 1-105 | 72 m · about 2 min walk |
| Busy Kids | Ground Floor, unit G-08 | Distance unavailable |
| Easy Bank Service Point | First Floor, unit F1-07 | Distance unavailable |

The first three have **Get directions**; the last two have none (their units are not on the test map, so nothing is shown for them rather than a guess).

### 2. Get directions agrees with the map

1. Click **Get directions** next to Book Nook.

**Expect:** the map page at an address ending `map?from=checkpoint%3A<slug>&to=unit%3A1-105`. The first step says "Start at Pillar P3 north row, south face.", the route takes **East Escalator Up** to the first floor, and the map's summary reads **2 min · 72 m**: the same figures as the assistant.

### 3. A facility the map does not have, and a mixed question

1. Back on the assistant page ask `Where is the nearest washroom?`.

**Expect:** the usual washroom answer from the facility directory, with its directions links, and a **Near your location** section listing the four washrooms (Washroom (East) and Washroom (West), on the Ground Floor and on the First Floor) each with **Distance unavailable** and no **Get directions**: the demo washrooms are not placed on the test map, so no figure is shown.

2. Ask `Where can I buy a phone charger near me?`.

**Expect:** the usual product answer with its offer cards (prices and availability unchanged), and above it **Near your location** with **Gadget Hub · Ground Floor, unit G-201 · 19 m · about 1 min walk** first and **Get directions**, then Phone Fix with **Distance unavailable**.

3. Ask `What does parking cost?`.

**Expect:** the parking answer with its source and **no** Near your location section: a question that is not about where you are never asks the map.

### 4. A new place re-ranks, and a closed lift makes shops unreachable

1. In the **Your location** card press **Scan again**, **Take a photo instead**, choose the 1-C01 picture. Then ask `Which shops are nearest to me?`.

**Expect:** "Walking distances from Side corridor, west wall by the lift, floor 1, …" and the order **Book Nook 21 m · about 1 min walk**, **Gadget Hub 37 m · about 2 min walk**, **Cafe Brew 46 m · about 2 min walk**, then Busy Kids and Easy Bank Service Point with **Distance unavailable**.

2. In a new tab open <http://127.0.0.1:8100/admin/maps>, click **Closures** on "Test mall", type `Central` in the search box and click **Close** on the row whose Start and End are `G-X-Central-Lift` and `1-X-Central-Lift`.

**Expect:** the lift is listed under **Closed now** (both directions).

3. Back on the assistant page ask `Which shops are nearest to me?` again.

**Expect:** **Book Nook 21 m · about 1 min walk** with **Get directions**, then **Cafe Brew** and **Gadget Hub** each with **Currently unreachable** and no link (the escalator only goes up, and the lift is closed), then the two shops with **Distance unavailable**.

4. On the Closures page click **Reopen** on the lift row.

### 5. Bangla

1. Switch the language to **বাংলা** with the switch in the page header, set the place again from the G-C01 picture if needed, and ask `আমার কাছে কোন দোকান আছে?`.

**Expect:** the answer "মলের হাঁটার পথ ধরে মাপা আপনার সবচেয়ে কাছের দোকানগুলো এখানে।" and the section **আপনার অবস্থানের কাছে** with the same order as step 1.3: Gadget Hub "19 মি · হেঁটে প্রায় 1 মিনিট", Cafe Brew "20 মি …", Book Nook "72 মি · হেঁটে প্রায় 2 মিনিট", then two shops with "দূরত্ব পাওয়া যায়নি". Measured places have **পথ দেখুন**.

2. Ask `নিকটতম টয়লেট কোথায়?`.

**Expect:** the washroom answer, and in **আপনার অবস্থানের কাছে** each washroom with "দূরত্ব পাওয়া যায়নি".

3. Switch back to **English**.

### 6. The map service is down

1. Stop the map service (Ctrl+C in its window). Ask `Which shops are nearest?`.

**Expect:** within a few seconds: "I cannot measure walking distances right now because the map is not answering. Please ask again in a moment." The section says "Distances are unavailable right now because the map is not answering." and lists shops with **Distance unavailable**, no minutes and no **Get directions**.

2. Ask `Where is the nearest washroom?`.

**Expect:** the washroom answer still comes in full; only the distances are missing.

3. Start the map service again (`php artisan serve --host=127.0.0.1 --port=8100` in `map-service`).

## Things that must be refused

| Account | Try | Expect |
|---|---|---|
| Visitor | A second private window (a new session), ask `Which shops are nearest?` | Asked to set a location: the place belongs to the browser session that set it |
| Visitor | After step 1, scroll to an older answer that waited for a location and set a new place | Only the latest answer is asked again, once |
| Visitor | `What were the sales of Cafe Brew near me?` | The usual refusal: business figures are for the mall's administrators; no section |
| Mall administrator `mall.admin@demo.test` (password `password`) at <http://127.0.0.1:8000/admin/malls/<MALL_ID>/assistant> (`MALL_ID` from `php artisan tinker guide/TestByYourself/scripts/show-links.php`) | Ask `Which shops are nearest?` | No Near your location section: the administrators' assistant never reads a visitor's place |
| Anyone, in PowerShell | `Invoke-RestMethod http://127.0.0.1:8100/api/v1/malls/niagara-city-mall/distances -Method Post -Body '{"from":"node:G-C01","to":["unit:G-101"]}' -ContentType application/json` (no key) | `401`: the distances API needs a key with `maps:read` |
| Anyone, in PowerShell | `$body = @{from = 'node:G-C01'; to = @(1..51 \| ForEach-Object { 'unit:G-101' })} \| ConvertTo-Json`, then `Invoke-RestMethod http://127.0.0.1:8100/api/v1/malls/niagara-city-mall/distances -Method Post -Body $body -ContentType application/json -Headers @{Authorization = "Bearer <the ism_ key>"; Accept = 'application/json'}` | `422` with an error on `to`: at most 50 places per call |

## If something looks wrong

- Every shop says **Distance unavailable** although the map service is running: run `php artisan tinker guide/TestByYourself/scripts/use-test-map-units.php` again (a new `migrate:fresh --seed` puts the demo unit codes back).
- The section is missing on a "near me" question: the answer found no shop or facility to measure (for example `What does parking cost near me?`), which is correct; or the question used words the assistant does not read as location words (see `NearbyIntentTest.php`).
- The question is not asked again after scanning: run `npm run build` (the page script is `resources/js/assistant-nearby.js`) and reload.
- `Memory exhausted` while seeding: use `php -d memory_limit=1G artisan migrate:fresh --seed` as in Setup.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____
