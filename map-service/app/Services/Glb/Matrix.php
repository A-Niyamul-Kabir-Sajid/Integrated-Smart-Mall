<?php

namespace App\Services\Glb;

/**
 * 4 x 4 matrices in glTF's column-major order: element (row r, column c) is at index c * 4 + r.
 */
final class Matrix
{
    /**
     * @return list<float>
     */
    public static function identity(): array
    {
        return [1.0, 0.0, 0.0, 0.0, 0.0, 1.0, 0.0, 0.0, 0.0, 0.0, 1.0, 0.0, 0.0, 0.0, 0.0, 1.0];
    }

    /**
     * @param  list<float>  $matrix
     */
    public static function isIdentity(array $matrix): bool
    {
        foreach (self::identity() as $i => $value) {
            if (abs($matrix[$i] - $value) > 1e-9) {
                return false;
            }
        }

        return true;
    }

    /**
     * A node's local matrix: its "matrix", or translation x rotation x scale.
     *
     * @param  array<string, mixed>  $node
     * @return list<float>
     */
    public static function ofNode(array $node): array
    {
        if (isset($node['matrix']) && is_array($node['matrix']) && count($node['matrix']) === 16) {
            return array_map('floatval', array_values($node['matrix']));
        }
        [$tx, $ty, $tz] = array_map('floatval', $node['translation'] ?? [0, 0, 0]);
        [$x, $y, $z, $w] = array_map('floatval', $node['rotation'] ?? [0, 0, 0, 1]);
        [$sx, $sy, $sz] = array_map('floatval', $node['scale'] ?? [1, 1, 1]);

        return [
            (1 - 2 * ($y * $y + $z * $z)) * $sx, (2 * ($x * $y + $z * $w)) * $sx, (2 * ($x * $z - $y * $w)) * $sx, 0.0,
            (2 * ($x * $y - $z * $w)) * $sy, (1 - 2 * ($x * $x + $z * $z)) * $sy, (2 * ($y * $z + $x * $w)) * $sy, 0.0,
            (2 * ($x * $z + $y * $w)) * $sz, (2 * ($y * $z - $x * $w)) * $sz, (1 - 2 * ($x * $x + $y * $y)) * $sz, 0.0,
            $tx, $ty, $tz, 1.0,
        ];
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     * @return list<float>
     */
    public static function multiply(array $a, array $b): array
    {
        $result = [];
        for ($column = 0; $column < 4; $column++) {
            for ($row = 0; $row < 4; $row++) {
                $sum = 0.0;
                for ($k = 0; $k < 4; $k++) {
                    $sum += $a[$k * 4 + $row] * $b[$column * 4 + $k];
                }
                $result[$column * 4 + $row] = $sum;
            }
        }

        return $result;
    }

    /**
     * Positions (flat x, y, z) moved into world space by $matrix.
     *
     * @param  list<int|float>  $positions
     * @param  list<float>  $matrix
     * @return list<float>
     */
    public static function transformPoints(array $positions, array $matrix): array
    {
        if (self::isIdentity($matrix)) {
            return $positions;
        }
        [$m0, $m1, $m2, , $m4, $m5, $m6, , $m8, $m9, $m10, , $m12, $m13, $m14] = $matrix;
        $out = [];
        for ($i = 0, $n = count($positions); $i < $n; $i += 3) {
            [$x, $y, $z] = [$positions[$i], $positions[$i + 1], $positions[$i + 2]];
            $out[] = $m0 * $x + $m4 * $y + $m8 * $z + $m12;
            $out[] = $m1 * $x + $m5 * $y + $m9 * $z + $m13;
            $out[] = $m2 * $x + $m6 * $y + $m10 * $z + $m14;
        }

        return $out;
    }

    /**
     * Whether the matrix mirrors space, which turns every triangle's winding round.
     *
     * @param  list<float>  $m
     */
    public static function mirrors(array $m): bool
    {
        $determinant = $m[0] * ($m[5] * $m[10] - $m[9] * $m[6])
            - $m[4] * ($m[1] * $m[10] - $m[9] * $m[2])
            + $m[8] * ($m[1] * $m[6] - $m[5] * $m[2]);

        return $determinant < 0;
    }
}
