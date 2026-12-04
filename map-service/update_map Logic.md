# Map logic

## From scan to visitor map

## API key: Embedded map allowed on

This is the allowed website origin that may display this service's map inside an iframe. An origin is the protocol, hostname and port, with no path. For local Smart Mall, `http://127.0.0.1:8000` means the main app at that address can embed the map. The value controls the iframe's browser security policy (`frame-ancestors`). Without an allowed origin, the service refuses to create an embed link. This setting does not grant the visitor an API key or add routes to the map.

The origin list is not API-key authentication. A holder of a valid key can call the API endpoints permitted by that key's abilities, including from a non-browser client. The origin list controls which websites a browser allows to show the map in a frame. API key abilities and active status protect API calls; allowed origins protect where the visitor-facing map can be displayed.

## Requested map administration changes

These product requirements were gathered in the current discussion. They describe requested work, not implemented behavior.

- **Maps page:** Show each map's name, publication status and assigned mall or recipient label, contents, and actions. Hide the separate Points and paths action because those tools are also in the 3D editor. Keep publish, QR codes, and the other map actions.
- **GLB import:** Import a GLB selected through the file picker. Start as a draft, use the file name without extension as the editable default map name, and omit mall assignment and publishing from import. Remove the Raw scene section. Make imported maps searchable.
- **Map editing:** Keep point, path, and graph editing in 3D. Show map-related QR codes and closures from the 3D editor. Add a Raw map view, verify the signs and advertisements list includes every annotation, and add searchable hidden-item catalogues where admins manage map contents.
- **Closures:** Organize closures by map, list available start and end nodes for walkways, and offer the same closure controls in the 3D editor.
- **API keys:** One key may be authorized for one or multiple selected maps. Show its recipient mall name, map access, active and expiry status, abilities, allowed display origins, and actions. Allow copying the key by clicking it. Create keys with map selection, recipient mall name, abilities (maps:read on by default, annotations:write and graph:write optional), expiry, and allowed origins. Expiry renewal preserves the same key. Editing the recipient label must not change which maps the key can access.
- **QR administration:** Put QR codes under their map instead of a global checkpoints tab. A new or repositioned code is marked created new or moved until an admin marks it checked. Provide a mark-all-checked action. Set a default QR background colour for the recipient mall and optional per-code overrides. Changing colour or label must leave the QR target and scan result unchanged. A QR detail page shows the code and offers print and download actions. Renaming syncs to its map label.
- **Hidden items:** Admins can hide or show map items through an editable, searchable hidden-items catalogue. Public visitor APIs must omit hidden items. Define and test route behavior for hidden graph nodes and walkways so routing never exposes a hidden destination or traverses a hidden walkway.

## Do we need Points and paths?

This page fills gaps in an imported floor scan and navigation package. A **point** adds a destination or checkpoint the export missed, with a stable route key. A **path** adds a missing walkable connection between places or joins an unconnected point to the existing network. The **Graph** tools adjust imported nodes and walkways. **Node names** label junctions for administration.

The example Niagara 2Floor map already has 94 imported nodes, 92 walkways, and four QR codes. Its zero custom points and paths means the package supplied those basics. The page is optional while the imported routes and destinations work. Add a point when a destination or QR checkpoint is missing. Add a path when a corridor, entrance approach, or connection is missing or wrong. Use the Graph editor to correct an existing connection. Advertisements are placed in the separate 3D signs and advertisements editor, not on this page.

The 3D editor already adds, moves, edits and deletes points and paths, and its graph inspector edits the navigation graph and node names. The separate Points and paths page repeats most of those jobs through coordinate forms and lists. It is useful for exact X/Y entry and editing objects in a table when 3D placement is awkward. It is optional, not a second workflow an admin must complete. If coordinate entry is not needed, simplify the Maps page by linking only to the 3D editor and remove the duplicate page after checking its other callers.

1. An administrator can preview a raw GLB in Three.js. To create an editable map today, the importer reads a package containing `map_package.json` and the floor assets it references. Blender can prepare this package.
2. Laravel copies the assets into private storage and builds the navigation graph from the package. Editor changes are stored separately from the GLB.
3. After publication, the visitor page opens the 2D plan. Selecting **3D** loads the selected floor’s GLB through a signed URL. When a visitor requests directions, the routing service finds a path through the graph and the viewer draws the portion on the displayed floor.

## How objects keep their location

The editor converts a click into a position in the map’s coordinate system. The map ID and floor code identify the floor. X and Y locate a point horizontally in metres, and Z gives its elevation in the map. Rotating the camera changes the view while the saved position stays fixed. Replacement scans need the same origin, scale and orientation for saved positions to line up.

