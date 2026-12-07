<?php

namespace App\Modules\MallOwnerAdmin\Enums;

/**
 * What a map display is (ISM-198, D-033): an advertisement or a shop sign. The map service
 * draws each with its own shape.
 */
enum MapDisplayKind: string
{
    case Advertisement = 'advertisement';
    case ShopSign = 'shop_sign';

    public function label(): string
    {
        return match ($this) {
            self::Advertisement => 'Advertisement',
            self::ShopSign => 'Shop sign',
        };
    }
}
