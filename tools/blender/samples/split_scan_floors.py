"""Splits a two-storey scan into one file per floor at a height (Jira ISM-190).

The pipeline's `prepare` takes one scan per floor. A scan that holds two
floors (for example "2 floor with stairs demo.glb") is cut at a height
between them; the coordinates are not changed, so preparing both files with
the same rotation and shift keeps the floors on top of each other.

Run:
  blender -b --factory-startup --python tools/blender/samples/split_scan_floors.py -- \
      "tools/blender/work/scans/2 floor with stairs demo.glb" 2.9 \
      tools/blender/work/niagara-2floor/G.glb tools/blender/work/niagara-2floor/F1.glb
"""

import sys

import bmesh
import bpy

source, split, lower_out, upper_out = sys.argv[sys.argv.index("--") + 1:][:4]
split = float(split)


def load():
    bpy.ops.wm.read_factory_settings(use_empty=True)
    bpy.ops.import_scene.gltf(filepath=source)
    return [o for o in bpy.context.scene.objects if o.type == "MESH"]


for keep_below, out in ((True, lower_out), (False, upper_out)):
    meshes = load()
    kept = 0
    for obj in meshes:
        bm = bmesh.new()
        bm.from_mesh(obj.data)
        world = obj.matrix_world
        doomed = [f for f in bm.faces if ((world @ f.calc_center_median()).z >= split) == keep_below]
        bmesh.ops.delete(bm, geom=doomed, context="FACES")
        kept += len(bm.faces)
        bm.to_mesh(obj.data)
        bm.free()
    bpy.ops.object.select_all(action="DESELECT")
    for obj in meshes:
        obj.select_set(True)
    bpy.ops.export_scene.gltf(filepath=out, export_format="GLB", use_selection=True)
    print(f"[split] {'lower' if keep_below else 'upper'}: {kept} faces -> {out}")
