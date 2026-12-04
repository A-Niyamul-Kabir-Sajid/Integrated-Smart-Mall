<?php

namespace App\Models;

use Database\Factories\MallSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Settings of one mall that every map of it shares, the maps imported later
 * too (ISM-196). A mall is known by its slug, as on maps and QR codes.
 *
 * @property int $id
 * @property string $mall_ref
 * @property string|null $qr_background background colour (#rrggbb) of the mall's printed QR codes; null: white
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class MallSetting extends Model
{
    /** @use HasFactory<MallSettingFactory> */
    use HasFactory;

    protected $fillable = ['mall_ref', 'qr_background'];
}
