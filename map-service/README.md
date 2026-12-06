# ISM Map Service

A separate small Laravel 13 app that holds the indoor maps made with the [Blender pipeline](../tools/blender/README.md). Administrators place **shop signs and advertisements in 3D** on them. It owns each map's **navigation graph**, the mall's **QR codes** and the **route engine**, and serves an **embeddable map window** with **AR directions** for Android phones. Other apps, first of all the Smart Mall app, use everything through a versioned API **with an API key** (decisions D-020, D-021 and D-023). The full API documentation is public at <http://127.0.0.1:8100/docs>.

```
tools/blender export  ->  map-service (import, graph, QR codes, routes, 3D editor, API keys)  ->  /api/v1  ->  Smart Mall app (MAP_SERVICE_KEY)
                                                                              /embed  ->  iframe in the Smart Mall app's Map page
                                                                              /embed/maps/{id}/ar  ->  AR directions in its own tab (Android)
```

It has its own database (SQLite by default) and its own users, and shares no code or tables with the main app.

## Run it

From this folder (`map-service/`), PHP 8.3 or newer:

```powershell
composer install
copy .env.example .env          # first time only
php artisan key:generate        # first time only
php artisan migrate --seed      # creates database/database.sqlite and admin@map.test / password
php artisan serve --host=127.0.0.1 --port=8100
```

Open <http://127.0.0.1:8100> and sign in as `admin@map.test` with password `password`. To add another administrator, run `php artisan map:admin you@example.com`.

Every page uses the indoor theme in `public/theme/indoor.css` (layout from decision D-027, ember colours from D-028; switched on by `body.indoor`): a sidebar of sections, dark see-through rounded cards on a near-black background lit by orange glows, and one orange accent, with outline icons from `public/theme/icons.svg` (`<x-icon name="map" />` in Blade). Its `:root` colour tokens are shared: the 3D editor draws its scene with the `--map-*` tokens, the raw scan and the visitor's 3D view take their background and route colour from them (`public/embed/floor-scene.js`), and the embedded map loads them for its own look in `public/embed/embed.css`.

## Use it

1. **Import a map.** On **Maps**, **Import a map** takes a `.glb` scan from the file picker (up to 64 MB; PHP's `upload_max_filesize` and `post_max_size` must allow it). Its name comes from the file name and can be changed; names are unique (click a name in the table to rename). The map is a draft with one floor `G`, no plan and no walkways yet: draw them in the 3D editor (decision D-029). Give it the **mall** (the Smart Mall app's mall slug, for example `niagara-city-mall`) with **Set mall**. A package from the Blender pipeline (with its graph and 2D plans) is imported from the command line: `php artisan map:import ../tools/blender/work/sample/package --name="Sample floor" --mall=niagara-city-mall --publish`. The navigation graph is checked and stored; a broken graph is refused with the reasons. An `annotations.json` saved by the viewer next to `map_package.json` is imported too. Maps imported before the graph tables existed: `php artisan map:rebuild-graph`.
2. **Place signs and advertisements.** Click **Open 3D editor**. Choose "＋ Shop sign" or "＋ Advertisement", then click a wall (it lies flat on the wall) or the floor (it stands up on a pole or stand, facing you). Edit the text, second line, shop unit code, colours, width, height, facing and an optional picture. Every change is saved automatically.
3. **Publish** the map so the API shows it, or **Unpublish** to hide it again. A mall has one published map: publishing a new one sends the old one back to draft. **Set mall** links or moves a map to a mall.
4. **QR codes.** Each map has its own **QR codes** page (the button on its row). A map of a mall gives its QR codes their addresses there, or when it is published, each with a random address (`MAP_QR_URL`, a page of the Smart Mall app) and a printable code. Addresses stay the same for new map versions. **Retire** a code that was taken down, **New address** when a printed code must stop working. **Print signs at real size** prints one code per A4 page at the width the map gives it (18 cm by default): AR directions measure the distance to a code by its size, so print at 100 %.
   **Checked signs, colours, names (ISM-196, D-031).** A code is **new** until someone checks that its printed sign hangs where the map places it and presses **Mark checked** (or **Mark all checked** for every working code that is new or moved); it is **moved** when the map it is viewed in places it on another floor, more than 5 cm away or turned more than 2° since. The check is kept per mall and code (`checkpoints.checked_at`, `checked_pose`), so a new map version shows which signs to look at; **New address** makes a code new again. The mall's **Background colour** (`mall_settings`, shared by every map of the mall) and a code's own colour (`checkpoints.qr_background`) change only the print: it must be light (contrast at least 10:1 with the black squares), and the address and scan stay the same. **Open** shows one code as large as the page (`/admin/maps/{id}/qr-codes/{code}`) with **Print sign at real size**, **Download SVG** (the black square measures the printed width) and **Download PNG** (about 2000 px), which each row offers too, and **Name**: renaming a code names its node, so the 3D editor shows the name, and scans of the mall's published map show it at once (a draft's names when it is published). An empty name gives back the package's name. Codes are drawn in the browser (`public/theme/qr.js`, qrcode-generator 1.4.4 on jsDelivr).