| Object | What determines its position and use |
|---|---|
| Navigation node | A floor and coordinates identify a point that walkways can connect. |
| Shop entrance | A placed point carries the shop unit code. Its graph connection lets a route reach that entrance. |
| Facility | A placed point carries a facility name and type. Its graph connection makes it reachable. |
| Walkway | An ordered sequence of corners defines its shape. Direction, step-free access and closures affect which routes can use it. |
| QR checkpoint | A routing node supplies the visitor’s start. The physical sign also has a position, facing angle, height and printed width for alignment. |
| Shop sign or advertisement | A 3D position, mounting surface, orientation and dimensions place the panel. Text and images supply its content. |

## How a placed point joins a walkway

Saving a point or facility creates a floor-level routing node. The service finds the nearest eligible walkway segment on the same floor by horizontal distance. Within the configured limit (6 m by default), it reuses a nearby endpoint or splits the walkway at the closest position to create a junction. It adds a two-way link between the point and the junction. Outside the limit the point remains unconnected. This geometric check does not test for walls in the GLB. The route planner uses the resulting graph later when someone requests directions.

## Pathway node Z

The point editor previews marker height live. The slider raises or lowers the marker head above its floor anchor, updates the stem and shows metres to two decimal places. Save commits the draft height; Cancel discards it. Moving the draft to another spot keeps its height. This control affects the visual marker independently of the navigation node elevation.

New path corners created in the editor use the selected floor’s elevation as their stored `z_m`. Their height **above that floor** is zero. For example, a floor at 0 m produces a new corner at 0 m. A floor at 4 m produces one at 4 m.

The package importer preserves each imported node’s numeric `z_m`. It does not require that value to equal the floor elevation. A project-wide rule enforcing zero floor-relative height on imported pathway nodes remains an open decision. QR sign height and the small visual offset used to draw a route above the mesh are separate from the pathway node’s stored Z.

## Proposed workflow

**Create editable map from GLB** would let an administrator select a scan, assign a mall and floor, confirm its scale and orientation, then create a draft and draw walkways in the existing editor. Today the raw-scan screen offers preview only.

For a single-floor GLB, the admin can assign one floor code to the entire model. Three.js can then place clicks on the mesh by raycasting. A shelf or table may intercept the ray. For walkway placement on a level floor, use a separate horizontal picking plane at the admin-confirmed floor elevation. Keep mesh picking for wall-mounted signs. Walkable areas and connections still need to be defined.

## Editor issue: missing graph edit

On the Niagara City Mall - Ground Floor map (`f71eb63d-7f27-4c68-9bb8-5f235ab3d780`), the editor displayed “No query results for model [App\Models\MapGraphEdit] 4”. A read-only check found no graph edit with ID 4. The map had 17 graph nodes, zero admin-added points, zero drawn paths, and zero saved graph edits. The three empty lists describe the admin additions; the map still has its imported graph.

The editor uses previously loaded edit URLs for **Edit** and **Undo**. Undo deletes the edit record. A second Undo or a save from a tab opened before deletion can therefore request a missing record. The viewer displays the server error directly. The available logs did not identify the triggering request, so the specific sequence in this incident is unconfirmed.

**Proposed change:** Disable repeat submissions while an edit or undo is pending. When the server reports that a graph edit is gone, refresh the graph and edit list, dismiss the obsolete form, and show “This graph change is no longer available.” Verify with two editor tabs: undo in one, then try saving that same edit in the other. The remaining graph should stay intact.

## Editor issue: moving a sign or advertisement resets its height

The Move handler in [viewer.js](public/viewer/viewer.js) replaces the selected annotation’s saved height offset (`lift_m`) with `defaultLift(kind, mount)` on every successful placement, even on the same surface type. The wall default is zero relative to the clicked point. Floor mounts use the kind’s default height above the stand’s foot. The editor then saves the changed annotation.

**Proposed change:** Preserve the user’s height offset when moving between surfaces of the same type. Verify by setting a floor advertisement to 1.25 m, moving it to another floor position, and reloading. Decide separately how wall-to-floor moves should translate height, since their reference points differ.

## Editing and deleting from the node inspector

An editor-added point owns its graph node. Its inspector offers **Edit point** and **Delete point**, or the corresponding facility, shop entrance or QR code actions. The edit form also offers deletion. Confirming deletes the owning point and refreshes the graph and point list. Links using the deleted key stop resolving. Imported nodes retain the graph's existing removal restrictions.

## Viewer panel

