<?php

namespace App\Services\Glb;

/**
 * The BIN chunk of a .glb being written: pieces appended at 4-byte boundaries.
 */
final class BinBuilder
{
    /** @var list<string> */
    private array $pieces = [];

    private int $length = 0;

    /**
     * Append bytes and return their offset.
     */
    public function add(string $bytes): int
    {
        $padding = (4 - $this->length % 4) % 4;
        if ($padding > 0) {
            $this->pieces[] = str_repeat("\0", $padding);
            $this->length += $padding;
        }
        $offset = $this->length;
        $this->pieces[] = $bytes;
        $this->length += strlen($bytes);

        return $offset;
    }

    /**
     * The chunk's length, padded to a multiple of 4.
     */
    public function length(): int
    {
        return $this->length + (4 - $this->length % 4) % 4;
    }

    /**
     * @param  resource  $handle
     */
    public function writeTo($handle): void
    {
        foreach ($this->pieces as $piece) {
            fwrite($handle, $piece);
        }
        fwrite($handle, str_repeat("\0", $this->length() - $this->length));
    }
}