5. **Points, paths and the graph.** In the 3D editor, or on a map's **Points and paths** page for exact coordinates (`/admin/maps/{id}/end-points`; the Maps page no longer links it), with **＋ Point**, **＋ QR code**, **＋ Path** and **✎ Graph**: add a node, a shop entrance, a facility or a QR code (each gets a unique key like `k7m2x9q4ab` and a height above the floor, 1.5 m or 1.4 m for QR codes, that you can change); draw walkways corner by corner (corners join nodes and path ends within 0.5 m; paths that meet at an end can be merged); and change the navigation graph itself (move or remove a node, connect two nodes, make a walkway one way or not step-free, remove it; each change is listed with **Edit** and **Undo**). A node that holds a shop door, facility, QR standing place or lift, escalator or stairs stop is removed only with **Remove anyway…** after a warning, and that goes with it (a link between floors left with one stop goes too) until **Undo**; a node a point joined is never removed this way: edit or delete the point. Everything can be edited, moved and undone, and is replayed after `map:rebuild-graph` and in new map versions of the mall. Apps route to a point with `point:<key>`.
   **Node names (D-025).** In the 3D editor, click any node, walkway or point (no tool needed) to see what it is, its walkways and the places apps route to it with, and to name it, move it, connect it or remove it. Names show over the nodes (**Node labels** in View: names, names and codes, or none); doors, facilities, QR codes and lifts show their own names until you give another. The **Node names** card on the Points and paths page does the same by node code. Names are kept in new map versions and change no route.
