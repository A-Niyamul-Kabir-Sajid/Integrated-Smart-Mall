<?php

namespace App\Core\Services;

use InvalidArgumentException;

/**
 * Draws a QR code (ISO/IEC 18004, model 2) as an inline SVG, so a page can show a
 * scannable code without a JavaScript library or an outside service.
 *
 * Text is encoded as UTF-8 bytes (byte mode) with error-correction level M, which
 * survives about 15 % damage, in the smallest version from 1 to 20 that holds it:
 * up to 666 bytes. Of the eight masks the one with the lowest penalty score is used,
 * as the standard describes; a fixed mask can be asked for to compare with another
 * encoder.
 */
final class QrCodeGenerator
{
    public const MAX_BYTES = 666;

    /**
     * Error-correction blocks of level M for versions 1 to 20, from the standard's table:
     * [blocks, codewords per block, data codewords per block] for each group of blocks.
     */
    private const BLOCKS = [
        1 => [1, 26, 16],
        2 => [1, 44, 28],
        3 => [1, 70, 44],
        4 => [2, 50, 32],
        5 => [2, 67, 43],
        6 => [4, 43, 27],
        7 => [4, 49, 31],
        8 => [2, 60, 38, 2, 61, 39],
        9 => [3, 58, 36, 2, 59, 37],
        10 => [4, 69, 43, 1, 70, 44],
        11 => [1, 80, 50, 4, 81, 51],
        12 => [6, 58, 36, 2, 59, 37],
        13 => [8, 59, 37, 1, 60, 38],
        14 => [4, 64, 40, 5, 65, 41],
        15 => [5, 65, 41, 5, 66, 42],
        16 => [7, 73, 45, 3, 74, 46],
        17 => [10, 74, 46, 1, 75, 47],
        18 => [9, 69, 43, 4, 70, 44],
        19 => [3, 70, 44, 11, 71, 45],
        20 => [3, 67, 41, 13, 68, 42],
    ];

