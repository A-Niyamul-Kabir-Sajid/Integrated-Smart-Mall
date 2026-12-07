<?php

namespace App\Services\Glb;

use App\Models\MallMap;

/**
 * A raw .glb imported as a draft map, with what floor detection found.
 */
final class GlbImportResult
{
    /**
     * @param  list<string>  $floorCodes  the map's floors, lowest first
     */
    public function __construct(
        public readonly MallMap $map,
        public readonly StoreyDetection $detection,
        public readonly array $floorCodes,
    ) {}

    /**
     * The status line for the Maps page.
     */
    public function message(): string
    {
        $name = "“{$this->map->name}”";
        $open = 'Open it in the 3D editor to draw its walkways.';

        if ($this->detection->isMultiple()) {
            $last = $this->floorCodes[count($this->floorCodes) - 1];
            $list = implode(', ', array_slice($this->floorCodes, 0, -1)).' and '.$last;

            return 'Imported '.$name.' as a draft with '.count($this->floorCodes).' floors: '.$list.'. '.$open;
        }
        if ($this->detection->outcome === StoreyDetection::SINGLE) {
            return 'Imported '.$name.' as a draft with one floor: G. '.$open;
        }

        return 'Imported '.$name.' as a draft with one floor, G. Automatic floor detection was inconclusive: '.$this->detection->reason.'. '.$open;
    }
}
