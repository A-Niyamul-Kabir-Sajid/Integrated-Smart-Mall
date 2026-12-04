# Map administration plan (progress)

Branch `feature/ISM-193-map-admin`. Epic ISM-184 (EPIC-15). Started 2026-12-04.
Tick a box when the step is built, tested and has its manual check.

Progress: **5 / 5 stories done**

| Story | Scope | State |
|---|---|---|
| ISM-193 | Maps page, GLB file import, map-oriented closures | done |
| ISM-194 | Map-scoped API keys | done |
| ISM-195 | 3D editor: QR codes, raw map, closures, hidden catalogue | done |
| ISM-196 | Map QR codes page | done |
| ISM-197 | Shop directory sync and entrance assignment (Smart Mall app and map service) | done |

## Decisions and limits (agreed 2026-12-04)

- **One map, many keys.** Every key granted a map uses the same map, navigation graph, nodes, QR codes, closures, signs and advertisements. A key copies nothing and changes nothing per key. It only decides who may read (and, with its abilities, write) that one shared map.
- **Keys and malls (D-030).** A map keeps its mall slug (`mall_ref`, set with **Set mall**), which the Smart Mall app and the printed QR addresses use. A key is granted one or more maps (`api_key_map`). It sees only those maps: `/maps`, `/maps/{id}/…`, `/malls/{slug}`, `/checkpoints/{slug}` and embed links answer 404 for any other map. The **mall name** (MN) on a key is only a label for who received it; editing it changes no access. Keys from before this change have no grants and keep reaching every map, shown as "All maps". New keys must name at least one map. When a mall publishes a new map version, the new version receives the grants of the version it replaces, so the Smart Mall app keeps working.
- **Key secrets.** The service stores only a hash. **Copy** works on the new key while it is shown once, and on the prefix afterwards. A lost key cannot be shown again. **Extend** moves the expiry date and keeps the same secret. **Re-issue** on a revoked key creates a new key with the same maps, MN, abilities and origins, and shows it once. It never reactivates the revoked key.
- **Origins** control which sites may frame the embedded map. They never authenticate API calls.
- **GLB import (D-029).** The maps page imports a `.glb` file chosen in the file picker (64 MB limit, checked for the glTF binary header). The map becomes a draft with one floor `G` at 0 m, the GLB as its 3D model, no plan image and an empty navigation graph. Walkways, points and QR codes are added in the 3D editor. Map names are unique. Blender packages are still imported with `php artisan map:import`.
- **Visitor 2D plan.** A map imported from a GLB has no plan image, so the visitor's 2D view shows only routes, and the 3D view shows the model.
- **QR codes** belong to their map's page. A code's slug never changes on rename or recolour. Only **New address** changes it. Colours tint the background behind the black modules and stay light enough to scan.

## ISM-193: Maps page, GLB import, closures

- [x] Rows: name (click to rename, unique), status (published or draft, then the MN of each active key granting the map, oldest first), contents, actions (Open 3D editor, QR codes, Closures, Publish or Unpublish, Delete, Set mall, Set time zone). **Points and paths** is not linked.
- [x] Import card: only a `.glb` file picker and the name. The name fills itself from the file name without its extension and can be edited. No mall or publish fields.
- [x] Raw scans section removed.
- [x] A search box filters imported maps by name, id or mall.
- [x] `/admin/checkpoints` and its sidebar tab removed; the old address goes to Maps.
- [x] Closures page lists every walkway of the map (start node, end node, labels, open or closed) with Close and Reopen, searchable.
- [x] Tests, manual check, docs

## ISM-194: API keys

- [x] `api_key_map` grants and `api_keys.reissued_from_id`; the key's existing `name` is its mall name
- [x] The API and embed links are limited to granted maps. Grants follow a mall's new published version.
- [x] Create form: maps (select), mall name, abilities (maps:read on), expires after, origins
- [x] Row: MN with pencil, status, maps with open links, abilities check boxes, expiry with Extend, origins, Revoke or Re-issue, copy prefix
- [x] The new key is copied with one click
- [x] `api-key:create --map=` (the name argument is the mall name)
- [x] Tests, manual check, README API notes

## ISM-195: 3D editor

- [x] QR codes section: the map's codes (searchable), each going to its code and opening its row on the map's QR codes page (the code detail page of ISM-196 replaces that link)
- [x] **Raw map** button: hides every overlay to show the bare model
- [x] Closures section: walkways (searchable, All or Closed) with Close (optional reason) and Reopen, also in the walkway's form
- [x] Signs and advertisements list shows every annotation, hidden ones included, and a **Hidden** filter
- [x] Hidden catalogue (searchable) in Map points and edits: hidden signs, advertisements, doors, facilities and points, each with Show (hidden by an administrator) or Details
- [x] View: **Show hidden items too** and **Show only hidden items**
- [x] Tests (PHP and JS), manual check 52

## ISM-196: QR codes per map

- [x] `/admin/maps/{map}/qr-codes`: the map's codes with status **new**, **moved** or **checked**, Mark checked, Mark all checked
- [x] Mall default QR background colour, plus a colour per code that overrides it. The slug and scan target stay the same.
- [x] Code detail page (full-page QR) with Print and Download (SVG and PNG)
- [x] Print and Download in each row
- [x] Rename a code, which renames it in the 3D editor
- [x] Retire, Reactivate, New address kept
- [x] Tests, manual check