    /**
     * Row and column centres of the alignment patterns for versions 1 to 20.
     */
    private const ALIGNMENT = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
        13 => [6, 34, 62],
        14 => [6, 26, 46, 66],
        15 => [6, 26, 48, 70],
        16 => [6, 26, 50, 74],
        17 => [6, 30, 54, 78],
        18 => [6, 30, 56, 82],
        19 => [6, 30, 58, 86],
        20 => [6, 34, 62, 90],
    ];

    /** @var list<int> Powers of the generator 2 in GF(256) with the polynomial 0x11D. */
    private static array $exp = [];

    /** @var array<int, int> */
    private static array $log = [];

    /**
     * The code as a black-on-white SVG with a quiet zone of four modules. The SVG fills
     * its container and is hidden from screen readers: the caller labels the container.
     */
    public function svg(string $text): string
    {
        $matrix = $this->matrix($text);
        $size = count($matrix);
        $quietZone = 4;
        $path = '';

        foreach ($matrix as $y => $row) {
            $x = 0;

            while ($x < $size) {
                if (! $row[$x]) {
                    $x++;

                    continue;
                }

                $start = $x;

                while ($x < $size && $row[$x]) {
                    $x++;
                }

                $width = $x - $start;
                $path .= 'M'.($start + $quietZone).' '.($y + $quietZone).'h'.$width.'v1h-'.$width.'z';
            }
        }

        $full = $size + 2 * $quietZone;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$full.' '.$full.'" width="100%" height="100%" shape-rendering="crispEdges" aria-hidden="true" focusable="false">'
            .'<rect width="'.$full.'" height="'.$full.'" fill="#fff"/><path fill="#000" d="'.$path.'"/></svg>';
    }

    /**
     * The modules of the code, row by row; true is dark. Without a mask the best of the
     * eight is chosen.
     *
     * @return list<list<bool>>
     */
    public function matrix(string $text, ?int $mask = null): array
    {
        if ($mask !== null && ($mask < 0 || $mask > 7)) {
            throw new InvalidArgumentException('A QR mask is a number from 0 to 7.');
        }

        self::buildTables();

        $bytes = array_values(unpack('C*', $text) ?: []);
        $version = $this->version(count($bytes));
        $size = $version * 4 + 17;
        $codewords = $this->codewords($bytes, $version);
        $template = $this->functionPatterns($version, $size);

        if ($mask !== null) {
            return $this->place($template, $codewords, $size, $mask);
        }

        $best = [];
        $bestScore = PHP_INT_MAX;

        for ($candidate = 0; $candidate < 8; $candidate++) {
            $matrix = $this->place($template, $codewords, $size, $candidate);
            $score = $this->penalty($matrix);

            if ($score < $bestScore) {
                $best = $matrix;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * The smallest version whose data capacity holds the mode, length and bytes.
     */
    public function version(int $length): int
    {
        foreach (array_keys(self::BLOCKS) as $version) {
            $needed = 4 + ($version < 10 ? 8 : 16) + 8 * $length;

            if ($needed <= $this->dataCodewordCount($version) * 8) {
                return $version;
            }
        }

        throw new InvalidArgumentException('The text is too long for a QR code: at most '.self::MAX_BYTES.' bytes.');
    }

    private function dataCodewordCount(int $version): int
    {
        $groups = self::BLOCKS[$version];
        $count = 0;

        for ($group = 0; $group < count($groups); $group += 3) {
            $count += $groups[$group] * $groups[$group + 2];
        }

        return $count;
    }

    /**
     * Data bits (byte mode, length, bytes, terminator, padding), split into blocks with
     * their Reed-Solomon codewords and interleaved in the order they are placed.
     *
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private function codewords(array $bytes, int $version): array
    {
        $capacity = $this->dataCodewordCount($version) * 8;
        $bits = '0100'.str_pad(decbin(count($bytes)), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT);

        foreach ($bytes as $byte) {
            $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        }

        $bits .= str_repeat('0', min(4, $capacity - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $data = array_map(bindec(...), str_split($bits, 8));

        for ($pad = 0; count($data) < $capacity / 8; $pad++) {
            $data[] = $pad % 2 === 0 ? 0xEC : 0x11;
        }

        $groups = self::BLOCKS[$version];
        $dataBlocks = [];
        $correctionBlocks = [];
        $offset = 0;

        for ($group = 0; $group < count($groups); $group += 3) {
            [$blocks, $total, $dataCount] = [$groups[$group], $groups[$group + 1], $groups[$group + 2]];

            for ($block = 0; $block < $blocks; $block++) {
                $slice = array_slice($data, $offset, $dataCount);
                $offset += $dataCount;
                $dataBlocks[] = $slice;
                $correctionBlocks[] = $this->correction($slice, $total - $dataCount);
            }
        }

        $result = [];
        $longest = max(array_map(count(...), $dataBlocks));

        for ($index = 0; $index < $longest; $index++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$index])) {
                    $result[] = (int) $block[$index];
                }
            }
        }

        for ($index = 0; $index < count($correctionBlocks[0]); $index++) {
            foreach ($correctionBlocks as $block) {
                $result[] = $block[$index];
            }
        }

        return $result;
    }

    /**
     * The Reed-Solomon codewords of one block: the remainder of the data, shifted by the
     * number of codewords, divided by the generator polynomial.
     *
     * @param  list<int>  $data
     * @return list<int>
     */
    private function correction(array $data, int $count): array
    {
        $generator = [1];

        for ($i = 0; $i < $count; $i++) {
            $next = array_fill(0, count($generator) + 1, 0);

            foreach ($generator as $j => $coefficient) {
                $next[$j] ^= $coefficient;
                $next[$j + 1] ^= $this->multiply($coefficient, self::$exp[$i]);
            }

            $generator = $next;
        }

        $remainder = [...$data, ...array_fill(0, $count, 0)];

        foreach (array_keys($data) as $i) {
            $factor = $remainder[$i];

            if ($factor === 0) {
                continue;
            }

            for ($j = 0; $j <= $count; $j++) {
                $remainder[$i + $j] ^= $this->multiply($generator[$j], $factor);
            }
        }

        return array_slice($remainder, count($data));
    }

    private function multiply(int $a, int $b): int
    {
        return $a === 0 || $b === 0 ? 0 : self::$exp[(self::$log[$a] + self::$log[$b]) % 255];
    }

    /**
     * Finder, separator, alignment and timing patterns, the version information, the dark
     * module and room for the format information. Data modules stay null.
     *
     * @return list<list<bool|null>>
     */
    private function functionPatterns(int $version, int $size): array
    {
        $matrix = array_fill(0, $size, array_fill(0, $size, null));

        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$top, $left]) {
            for ($r = -1; $r <= 7; $r++) {
                for ($c = -1; $c <= 7; $c++) {
                    $row = $top + $r;
                    $col = $left + $c;

                    if ($row < 0 || $row >= $size || $col < 0 || $col >= $size) {
                        continue;
                    }

                    $ring = max(abs($r - 3), abs($c - 3));
                    $matrix[$row][$col] = $ring !== 2 && $ring !== 4;
                }
            }
        }

        foreach (self::ALIGNMENT[$version] as $row) {
            foreach (self::ALIGNMENT[$version] as $col) {
                if ($matrix[$row][$col] !== null) {
                    continue;
                }

                for ($r = -2; $r <= 2; $r++) {
                    for ($c = -2; $c <= 2; $c++) {
                        $matrix[$row + $r][$col + $c] = max(abs($r), abs($c)) !== 1;
                    }
                }
            }
        }

        for ($i = 8; $i < $size - 8; $i++) {
            $matrix[$i][6] ??= $i % 2 === 0;
            $matrix[6][$i] ??= $i % 2 === 0;
        }

        if ($version >= 7) {
            $remainder = $version;

            for ($i = 0; $i < 12; $i++) {
                $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
            }

            $bits = ($version << 12) | $remainder;

            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $matrix[intdiv($i, 3)][$size - 11 + $i % 3] = $dark;
                $matrix[$size - 11 + $i % 3][intdiv($i, 3)] = $dark;
            }
        }

        $this->drawFormat($matrix, $size, 0);
        $matrix[$size - 8][8] = true;

        return $matrix;
    }

    /**
     * Fills the data modules in the standard zigzag, applies the mask and writes the
     * format information for level M and that mask.
     *
     * @param  list<list<bool|null>>  $matrix
     * @param  list<int>  $codewords
     * @return list<list<bool>>
     */
    private function place(array $matrix, array $codewords, int $size, int $mask): array
    {
        $bitCount = count($codewords) * 8;
        $bit = 0;
        $upward = true;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }

            for ($step = 0; $step < $size; $step++) {
                $row = $upward ? $size - 1 - $step : $step;

                for ($offset = 0; $offset < 2; $offset++) {
                    $col = $right - $offset;

                    if ($matrix[$row][$col] !== null) {
                        continue;
                    }

                    $dark = $bit < $bitCount && (($codewords[$bit >> 3] >> (7 - ($bit & 7))) & 1) === 1;
                    $bit++;
                    $matrix[$row][$col] = $dark !== $this->masks($mask, $row, $col);
                }
            }

            $upward = ! $upward;
        }

        $data = $mask;
        $remainder = $data;

        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }

        $this->drawFormat($matrix, $size, (($data << 10) | $remainder) ^ 0x5412);

        /** @var list<list<bool>> $matrix */
        return $matrix;
    }

    /**
     * @param  list<list<bool|null>>  $matrix
     */
    private function drawFormat(array &$matrix, int $size, int $bits): void
    {
        for ($i = 0; $i < 15; $i++) {
            $dark = (($bits >> $i) & 1) === 1;

            $matrix[match (true) {
                $i < 6 => $i,
                $i < 8 => $i + 1,
                default => $size - 15 + $i,
            }][8] = $dark;

            $matrix[8][match (true) {
                $i < 8 => $size - 1 - $i,
                $i === 8 => 7,
                default => 14 - $i,
            }] = $dark;
        }
    }

    private function masks(int $mask, int $row, int $col): bool
    {
        return match ($mask) {
            0 => ($row + $col) % 2 === 0,
            1 => $row % 2 === 0,
            2 => $col % 3 === 0,
            3 => ($row + $col) % 3 === 0,
            4 => (intdiv($row, 2) + intdiv($col, 3)) % 2 === 0,
            5 => ($row * $col) % 2 + ($row * $col) % 3 === 0,
            6 => (($row * $col) % 2 + ($row * $col) % 3) % 2 === 0,
            default => (($row + $col) % 2 + ($row * $col) % 3) % 2 === 0,
        };
    }

    /**
     * The standard's penalty score: long runs, 2x2 blocks, finder-like patterns and
     * imbalance between dark and light modules. Lower is easier to scan.
     *
     * @param  list<list<bool>>  $matrix
     */
    private function penalty(array $matrix): int
    {
        $size = count($matrix);
        $lines = [];

        for ($i = 0; $i < $size; $i++) {
            $row = '';
            $column = '';

            for ($j = 0; $j < $size; $j++) {
                $row .= $matrix[$i][$j] ? '1' : '0';
                $column .= $matrix[$j][$i] ? '1' : '0';
            }

            $lines[] = $row;
            $lines[] = $column;
        }

        $score = 0;

        foreach ($lines as $line) {
            preg_match_all('/0{5,}|1{5,}/', $line, $runs);

            foreach ($runs[0] as $run) {
                $score += strlen($run) - 2;
            }

            $score += 40 * (preg_match_all('/(?=10111010000|00001011101)/', $line) ?: 0);
        }

        $dark = 0;

        for ($i = 0; $i < $size; $i++) {
            for ($j = 0; $j < $size; $j++) {
                $dark += $matrix[$i][$j] ? 1 : 0;

                if ($i < $size - 1 && $j < $size - 1
                    && $matrix[$i][$j] === $matrix[$i][$j + 1]
                    && $matrix[$i][$j] === $matrix[$i + 1][$j]
                    && $matrix[$i][$j] === $matrix[$i + 1][$j + 1]) {
                    $score += 3;
                }
            }
        }

        $total = $size * $size;

        return $score + 10 * intdiv(abs($dark * 20 - $total * 10), $total);
    }

    private static function buildTables(): void
    {
        if (self::$exp !== []) {
            return;
        }

        $value = 1;

        for ($power = 0; $power < 255; $power++) {
            self::$exp[$power] = $value;
            self::$log[$value] = $power;
            $value <<= 1;

            if ($value & 0x100) {
                $value ^= 0x11D;
            }
        }
    }
}
