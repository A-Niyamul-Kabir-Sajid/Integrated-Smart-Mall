# 45 Map editor: points, QR codes, paths and the navigation graph

**Covers:** EPIC-11 / EPIC-05, Jira ISM-114 and ISM-115, the separate app `map-service/` and the Smart Mall app's Map page (decisions D-022 and D-025)
**Automated tests:** `map-service/tests/Feature/MapEditTest.php`, `map-service/tests/js/annotations.test.mjs` (the shop sign a new shop entrance can bring), `map-service/tests/Feature/GraphEditTest.php` (16), `map-service/tests/Feature/NodeNameTest.php` (7), `map-service/tests/Feature/AdminTest.php` (the Maps page counts and publish warning), `map-service/tests/js/graph-tools.test.mjs` (7: picking, labels, walkways, counts), `tests/Feature/Modules/MapsNavigation/MallMapPageTest.php` (`point:` destination)
**Needs:** nothing else; this file is self-contained
**Time:** about 60 minutes

## What you are proving

A map administrator adds what the scan missed and corrects the navigation graph, on the "Points and paths" page and in the 3D editor:

- points of four kinds (node, shop entrance, facility, QR code), each with a unique key and a height above the floor (1.5 m, QR codes 1.4 m, changeable);
- walkways drawn as paths, whose corners join nodes and path ends, and paths merged at their ends;
- changes to the graph itself: move or remove a node, connect two nodes, make a walkway one way or not step-free, remove it, and edit or undo any change;
- node names: every node shows its name in 3D, a click on any node, walkway or point opens its details (what it is, its walkways, the places apps route to it with), and any node can be renamed there or on the page.

Visitors in the Smart Mall app are routed to the new places, and every edit survives a rebuild and a new map version.

## Setup