## ISM-197: Shop directory sync and entrance assignment

Asked 2026-12-04 and joined to this work. Ownership: the Smart Mall app owns each shop's stable id (scoped to its mall), its official name and its opening schedule. The map service owns each entrance's position, its link to the walking graph and which shop it is assigned to. Names and shop codes are never identities.

Read first: the MallShopDirectory, ShopOwnerOperations and MapsNavigation module READMEs; the shop profile and hours forms; `Availability` and its five schedule types; the 3D editor's entrance form; the key abilities and grants of ISM-194.

- [x] **Key's mall.** A key gets the stable id of the Smart Mall app mall it serves (`api_keys.mall_id`). It is separate from the mall name label, so renaming the mall keeps its id and its grants. `shops:sync` needs it.
- [x] **New ability `shops:sync`.** It manages the attached shop lists of the key's granted maps and nothing else: it cannot move entrances, edit walkways or change annotations. Other abilities never imply it. It shows in the key form and the API docs.
- [x] **Data.** `map_shops` holds one row per mall shop (mall id, shop id, name, codes, schedule, time zone, `synced_version`). `map_shop_attachments` links a shop to a map. An entrance's shop is kept in `map_entrance_shops` by the entrance's node code (map, node code, shop), not as a column on `map_shop_entrances`, because the graph tables are rebuilt on every edit. A shop may sit on several maps and have several entrances on one map. A map holds one mall's shops.
- [x] **API** (`shops:sync`, mall and grants checked on every call): list a map's attached shops; attach (`PUT`, safe to repeat); update name and schedule for every attachment, never attaching new maps (stale versions ignored); assign or clear the shop of an entrance; detach (refused with the list of entrances while any are assigned). Clearing an assignment keeps the entrance and its walkways.
- [x] **3D editor.** The free-text unit field of a shop entrance becomes a searchable **Shop** selector from the map's attached shops (name, plus code if known), with **Unassigned**, or "No shops attached to this map". Reopen to assign, change or clear. Several entrances may share one shop, and the main-door rule stays. The server validates the choice: a shop from another map or mall is refused.
- [x] **Existing entrances.** An entrance with a unit code and no linked shop shows "unit G-07 (not linked)", keeps its `unit:` routes and is never linked by matching names. An unassigned entrance without a code stays in the editor but is no named destination for visitors.
- [x] **Hours.** The shop owner's hours form in the Smart Mall app uses the same five types (always, one time, every day, weekly, per day) and the same validation and overnight rule. Saved schedules are converted, not lost. After the save commits, a queued, retried job sends the shop id, name, full schedule, time zone and a version. The map service works out open or closed when it reads (no sync at opening time) and keeps each map's "outside hours: hide or show as closed" setting.
- [x] **Visitor map.** It shows the synced name and open or closed status for linked entrances. Hand-written sign text stays editable.
- [x] **Tests and checks.** Both apps: an empty list, an unassigned save, attach and select, another map or mall refused, two entrances for one shop, rename and new hours keeping both assignments, the visitor map's name and status, the five types with the same rules in both apps, unauthorised calls refused and a multi-map key accepted, retries, duplicates and stale updates, clear and detach keeping geometry, old maps, codes, links and schedules kept. Manual check, `update_map Logic.md`, API docs (map-service README, `/docs`, DOCS/07_API_CONTRACTS.md).

### ISM-197 follow-up (review of the first commit, 2026-12-04)

- [x] **Bangla.** The new screen text (the hours form, its refusals and answers, the one-time hours note) and the older text on the same pages in `lang/bn.json`.
- [x] **Holidays.** No new feature: a weekly day off is a day without hours (weekly or per day); a closure on one date is the mall suspending the shop, which reaches the map as no hours.
- [x] **One shop list per map, one editor.** The list may hold any mall's shops; one mall edits it (`mall_maps.shop_editor_mall_id`: the first to change it, or the one chosen with **Set shop editor** on the Maps page). Other malls' keys only view it (403 `not_editor`). Maps that already had shops are edited by their mall.
- [x] **Each mall's own key.** `MAP_SERVICE_KEYS=mall-id=key,…` in the Smart Mall app replaces `MAP_SERVICE_SYNC_KEYS`; the key's abilities decide whether the mall views (`maps:read`) or also syncs (`shops:sync`). A view-only key's `missing_ability` answer ends the sync job without a failure. The visitor map pages use the mall's own key too.
- [x] **Several main doors.** A shop may have several; `shop:` and `unit:` stand for all its doors and a route goes to the nearest (a unit with no shop keeps one main door).
- [x] **Plain message boxes.** The map service's messages, errors, selected rows and hints lose their coloured left stripe.
- [x] Tests in both apps, guide 54, docs, one more ISM-197 commit (no push, no merge).

## Finish

- [x] DECISIONS D-029 to D-032, map-service README, `update_map Logic.md`, PROGRESS entry, guide index
- [x] Full PHP suite, every JS test file, Pint on changed PHP files
- [x] One commit per story (no push, no merge)
