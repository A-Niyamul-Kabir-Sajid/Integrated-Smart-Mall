# How the map service finds floors in a raw .glb scan

When an administrator uploads a raw `.glb` scan with **Import a map** (map service, <http://127.0.0.1:8100/admin/maps>), the scan may hold more than one storey. The importer finds the storeys from the geometry and gives each one its own floor (`G`, `F1`, `F2`…), so the 3D editor's floor selector shows one storey at a time.

Code: `map-service/app/Services/Glb/` (`StoreyDetector`, `GlbFloorSplitter`, `GlbPlanRenderer`, `GlbFile`) and `map-service/app/Services/GlbImporter.php`. Tests: `map-service/tests/Unit/StoreyDetectorTest.php`, `map-service/tests/Unit/GlbFloorSplitterTest.php`, `map-service/tests/Unit/GlbPlanRendererTest.php`, `map-service/tests/Feature/GlbStoreyImportTest.php`. Manual checks: [guide 50](../guide/TestByYourself/50_map_admin_maps_page.md) (steps 6 and 7) and [guide 57](../guide/TestByYourself/57_visitor_map_glb_to_android_ar.md).

## Is this possible at all?

Yes, as an **inference**. A `.glb` file contains triangles, materials and textures; nothing in the format says "this is the first floor". What a scan does contain is the shape of the building, and storeys leave a clear trace in it: large flat surfaces facing up, at heights at least one storey apart, with walls standing on them. The importer measures exactly that.

So it works well when the storeys are clear, and it says so when they are not. It cannot know the building's official floor names (it always calls them Ground floor, First floor and so on) or where the stairs and lifts are.

## The idea in one picture

The Lsh45 scan (one mesh, 333,965 triangles), level surfaces added up by height:

```
height   area facing UP (floors)          area facing DOWN (ceilings)
-0.1 m   ████████████████████ 99 m²
 0.0 m   ██████ 30 m²                          ← storey G at -0.02 m
 0.7-1.0 ▏ a few m² (tables, ledges)
 1.6 m   █ 7 m² (a stair landing)
 3.0 m                                     ████████████ 60 m²
 3.1 m                                     ████████████ 62 m²  (underside of the slab)
 3.2 m   █████████████████████ 106 m²
 3.3 m   █████ 23 m²                           ← storey F1 at 3.27 m
 3.9-4.2 ▏ a few m²
 6.3 m                                     ██████████████████ 92 m²  (underside of the roof)
```

Two tall peaks of upward area, 3.3 m apart, with walls above each: two storeys. Everything else is either facing down, too small, or too close to a floor.

## Step by step

All lengths are in metres. glTF is Y-up and in metres, so the **world Y coordinate is the height** (the map's z).

1. **Read the file** (`GlbFile`). Parse the JSON and BIN chunks, walk the scene's node tree and compute each node's world matrix (translation, rotation, scale or matrix). Positions are read in any accessor format (float, normalised or quantised integers, interleaved buffers). A file the code cannot read is not refused: it is imported whole (see *Outcomes*).
2. **Measure every triangle in world space** (`StoreyDetector::histograms`). For each triangle: its area, the height of its centre, and how much it faces up (its normal's Y component; a node that mirrors space flips the winding, which is corrected).
   - Facing up within **15°** of level → *floor-like*: its area goes into a height histogram of **5 cm** bins.
   - Steeper than **60°** → *upright* (walls, doors, columns): its area goes into a second histogram.
   - Anything facing down (ceilings, undersides of slabs) is never floor-like.
3. **Find candidate floor heights** (`candidates`). Slide a ±15 cm window over the floor-like histogram (a scanned floor is not perfectly flat). Take the highest peak, record its area and its area-weighted mean height, blank out ±30 cm around it, take the next peak, and so on (at most 16, each at least 1.5 m²).
4. **Keep candidates that have walls on them.** The upright area between 0.3 m and 2.0 m above the candidate must be at least 10% of its floor area. This removes a roof seen from above, or a flat scan of a car park with nothing standing on it.
5. **Pick the storeys**, largest floor area first. A candidate becomes a storey when:
   - its floor area is at least **3 m²** and at least **25%** of the largest storey's floor (tables, shelves, stair treads and landings are far smaller), and
   - it is at least **2.2 m** from every storey already chosen (about 2 m of headroom plus a slab). A smaller surface closer than that is furniture, a step or the same floor seen twice, and is skipped.
6. **Check that the answer is convincing.** The result is *inconclusive* when:
   - a rival surface **0.6–2.2 m** from a storey has at least **60%** of its area (a split level or a mezzanine: the floors are real but not storeys);
   - the chosen storeys hold less than **40%** of all floor-like area (flat bits are spread over many heights);
   - there is less than 3 m² of level floor in total, no candidate has walls on it, or the file has no meshes.
7. **Report** the elevations, lowest first, rounded to 1 cm: `G` for the lowest, then `F1`, `F2`…

No step assumes a number of storeys, equal storey heights, a file name, a mesh name or a particular height. The method is deterministic: the same file always gives the same answer.

## Cutting the scan into floors

When two or more storeys are found, `GlbFloorSplitter` writes one `.glb` per storey:

- Each triangle goes to exactly one storey, by the height of its centre in world space. The cut between two storeys runs **0.5 m under the upper floor** (never below the midpoint between them). So the ceiling and slab go with the upper storey: viewed alone, the lower storey has no lid and can be looked into from above.
- Each file keeps the original nodes and transforms, so every storey stays exactly where it was; **All floors** shows the whole scan. Materials, textures and animations are copied; only the triangles of that storey and the vertices they use are kept.
- Each written file is read back and checked before the map is created. If anything fails, nothing is imported and no files are left.

The 3D editor, the visitor map and the AR page already load one model per floor, so they needed no change. A point placed on F1 is saved with floor F1 at F1's height.

## Outcomes

| Found | The map gets | Status line on the Maps page |
|---|---|---|
| Two or more storeys | One floor per storey, at the height of its floor, each with its own cut model | "Imported “Lsh45” as a draft with 2 floors: G and F1. …" |
| One storey | Floor `G` at the height of its floor; the file is kept unchanged | "Imported “Hall” as a draft with one floor: G. …" |
| Inconclusive, or the file cannot be analysed | Floor `G` at 0 m with the whole file, as before this feature | "… with one floor, G. Automatic floor detection was inconclusive: *reason*. …" |
| The storeys were found but their models could not be written | Nothing | "The scan has 2 floors, but their models could not be written. Nothing was imported …" |

The map package keeps the result under `floor_detection` (`outcome`, `method`, `elevations_m`, `boundaries_m`, `reason`).

Files the analysis cannot read are imported whole with the reason: Draco or meshopt compression, GPU instancing, points, lines or strips, sparse accessors, skins, morph targets, a geometry buffer outside the file, a buffer that is cut short.

## Results on real files (6 December 2026)

| File | Result |
|---|---|
| Lsh45 (21 MB, one mesh) | G at −0.02 m, F1 at 3.27 m, cut at 2.77 m; G 138,705 triangles, F1 195,260; about 2 s of analysis |
| Niagara City Mall, authored G model | one storey at 0 m |
| Niagara City Mall, authored F1 model | one storey at 3.37 m (the package says 3.36 m) |
| Blender `make-test-scan` floor G | one storey at 1.37 m (the generator moves the floor up, as a phone scan would) |

## Changing a floor afterwards

Detection comes first; the administrator then corrects it. In the 3D editor (opened from the Maps page), choose one floor under **View** → **Floor** and open **Floor details**. **Code**, **Name** and **Height of the walking surface (m)** can be changed there, and **Save floor** saves them (`PATCH /admin/maps/{map}/floors/{code}`, `FloorEditor`). Tests: `map-service/tests/Feature/FloorEditTest.php`, `map-service/tests/js/floor-editor.test.mjs`.

- **Name**: always.
- **Code** (1–20 letters, digits or hyphens, unique on the map ignoring case): only while the map is a draft. Points, drawn paths, signs, the package's nodes, QR codes, shop doors, facilities and lift stops move to the new code. Node codes stay the same, so node names, settings and shop and facility links keep working. Facilities that the Smart Mall app placed on the floor show as moved until the app's floor codes match the map's again. To swap two codes, change one floor to a free code first.
- **Height**: only while the map is a draft. Points, the navigation graph and the package's QR codes move up or down with it. The 3D model and the signs on its walls stay where they are.
- A published map's code and height are refused: apps, routes and printed QR signs use them. Unpublish the map first.
- A change that fails part-way changes nothing: the package file is put back and the database change is rolled back.

## Limits worth knowing

- **Names are defaults.** A scan cannot say that the lower storey is officially "Ground floor"; codes `G`, `F1`… and names "Ground floor", "First floor"… are given by order. Change them afterwards in the 3D editor (see *Changing a floor afterwards*).
- **Stairs and lifts are not created.** Finding an upper storey says nothing about where people can go up; walkways and cross-floor connectors (`add_connector` on **Points and paths** or in the 3D editor node inspector) are drawn after import.
- **2D floor plans are rendered on import.** `GlbPlanRenderer` draws one ceiling-free, top-down PNG per floor (`floors/{CODE}_plan.png`) using the shared `ism-mall-local-v1` `plan_transform`, so visitors can immediately explore every detected floor in both 2D and 3D before any walkways are drawn.
- **Upgrading an older single-floor import.** Existing maps on disk (such as a legacy single-floor import under `G`) are never rewritten automatically. To upgrade one without overwriting editor work, upload a copy of the `.glb` under a **new map name**, verify the detected floors and 2D plans, author walkways/connectors/checkpoints on the new draft, and publish it when ready.
- **The cut follows triangles.** A wall crossing the cut is split along its triangle edges, so the edge can look a little ragged on a coarse mesh.
- **Split levels and mezzanines** (floors 0.6–2.2 m apart) are left whole on purpose; the message says so.
- **A roof with tall equipment on it** could pass the wall test and be taken for a storey. Check the floor list after importing a scan that includes the roof.
- **Only new imports are analysed.** A map imported earlier is never rewritten; import the scan again under a new name to get its floors. Packages from the Blender pipeline keep the floors they declare.
- **Memory.** The importer raises PHP's memory limit to 1 GB and the time limit to 120 s while it analyses; a 64 MB upload is estimated at about 400 MB.

## Tolerances

| Value | Why |
|---|---|
| 15° from level counts as a floor | scanned floors are bumpy; ramps steeper than this are not floors |
| 5 cm bins, ±15 cm window | scan noise on a flat floor is a few centimetres; slight slopes add more |
| 2.2 m between storeys | about 2 m of headroom plus a slab; landings and furniture are closer |
| 3 m² and 25% of the largest storey | tables, shelves, stair treads and landings are smaller |
| Walls: 10% of the floor area, 0.3–2.0 m above it | every walkable floor has walls, doors or columns on it; a roof does not |
| 60% rival area at 0.6–2.2 m | two large floors that close are a split level or mezzanine, not storeys |
| 40% of all level area on the storeys | otherwise flat surfaces are spread over many heights and no answer is reliable |
| Cut 0.5 m under the upper floor | the slab and ceiling go with the upper storey (slabs are 0.2–0.3 m) |
