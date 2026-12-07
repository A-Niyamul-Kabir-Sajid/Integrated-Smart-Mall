<?php

namespace App\Services\Glb;

/**
 * What floor detection found in a scan: several storeys, one storey, or
 * nothing it can rely on (then the scan is one floor at 0 m, as before).
 * Elevations are the heights of the walking surfaces in metres, lowest first,
 * in the scan's own frame (glTF world Y, the map's z).
 */
final class StoreyDetection
{
    public const MULTIPLE = 'multiple';

    public const SINGLE = 'single';

    public const INCONCLUSIVE = 'inconclusive';

    /**
     * A triangle whose centre is less than this far below an upper storey's
     * floor still belongs to the storey below: the cut runs just under the
     * upper slab, so the lower storey is shown without its ceiling and the
     * upper storey with its floor slab (metres).
     */
    public const CUT_BELOW_FLOOR_M = 0.5;

    /**
     * @param  list<float>  $elevations
     */
    public function __construct(
        public readonly string $outcome,
        public readonly array $elevations,
        public readonly ?string $reason = null,
    ) {}

    public static function inconclusive(string $reason): self
    {
        return new self(self::INCONCLUSIVE, [], $reason);
    }

    public function isMultiple(): bool
    {
        return $this->outcome === self::MULTIPLE;
    }

    /**
     * The heights where one storey's geometry ends and the next one's begins.
     *
     * @return list<float>
     */
    public function boundaries(): array
    {
        $boundaries = [];
        for ($i = 1, $n = count($this->elevations); $i < $n; $i++) {
            $boundaries[] = max($this->elevations[$i] - self::CUT_BELOW_FLOOR_M, ($this->elevations[$i - 1] + $this->elevations[$i]) / 2);
        }

        return $boundaries;
    }

    /**
     * The storey (0 = lowest) a triangle whose centre is at $height belongs to.
     *
     * @param  list<float>  $boundaries  from boundaries()
     */
    public static function storeyAt(float $height, array $boundaries): int
    {
        $storey = 0;
        foreach ($boundaries as $boundary) {
            if ($height < $boundary) {
                break;
            }
            $storey++;
        }

        return $storey;
    }

    /**
     * What is kept in the map package, so the result can be checked later.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'outcome' => $this->outcome,
            'method' => StoreyDetector::METHOD,
            'elevations_m' => $this->elevations,
            'boundaries_m' => array_map(fn (float $b): float => round($b, 3), $this->boundaries()),
            'reason' => $this->reason,
        ], fn (mixed $value): bool => $value !== null);
    }
}
