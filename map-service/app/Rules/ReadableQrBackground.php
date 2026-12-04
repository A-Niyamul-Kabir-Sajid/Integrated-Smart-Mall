<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A background colour a printed QR code can have (ISM-196): #rrggbb and
 * light enough that phones read the black squares on it, also from a few
 * metres away for AR directions. Light colours pass; mid and dark ones
 * (pure red, blue, grey) do not. public/theme/qr.js uses the same rule.
 */
class ReadableQrBackground implements ValidationRule
{
    /** The least contrast (WCAG ratio) between the background and the black squares. */
    public const MIN_CONTRAST = 10.0;

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            $fail('Give the colour as #rrggbb, for example #fff4d6.');

            return;
        }
        $contrast = self::contrastWithBlack($value);
        if ($contrast < self::MIN_CONTRAST) {
            $fail(sprintf(
                'Choose a lighter colour: %s has a contrast of %.1f:1 with the black squares, and phones need at least %d:1 to read a code reliably.',
                strtolower($value),
                floor($contrast * 10) / 10,
                self::MIN_CONTRAST,
            ));
        }
    }

    /**
     * The WCAG contrast ratio between a #rrggbb colour and black: 1 for
     * black, 21 for white.
     */
    public static function contrastWithBlack(string $colour): float
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($colour, 1), 2));
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return ($luminance + 0.05) / 0.05;
    }
}