For a selected shop sign or advertisement, **Done** clears its selection and closes its editor. Pending changes continue through the usual autosave flow. Select the item again to resume editing.

The panel starts expanded. Drag its divider horizontally on desktop or vertically on small screens. Focus the divider and use the arrow keys for keyboard resizing. The top-left sidebar button hides the panel to give the map the full viewport; reopening restores the chosen size for the current page. Each section heading folds independently. Opening an editor form reveals its section.

## Shop directory sync and entrance assignment (ISM-197, D-032)

The Smart Mall app owns each shop's stable id (scoped to its mall), its name, its unit codes and its opening schedule. The map service owns each entrance's position, its walkways and which shop it serves. Names and unit codes never identify a shop, and nothing is linked by matching them.

**Keys.** A key names the Smart Mall app mall it serves by that mall's id (`api_keys.mall_id`), apart from its mall-name label, so renaming the mall keeps its grants. The ability `shops:sync` needs that id and is never implied by another ability. It attaches, updates, assigns and detaches shops on the key's own maps, and nothing else: no entrance moves, no walkway or sign changes. Expiry, revocation and map grants apply as for every key. Each mall of the Smart Mall app may have its own key (`MAP_SERVICE_KEYS` there), and the key's abilities decide what the mall may do: `maps:read` views the map, `shops:sync` also keeps the mall's shops on it. A key without the ability is answered 403 `missing_ability`.

**Attached shops.** Each map has its own list of attached shops (`map_shop_attachments`), which may be empty. A shop has one record per mall (`map_shops`: name, codes, schedule, time zone, version), shared by every map it is attached to. A map has one shop list, and one mall edits it (`mall_maps.shop_editor_mall_id`): the first mall to change it, until an administrator hands it to another with **Set shop editor** on the Maps page. Every other key given the map only views the list (403 `not_editor` for a change). The editor attaches its own mall's shops and assigns, clears and detaches any shop on the list. Attaching is safe to repeat. An update reaches every attached map of the key and never attaches a new one. Detaching is refused, with the list of entrances, while any entrance is assigned.

**Entrances.** The link from an entrance to its shop is kept by the entrance's node code (`map_entrance_shops`), because the graph tables are rebuilt on every edit. In the 3D editor the **Shop** field lists the attached shops (search by name or code) and **Unassigned**. An empty list says "No shops attached to this map". Imported doors save with **Save shop**; editor points choose in their form. The server refuses a shop that is not attached to this map. Several entrances may serve one shop, and several may be its main door: `shop:` and `unit:` stand for all of them, and a route goes to whichever is nearest from where it starts, worked out when the route is asked for. Clearing a shop keeps the entrance and its walkways.

**Old entrances.** An entrance with a unit code and no shop shows "unit G-07 (not linked)" and keeps answering `unit:G-07`. An entrance with neither stays in the editor but is no destination for visitors.

**Hours.** Both apps keep one schedule format: no schedule (closed), always, once, daily, weekly or per day, up to four intervals a day, a closing time before the opening time running past midnight. One fixture (`tests/Fixtures/schedule-contract.json`) holds the cases both apps must agree on. The shop owner's form in the Smart Mall app offers the same choices. Hours saved before were converted. A weekly day off is a day without hours; a closure on one date is made by the mall's administrators, who suspend the shop (sent as no hours) and reactivate it after. A linked door opens and closes with its shop, read in the shop's time zone when a visitor asks. Its own hide and "outside its hours" settings stay the map's.

**Sync.** Saving a name, unit, hours or status change raises the shop's version in the same transaction. After the commit a queued job sends the shop's id, name, codes, full schedule, time zone and version, retrying while the map service is down. The map service applies a higher version, answers `unchanged` for the same and ignores a lower one (`stale`), so repeats and late deliveries do no harm. A rename keeps every assignment.

**Visitors.** A linked door is named after its shop. Places list `shops` with their synced name, hours and open-now state, and `shop:<id>` is a place for routes and the embedded map. Hand-written sign text stays as the administrator wrote it.

## Implementation references

- [Package importer](app/Services/PackageImporter.php) and [graph import](app/Services/GraphBuilder.php)
- [Editor placement and path logic](app/Services/MapEditService.php) and [placed point fields](app/Models/MapEndPoint.php)
- [Visitor 3D renderer and route overlay](public/embed/floor-scene.js)
- [Attached shops and entrance links](app/Services/ShopDirectory.php), [links read by node code](app/Services/EntranceShops.php), [the shops:sync API](app/Http/Controllers/Api/ShopController.php) and [schedules and open or closed](app/Services/Availability.php)
