# Map content registration: shops, facilities, ads and signs

The Smart Mall app (port 8000) keeps the records. An administrator places them on a map in the map service's 3D editor (port 8100). A mall can run before it has a map.

This note is the plan and the log for this work. **Read it first when the work resumes.** Tick a box only when the code, the automatic tests and the manual guide all agree.

| | |
|---|---|
| Started | 2026-12-06 |
| Branch | `feature/ISM-197-map-content-registration` (from `main` at `e6c0ec5`) |
| Jira | **ISM-197** shops (EPIC-15, ISM-184), **ISM-94** facilities (subtask of ISM-92, EPIC-09), **ISM-198** ads and signs (new story under ISM-184, created 2026-12-06). One story per commit |
| Rules | Commit locally slice by slice; no push, no merge, no AI co-author line (AGENTS.md). The user's uncommitted changes that were on `main` stay out of these commits |
| Decision to record | D-033 (this design), in [DECISIONS.md](DECISIONS.md) |

---

## 1. Checklist

Legend: `[x]` done · `[>]` in progress · `[ ]` not started · `[!]` blocked.

### Step 0: Read and plan
- [x] 0.1 Read AGENTS.md, CONTRIBUTING.md, 00_START_HERE and its reading order, DECISIONS (D-013, D-014, D-015, D-024, D-032), CONFLICTS (C-04), 07_API_CONTRACTS, 08_SECURITY, 09_TESTING and the five module READMEs
- [x] 0.2 Jira: ISM-197 and ISM-94 confirmed; ISM-198 created for ads and signs (the user chose a new story because ISM-188 stays deferred by D-024)
- [x] 0.3 Feature branch created
- [x] 0.4 Traced the current flows in both apps (section 2)
- [x] 0.5 This progress note written and linked from [PROGRESS.md](PROGRESS.md)
- [x] 0.6 Decision D-033 written in DECISIONS.md; the C-04 row of CONFLICTS.md updated (ads and signs as display content are defined; sales, billing and campaigns stay open)