6. **Closures.** A map's **Closures** page lists every walkway, lift and escalator by its start and end node (searchable). **Close** one for a while (both directions, or one direction by typing its two node codes); routes go around it at once. **Reopen** it afterwards. The 3D editor's **Closures** section does the same (both directions, with an optional reason).
7. **Create an API key** on **API keys** (decision D-030): the maps it may use (one or several), the mall name (who gets it), its abilities (`maps:read` on by default) and the sites allowed to show the embedded map (origins such as `http://127.0.0.1:8000`). The key is shown **once**: click it to copy it, and put it in the other app's `.env`. A key reaches only its maps: any other map answers 404. Several keys may share a map, and they all read the same map. In the table, click the mall name to rename it (its maps stay), change its maps and abilities, **Extend** its expiry (the key stays the same; an expired key works again), **Revoke** it to cut an app off at once (including its open embedded maps), and **Re-issue** a revoked or expired key: a new key with the same settings, shown once; the old key stays refused. When a mall publishes a new map version, its keys are given it too. Keys from before map grants reach every map until their maps are chosen. From the command line: `php artisan api-key:create "Smart Mall app" --ability=maps:read --origin=http://127.0.0.1:8000 --map=<map id>` (no `--map`: every map).
8. **Shops from the Smart Mall app (ISM-197, D-032).** A key may name the Smart Mall app mall it serves by its stable id (**Mall id** on **API keys**, `--mall-id=` on `api-key:create`; the Smart Mall app prints it with `php artisan maps:shops list`). Renaming the mall label keeps it. With the ability `shops:sync` (never implied by another) the Smart Mall app attaches its shops to the key's maps and keeps their names, unit codes and opening hours in step; it moves no entrance and changes no walkway or sign. In the 3D editor a shop entrance's **Shop** field lists the shops attached to the map (search by name or code) and **Unassigned**; an empty list says "No shops attached to this map". Imported doors have **Save shop** in their node panel; editor points choose the shop in their form. Several entrances may serve one shop, and several may be its **Main door**: `shop:` and `unit:` stand for all its doors and a route goes to the nearest. One mall edits a map's shop list (the first to change it); **Set shop editor** on **Maps** hands it to another mall by its id, and every other key given the map only views the shops. A door with a unit code and no shop shows "unit G-101 (not linked)" and keeps its `unit:` routes; nothing is linked by matching names. A linked door is named after its shop, routed to with `shop:<shop id>` and opens and closes with the shop's hours (its own **Hide** and **Outside its hours** settings stay). Clearing a shop keeps the entrance and its walkways. **Registering (D-033):** the Smart Mall app registers each approved shop with `PUT /api/v1/shops/{id}`, which attaches it to the maps whose shop list its mall edits (set with **Set shop editor**), so it appears in the **Shop** field before it has an entrance; a shop detached on purpose stays off that map.
9. **Facilities from the Smart Mall app (ISM-94, D-033).** With `facilities:sync` (never implied by another; the key needs a mall id) the Smart Mall app registers its facilities: each is listed on the maps whose directory its mall edits (**Set shop editor** covers shops, facilities and signs). The 3D editor's **Mall facilities** list shows each with its type, floor, status and whether it is placed, not placed or moved (the Smart Mall app gave it another floor: place it again). To place one, open a node on its floor and choose it under **Facility**, then **Save facility**; choose **None** to unlink. Only a placed facility on its own floor is a visitor destination (`facility-id:<id>`; `facility:` and `facility-type:` include it while it is open). Unlinking keeps the node, its walkways and the facilities imported with the map.

### Reading the 3D editor

