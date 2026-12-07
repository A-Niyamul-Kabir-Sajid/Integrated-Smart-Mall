# 49 Map service: hide and opening hours of signs, advertisements, doors and facilities

**Covers:** EPIC-15 / EPIC-11, the separate app `map-service/` (3D editor, API v1, the embedded map)
**Automated tests:** `map-service/tests/Feature/AvailabilityTest.php` (schedule types, wrong schedules refused, the mall's time zone, hours past midnight, one time, hours in words), `map-service/tests/Feature/VisibilityTest.php` (hidden and closed signs leave the visitors' list, `all=1`, wrong settings refused by field, the editor saves them, hidden doors and facilities are no destination and leave `places`, show as closed keeps them, only doors, facilities and points take settings, the embedded map, rebuilds and new map versions, the time zone per mall), `map-service/tests/js/schedule.test.mjs`, `map-service/tests/js/annotations.test.mjs` and `map-service/tests/js/graph-tools.test.mjs` (the editor's copy of the rules and its hover cards)
**Needs:** nothing else; this file is self-contained
**Time:** about 35 minutes

## What you are proving

A map administrator decides when visitors see each shop sign, advertisement, shop door, facility (prayer room, toilet, …) and added point:

- **Hide** takes it away at once, whatever its hours;
- **Shown** gives its hours: **Always on**, **One time** (start → end), **Every day**, **Weekly** (chosen days, same hours) or **Per day of the week** (own hours per day); a closing time before the opening time runs past midnight;
- **Outside its hours** is a separate choice: **Hide it**, or **Show it as closed** (still seen, marked closed, still reachable);
- hours are read in the mall's time zone, set once per mall on the Maps page.

Visitors, apps and routes follow it: what is hidden (or closed and hidden when closed) is left out of the sign list, the places and the embedded map, and routes to it are refused with `reason: closed`. The 3D editor's title goes back to the maps list and its back arrow to the page before.

## Setup

1. Install PHP 8.3 or newer, Composer, Blender 4.2 or newer, and Chrome or Edge with WebGL.
2. In PowerShell at the repository root, build the two-floor synthetic mall from the tracked Blender test, prepare the map service on a throw-away database with two API keys, and start it on port 8100:

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
$work = "tools/blender/work/check49-$([guid]::NewGuid())"
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep $work
if ($LASTEXITCODE -ne 0) { throw "Blender package check failed" }
$package = (Resolve-Path "$work/package").Path
cd map-service
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = (New-TemporaryFile).FullName
php artisan migrate --seed --no-interaction
php artisan map:import $package --name="Hours mall" --mall=niagara-city-mall --publish
php artisan api-key:create "Hours reader" --ability=maps:read --origin=http://127.0.0.1:8000
php artisan api-key:create "Hours writer" --ability=maps:read --ability=annotations:write
php artisan serve --host=127.0.0.1 --port=8100 --no-reload
```

Each `api-key:create` prints a key starting with `ism_`, shown once. Keep this window open. In a **second** PowerShell window, keep the keys at hand (paste your own):

```powershell
$reader = "ism_...the Hours reader key..."
$writer = "ism_...the Hours writer key..."
$h = @{ Authorization = "Bearer $reader" }
```

Account (map service): `admin@map.test`, password `password`, at <http://127.0.0.1:8100/login>.

### Create the data this file needs

Sign in at <http://127.0.0.1:8100/login>, open <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on "Hours mall", copy the map id after `map=` in the address bar and open `http://127.0.0.1:8100/admin/maps/<map id>/end-points` (the **Points and paths** page; the Maps page no longer links it) and, in **Add a point**, add two points on floor `G` (each time **Add point**; each answers "… added. Its key is …"):

| What is it | Name | Other fields | x | y |
|---|---|---|---|---|
| Shop entrance | `Phone Fix door` | Shop unit code `G-07`, tick **Main door** | `7.0` | `11.3` |
| Facility | `Prayer room` | Facility type **Prayer room** | `9.3` | `9.0` |

In the steps, "today" is today's weekday **in Dhaka** (the default time zone, UTC+6), and "another day" is any weekday that is not today.

## Steps

### 1. Back to the maps list from the editor

1. At <http://127.0.0.1:8100/admin/maps> click **Open 3D editor** on "Hours mall". **Expect:** at the top left of the panel a back arrow (**‹**) and, beside it, the blue pin and the title **ISM Map Viewer**. The old text link "← Back to maps" is gone.
2. Hover the title. **Expect:** it turns blue and the tooltip says "Back to the maps list". Click it. **Expect:** <http://127.0.0.1:8100/admin/maps>.
3. Open the editor again from the Maps page and click **‹**. **Expect:** back on <http://127.0.0.1:8100/admin/maps> (the page you came from).
4. Paste the editor's address (from step 1) into a **new tab** and click **‹** there. **Expect:** <http://127.0.0.1:8100/admin/maps> (with no page before, the arrow goes to the maps list).
5. Open <http://127.0.0.1:8100/viewer/index.html> (no map). **Expect:** no back arrow, and the title is plain text, not a link.

### 2. The mall's time zone

1. At <http://127.0.0.1:8100/admin/maps>, click **Edit** on "Hours mall" and find the **Time zone** box whose placeholder says **Asia/Dhaka (default)**.
2. Type `Mars/Olympus` and click **Save changes**. **Must be refused:** an error beside **Time zone**; nothing changes.
3. Type `Europe/London` (the box suggests names as you type) and click **Save changes**. **Expect:** "Saved settings for “Hours mall”: time zone Europe/London."
4. Open **Edit** on "Hours mall", clear **Time zone**, and click **Save changes**. **Expect:** "Saved settings for “Hours mall”: time zone Asia/Dhaka (default)." Leave it empty for the rest of this file.

### 3. An advertisement's hours, hide and "show as closed"

1. Open the 3D editor of "Hours mall", click **＋ Advertisement** and click a wall on the ground floor. **Expect:** the **Selected** panel opens with a section **Visitors see it**: an unticked box **Hide this advertisement from visitors**, **Shown: Always on**, **Outside its hours** (greyed while always on) and the line "Open now · always on (times in Asia/Dhaka)".
2. Set **Text** to `Weekend sale`.
3. **Shown → Every day**. **Expect:** **Opens 10:00** and **Closes 22:00**. Set Opens to the current Dhaka hour minus one and Closes to the current hour plus one (for example 13:00 and 15:00 at 14:10). **Expect:** "Open now · Every day 13:00–15:00".
4. Set Closes equal to Opens. **Must be refused:** red text "The opening and closing times must differ (use Always on for all day)."; the line above still shows the last valid hours. Put Closes back.
5. **Shown → Weekly**. **Expect:** seven day boxes (Fri and Sat ticked) and Opens / Closes. Untick every day. **Must be refused:** "Choose at least one day of the week." Tick only **another day** (not today). **Expect:** "Closed now · hidden from visitors · <day> 10:00–22:00", the sign turns faint in 3D, and its row in **Signs and advertisements** reads "… · closed, hidden now" and is greyed.
6. **Outside its hours → Show it as closed**. **Expect:** "Closed now · shown as closed · …" and the row reads "… · closed now".
7. **Shown → Per day of the week**. **Expect:** one row per day (Sun … Sat), each with a tick and its own Opens and Closes. Untick all but today; give today 00:00–23:59. **Expect:** "Open now · <today> 00:00–23:59"; the sign is solid again.
8. **Shown → One time (start → end)**. **Expect:** **Starts** now and **Ends** in a week. Set Ends before Starts. **Must be refused:** "The end must be after the start." Put Ends back after Starts.
9. Set **Starts** to tomorrow. **Expect:** "Closed now · shown as closed · <tomorrow> … – …". Set Starts back to before now.
10. Tick **Hide this advertisement from visitors**. **Expect:** "Hidden from visitors"; the row reads "… · hidden"; hovering the sign in 3D shows "Visitors: Hidden from visitors".
11. Wait for "Saved … item(s) at …" (top left), reload the page (F5) and click the sign. **Expect:** every setting is still there.

### 4. What apps see of signs

1. In the second PowerShell window, list the signs as a visitor's app sees them:

```powershell
$map = (Invoke-RestMethod -Headers $h http://127.0.0.1:8100/api/v1/malls/niagara-city-mall).data.id
(Invoke-RestMethod -Headers $h "http://127.0.0.1:8100/api/v1/maps/$map/annotations").data | Select-Object text, hidden
(Invoke-RestMethod -Headers $h "http://127.0.0.1:8100/api/v1/maps/$map/annotations?all=1").data | Select-Object text, hidden, when_closed, @{n='state';e={$_.availability.state}}
```

**Expect:** the first list has no `Weekend sale`; the second has it with `hidden True`, `when_closed show_closed`, `state hidden`.
2. In the editor untick **Hide**, set **Shown → Weekly** with only **another day**, **Outside its hours → Hide it**, wait for "Saved … item(s)", and run the first list again. **Expect:** still no `Weekend sale` (closed and hidden when closed). Switch to **Show it as closed**, wait for "Saved … item(s)": it is listed now, with `availability.state` `closed`.
3. Write a sign with a wrong schedule through the API:

```powershell
$body = @{ kind = "advertisement"; floor_code = "G"; text = "Bad hours"; subtitle = ""; background = "#1f2a44"; color = "#ffffff"; image = $null; width_m = 1; lift_m = 0; mount = "wall"; position = @{ x = 5; y = 11; z = 1.5 }; yaw_deg = 0; schedule = @{ type = "daily"; opens = "22:00" } } | ConvertTo-Json -Depth 4
try { Invoke-RestMethod -Method Post -Headers @{ Authorization = "Bearer $writer" } -ContentType "application/json" -Body $body "http://127.0.0.1:8100/api/v1/maps/$map/annotations" } catch { $_.ErrorDetails.Message }
```

**Must be refused:** 422 with `errors.schedule` "Give the closing time as HH:MM, such as 09:30."; no "Bad hours" sign appears.

### 5. A facility: show as closed, then hide when closed

1. In the editor click the **Prayer room** node on the ground floor (or **Details** on its row in **Map points and edits**). **Expect:** in its panel a field **Visitors see it** with **Hide this facility from visitors**, **Shown**, **Outside its hours**, the line "Open now · always on (times in Asia/Dhaka)" and a **Save visibility** button, greyed until you change something.
2. **Shown → Weekly**, tick only **another day**, **Outside its hours → Show it as closed**, click **Save visibility**. **Expect:** the message "Prayer room: Closed now · shown as closed · <day> 10:00–22:00." and, on hover over the node, "Visitors: Closed now · shown as closed · …".
3. In PowerShell:

```powershell
(Invoke-RestMethod -Headers $h http://127.0.0.1:8100/api/v1/malls/niagara-city-mall).data.places.facilities | Where-Object name -eq "Prayer room"
Invoke-RestMethod -Headers $h "http://127.0.0.1:8100/api/v1/malls/niagara-city-mall/routes?from=node:G-N0001&to=facility:Prayer%20room" | Select-Object -ExpandProperty data | Select-Object total
```

**Expect:** the facility is listed with `open_now False`, and a route is found (shown as closed is still reachable).
4. Back in the editor, **Outside its hours → Hide it**, **Save visibility**, and run both commands again. **Expect:** the Prayer room is no longer in `facilities`. **Must be refused:** the route answers 422 with `reason` `closed` and "Prayer room is closed or hidden now." (the place's name, never its raw id) (in PowerShell wrap it in `try { … } catch { $_.ErrorDetails.Message }`).
5. Tick **today** as well and **Save visibility**. **Expect:** "Open now · …", and the route works again.
6. Set **Shown → Always on**, untick everything else and **Save visibility**. **Expect:** "Open now · always on".

### 6. A shop door: hidden, so no route ends there

1. Click the **Phone Fix door** node (unit G-07). Tick **Hide this door from visitors** and click **Save visibility**. **Expect:** "Phone Fix door: Hidden from visitors."
2. In PowerShell:

```powershell
(Invoke-RestMethod -Headers $h http://127.0.0.1:8100/api/v1/malls/niagara-city-mall).data.places.units | Select-Object unit_code, open_now
try { Invoke-RestMethod -Headers $h "http://127.0.0.1:8100/api/v1/malls/niagara-city-mall/routes?from=node:G-N0001&to=unit:G-07" } catch { $_.ErrorDetails.Message }
```

**Expect:** `G-07` is not among the units. **Must be refused:** the route answers `reason` `closed`.
3. A route **from** the hidden door still works (visitors standing there can leave): open the door's panel, copy its `node:` address from **Apps route here with**, and ask for `from=<that address>&to=node:G-N0001`. **Expect:** a route.
4. Click a junction node such as **G-N0001**. **Must be refused:** its panel has no **Visitors see it** field (only doors, facilities and points take it).

### 7. The visitor's embedded map

1. Set the **Prayer room** to **Weekly**, only **another day**, **Show it as closed**, and **Save visibility**; keep the **Phone Fix door** hidden.
2. In PowerShell open the embedded map:

```powershell
$link = Invoke-RestMethod -Method Post -Headers $h -ContentType "application/json" -Body '{"mall_ref":"niagara-city-mall"}' http://127.0.0.1:8100/api/v1/embed-links
Start-Process $link.data.url
```

**Expect:** in **Where to?** and the directory the Prayer room reads "Prayer room (G) · Closed"; on the floor plan its label is grey and italic, "Prayer room · Closed". **G-07 / Phone Fix door** is not offered and has no label.
3. Choose the Prayer room as destination and **Show route**. **Expect:** a route (shown as closed is reachable).

### 8. Settings stay through a rebuild

1. Stop the server window (Ctrl+C), run `php artisan map:rebuild-graph`, and start it again with `php artisan serve --host=127.0.0.1 --port=8100 --no-reload`.
2. Open the editor again and click the Phone Fix door and the Prayer room. **Expect:** both still have their settings (hidden; weekly shown as closed), and the advertisement from section 3 keeps its own.

## Clean up

Close the server window. The database was a temporary file; delete `tools/blender/work/check49-*` if you like.

## Done when

- [ ] The editor's title goes to the maps list and the back arrow to the page before (section 1).
- [ ] The time zone is set per mall, refuses unknown names and falls back to Asia/Dhaka (section 2).
- [ ] All five schedule types, Hide, and the separate Outside its hours choice work for an advertisement, with wrong hours refused (section 3).
- [ ] Apps see only what visitors see; `all=1` lists everything; a wrong schedule is refused by field (section 4).
- [ ] A facility shown as closed stays reachable; hidden when closed it is no destination (section 5).
- [ ] A hidden door leaves `places` and routes to it are refused, routes from it still work; junctions take no settings (section 6).
- [ ] The embedded map marks closed places and leaves hidden ones out (section 7).
- [ ] Settings survive a rebuild (section 8).
