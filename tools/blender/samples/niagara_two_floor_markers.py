"""Markers for the two-floor demo scan of the Niagara City Mall (Jira ISM-190).

The scan "2 floor with stairs demo.glb" (tools/blender/work/scans, not in
git) is split at 2.9 m into G.glb and F1.glb and prepared with the same
rotation and shift, so the floors sit on top of each other:

  prepare --scan G.glb  --floor G  --elevation 0    --name "Ground Floor"
  prepare --scan F1.glb --floor F1 --elevation 3.36 --name "First Floor" \
          --yaw-deg 6.9478 --keep-xy --offset 6.0849,5.5611
  draft-graph --floor G ; draft-graph --floor F1

This places, for the demo mall niagara-city-mall: QR codes on walls the
scan really has (found by casting rays from the corridor), the stairs that
join the floors, a door for every shop unit of the mall (spread along the
corridors, both sides) and the mall's facilities with the names the Smart
Mall app uses. The doors and facilities are spread evenly, not measured:
this scan is a stand-in until the mall's own two-floor scan replaces it.
The QR codes keep the codes G-C01 and G-C02, so printed codes stay valid.

Run:
  blender -b tools/blender/work/niagara-2floor/mall.blend --factory-startup \
      --python-exit-code 1 -P tools/blender/samples/niagara_two_floor_markers.py
"""

import math
import os
import sys

import bpy
from mathutils import Vector
from mathutils.bvhtree import BVHTree

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), ".."))
import ism_map  # noqa: E402

ELEVATION = {"G": 0.0, "F1": 3.36}

# Shop units of the Niagara City Mall in the Smart Mall app, per floor.
UNITS = {
    "G": [f"G-{n:02d}" for n in range(1, 30)],
    "F1": [f"F1-{n:02d}" for n in range(1, 14)],
}

# QR codes: (code, label, floor, start of the ray, ray direction in degrees).
QR_CODES = [
    ("G-C01", "Ground Floor, entrance corridor", "G", (2.12, 1.5), 0),
    ("G-C02", "Ground Floor, by the stairs", "G", (3.50, 9.72), 270),
    ("F1-C01", "First Floor, south corridor", "F1", (2.48, -4.0), 0),
    ("F1-C02", "First Floor, north corridor", "F1", (2.41, 15.0), 0),
]

# Facilities: (name, type, floor, share of the corridor, side offset in metres).
FACILITIES = [
    ("Main Exit", "exit", "G", 0.02, 0.0),
    ("ATM Corner", "atm", "G", 0.3, -0.8),
    ("Information Desk", "information", "G", 0.5, 0.8),
    ("Washroom (Ground Floor)", "toilet", "G", 0.85, -0.8),
    ("Prayer Room", "prayer_room", "F1", 0.1, -0.8),
    ("Baby Care Room", "other", "F1", 0.6, -0.8),
    ("Washroom (First Floor)", "toilet", "F1", 0.95, 0.0),
]

# The stairs: where they meet each floor.
STAIRS = {"G": (4.7, 9.72), "F1": (3.2, 10.0)}


def corridor(floor):
    """The floor's drafted graph as one polyline (its edges form a chain)."""
    graph = next(o for o in bpy.data.objects if o.get("ism_role") == "graph" and o.get("ism_floor") == floor)
    points = [graph.matrix_world @ v.co for v in graph.data.vertices]
    links = {}
    for edge in graph.data.edges:
        a, b = edge.vertices
        links.setdefault(a, []).append(b)
        links.setdefault(b, []).append(a)
    start = next((i for i, near in links.items() if len(near) == 1), 0)
    chain, previous = [start], None
    while True:
        following = [n for n in links.get(chain[-1], []) if n != previous]
        if not following:
            break
        previous = chain[-1]
        chain.append(following[0])
    return [points[i] for i in chain]


def along(polyline, share, side=0.0):
    """The point at a share (0..1) of the polyline's length, moved sideways by `side` metres."""
    lengths = [(polyline[i + 1] - polyline[i]).length for i in range(len(polyline) - 1)]
    target = share * sum(lengths)
    for i, piece in enumerate(lengths):
        if target <= piece or i == len(lengths) - 1:
            direction = (polyline[i + 1] - polyline[i]).normalized()
            point = polyline[i] + direction * min(target, piece)
            normal = Vector((-direction.y, direction.x, 0.0))
            return point + normal * side
        target -= piece
    return polyline[-1]


for obj in [o for o in bpy.data.objects if o.get("ism_kind")]:
    bpy.data.objects.remove(obj, do_unlink=True)

depsgraph = bpy.context.evaluated_depsgraph_get()
placed = 0

for code, label, floor, start, degrees in QR_CODES:
    tree = BVHTree.FromObject(bpy.data.objects[f"Scan {floor}"], depsgraph)
    height = ELEVATION[floor] + 1.4
    direction = Vector((math.cos(math.radians(degrees)), math.sin(math.radians(degrees)), 0.0))
    across = Vector((-direction.y, direction.x, 0.0))
    # Try the given spot, then spots beside it along the corridor (a doorway may be in the way).
    for shift in (0.0, -0.3, 0.3, -0.6, 0.6, -1.0, 1.0):
        hit, normal, _, distance = tree.ray_cast(Vector((start[0], start[1], height)) + across * shift, direction, 6.0)
        if hit is not None:
            break
    if hit is None:
        raise SystemExit(f"[niagara] no wall found for {code}")
    # After prepare the walls run along x and y, so the code faces straight back along the ray
    # (the scan's own surface normals are too rough to use).
    location = hit - direction * 0.01
    yaw = (degrees + 180) % 360
    ism_map.add_marker("checkpoint", (location.x, location.y, height), yaw, {"ism_code": code, "ism_label": label})
    placed += 1
    print(f"[niagara] {code} on the wall {distance:.2f} m from the corridor, facing {yaw:.0f} deg")

for floor, units in UNITS.items():
    line = corridor(floor)
    for index, unit in enumerate(units):
        point = along(line, (index + 0.5) / len(units), 0.45 if index % 2 == 0 else -0.45)
        ism_map.add_marker("shop_entrance", (point.x, point.y, ELEVATION[floor]), 0, {"ism_unit_code": unit})
        placed += 1
    print(f"[niagara] {len(units)} shop doors on {floor}")

for name, kind, floor, share, side in FACILITIES:
    point = along(corridor(floor), share, side)
    ism_map.add_marker("facility", (point.x, point.y, ELEVATION[floor]), 0, {"ism_facility_name": name, "ism_facility_type": kind})
    placed += 1

for floor, (x, y) in STAIRS.items():
    ism_map.add_marker("connector_stop", (x, y, ELEVATION[floor]), 0, {"ism_connector": "Main Stairs", "ism_connector_type": "stairs", "ism_direction": "both", "ism_accessible": False})
    placed += 1

bpy.ops.wm.save_mainfile()
print(f"[niagara] {placed} markers placed and saved")