### Slice 1 (ISM-197, map service): register a shop with the mall's own maps
- [x] 1.1 Migration `map_content_detachments` (records an intentional detach)
- [x] 1.2 `ShopDirectory::register()`: save the details (versioned), attach to every *designated* map that has no detach record
- [x] 1.3 Route `PUT /api/v1/shops/{shopId}` (shops:sync); an explicit attach clears the detach record; detach writes it
- [x] 1.4 Editor: a shop attached with no entrance is in the Shop selector (test)
- [x] 1.5 Tests: `ShopSyncApiTest` (register, repeat, no designated map, grant without editor role, editor handover, detach then register, another mall's key, read-only key, stale version), `ShopEntranceEditorTest`
- [x] 1.6 API docs page (`/docs`) and map-service README

### Slice 2 (ISM-197, Smart Mall app): register automatically and backfill
- [x] 2.1 `MapServiceGateway::registerShop()` and `HttpMapServiceGateway`
- [x] 2.2 `SyncShopToMapService`: an active shop is *registered* (PUT); any other shop is only *updated* (PATCH)
- [x] 2.3 `php artisan maps:register {mall} [--only=shops]` (facilities and displays are added by slices 4 and 6), safe to run again
- [x] 2.4 Tests in `ShopSyncTest`: approve, admin activate, pending, reject, rolled-back transaction, rename before first attach, duplicate delivery, read-only key, no key, map down then up, backfill twice
- [x] 2.5 Manual guide [54_shop_directory_sync.md](../guide/TestByYourself/54_shop_directory_sync.md) extended
- [x] 2.6 Commit `ISM-197 feat(maps): ...`

### Slice 3 (ISM-94, map service): facility API, ability and editor link
- [x] 3.1 Migrations `map_facilities`, `map_facility_attachments`, `map_facility_links`
- [x] 3.2 Ability `facilities:sync` (`ApiKey::ABILITIES`, API keys page, `api-key:create --ability`); never given to existing keys
- [x] 3.3 `FacilityDirectory` service plus API: list, register or update, explicit attach, detach
- [x] 3.4 3D editor: list the registered facilities (placed, not placed, moved); link to or unlink from a node (administrator session)
- [x] 3.5 Routing: `facility-id:<id>`; linked facilities in `facility:` and `facility-type:`; moved ones are not destinations
- [x] 3.6 Tests: API, authorisation, same name twice, rename, floor moved, unlink keeps the graph, imported anchors unchanged
- [x] 3.7 API docs and README

### Slice 4 (ISM-94, Smart Mall app): facility sync
- [x] 4.1 Migration: `facilities.directory_version`
- [x] 4.2 `FacilityService` writes in transactions, raises the version, dispatches `FacilityDirectoryChanged` after commit
- [x] 4.3 Listener `SyncFacilityToMapService`, gateway methods, `maps:register --only=facilities`
- [x] 4.4 Tests (facility admin, finder, sync)
- [x] 4.5 Manual guide [18_facility_finder_and_admin.md](../guide/TestByYourself/18_facility_finder_and_admin.md) extended
- [x] 4.6 Commit `ISM-94 feat(maps): ...` (72e81fc, with slice 3)

### Slice 5 (ISM-198, map service): ad and sign content, placed in the editor
- [x] 5.1 Migrations: `map_displays` (with `removed_at`, so a removed display is never registered again), `map_display_attachments`; `annotations.map_display_id` (nullable, unique per map)
- [x] 5.2 Ability `displays:sync`; `DisplayDirectory` service; API: list, register or update, remove, explicit attach and detach
- [x] 5.3 Pictures stored once per display (`displays/<row id>/<sha256>.<ext>`; the same bytes keep the file), served by signed links (`files.display-picture`)
- [x] 5.4 Annotations linked to a display take their content from it (copied onto the annotation on every display update, picture served from the display): presenter, embed, `/annotations`, `annotations:write`; editor saves never overwrite it; Mall updates never move a placement or advance the editor revision. AR reads no signs
- [x] 5.5 Editor: **Mall ads and signs** list (placed and not placed, search); clicking a row that is not placed arms the wall or floor placement; **Unplace** (the Delete button of a placed one); kind, text, second line, picture, hours and hidden are read-only in **Selected**; after a save the editor shows the content the map service has
- [x] 5.6 Tests: new `DisplaySyncApiTest` (11: register, no editor role, place, `annotations:write` keeps the content, stale editor tab, pictures, hidden and schedule, unplace and detach, placed twice, remove, stale and other mall and other abilities, new map version); the existing annotation, node tie and visibility tests unchanged and passing; JS tests for the list in `map-lists.test.mjs`
- [x] 5.7 API docs (`/docs`: contents, endpoints, `#displays`, 409 reasons) and README (item 10, API rows, `display_id`)

### Slice 6 (ISM-198, Smart Mall app): mall administrators manage ads and signs
- [x] 6.1 Migration `map_displays` (MallOwnerAdmin); model, factory, `MapDisplayService` (gate `administer-mall`; a removed one stays as a record that can no longer be changed)
- [x] 6.2 Pages: list, create, edit (type, text, second line, picture, schedule, hidden), **Remove**; sidebar **Map ads & signs** under Operations
- [x] 6.3 Event `MapDisplayChanged` (after commit), queued listener `SyncMapDisplayToMapService` (MallOwnerAdmin), gateway methods, `maps:register --only=displays` through the `MapContentSource` contract (MapsNavigation must not depend on MallOwnerAdmin)
- [x] 6.4 Tests: authorisation (another mall 404), validation (also a file that is not a picture), picture replace and remove, sync outcomes
- [x] 6.5 New manual guide `58_map_ads_and_signs.md` (55 to 57 were taken by other work)
- [x] 6.6 Commit `ISM-198 feat(maps): ...` (1c55f1e, with slice 5)

### Slice 7: Check the whole workflow
- [ ] 7.1 Full suites of both apps; map-service JS tests; `vendor/bin/pint --dirty` in both apps
- [ ] 7.2 [14_automated_tests.md](../guide/TestByYourself/14_automated_tests.md) and the guide index
- [ ] 7.3 [07_API_CONTRACTS.md](07_API_CONTRACTS.md), the module READMEs, PROGRESS.md
- [ ] 7.4 The six scenarios in section 6 shown by named tests (evidence in section 7)

### Queued after this work (user request, 2026-12-06)
- [ ] Q1 Put the map service's demo maps in the repository so a teammate sees the same demo data. The user chose "commit demo maps to the repo" over a shared zip or exposing this PC. **Blocked until decided:** a Jira key, and either Git LFS or a smaller demo map (the map files are about 146 MB; the map database is 640 KB). The demo has 4 maps, 47 signs, QR codes and 3 keys. Keys must never be committed.

**Current step:** Slices 5 and 6 done, committed together as ISM-198. **Next:** Slice 7. **Blockers:** none for slices 1 to 7; Q1 needs the decisions listed above.

---

## 2. Findings: how it works today (2026-12-06)

### 2.1 Shops

| Step | What happens | Code |
|---|---|---|
| A shop owner applies | A **draft** shop, an owner membership and a **pending** application are created. Nothing reaches the map service: `ShopService::create` sends no event | `app/Modules/ShopOwnerOperations/Services/ShopApplicationService.php` `apply()`; `app/Modules/MallShopDirectory/Services/ShopService.php` `create()` |
| The mall approves | `changeStatus(Active)` raises `shops.directory_version` and dispatches `ShopDirectoryChanged` (after commit) | `ShopApplicationService::approve()`; `ShopService::changeStatus()`, `directoryChanged()` |
| The mall rejects | `changeStatus(Archived)`, the same event | `ShopApplicationService::reject()` |
| The mall office creates a shop directly | A draft; **Activate** calls `changeStatus(Active)` | `app/Modules/MallOwnerAdmin/Services/TenantAdministrationService.php` `create()`, `activate()` |
| Name, unit or hours change | The version goes up and the event is sent | `ShopService::updateProfile()`, `assignUnit()`, `releaseUnit()`, `setOpeningSchedule()` |
| Delivery | A queued listener runs only for malls with their own key (`MAP_SERVICE_KEYS`). It reads the shop when it runs and **only updates** it (`PATCH /api/v1/shops/{id}`). `not_attached` and `missing_ability` count as done; other 401, 403, 404 and 422 answers fail the job; other errors retry (6 tries) | `app/Modules/MapsNavigation/Listeners/SyncShopToMapService.php`; `DirectoryLookupService::mapDetails()` (no hours unless active) |
| First attach | **By hand only:** `php artisan maps:shops attach <map> <mall>` | `app/Modules/MapsNavigation/Console/ManageMapShops.php` |
| Map service | Attach (the first mall to change a map's shops becomes its **editor**), update (never attaches), assign or clear an entrance, detach (409 `still_assigned`) | `map-service/app/Http/Controllers/Api/ShopController.php`, `app/Services/ShopDirectory.php`, `EntranceShops.php` |
| Placement | In the 3D editor, a shop entrance's Shop selector lists the map's attached shops; saving sends the shop id | `map-service/public/viewer/viewer.js` (`shopSelector`, `entranceShopUrl`); `ShopEntranceEditorTest` |

**The gap:** nothing attaches a shop automatically. A newly approved shop never reaches the map unless someone runs `maps:shops attach`.

### 2.2 Ads and signs

- They exist only in the map service, in `annotations`, **one row per map**. Each row holds both the content (text, second line, colours, picture, hide, hours) and the placement (floor, x, y, z, yaw, mount, width, lift, node tie). Code: `map-service/app/Models/Annotation.php`, `app/Services/AnnotationStore.php`.
- The 3D editor saves **every** annotation at once: `PUT /admin/maps/{map}/annotations` → `AnnotationStore::replaceAll()`. A revision number guards it (`mall_maps.annotation_revision`; a mismatch answers 409). Any other write also moves the revision on.
- `annotations:write` (`POST`, `PUT` and `DELETE /api/v1/maps/{map}/annotations`) needs every placement field and works only on published maps.
- The Smart Mall app only reads signs (`MapServiceGateway::annotations()`). It has no table or page for ads or signs. D-015 left "advertising placements" unbuilt; D-024 put ISM-188 (ads with on-time tracking) off until production.
- Pictures are stored per map (`<map dir>/images/…`, under 1 MB, PNG, JPEG or WebP data URL) and served by `FileController` behind signed links.

### 2.3 Facilities

- **Smart Mall app:** `facilities` (MallShopDirectory, D-013) has id, floor, name, type, accessible, status (`open`, `temporarily_closed`, `archived`) and location note. Mall administrators edit them at `/mall-admin/{mall}/facilities` (`app/Modules/ParkingFacilities/Http/Controllers/FacilityAdminController.php` → `app/Modules/MallShopDirectory/Services/FacilityService.php`). Creates and updates use **no transaction, version or event**. Visitors use the finder at `/malls/{mall}/facilities`.
- **Map service:** `map_facility_anchors` (map, facility name, type, node) are written from the imported package or from editor points. Routes use `facility:<name>` and `facility-type:<type>` (`map-service/app/Services/Routing/PlaceResolver.php`).
- **Not built yet:** a facility API, any link between the two records, or an ability for facilities.

### 2.4 API keys today

The abilities are `maps:read`, `annotations:write`, `graph:write` and `shops:sync` (`map-service/app/Models/ApiKey.php`). A key may name one Smart Mall mall (`mall_id`) and is granted chosen maps. A map's shop list has one editor mall (`mall_maps.shop_editor_mall_id`), set by its first shop change or by **Set shop editor** on the Maps page. A new map version keeps it (`ShopDirectory::copyInto`). In the Smart Mall app, `MAP_SERVICE_KEYS` holds each mall's own key and `MAP_SERVICE_KEY` is the shared key, used only for viewing.

---

## 3. Design

### 3.1 Which map gets the mall's records

A map is a mall's **designated map** when both are true:
1. the mall's own key reaches the map (granted to it, or a key from before grants), **and**
2. the map's editor mall (`mall_maps.shop_editor_mall_id`) is that mall.

A grant alone is never enough, so registration never claims a map nobody edits yet. The editor role comes only from an explicit act: **Set shop editor** on the Maps page, or an explicit attach on that map (`maps:shops attach`, `PUT /maps/{map}/shops/{id}`). When the role is handed to another mall, the old mall's registrations stop reaching that map at once. A new map version keeps its editor, so it stays designated.

The editor mall now decides a map's whole directory: shops, facilities, and ads and signs. The column keeps its name. The Maps page explains that the role covers all three.

**New configuration:** none in the Smart Mall app. The only new key settings are the two abilities `facilities:sync` and `displays:sync`, which an administrator grants on the API keys page.

### 3.2 Who owns which field

#### Shop

| Field | Edited in | How it reaches a map |
|---|---|---|
| Stable id `shop_id` (UUID) | Smart Mall app | URL of every call |
| Name, unit codes, opening schedule, time zone (the mall's) | Smart Mall app (`ShopService`) | Register or update, versioned |
| Which maps list it | Map service: automatic attach to designated maps; explicit attach and detach | `PUT /shops/{id}` register; `PUT` and `DELETE /maps/{map}/shops/{id}` |
| Entrances, their position, walkways, main door | 3D editor | — |
| Entrance → shop link | 3D editor (Shop selector) or `PUT /maps/{map}/entrances/{node}/shop` | by stable id |
| Entrance's own hide and "outside hours" settings | 3D editor | — |

What happens in each state:

| State | Result |
|---|---|
| Not placed (no entrance linked) | Listed in the editor's selector and in `GET /maps/{map}/shops`. Not a route destination; `shop:<id>` answers `unknown_place` |
| Suspended, draft or archived | Sent with `schedule: null`, so linked entrances show closed. Not registered with new maps |
| Detached on purpose | Writes a detach record, so later edits never re-attach it there. Only an explicit attach does |
| Entrance cleared | The entrance and its walkways stay |

#### Facility

| Field | Edited in | How it reaches a map |
|---|---|---|
| Stable id `facility_id` (UUID) | Smart Mall app | URL |
| Name, type, floor code, accessible, status, location note | Smart Mall app (`FacilityService`) | Register or update, versioned (`facilities.directory_version`) |
| Which maps list it | As for shops (designated maps, detach record) | |
| Node it stands on | 3D editor only (administrator session); **no API key can set it** | `PUT` and `DELETE /admin/maps/{map}/facilities/{id}/node` |
| Imported or editor-made anchors | Map service, unchanged | |

What happens in each state:

| State | Result |
|---|---|
| Not placed | Listed in the editor and in the Smart Mall finder. Not in `/places`, not a destination |
| `temporarily_closed` | Listed as closed. Not chosen by `facility-type:`; `facility-id:` answers `closed` |
| `archived` | Not a destination; the link is kept, so restoring it needs no new placement |
| Floor changed in the Smart Mall app while linked | The link stays but becomes **moved**: not a destination and not in `/places`, and the editor says "moved to floor X: place it again". This rule is checked whenever places are read, so visitors are never sent to the old floor. Floors are matched by code (Smart Mall `floors.code` = map `floor_code`) |
| Unlinked | Removes only the link row. The node, its walkways and any imported anchor on it stay |

#### Ad or sign ("display")

| Field | Edited in |
|---|---|
| Stable id `display_id` (UUID) | Smart Mall app |
| Type (`advertisement` or `shop_sign`), text (≤ 60), second line (≤ 80), picture, display schedule, hidden | Smart Mall app (mall administrators) |
| Floor, x, y, z, facing, mount (wall or floor), width, lift, node tie, colours, unit code | 3D editor |

What happens in each state:

| State | Result |
|---|---|
| Not placed | A row in `map_displays` plus an attachment, with **no annotation row**, so no visitor path can ever draw it. Listed in the editor's "Mall ads and signs" |
| Placed | One annotation row with `map_display_id`. Its content always comes from the display, and editor saves cannot change it |
| Hidden (Smart Mall app) | Visitors do not see it; the placement is kept, so unhiding shows it in the same place |
| Schedule | `null` means always shown; otherwise the shared schedule format, outside its hours hidden. Read in the mall's time zone |
| Unplaced (editor) | The annotation row is deleted; the display stays attached and listed as not placed |
| Removed (Smart Mall app) | The display record, its attachments and its placements are deleted on the map service. The Smart Mall row is kept, marked removed, and cannot be edited |
| Detached (editor or API) | 409 `still_placed` while it is placed; afterwards a detach record stops automatic re-attach |

The existing map-only annotations (no `map_display_id`) work exactly as before. The editor edits all their fields and `annotations:write` keeps working.

### 3.3 The API (all under `/api/v1`; every call checks the key's `mall_id` and its granted maps)

| Method and path | Ability | Body | Answer |
|---|---|---|---|
| `PUT /shops/{shopId}` (new) | `shops:sync` | shop details (D-032) | 200 `{data, details, maps: [ids it is on], attached: [ids newly attached], skipped: [{map_id, reason: detached}]}`. `maps: []` when the mall has no designated map. Repeating it is safe |
| existing shop routes | `shops:sync` | unchanged | Explicit attach also deletes the detach record; detach writes one |
| `GET /maps/{map}/facilities` | `facilities:sync` | | `{data: [{facility_id, name, facility_type, floor_code, is_accessible, status, location_note, version, node_code, placement: placed\|not_placed\|moved}], editor_mall_id}` |
| `PUT /facilities/{facilityId}` | `facilities:sync` | `{name, facility_type, floor_code, is_accessible, status, location_note, version}` | as for `PUT /shops/{id}` |
| `PUT /maps/{map}/facilities/{facilityId}` | `facilities:sync` | facility details | 201 or 200; 403 `not_editor` |
| `DELETE /maps/{map}/facilities/{facilityId}` | `facilities:sync` | | 204; 409 `still_linked` |
| `GET /maps/{map}/displays` | `displays:sync` | | `{data: [{display_id, kind, text, subtitle, picture, schedule, hidden, version, placement: placed\|not_placed, annotation_id}], editor_mall_id}` |
| `PUT /displays/{displayId}` | `displays:sync` | `{kind, text, subtitle, picture: "data:image/…;base64,…" \| null, schedule \| null, hidden, version}` | as for `PUT /shops/{id}` |
| `DELETE /displays/{displayId}` | `displays:sync` | | 204: the display and its placements are removed from every map |
| `PUT` and `DELETE /maps/{map}/displays/{displayId}` | `displays:sync` | | Explicit attach and detach; 409 `still_placed` |

- **Versions:** every register or update carries a version that only grows. Higher saves (`created` or `updated`), equal is `unchanged`, lower is `stale` and is ignored.
- **Pictures:** every update sends the whole current state. `picture` is the full picture (≤ 1 MB) or `null` for none. The map service keeps the bytes it already has when the SHA-256 is the same. Replacing a picture is simply a new picture with a higher version.
- **New abilities:** `facilities:sync` and `displays:sync` are never implied by another ability and are never added to existing keys; an administrator ticks them on the API keys page. Neither one allows graph writes, entrance moves or any change to a placement.

**Compatibility:**
- `PATCH /shops/{id}`, `annotations:write`, and the existing places `facility:` and `facility-type:` keep their behaviour.
- `facility-id:<id>` is a new place kind.
- An existing key needs no change for shops; for facilities and displays it needs the new ability.

**Example 1: register an ad that is not placed yet**

```http
PUT /api/v1/displays/3f0b7c1e-2a4d-4f7a-9d61-0c5e8a1b2c3d
Authorization: Bearer <the mall's own key>
{"kind":"advertisement","text":"Winter sale","subtitle":"Level 1, all week","picture":null,
 "schedule":{"type":"daily","opens":"10:00","closes":"21:00"},"hidden":false,"version":1}
→ 200 {"data":{"display_id":"3f0b…","placement":"not_placed",…},"details":"created",
       "maps":["60c6efd9-…"],"attached":["60c6efd9-…"],"skipped":[]}
```

**Example 2: change its content (a new picture)**

```http
PUT /api/v1/displays/3f0b7c1e-2a4d-4f7a-9d61-0c5e8a1b2c3d
{"kind":"advertisement","text":"Winter sale","subtitle":"Level 1, all week",
 "picture":"data:image/png;base64,iVBORw0…","schedule":{"type":"daily","opens":"10:00","closes":"21:00"},
 "hidden":false,"version":2}
→ 200 {"details":"updated","maps":["60c6efd9-…"],"attached":[],…}
```

The placement, the node tie and the editor's annotation revision do not change.

**Example 3: link it in the editor (administrator session, not an API key)**

1. In **Mall ads and signs**, choose "Winter sale" and press **Place**.
2. Click a wall. The editor saves its annotations as before (`PUT /admin/maps/{map}/annotations`), now with `"display_id":"3f0b…"` on the new item.
3. The server keeps the editor's placement fields and takes the text, picture, schedule and hidden state from the display.

Facilities are linked in the same way: **Link to node** sends `PUT /admin/maps/{map}/facilities/{facilityId}/node {"node_code":"G-N0012"}`.

### 3.4 Smart Mall app side

| Resource | Owner | Version and event | Listener (queued, 6 tries, waits 10 s … 1 h) |
|---|---|---|---|
| Shop | MallShopDirectory (unchanged) | `shops.directory_version`, `ShopDirectoryChanged` | MapsNavigation `SyncShopToMapService`: register when active, update otherwise |
| Facility | MallShopDirectory | new `facilities.directory_version`, new `FacilityDirectoryChanged` (after commit) | MapsNavigation `SyncFacilityToMapService`: always register (an archived facility is sent with `status: archived`) |
| Ad or sign | MallOwnerAdmin (new table `map_displays`, outside the ERD; D-033) | `map_displays.content_version`, `MapDisplayChanged` (after commit) | MallOwnerAdmin `SyncMapDisplayToMapService` (an orchestrating module may use the MapsNavigation contract): register when active, remove when removed |

- Writes always use the **mall's own key** from `MAP_SERVICE_KEYS`. `MAP_SERVICE_KEY` stays read-only and never sends a record.
- **Backfill:** `php artisan maps:register {mall} [--only=shops,facilities,displays]` registers every active shop, every facility that is not archived and every active display. It is safe to run any number of times.

### 3.5 Outcomes when sending

| Kind | Cases | Listener | `maps:register` |
|---|---|---|---|
| Expected skip | The mall has no own key; `missing_ability` (the key only views); `not_attached` on PATCH; no designated map (`maps: []`); a detach record; `unchanged` or `stale`; the job's version is older than the record's | Done, nothing logged as an error | A line saying why |
| Refusal that needs action | 401 bad or revoked key; 403 `no_mall`; 404 map not granted; 422 invalid data | Fails at once (`failed_jobs`) | Error, exit code 1 |
| Retry | Cannot connect, 5xx, 429 | Retried with waits | Error; run it again |

The record in the Smart Mall app is saved before anything is sent, and stays saved whatever happens to the sending.

---

## 4. Slices and acceptance criteria

The checklist in section 1 is the order. For each slice:

- **Slice 1:** a register call attaches to designated maps only; a grant without the editor role attaches nothing; repeated calls change nothing; a detached shop stays detached; another mall's key or a read-only key is refused and changes nothing. Tests: `map-service/tests/Feature/ShopSyncApiTest.php`, `ShopEntranceEditorTest.php`.
- **Slice 2:** approving or activating a shop registers it once, after commit; pending, rejected or rolled back sends nothing; `maps:register` run twice gives one attach. Tests: `tests/Feature/Modules/MapsNavigation/ShopSyncTest.php`. Manual: guide 54.
- **Slice 3:** facility API with `facilities:sync`; two facilities with the same name stay separate; only a linked facility routes to its node; a moved facility is not a destination; unlinking keeps the graph. Tests: new `map-service/tests/Feature/FacilitySyncApiTest.php`, `RouteApiTest.php`.
- **Slice 4:** facility create, update and archive send after commit; the local record survives an outage. Tests: `tests/Feature/Modules/MapsNavigation/FacilitySyncTest.php` and the facility admin and finder tests. Manual: guide 18.
- **Slice 5:** a display not placed is invisible to visitors and listed in the editor; a content update keeps the placement; a stale editor save keeps the newer content. Tests: new `DisplaySyncApiTest.php`, `AnnotationApiTest.php`, `AnnotationNodeTieTest.php`, `VisibilityTest.php`, `tests/js/annotations.test.mjs`.
- **Slice 6:** mall administrators manage their mall's displays only (another mall answers 404); picture replace and remove work; changes sync after commit. Tests: new `tests/Feature/Modules/MallOwnerAdmin/MapDisplayAdminTest.php`. Manual: guide 58.

---

## 5. Open points and assumptions

- Smart Mall floor codes and map floor codes are assumed to be the same codes (for example `G`). A facility whose floor code is not on the map is never a destination.
- One placement per display per map.
- Colours, width and unit code of a display's placement stay with the editor.
- Keeping the map service's Neon database and its local `database.sqlite` the same after the 2026-12-07 merge (section 7) is open. Proposed: Neon is the live copy, and a map-service command copies it to the local file, run by hand or on a schedule. Needs a Jira key and the user's choice.
- The throw-away map databases in manual guides set `DB_CONNECTION` and `DB_DATABASE` only. A `DB_URL` in `map-service/.env` wins over them, so on a machine whose `.env` names Neon they would write to Neon. Guide 58 also sets `DB_URL` and checks the driver first; guides 18 and 54 still need that fix.

## 6. Scenarios to prove (section 7 names the test for each)

| Scenario | Expected result |
|---|---|
| The mall approves a shop before it has an entrance | The shop appears once in the right map's selector. After placement, its entrance shows the Smart Mall name and hours |
| The mall creates an ad before placement | The editor lists it. Visitors see it only after placement, and only when its schedule and visibility allow |
| The mall replaces an ad's picture while an editor has the map open | The new picture survives the editor's save; the placement and node tie survive the content update |
| Two facilities with the same name, then one is renamed | Their ids stay separate; only the linked one routes to its node |
| No map at first; one is connected later; sync runs twice | The local records survive; eligible records appear once on the designated map |
| A read-only key, another mall's key, a stale update or a rolled-back transaction tries a change | The protected data and the placement keep their correct state; temporary outages recover |

## 7. Verification log

| Date | Command | Result |
|---|---|---|
| 2026-12-07 | map-service `php artisan test --compact tests/Feature/ShopSyncApiTest.php` | 21 passed (9 new register cases) |
| 2026-12-07 | map-service `php artisan test --compact` (full suite) | 309 passed, 2474 assertions |
| 2026-12-07 | Found while testing slice 1 | Three existing tests (`ShopSyncApiTest` editor handover, two `ShopEntranceEditorTest` routes) failed outside 10:00–22:00 Dhaka time, also on a clean checkout of `e6c0ec5`. Their clock is now fixed at 12:00 Dhaka |
| 2026-12-07 | `php artisan test --compact tests/Feature/Modules/MapsNavigation/ShopSyncTest.php` | 16 passed (9 new: approve, reject, activate, rollback, rename before a map, outage and duplicate, view-only key, backfill twice, backfill refusals) |
| 2026-12-07 | `php artisan test --compact` (Smart Mall app, full suite) | 1313 passed, 3 skipped |
| 2026-12-07 | `python DOCS/maintenance/validate_docs.py` | PASS |
| 2026-12-07 | map-service `php artisan test --compact tests/Feature/FacilitySyncApiTest.php` | 9 passed: register, repeat, stale version, another mall's key, view-only key, editor link and unlink, wrong floor, floor moved, closed and archived as destinations |
| 2026-12-07 | map-service `php artisan test --compact` (full suite, slices 1 to 3) | 318 passed, 2620 assertions |
| 2026-12-07 | map-service `node --test tests/js/<file>` (each of the 11 files) | 77 passed, 0 failed (2 new facility list cases) |
| 2026-12-07 | `php artisan test --compact tests/Feature/Modules/MapsNavigation/FacilitySyncTest.php` | 7 passed: create, each change versioned, admin page, rollback, queue and no key, outage and refusals, backfill twice |
| 2026-12-07 | `php artisan test --compact` (Smart Mall app, full suite, slices 1 to 4) | 1320 passed, 3 skipped |
| 2026-12-07 | `vendor/bin/pint --dirty` in both apps; `python DOCS/maintenance/validate_docs.py` | passed; PASS |
| 2026-12-07 | map-service `php artisan test --compact tests/Feature/DisplaySyncApiTest.php` | 11 passed |
| 2026-12-07 | map-service `php artisan test --compact` (full suite, slices 1 to 5) | 357 passed (a first run had random missing-file failures: another session's tests ran at the same time and share `storage/framework/testing/disks/local`; the rerun is clean) |
| 2026-12-07 | map-service `node --test tests/js/<file>` (each of the 12 files) | 81 passed, 0 failed (2 new display list cases) |
| 2026-12-07 | Incident | `php artisan migrate:fresh --env=testing` in map-service ran against the Neon database of `.env` (no `.env.testing` exists) at 20:42 UTC and emptied it. Reported to the user; restoring is the user's decision. Never run database commands in map-service; `php artisan test` uses in-memory SQLite |
| 2026-12-07 | Recovery, at the user's request that both databases hold the same data | Both copies backed up first. Local's 4 maps, 47 signs, 3 keys and the graph tables copied into Neon. Neon's map Lsh45, imported again after the wipe, moved its floor ids to 16 and 17 and was copied into the local file, which also got the 3 new tables' migrations only. A row-by-row comparison of every shared table: the same. Only `camera_views`, another branch's table, is local only |
| 2026-12-07 | `php artisan test --compact tests/Feature/Modules/MallOwnerAdmin/MapDisplayAdminTest.php` | 8 passed, 78 assertions |
| 2026-12-07 | Both apps' full suites on a clean worktree of `13abd81` holding only slices 5 and 6 (other sessions' uncommitted work left out) | Smart Mall app: 1335 passed, 3 skipped, 6 failed. Map service: 320 passed, 9 failed. The same 15 fail on `13abd81` without these slices: the demo seeder tests, the map page's floor rows, `Dom\HTMLDocument` missing in this PHP, the admin pages' theme and wording, and the GLB import message |
| 2026-12-07 | map-service `node --test tests/js/<file>` (each of the 11 files on that worktree) | 79 passed, 0 failed |
| 2026-12-07 | `vendor/bin/pint` on the changed files in both apps | passed |
