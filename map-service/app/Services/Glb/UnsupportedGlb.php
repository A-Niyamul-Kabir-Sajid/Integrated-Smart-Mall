<?php

namespace App\Services\Glb;

use RuntimeException;

/**
 * A valid .glb whose geometry the floor detection cannot read or split, such
 * as Draco-compressed meshes or a point cloud. The scan is still imported,
 * as one floor; the message says why its floors were not detected.
 */
class UnsupportedGlb extends RuntimeException {}