**Map points and edits panel.** Three lists: **Points**, **Drawn paths** (＋ Path) and **Graph changes** (✎ Graph). **All** shows every point on the map: the points added here (＋ Point, ＋ QR code) and every node of the navigation graph, from the scan or a corner of a drawn path, each with **Details** (opens the node, as clicking it on the map does) and **Copy** (copies its route address, such as `node:G-N0001` or `unit:G-101`). **Recently edited** and **Previously edited** list only what an administrator added or changed, in the last 24 hours or before: a point, path or graph change by its own edit time (`edited_at`, which rebuilds do not touch), a node by when it was named or a graph change touched it. A node nobody edited is only under **All**. The edited lists are newest first; new map versions keep the times. The search box matches every word against code, key, name, kind, floor, unit, facility type, QR code, route address or change description. **Map now** counts the imported nodes, walkways, entrances and QR codes separately from *added points* and *drawn paths*. Each row shows a key (purple; it is the item's unique ID, selected with one click), then its kind, name, floor and height in grey. **Edit** changes it, **Copy** copies the key to the clipboard (it does not duplicate the point; other apps route to it with `point:<key>`), the red **Delete** removes it for good, and **Undo** (blue) takes back a graph change. A row turns light blue on hover or when selected; amber text on a graph change means it could not be applied, with the reason. In a graph change, `P-<key>` is one of your points and `G-N0007` is node 7 of floor G.

**Signs and advertisements are tied to nodes.** Each one belongs to a node of its own floor (see `node_code` under API v1). In the **Selected** panel, **Tied to node** shows that node with the panel's height above the floor and lets you choose another of the 30 nearest nodes; **Go to node** opens it. The selected sign gets a dashed line down to its node and a ring on it. Placing or moving a sign, or changing its unit code, ties it to the best node again. A node's panel lists **Signs and advertisements here**, each with its height; click one to select it.

**Hide and opening hours.** Every sign and advertisement (**Selected** panel, **Visitors see it**) and every shop door, facility and point (its node panel, **Visitors see it**, then **Save visibility**) can be hidden and given hours. **Hide this … from visitors** takes it away at once, whatever its hours. **Shown** is one of: **Always on**; **One time** (a start and an end date and time); **Every day** (opens, closes); **Weekly** (chosen days, the same hours); **Per day of the week** (own hours for each ticked day). A closing time before the opening time runs past midnight (22:00–02:00). **Outside its hours** is a separate choice: **Hide it** (as if hidden) or **Show it as closed** (visitors still see it, marked closed, and can still route to it). Under the controls the editor says what visitors see now, such as "Closed now · shown as closed · Fri 12:00–14:00"; hover cards say the same, and signs visitors do not see now are drawn faint and greyed in the list. Hours are read in the mall's time zone: **Set time zone** on the Maps page (every map of the same mall gets it; empty means `MAP_TIMEZONE`, default `Asia/Dhaka`). Settings stay when the graph is rebuilt and move to a new map version of the same mall. Door hours here are separate from the shop's business hours in the Smart Mall app for now.

**Back to the maps list.** The title **ISM Map Viewer** at the top left goes to the maps list; the back arrow (‹) beside it goes to the page you came from (the maps list when the editor was opened directly).

**Navigation globe.** At the bottom right of the 3D view a small globe shows the mall's X (red), Y (green) and Z (blue) axes as the camera sees them, with three bars kept in sync: **X tilt** (how high the camera looks down from, 0° level, about 90° straight down), **Y roll** (turn about the line of sight; always 0°, the view never rolls) and **Z heading** (where the camera stands around the vertical axis, counterclockwise from +X). Drag the globe to orbit, click an axis end to look from it, drag the X tilt or Z heading bar, or focus the globe and use the arrow keys (15° a press).

**Hover cards.** Holding the pointer over a node, label, walkway, point or sign shows a card beside it: the name, code, kind, floor, height above the floor, walkways, tied signs and the places apps route to it with. Graph nodes, facilities included, always lie on their floor's walking surface (0 m above it): a node is where visitors walk to; heights belong to points, QR codes and signs. A node named after what stands on it (a facility, door or QR code) shows that name written in its Name box; type another to override it.

**Signs and advertisements list.** Search (text, second line, unit, tied node, id, floor; `hidden` finds the hidden ones), **All / Shop signs / Advertisements / Hidden** and a floor list; the count shows "(shown of all)". **All** lists every sign and advertisement, hidden ones included; **Hidden** lists only those visitors do not see now.

**Hidden from visitors (ISM-195).** At the end of **Map points and edits** a searchable catalogue lists every sign, advertisement, shop door, facility and point visitors do not see now: hidden by an administrator, or outside its hours and set to hide then. Each row says what it is, its floor and why. **Details** goes to it and opens it; **Show** (only on hidden ones) takes the hide away, and its hours, if any, still decide. The list follows opening hours as they start and end (checked every minute).

**View: hidden items.** **Show hidden items too** (on) draws hidden items, signs faint; off leaves them out, as visitors see the map. **Show only hidden items** draws only the hidden signs, advertisements, doors, facilities and points (and their labels): no walkways, other nodes or QR squares.

**Raw map.** The button above the map shows the 3D model alone: no graph, labels, points, QR codes, signs, grid or highlight. Press it again to bring them back. Nothing is changed or saved.

**QR codes and Closures sections (ISM-195).** **QR codes** lists the map's codes (where each hangs, its floor, whether it works and whether its sign is new, moved or checked; ISM-196), searchable; a click goes to the code and opens its node, **Page** opens the code's own page (print, download, rename, colour) in a new tab. **Closures** lists every walkway, lift and escalator by both ends (names first), searchable, **All** or **Closed**; **Close…** asks for an optional reason and closes both directions, **Reopen** opens it; a click on a row goes to the walkway and opens its form, which has the same Close… or Reopen button. Both sections read `GET /admin/maps/{id}/qr-codes` and `GET /admin/maps/{id}/closures` as JSON (`Accept: application/json`), and closing posts JSON to `POST /admin/maps/{id}/closures`; the same addresses serve the pages.

**Labels are clickable.** Click a label over the map, such as "Unit G-03 main door" or a QR code's card, or a QR code's blue square, to fly to its node and open the node's panel (a point's label opens the point). Labels are picked before the dots and lines under them.