1. PHP 8.3 or newer, Composer, Node, Chrome or Edge (WebGL), and Blender 4.2 or newer at `C:\Program Files\Blender Foundation\Blender 5.3\blender.exe` (if missing: `winget install --id BlenderFoundation.Blender`).
2. In PowerShell, in the project folder, build the two-floor test mall (the Blender pipeline's own test, about 15 seconds):

```powershell
$blender = "C:\Program Files\Blender Foundation\Blender 5.3\blender.exe"
Remove-Item -Recurse -Force tools/blender/work/manual45 -ErrorAction SilentlyContinue
& $blender -b --factory-startup --python-exit-code 1 -P tests/Blender/test_ism_map.py -- --keep tools/blender/work/manual45
```

**Expect:** `66 passed, 0 failed`.

3. Map service (`migrate:fresh` **deletes the map service's own data**):

```powershell
cd map-service
composer install
if (-not (Test-Path .env)) { copy .env.example .env; php artisan key:generate }
php artisan migrate:fresh --seed --force
php artisan map:import ../tools/blender/work/manual45/package --name="Test mall" --mall=niagara-city-mall --publish
php artisan api-key:create "Smart Mall app" --ability=maps:read --origin=http://127.0.0.1:8000
cd ..
```

4. Smart Mall app (`migrate:fresh` **deletes local data**): in `.env` set `MAP_SERVICE_URL=http://127.0.0.1:8100` and `MAP_SERVICE_KEY=<the ism_ key>`, then `php artisan config:clear`, `php artisan migrate:fresh --seed`, `npm run build`.
5. Start both, each in its own window: in `map-service` `php artisan serve --host=127.0.0.1 --port=8100`; in the project folder `php artisan serve`.

Account (map service): `admin@map.test`, password `password`, at <http://127.0.0.1:8100/login>. Visitors in the Smart Mall app need no account.

The ground floor of the test mall has a long corridor along y ≈ 11 with nodes `G-N0001` (3.2, 11.1) … `G-N0016` (57.8, 11.1), the QR code `G-C01` at `G-N0006` (26.1, 11.5), a side corridor north from `G-N0007` (30.1, 12.0) to the lift, and the shops `G-101` (west) and `G-201` (east).

## Steps

As the signed-in map administrator, open <http://127.0.0.1:8100/admin/maps> and choose **Open 3D editor** on Test mall. Expect the tools on the left (**Map and tools**) and the **Inspector** on the right, both open, with the map between them. Drag the line between a panel and the map, or focus it and use the arrow keys. Press the button at the top left ("Hide map and tools") and the one at the top right ("Hide selection and mall content"): the map should fill the viewer. Press both again and verify the last sizes and the current form return. On a phone (390 px wide) the two panels are the **Tools** and **Inspector** drawers above the bottom bar, one open at a time. Click **Map now** twice to hide and restore its counts. Collapsing a section must preserve the current edits. Automated coverage is in `map-service/tests/js/editor-layout.test.mjs`.

**Delete from the node inspector.** As the signed-in map administrator at <http://127.0.0.1:8100/admin/maps>, open Test mall's 3D editor. Add a point named “Inspector check” near a walkway on floor G. Click its graph node and expect **Edit point** and **Delete point**. Open **Edit point** to change its fields or move it. Choose **Delete point**, cancel the confirmation, and verify the point remains. Choose **Delete point** again and confirm. Its marker, node, and list entry should disappear without a page reload. Repeat with an editor-added facility and expect **Edit facility** and **Delete facility**. An imported facility must not offer **Delete facility**. Automatic coverage: `map-service/tests/Feature/NodeNameTest.php`.

**Live marker height.** As the map administrator from Setup, open <http://127.0.0.1:8100/admin/maps>, choose **Open 3D editor** on Test mall, choose **3D**, then **Point**, and click the ground floor. Name the point “Height check”. Drag **Marker height** to **2.20 m above the floor**. The preview head should rise and its stem lengthen immediately. Move the point to another spot and confirm the height remains 2.20 m. Cancel and confirm no point was added. Repeat, save, reopen the point, and check 2.20 m. Use the arrow keys on the slider to adjust by 0.01 m. Negative heights must be unavailable. Automatic coverage: `map-service/tests/js/editor-layout.test.mjs` and `map-service/tests/Feature/MapEditTest.php`.

### 1. Points on the page, with keys and heights

1. Sign in at <http://127.0.0.1:8100/login>, open <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on "Test mall", copy the map id after `map=` in the address bar and open `http://127.0.0.1:8100/admin/maps/<map id>/end-points` (the **Points and paths** page; the Maps page no longer links it).
2. **Add a point**: What is it `Node`, Name `Kiosk`, Floor `G`, x `20`, y `16`, leave Height `1.5`, **Add point**.

**Expect:** "Node “Kiosk” added. Its key is <10 letters and digits>." The Points table shows the key in a dashed box with **Copy**, `point:<key>`, "open in the Smart Mall app", "floor G · x 20.00 · y 16.00 · 1.50 m high", **on the map** 4.9 m from the walkway.

3. Add a **Shop entrance**: Name `Phone Fix door`, unit `G-07`, tick **Main door**, x `40`, y `15.5`. **Expect:** on the map, 3.1 m from the walkway; "unit G-07 · main door".
4. Add a **QR code**: Name `Pillar P5 north row, south face`, QR code `G-C10`, x `38`, y `18.7`, Facing `270`; the Height field changes to **1.4** by itself. **Add point**.

**Expect:** the row shows "facing 270°", "1.40 m high" and "QR address http://127.0.0.1:8000/malls/niagara-city-mall/map/qr/<slug>". On <http://127.0.0.1:8100/admin/maps>, **QR codes** on "Test mall" lists `G-C10` as active.

5. Add a **Facility**: Name `Washroom East`, type `Toilet`, x `50`, y `19`. **Expect:** "not connected — no walkway within 6 m: draw a path to it" (the next step joins it).
6. Open the QR address of `G-C10` from step 4 in the browser, choose To **Phone Fix door** (unit G-07) and click **Show route**. The QR code and the door both join the same stretch of corridor, about 2 m apart.

**Expect:** a short route straight along the corridor from "You are here" to the door: the steps never say **Turn around**, and the orange line does not run past the door to a corner of the corridor and come back. The automatic check is `test_points_on_one_walkway_reach_each_other_along_it_and_its_closure_still_stops_them` in `map-service/tests/Feature/MapEditTest.php`.

### 2. Edit a point

1. In the Kiosk row open **Edit**, set Height `2.2`, x `21`, **Save point**.

**Expect:** "Node “Kiosk” (<same key>) saved."; "x 21.00 · … · 2.20 m high". The key did not change.

2. Open **Edit** on `Phone Fix door`, untick **Main door**, save; then add another shop entrance for `G-07` with **Main door** ticked at x `41`, y `15.5`.

**Expect:** both saved. Trying to tick **Main door** again on the first one says "Unit G-07 already has a main door on this map".

### 3. Paths: draw, snap, edit, merge

1. **Add a path** on floor G with corners `53.1, 10.8` and `52, 18` and `50, 19`, Name `To the washroom`.

**Expect:** "Path <key> added: … m with 3 corners." The path row says **joined to the map** (its first corner is node `G-N0015`), and `Washroom East` now says **on the map** (joined by a path).

2. **Add a path** with corners `50, 19` and `46, 19` (it starts at the end of the first one).
3. Open **Edit** on `To the washroom`, choose the second path under "Merge with the path that meets this one at an end", **Merge into <key>**.

**Expect:** "Path <second key> merged into <first key>: … m with 4 corners."; one path left.

4. Open **Edit** on it, untick **Step-free**, **Save path**. **Expect:** "not step-free" in its row.
5. A point made before its path. **Add a point**: What is it `Node`, Name `Late join`, Floor `G`, x `44`, y `26`, **Add point**.

**Expect:** "It is not joined to a walkway yet: draw a path to it." and the row says **not connected** (the merged path ends at 46, 19, more than 6 m away). Now **Add a path** on floor G with corners `46, 19` and `46, 24`. **Expect:** the path is added, and the `Late join` row now says **on the map** 2.8 m from the walkway, without editing the point. (Before 2026-12-09 it stayed "not connected".) Open the Smart Mall app's map at <http://127.0.0.1:8000/malls/niagara-city-mall/map>, search `Late join` and **Show route**: the route ends at it.

6. A point that a path joins to the walkways keeps no extra link of its own. **Add a point**: Node, Name `Path reached`, Floor `G`, x `20`, y `14`. **Expect:** **on the map** about 2.9 m from the walkway. Now **Add a path** with corners `21, 16` (the `Kiosk` point) and `20, 14`.

**Expect:** `Kiosk` (made earlier) still says **on the map** 4.9 m from the walkway, and `Path reached` now says **on the map** "joined by a path" with no distance. In the 3D editor (**Open 3D editor** on Test mall) its short link line to the corridor is gone, and the new path runs from `Kiosk` to it. A route to `Path reached` in the Smart Mall app goes through `Kiosk`. Delete that path (**Delete** in its row) and confirm: `Path reached` says **on the map** about 2.9 m from the walkway again, and a route still reaches it.

Refused: a path that joins only two points to each other never leaves both without a link to the corridor (the earlier one keeps its own), and a point more than 6 m from every walkway stays **not connected**. Automatic coverage: `map-service/tests/Feature/MapEditTest.php` (`test_a_point_made_before_a_path_joins_that_path_when_it_is_drawn`, `test_a_point_that_a_path_reaches_loses_its_own_link_to_another_walkway`, `test_a_path_between_two_points_only_keeps_them_joined_to_the_walkways`, `test_a_graph_change_on_a_points_link_still_applies_after_a_rebuild`).

### 4. The navigation graph

1. On the page, under **Navigation graph**: Change `Remove a walkway`, From `G-N0006`, To `G-N0007`, **Apply change**.

**Expect:** "Remove the walkway G-N0006 – G-N0007 — done." and the change listed with its key and **Undo**.

2. Open <http://127.0.0.1:8000/malls/niagara-city-mall/map?from=node:G-N0006&to=unit:G-201>.

**Expect:** the map says there is no open route (the corridor east of the QR code is cut off and the escalator only goes up).

3. Click **Undo** on that change, reload the Smart Mall link. **Expect:** a route east along the corridor to G-201.
4. Change `Connect two nodes`, From `G-N0004`, To `G-N0013`, **Apply change**. **Expect:** "Connect G-N0004 and G-N0013 — done."
5. Change `Change a walkway`, From `G-N0010`, To `G-N0011`, Direction `One way, from → to`, **Apply change**. **Expect:** "Change the walkway G-N0010 – G-N0011: one way G-N0010 → G-N0011".
6. In the list of changes, open **Edit** on that walkway change: the form shows From `G-N0010`, To `G-N0011` and Direction `One way, from → to`. Set Direction `One way, to → from`, **Save change**.

**Expect:** "Change the walkway G-N0010 – G-N0011: one way G-N0011 → G-N0010 — saved." The change keeps its key and its place in the list.

7. Open **Edit** on `Connect G-N0004 and G-N0013`, set To node `G-N0012`, **Save change**. **Expect:** "Connect G-N0004 and G-N0012 — saved."
8. Change `Remove a node`, Node `E-G-201`. **Expect:** refused: "Node E-G-201 is a shop entrance; remove that first."

### 5. The same in the 3D editor

1. On <http://127.0.0.1:8100/admin/maps> click **Open 3D editor**, then **Top**.

**Expect:** the graph drawn as it is now: orange walkways with a dark outline, dashed pale yellow for the path that is not step-free, a dashed line with an arrow for the one-way walkway, pink-violet pins for nodes, green for doors, yellow for facilities and light blue squares for QR codes. Pins are labelled with their name and, below it, their kind and key; doors, facilities, QR codes and lifts with their own names. The box at the top left is titled **Map now** and counts walkways, QR codes, **added points** and **drawn paths** as they are now (the last two count only what was added by hand, never the imported nodes and doors).

2. Click **✎ Graph**, click an orange dot in the corridor. **Expect:** a **Node** panel with the node's name (or "No name yet"), "G-N00… · junction · floor G", What it is, Where, a Name box, its Walkways, "Apps route here with" and **Move**, **Connect to…**, **Remove node**. For a door, facility, QR or lift node the panel says what stands on it and the button reads **Remove anyway…**.
3. Click **Move (click the new place)** and click half a metre away. **Expect:** "Node … moved." and the change in **Graph changes** with **Edit** and **Undo**.
4. In **Graph changes**, click **Edit** on that move.

**Expect:** a form "Edit change <key> · Move node …" with Node (and a **Pick** button), New x, New y, **Save change**, **Pick the new place (click the floor)** and **Cancel**; the node is ringed in white.

5. Click **Pick the new place (click the floor)**, click the floor a little further on. **Expect:** New x and New y change and "click Save change to keep it". Click **Save change**. **Expect:** "Change <same key> saved: Move node … to x …, y …." and the dot at the new place.
6. Click **Edit** on the same change again, type `NOPE-1` in Node, **Save change**. **Expect:** red "Node NOPE-1 is not on this map."; **Cancel**: the change is as it was.
7. Click **✎ Graph** and click an orange line. **Expect:** "Walkway A – B · … m" with Step-free, Direction and **Remove walkway**.
8. Click **＋ Point**, click the floor; choose `Facility`, type `Prayer room`, Name `Prayer room G`; the Marker height shows **1.5**; **Save point**. **Expect:** the key shown in large pink-violet letters and a yellow pin at 1.5 m.
9. Click **＋ QR code** and click a pillar face. **Expect:** the form says "facing …°" and Height **1.4**; enter code `G-C11` and a label, **Save QR code**: the key and the QR address are shown.
10. Click **＋ Path**, click once on the end of the washroom path (the dot turns **white**: "last corner joins the end of path …"), click two more corners, **Finish path**.
11. In **Points**, click **Edit** on `Kiosk`, then **Move (click the floor)**, click a new place, **Save changes**. **Expect:** the pin moves; the key stays.
12. Click **＋ Shop sign** and click a wall. **Expect:** the **Selected** panel opens at once with the Text box selected and the sign listed under "Signs and advertisements"; type `Phone Fix`: the sign shows it.
13. Look at the **Map points and edits** panel. **Expect:** a search box, the buttons **All** (highlighted), **Recently edited** and **Previously edited**, and the lists **Points**, **Drawn paths** and **Graph changes**. Under **All**, Points lists the added points (`Kiosk`, `Prayer room G`, the QR code) and then every node of the map, for example `E-G-101` "Shop entrance of unit G-101 (main door) · Unit G-101 main door · floor G · from the scan" with **Details** and **Copy**; the count equals the added points plus the nodes that are not an added point.
14. Click **Details** on `E-G-101`. **Expect:** the camera flies to the door and the **Node** form opens at the top of the **Inspector** under **Selected** and the row gets an outline. Click **Edit** on an added point, a drawn path or a graph change: its form opens there too and that row is outlined. Click a dot on the map instead: the same form opens there; if the **Inspector** is hidden it stays hidden and its button shows a dot. **Close**: the outline goes. Click **Copy** on it and paste somewhere: `node:E-G-101`.
15. Click **Recently edited**. **Expect:** only what you added or changed in steps 1–11: the added points, the drawn path, the graph changes, the node you moved in step 3 and any node you named, newest edit first. `E-G-101` is not listed (nobody edited it). Click **Previously edited**: "Nothing edited before the last 24 hours." in each list (unless the map has older edits).
16. Click **All** and type `prayer` in the search box. **Expect:** Points shows only `Prayer room G` (and any node named with "prayer"), with the count "(1 of N)"; Drawn paths and Graph changes say "Nothing matches “prayer”.". Type `PRAYER   room g`: the same result (case and extra spaces are ignored, every word must match). Type `unit:G-101`: the door `E-G-101` is listed. Type the key of the move from step 3: only that graph change is listed. Type `escalator`: lists without a match say "Nothing matches “escalator”." Clear the box: everything comes back and the counts lose "of".
17. With the box empty, click **Previously edited**, then **All**. **Expect:** only one button is highlighted at a time and the 3D map does not change; the filter only hides rows in the lists.
18. Press Esc, click **＋ Point** and click the floor of the corridor in front of shop `G-201` (east end, near `G-N0016`). Choose **Shop entrance**, Name `Sign check door`, leave the shop **Unassigned** (this test mall has no shops attached).

**Expect:** under **Main door** a box **Also create a shop sign**, unticked, and no height field. Tick it: **Sign height above door (m)** appears with `2.4`, and a green board floats over the preview pin at that height. Type `3`: the board rises. Choose **Facility**: the box, the field and the board go; choose **Shop entrance** again: they come back.

19. With the box ticked and `3` in the height, click **Save point**.

**Expect:** the new key is shown, and a shop sign reading "Sign check door" hangs over the door 3 m above the floor. It is listed under "Signs and advertisements", and the save status ends in "Saved". Reload the page: the door and the sign are both still there.

20. Click the sign and raise it in the **Selected** panel; wait for "Saved". **Expect:** the sign moves up; the door's green pin and its key stay where they were, and a route to the door is unchanged. Then open **Edit** on `Sign check door` in **Points**. **Expect:** the form has the **Also create a shop sign** box, unticked, and under it the grey note "A shop sign already hangs at this door: “Sign check door”. Ticking the box adds another." **Cancel**: nothing changes and no second sign appears.

   Now add a sign to a door that was saved without one. Click **＋ Point**, click the corridor floor a few metres from `Sign check door`, choose **Shop entrance**, Name `Later sign door`, leave **Also create a shop sign** unticked and click **Save point**. **Expect:** the door is saved and no sign appears. In **Points** click **Edit** on `Later sign door`. **Expect:** the **Also create a shop sign** box, unticked, and **no** grey note (no sign hangs there yet). Choose **Node (a place to go)**: the box goes; choose **Shop entrance** again: it comes back. Tick it, type `2.8` in **Sign height above door (m)** (a green board floats over the pin at that height) and click **Save changes**. **Expect:** the door keeps its key and place, a shop sign reading "Later sign door" hangs over it 2.8 m above the floor, it is listed under "Signs and advertisements", and the save status ends in "Saved". Reload the page: the door and the new sign are both there. Open **Edit** on `Later sign door` again. **Expect:** the grey note now names “Later sign door”. **Cancel**.

   Refused: saving the edit with the box **unticked** never adds a sign, and a door edited into a **Node** or **Facility** never gets one, even if the box was ticked before the kind was changed.

21. In **Points**, click **Edit** on the QR code `G-C11` from step 9, then **Move (click a wall)**, click another wall face a few metres along the corridor, and **Save changes**.

**Expect:** the save finishes in a few seconds; the light blue square, its key and its address stay the same, and the square stands on the new wall. Reload the page: the QR code is still at the new place. Open <http://127.0.0.1:8100/admin/maps>, choose **QR codes** on Test mall and open `G-C11`: it still reads "the black square 18 cm wide" (a move keeps the printed size; a code printed smaller keeps its own size too). Click the floor instead of a wall while moving: it is refused with the red message "Click a wall or pillar face for the QR code.", and the code stays where it was. If the map service uses a database far away (for example Neon), the save is slower but must still succeed: moving a QR code on a 91-node map on Neon took about 17 seconds. It must never stop with a time-out while the QR code stays at the old place. Automatic coverage: `map-service/tests/Feature/MapEditTest.php` (`test_moving_a_qr_code_on_a_busy_map_writes_the_graph_in_few_queries`, `test_moving_a_qr_code_keeps_the_size_it_was_printed_at`).

### 6. Node names and details

1. In the 3D editor with no tool chosen (press Esc), click **Top**, and hold the mouse over the green dot of shop `G-101`'s main door. **Expect:** the bar at the bottom reads "Unit G-101 main door · E-G-101 · Shop entrance of unit G-101 (main door) · click for details" and the pointer becomes a hand.
2. Click it. **Expect:** the Node panel: **Unit G-101 main door**, "E-G-101 · shop entrance · floor G", What it is "Shop entrance of unit G-101 (main door)", its Walkways, and two buttons under "Apps route here with": `node:E-G-101` and `unit:G-101` (a click copies one). Amber text: "It is a shop entrance. Removing it also removes that (the shop door; apps can no longer route to unit:G-101 here)." and a red **Remove anyway…** button.
   - Click **Remove anyway…** and choose **Cancel** in the browser box. **Expect:** the box first says "Remove node Unit G-101 main door?", "It is a shop entrance. Removing it also removes that: the shop door; …" and "You can take this back with Undo in Graph changes."; after Cancel nothing changes.
   - Click **Remove anyway…** again and choose **OK**. **Expect:** "Node E-G-101 removed.", the green dot and its walkway disappear, and **Graph changes** lists "Remove node E-G-101 with what stands on it". In <http://127.0.0.1:8100/docs> or the Smart Mall map, a route to `unit:G-101` now ends at the side door `E-G-101-B` (with no side door the shop would be unreachable).
   - Click **Undo** on that change. **Expect:** the door, its walkway and its label come back, and the route to `unit:G-101` ends at `E-G-101` again.
3. Click the corridor junction `G-N0004`. **Expect:** "No name yet". Type `Atrium centre` in the Name box, **Save name**. **Expect:** "Node G-N0004 is now called “Atrium centre”.", the panel title changes and the label **Atrium centre** stands over the dot. Reload the page: the label is still there.
4. In the panel's Walkways list, click the first node. **Expect:** the panel shows that node instead.
5. Click a line between two corridor dots, without ✎ Graph. **Expect:** a **Walkway** panel: "Between" with both nodes (click one to open it), its length, both ways, step-free, and Direction and **Remove walkway**.
6. Click the Kiosk's purple pin. **Expect:** its panel with **Point name** `Kiosk`, **Rename point** and **Edit point**. Rename it `Kiosk 2`, **Rename point**. **Expect:** the pin's label and the Points list say "Kiosk 2"; **Edit point** opens the point's form.
7. In **View**, choose Node labels **Names and codes**. **Expect:** every dot has a label; junctions without a name show their code. Choose **None**: no node labels (the pins keep theirs). Choose **Names** again. Untick **Points**: the pins disappear; tick it again.
8. Click the white label **Unit G-101 main door** (not the dot). **Expect:** the camera flies to the door and the Node panel for `E-G-101` opens; hovering the label shows a hand pointer and "Unit G-101 main door · E-G-101 · … · click for details". Click a QR code's card (for example **G-C02 · Ground Floor, by the stairs**), then the blue QR square itself: each time the camera flies to the QR code's standing node and its Node panel opens. Click the label of the `Kiosk 2` pin: the point opens.
8a. Click **＋ Shop sign**, click a wall near shop G-101's main door, type unit code `G-101`. **Expect:** under **Tied to node** in the Selected panel: `E-G-101 · Unit G-101 main door · … m away` and "… m above floor G"; a dashed line runs from the sign down to the door, with a ring on it. Clear the unit code: the tie moves to the nearest node on floor G. Choose another node in the **Tied to node** list: the line moves to it. Reload the page: the chosen node is kept. Click **Go to node**: that node's panel opens and lists the sign under **Signs and advertisements here** with its height; click the sign's name there: the sign is selected again.
8b. Hold the mouse still over the yellow dot or label of the Toilets G facility (no tool chosen). **Expect:** a white card next to the pointer with **Toilets G**, "G-F-Toilets-G · facility · floor G", what it is, "On the floor: x …, y …, 0.00 m above floor G", its walkways and "Route with node:G-F-Toilets-G, facility:Toilets G, …". Over a walkway: "Walkway A – B", its length, direction and step-free. Over a sign: its text, kind, floor, unit, height above the floor and the node it is tied to. Move off the map: the card goes. Every node, orange facilities included, lies on its floor (0.00 m above it): a node is where visitors walk to.
8c. Click the Toilets G dot. **Expect:** the Name box shows `Toilets G` written in (not faded), with the note "Named after what stands on it…". Click **Save name** without changing it: "“Toilets G” is already its name …" and nothing is saved. Type `Toilets ground`, **Save name**: the label changes; **Clear** brings back `Toilets G`.
8d. In **Signs and advertisements**, check the search box, the buttons **All** / **Shop signs** / **Advertisements** and the floor list. Click **Advertisements**: only ads are listed and the count reads "(n of N)". Choose **Floor G**: only ads on G. Click **All**, type `phone fix`: only the `Phone Fix` sign. Type a unit code such as `G-101` or a node code such as `E-G-101`: the signs of that unit or tied to that node. Type `nothing-like-this`: "Nothing here matches …". Clear the box and choose **All floors**: every sign is back. The 3D map never changes while filtering.
8e. Select a sign or advertisement that was placed before this feature. **Expect:** it already shows a **Tied to node** (the nearest door of its unit, or the nearest node), without saving anything.
8f. Look at the bottom right of the 3D view. **Expect:** a small globe with a red **X**, green **Y** and blue **Z** axis (hollow dots for −X, −Y, −Z) and three bars under it: **X tilt**, **Y roll**, **Z heading**, each with a value in degrees. Drag the map with the mouse: the globe turns with it and the X tilt and Z heading bars move at the same time. Click **Top**: X tilt reads about 90°, Y roll 0°.
   - Drag on the globe left and right: the view turns around the vertical axis and Z heading changes (0–359°); drag up and down: the view tilts and X tilt changes (it stops just short of ±90°).
   - Click the blue **Z** dot: the view looks straight down. Click the red **X** dot: the view looks along the floor from +X (Z heading 0°, X tilt 0°); the hollow −X dot: from the other side (180°). The green **Y** dot: Z heading 90°.
   - Drag the **Z heading** bar to 180 and the **X tilt** bar to 45: the view follows at once. The **Y roll** bar cannot be dragged (hover it: "The view never rolls…").
   - Click the globe, then press the arrow keys: each press turns the view by 15°.
8g. Zoom out until labels would cover each other. **Expect:** they never cover each other: the less important ones hide, and come back as you zoom in. The label of the node whose panel is open always shows.
9. Choose floor **G** in View, click **＋ Path** and click the dark area just beside the scan. **Expect:** a corner is added there (on the floor's level), no "missed the scan" message. **Cancel**.
10. Open the **Points and paths** page of "Test mall" again (`http://127.0.0.1:8100/admin/maps/<map id>/end-points`). **Expect:** a **Node names** card lists `G-N0004` "Atrium centre" (Junction) with **Rename** and **Clear**. In the card's form type Node `G-N0003` (the list suggests codes with their names), Name `Fountain`, **Save name**: "Node G-N0003 is now called “Fountain”." Click **Clear** on `G-N0004`: "Node G-N0004 has no name now."
11. Open <http://127.0.0.1:8100/admin/maps>. **Expect:** "Test mall" reads "… nodes · … walkways · … QR codes", then "… points · … paths · … graph changes · 1 named nodes", and under its status "mall niagara-city-mall". Opening **Edit** and typing in the **Mall slug** box suggests `niagara-city-mall`.

### 7. Visitors and new versions

1. Copy the Kiosk's key and open <http://127.0.0.1:8000/malls/niagara-city-mall/map?from=node:G-C01&to=point:<key>>. **Expect:** a route that ends "Arrive at Kiosk."
2. In `map-service` run `php artisan map:rebuild-graph`, then import a new version:

```powershell
cd map-service
php artisan map:import ../tools/blender/work/manual45/package --name="Test mall v2" --mall=niagara-city-mall --publish
cd ..
```

**Expect:** on the **Points and paths** page of "Test mall v2" (its id from **Open 3D editor**, then `http://127.0.0.1:8100/admin/maps/<id>/end-points`): the same points (same keys), paths, graph changes and node names (`G-N0003` "Fountain"). The Smart Mall link of step 7.1 still works.

3. On <http://127.0.0.1:8100/admin/maps> click **Publish** on "Test mall" (now a draft). **Expect:** a question "Publish Test mall for mall niagara-city-mall? Test mall v2 goes back to draft." **Cancel** changes nothing. Click **Publish** again and **OK**: "“Test mall” is now the published map of mall niagara-city-mall. “Test mall v2” went back to draft." Publish "Test mall v2" again the same way.

With the signed-in map administrator, compare the **walkways** count on <http://127.0.0.1:8100/admin/maps> with **Open 3D editor** ? **Map now** for the same map. The two counts must agree. A stair, lift or escalator between floors counts as a connector in the editor and must be excluded from the dashboard walkway count. Signing out must prevent opening the admin list. Covered by `map-service/tests/Feature/AdminTest.php`.

## Things that must be refused

- A sign can never be tied to a node of another floor: the **Tied to node** list shows only nodes of the sign's floor, and a `node_code` of another floor or an unknown code sent to the API is replaced by the best node of the sign's floor. A `node_code` longer than 80 characters is refused (422).
- If a sign's node is removed (graph change), the sign is tied to the next best node of its floor at once; after **Undo** it goes back.

- The search and the All / Recently edited / Previously edited filter never delete, hide on the map, or change anything: after filtering, every pin and walkway is still drawn and **Map now** shows the same numbers.
- A node that a point joined ("It belongs to a point") cannot be removed, even anyway: its **Remove** button stays grey and the panel says to edit or delete the point. A `remove_node` request with `force` that is not true or false is refused.
- Rebuilding the graph (`php artisan map:rebuild-graph <map id>` in `map-service`) must not move anything into **Recently edited**: reload the editor afterwards and the lists are as before.

| Account | Try | Expect |
|---|---|---|
| signed out | <http://127.0.0.1:8100/admin/maps/{id}/end-points> or `/graph` | sent to the sign-in page |
| map admin | a QR code at Height `5` | "A QR code hangs between 0.2 and 3 m above the floor." |
| map admin | a second facility called `Washroom East` | "A facility called “Washroom East” is already on this map." |
| map admin | a path with one corner | "A path needs 2 to 100 corners." |
| map admin | merge two paths whose ends are far apart | "These paths do not meet at an end: their ends are more than 0.5 m apart." |
| map admin | Connect `G-C01` with `1-C01` | "A walkway joins two nodes of the same floor; …" |
| map admin | Remove the node `G-X-Central-Lift` | "… is a stop of a lift, escalator or stairs; remove that first." |
| map admin | **Edit** on `Connect G-N0004 and G-N0012`, To node `G-N0005`, **Save change** | "G-N0004 and G-N0005 are already joined by a walkway."; the change still reads "Connect G-N0004 and G-N0012" |
| map admin | **Edit** on the walkway change, Direction and Step-free both `(unchanged)`, **Save change** | "Say what changes: step-free, or the direction (both, forward, backward)." |
| visitor | <http://127.0.0.1:8000/malls/niagara-city-mall/map?to=point:zzzzzzzzzz> | "That place is not on the map. Choose it from the list." |
| map admin | **Node names** card: Node `G-N9999`, Name `Nowhere`, **Save name** | "Node G-N9999 is not on this map."; nothing is listed |
| map admin | a node name of 121 characters | refused ("may not be greater than 120 characters"); the old name stays |
| map admin | the Kiosk's panel in 3D: empty Point name, **Rename point** | "Node P-… is the point “Kiosk 2”, and a point always has a name." |
| signed out | `POST http://127.0.0.1:8100/admin/maps/{id}/node-names` | sent to the sign-in page; no name is saved |

## If something looks wrong

- No **＋ Point**, **＋ QR code**, **＋ Path** or **✎ Graph** buttons: the 3D editor was opened as a file viewer; open it from the Maps page while signed in.
- A red message says a click missed the scan: QR codes need a wall of the scan; for points, paths and moves choose one floor in **View**, then clicks beside the scan land on its level. Nodes and walkways are picked where they are drawn, scan or not.
- A click on a node while a point, path or change form is open says "Save or cancel the form that is open": finish that form first.
- "not applied" next to a change after importing a new version: that version no longer has the node codes the change names; open **Edit** on it and give the new codes (or undo it).
- Saving a point or moving a QR code stops after about 30 seconds and nothing moves: check `map-service/storage/logs/laravel.log` for "Maximum execution time". Each save rebuilds the map graph, and it must take a few dozen database queries, not one per walkway.
- "not applied" next to a later change right after you edited an earlier one: the later change named the old nodes or walkway; edit it too, or undo it.

## Result

Date: ____  Tester: ____  Pass / Fail: ____  Notes: ____

### Redraw a used walkway and import after a deletion

1. As the map administrator, open <http://127.0.0.1:8100/admin/maps>, click **Open 3D editor** on "Test mall", copy the map id after `map=` in the address bar and open `http://127.0.0.1:8100/admin/maps/<map id>/end-points` (the **Points and paths** page; the Maps page no longer links it), and add a ground-floor path with corners `70, 30`, `80, 30`, `90, 30`. Use its displayed key in the following node codes. Name `W-<key>-2` **East lobby**. From **Closures**, close that node to `W-<key>-3` in both directions for **Repairs**.
2. Edit the path to insert `75, 30` before `80, 30`. Expect East lobby to stay at 80 m and both directions from 80 m to 90 m to stay closed. Try inserting `85, 30` inside the closure. Expect a refusal, the previous corners, and the same closure. Also try moving the 80 m and 90 m corners sideways without changing the corner count. The editor must refuse to relocate the closed stretch. Reopen the stretch in Closures, then repeat the redraw and expect it to save.
3. For a fresh mall slug `version-check`, import and publish the setup package from **Maps**. Add just one point named **Seasonal kiosk**, import and publish the same package again under that slug, then delete its copied kiosk. Import and publish a third version. Expect zero custom points in the third version. The old kiosk must stay deleted.

Automatic coverage: `map-service/tests/Feature/MapEditTest.php`.

As the same administrator on **Points and paths**, select each point kind and graph action. Shop entrance shows unit and main door, facility shows its type, and QR shows its code and facing. Move node shows node and coordinates, remove node shows node, and the three walkway actions show both ends. Edit a saved point, enter **Landing sign** and x **10001**, and save. Expect validation to refuse x, reopen that point with the attempted values, and leave the Add point, Add path and Node names forms clear. Correct x and save. Covered by MapEditTest.
