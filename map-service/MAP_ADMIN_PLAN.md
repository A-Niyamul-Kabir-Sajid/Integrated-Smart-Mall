# Map administration plan (progress)

Branch `feature/ISM-193-map-admin`. Epic ISM-184 (EPIC-15). Started 2026-12-04.
Tick a box when the step is built, tested and has its manual check.

Progress: **1 / 4 stories done**

| Story | Scope | State |
|---|---|---|
| ISM-193 | Maps page, GLB file import, map-oriented closures | done |
| ISM-194 | Map-scoped API keys | not started |
| ISM-195 | 3D editor: QR codes, raw map, closures, hidden catalogue | not started |
| ISM-196 | Map QR codes page | not started |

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

- [ ] `api_key_map` grants, `api_keys.mall_name`, `api_keys.reissued_from_id`
- [ ] The API and embed links are limited to granted maps. Grants follow a mall's new published version.
- [ ] Create form: maps (select), mall name, abilities (maps:read on), expires after, origins
- [ ] Row: MN with pencil, status, maps with open links, abilities check boxes, expiry with Extend, origins, Revoke or Re-issue, copy prefix
- [ ] The new key is copied with one click
- [ ] `api-key:create --map= --mall-name=`
- [ ] Tests, manual check, README API notes

## ISM-195: 3D editor

- [ ] QR codes section: the map's codes with links to the QR page and each code's page
- [ ] **Raw map** button: hides every overlay to show the bare model
- [ ] Closures section: walkways with Close and Reopen
- [ ] Signs and advertisements list shows every annotation, hidden ones included
- [ ] Hidden catalogue (searchable) in Map points and edits: hidden signs, advertisements, doors and facilities, each with Show
- [ ] View: **Show hidden too** and **Only hidden**
- [ ] Tests (PHP and JS), manual check

## ISM-196: QR codes per map

- [ ] `/admin/maps/{map}/qr-codes`: the map's codes with status **new**, **moved** or **checked**, Mark checked, Mark all checked
- [ ] Mall default QR background colour, plus a colour per code that overrides it. The slug and scan target stay the same.
- [ ] Code detail page (full-page QR) with Print and Download (SVG and PNG)
- [ ] Print and Download in each row
- [ ] Rename a code, which renames it in the 3D editor
- [ ] Retire, Reactivate, New address kept
- [ ] Tests, manual check

## Finish

- [ ] DECISIONS D-029 (done) and D-030, map-service README, `update_map Logic.md`, PROGRESS entry, guide index
- [ ] Full PHP suite, every JS test file, Pint on changed PHP files
- [ ] One commit per story (no push, no merge)