**Shop unit code.** The shop's unit number in the mall, for example `G-101`, set by the mall admin on the Smart Mall app's shop page (unique per floor). Type it exactly as there: it ties a shop entrance (required) or a shop sign to that shop. It is not checked against the Smart Mall app, so a typo saves but links nothing.

**Scene colours** (`public/theme/indoor.css`):

| Colour | Meaning |
|---|---|
| Sky blue | Walkways (the navigation graph) |
| Magenta | Your points |
| Green | Shops and shop entrances |
| Orange | Facilities (prayer room, toilets, …) |
| Dark blue | QR checkpoints |
| Violet | Lifts |
| Amber | Stairs |
| Red | Closed walkways, lifts or escalators |
| Grey | Inactive or muted items |
| Near-black | The selected item |

The 3D viewer also works without signing in, as a standalone file viewer: open <http://127.0.0.1:8100/viewer/index.html>, then "Open package folder…". In that mode changes are kept in the browser and saved as an `annotations.json` file.

## API v1

Every request needs a key: `Authorization: Bearer ism_...` (or `X-Api-Key: ism_...`). Only published maps are visible. Each key may make 120 requests per minute (`MAP_API_PER_MINUTE`). The complete reference with examples, places, route steps, QR refusals, the embedded map and its `postMessage` events is the public page **/docs** (<http://127.0.0.1:8100/docs>).

| Method and path | Ability | Returns |
|---|---|---|
| `GET /api/v1/malls/{mall}` | `maps:read` | The mall's published map and its `places` (floors, units, facilities, facility types, QR codes), each with its `kind:value` place |
| `GET\|POST /api/v1/malls/{mall}/routes` | `maps:read` | A route: `from`, `to` (one place or up to 10 in order), `step_free`, `cost` `time` or `distance`; answers `total`, `floors`, `path`, `legs` and `steps` |
| `GET /api/v1/checkpoints/{slug}` | `maps:read` | Where a scanned QR code puts the visitor, with `start` for routes and the code's `label` (its name in the mall's published map); 404 unknown, 410 retired, 409 not on the current map |
| `POST /api/v1/embed-links` | `maps:read` | 201 `{data: {url, expires_at, map_id, mall_ref}}`: a signed link to the embedded map for an iframe; 422 `no_origins` when the key has no allowed sites |
| `GET /api/v1/maps/{id}/places`, `GET\|POST /api/v1/maps/{id}/routes`, `GET /api/v1/maps/{id}/closures` | `maps:read` | The same for one map by id, and its closed walkways |
| `PATCH /api/v1/maps/{id}/edges` | `graph:write` | Close or reopen a walkway: `from`, `to` (node codes), `status`, `reason`, `both_ways` |
| `GET /api/v1/maps` | `maps:read` | `{data: [{id, name, floor_codes, stats, annotations_count, package_generated_at, ...}]}` |
| `GET /api/v1/maps/{id}` | `maps:read` | The whole `map_package.json` (floors, nodes, edges, connectors, checkpoints, shop entrances, facilities), plus `file_urls` (each floor's plan, preview and GLB), `urls_expire_at` and `map` |
| `GET /api/v1/maps/{id}/annotations?floor=G&unit_code=G-101&kind=advertisement` | `maps:read` | `{map_id, data: [annotation]}`: only what visitors see now (not hidden; open, or closed and shown as closed); `all=1` lists every one |
| `GET /api/v1/maps/{id}/annotations/{code}` | `maps:read` | `{data: annotation}` |
| `POST /api/v1/maps/{id}/annotations` | `annotations:write` | 201 `{data: annotation}` with the next code (`ann-0001`, ...) |
| `PUT /api/v1/maps/{id}/annotations/{code}` | `annotations:write` | `{data: annotation}` |
| `DELETE /api/v1/maps/{id}/annotations/{code}` | `annotations:write` | 204 |
| `GET /api/v1/maps/{id}/shops` | `shops:sync` | `{data: [shop], editor_mall_id}`: the shops attached to the map (any key granted it may read them), each `{shop_id, name, codes, label, schedule, timezone, hours, open_now, version, synced_at, entrances}` |
| `GET /api/v1/maps/{id}/entrances` | `shops:sync` | `{data: [{node_code, floor_code, name, unit_code, main_door, point_key, shop_id, shop_name, assignment}], editor_mall_id}`: every shop entrance and its shop |
| `PUT /api/v1/maps/{id}/shops/{shopId}` | `shops:sync` | Attach a shop with its details (safe to repeat): 201 `{data, attached: true, details}` the first time, then 200; 403 `not_editor` when another mall edits the map's shops |
| `PUT /api/v1/shops/{shopId}` | `shops:sync` | Register a shop (D-033): its details, attached to every map of the key whose shop list its mall edits, except maps it was detached from on purpose: `{data, details, maps, attached, skipped: [{map_id, reason: detached}]}`. Safe to repeat; `maps: []` while the mall edits no map; a `stale` one attaches nowhere |
| `PATCH /api/v1/shops/{shopId}` | `shops:sync` | New details for every map of the key the shop is attached to, never attaching: `{data, details, maps}`; 404 `not_attached` |
| `PUT\|DELETE /api/v1/maps/{id}/entrances/{node}/shop` | `shops:sync` | Assign (`{shop_id}`) or clear an entrance's shop: `{data: entrance}`; 422 `not_attached` or `not_an_entrance`. The entrance and its walkways stay |
| `DELETE /api/v1/maps/{id}/shops/{shopId}` | `shops:sync` | Detach: 204; 409 `still_assigned` with `entrances` while any is assigned. The shop stays off this map: registering skips it until it is attached here again (`PUT /api/v1/maps/{id}/shops/{shopId}`) |
| `GET /api/v1/maps/{id}/facilities` | `facilities:sync` | `{data: [{facility_id, name, facility_type, floor_code, is_accessible, status, location_note, version, synced_at, node_code, node_floor_code, placement: placed\|not_placed\|moved, place}], editor_mall_id}` (ISM-94, D-033) |
| `PUT /api/v1/facilities/{facilityId}` | `facilities:sync` | Register a facility `{name, facility_type, floor_code, is_accessible, status, location_note, version}`: listed on every map of the key whose directory its mall edits, except maps it was detached from: `{data, details, maps, attached, skipped}` |
| `PUT\|DELETE /api/v1/maps/{id}/facilities/{facilityId}` | `facilities:sync` | List a facility on this map explicitly (201, then 200; also undoes a detach; 403 `not_editor`) or take it off (204; 409 `still_linked` while it is placed). No key places a facility on a node |

An **annotation** has the same shape as the viewer's `annotations.json`. `node_code` is the node of its floor it is tied to (apps route to it with `node:<code>`): the node the administrator chose while it is on that floor, else the nearest door of its unit on that floor, else the nearest node of the floor; `null` only when the floor has no nodes. It is worked out again on every read, so signs placed before the field existed, and signs whose node was removed, are tied too. Writing it is optional.

`hidden` (default `false`), `schedule` (default `null`, always on) and `when_closed` (`hide`, the default, or `show_closed`) say when visitors see it; all three are optional on writing. A `schedule` is `{"type": "once", "start": "2026-12-10T09:00", "end": "2026-12-20T21:00"}`, `{"type": "daily", "opens": "10:00", "closes": "22:00"}`, `{"type": "weekly", "days": [5, 6], "opens", "closes"}` (0 Sunday … 6 Saturday) or `{"type": "per_day", "hours": {"5": {"opens": "14:00", "closes": "22:00"}, ...}}`, read in the mall's time zone; a closing time before the opening time runs past midnight. A day may have up to four intervals, `"intervals": [{"opens": "11:00", "closes": "15:00"}, {"opens": "17:00", "closes": "01:00"}]` in place of `opens` and `closes`: they must not overlap, and a night interval is the day's last and ends before the next day's first. The Smart Mall app keeps shop hours in the same format (`tests/Fixtures/schedule-contract.json`, D-032). A wrong one is refused with 422 on `schedule`. On reading, `availability` says what visitors see now: `{"state": "open" | "closed" | "hidden", "visible", "open_now", "hours": "Fri, Sat 10:00–22:00"}`.

Shop doors, facilities and points have the same settings (3D editor). A hidden one, or one closed now and hidden when closed, is left out of `places` (a unit with all its doors gone too) and of the embedded map, and a route **to** it is refused with 422 `reason` `closed`; routes may still start there. One shown as closed stays, with `open_now: false` in `places` (units, facilities, end points) and in the embedded map's `closed` list.

```json
{
  "id": "ann-0001", "kind": "shop_sign", "floor_code": "G", "unit_code": "G-101", "node_code": "E-G-101",
  "text": "Cafe Aroma", "subtitle": "Coffee and bakery", "background": "#1f2a44", "color": "#ffffff",
  "image": null, "width_m": 2.4, "lift_m": 0, "mount": "wall",
  "position": {"x": 3.81, "y": 6.38, "z": 1.48}, "yaw_deg": 243
}
```

- `kind`: `shop_sign` (4:1 panel) or `advertisement` (2:3 poster).
- `mount`: `wall` (the panel centre sits at `position`, raised by `lift_m`) or `floor` (the panel's bottom edge is `lift_m` above `position`, with a pole).
- `position` and `yaw_deg` are in the map's frame: metres, x and y horizontal, z up, yaw counterclockwise from +x. That is the same frame as `map_package.json`; three.js and WebXR use `(x, z, -y)`.
- `image` on writing: a PNG, JPEG or WebP **data URL** under 1 MB (stored as a file), `null` to remove it, or the link you were given to keep the current picture. On reading it is a signed link.

**Shops (ISM-197, D-032).** Shop details are `{name, codes, schedule, timezone, version}`. `schedule` is required: `null` for no opening hours (closed), `{"type": "always"}` for always open, or a schedule as above. `version` must grow with every change: an update with a higher version is applied (`details`: `updated`), the same version is `unchanged` and a lower one is `stale` and ignored, so repeats and late deliveries are harmless. Every call checks the key's mall id (403 `no_mall` without one) and its maps. Places gain `shops` (`{shop_id, name, codes, floor_codes, entrances, open_now, hours, place: "shop:<id>"}`), units gain `shop_id`, and `shop:<id>` is a place for routes and embed links.

**Errors:** 401 means no key, or a key that is unknown, revoked or expired. 403 means the key lacks the ability (`reason: missing_ability`, with `ability`), or for shops `no_mall` or `not_editor`. 404 means the map is unknown or not published, or the annotation is unknown. 422 means validation failed (`errors` per field). 429 means too many requests.

**Files:** floor models, plan images and annotation pictures are served from `/files/maps/...` behind **temporary signed links** (valid 120 minutes, `MAP_SIGNED_URL_MINUTES`). A browser, or the WebXR page of the main app, loads them directly; the API key never goes to a browser. The links allow any origin (CORS `*`), because the signature itself is the permission.

Example:

```powershell
curl.exe -H "Authorization: Bearer $env:MAP_SERVICE_KEY" http://127.0.0.1:8100/api/v1/maps
```

The main app's client is `App\Modules\MapsNavigation\Contracts\MapServiceGateway`. Check the connection there with `php artisan maps:service-check`. Its shops are attached to a map with `php artisan maps:shops attach <map id> <mall slug>` (`detach`, `list` too); each mall may have its own key, `MAP_SERVICE_KEYS=<mall id>=<key>` in its `.env`: a key with only `maps:read` views the mall's map, and with `shops:sync` every change of a shop's name, unit codes, hours or status is sent after it is saved, by the queue worker (`php artisan queue:work`), retried while this service is down.

## Security notes

- Keys are `ism_` plus 40 random characters; only their SHA-256 hash is stored, with a 12-character prefix for recognising them. Lost keys cannot be shown again: revoke the old one and **Re-issue** it. Extending a key never changes it, and nothing brings a revoked key back.
- A key reaches only the maps given to it (`api_key_map`); the check runs on every map address, mall address, QR code, embed link and open embedded map.
- The key is checked before anything else, so a bad key learns nothing about which maps exist.
- The browser imports only `.glb` files that start with the binary glTF 2 header. Package file names (`map:import`) must stay inside the package folder.
- Uploaded pictures are checked to be real PNG, JPEG or WebP data under 1 MB.
- The embedded map opens only from a signed link (15 minutes, `MAP_EMBED_LINK_MINUTES`), may be framed only by the key's allowed origins (`Content-Security-Policy: frame-ancestors`) and works with an encrypted session token (240 minutes, `MAP_EMBED_SESSION_MINUTES`) naming the map and key, never the key itself. Revoking the key or unpublishing the map ends it.
- A QR code holds only a random slug, never coordinates or a map version.
- The AR directions page (`/embed/maps/{id}/ar`) opens only from a signed link that an open embedded map asks for with its session token (`GET /embed/maps/{id}/ar-link`, same 15 minutes), gets its own session token, and may never be framed (`frame-ancestors 'none'`); its scripts come only from this service and three.js 0.170.0 on jsDelivr. Camera pictures are read in the browser only (to find QR codes) and never sent anywhere.

## Tests

```powershell
php artisan test --compact          # API, files, import, admin, graph, QR codes, routes, closures, map editor, embed, AR page, docs and theme
node --test tests/js/annotations.test.mjs   # 8 tests of the viewer's annotation logic (Node 20+, no packages)
node --test tests/js/graph-tools.test.mjs   # picking, labels, counts, path snapping and the scene colours of the editor
node --test tests/js/edit-list.test.mjs     # the Map points and edits lists: All / Recently edited / Previously edited and search
node --test tests/js/view-gizmo.test.mjs    # the navigation globe: heading, tilt and roll of the view, axes on the globe, its bars
node --test tests/js/schedule.test.mjs      # hide and opening hours: schedule types, several intervals a day, past midnight, the mall time zone, what visitors see, a shop's hours, the shared schedule contract
node --test tests/js/ar.test.mjs            # 13 tests of the AR maths: lining up at a QR code, the pose of a code in a picture, following the route
node --test tests/js/hidden.test.mjs        # what visitors do not see now, the hidden catalogue and its search, the hidden-items view options
node --test tests/js/map-lists.test.mjs     # the editor's QR codes and Closures rows and their search, the Shop selector and entrance assignments
node --test tests/js/qr.test.mjs            # printed QR codes: readable colours, the real-size SVG, the PNG, file names
node --test tests/js/editor-layout.test.mjs # the editor's layout in Chrome or Edge (set CHROME_BIN for another browser)
node --test tests/js/visitor-map.test.mjs   # the visitor map in Chrome or Edge
```

Manual checks: [guide 41](../guide/TestByYourself/41_map_service_and_api_keys.md) (import, 3D signs, keys), [guide 42](../guide/TestByYourself/42_map_graph_checkpoints_and_routes.md) (graph, QR codes, routes, closures), [guide 43](../guide/TestByYourself/43_mall_map_embed_and_docs.md) (the embedded map in the Smart Mall app, `/docs`), [guide 45](../guide/TestByYourself/45_map_editor.md) (the map editor: points, QR codes, paths, graph changes, node names and details) and [guide 46](../guide/TestByYourself/46_ar_directions.md) (AR directions on an Android phone, and the preview on a computer) and [guide 48](../guide/TestByYourself/48_map_service_look.md) (the indoor look of every page, the 3D editor and the embedded map) and [guide 49](../guide/TestByYourself/49_map_hide_and_hours.md) (hiding signs, advertisements, doors and facilities, and their opening hours) and [guide 52](../guide/TestByYourself/52_map_editor_lists_and_views.md) (the editor's QR codes, Raw map, closures, hidden catalogue and hidden-items view) and [guide 53](../guide/TestByYourself/53_map_qr_codes_per_map.md) (checking, colouring, naming, printing and downloading a map's QR codes) and [guide 54](../guide/TestByYourself/54_shop_directory_sync.md) (shops from the Smart Mall app: attaching, assigning entrances, shared opening hours, sync, refusals).
