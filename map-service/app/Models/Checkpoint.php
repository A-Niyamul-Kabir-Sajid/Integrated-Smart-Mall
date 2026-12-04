<?php

namespace App\Models;

use Database\Factories\CheckpointFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A QR checkpoint of one mall (ERD QR_CHECKPOINT). The public slug is what the
 * printed code carries; it never contains coordinates or a map version.
 *
 * @property int $id
 * @property string $mall_ref
 * @property string $checkpoint_code
 * @property string $public_slug
 * @property string|null $label
 * @property string $status active or retired
 * @property Carbon|null $retired_at
 * @property string|null $qr_background its own background colour (#rrggbb); null: the mall's (ISM-196)
 * @property Carbon|null $checked_at when an administrator last checked where the printed code hangs
 * @property array{floor: string, x: float, y: float, z: float, yaw: float}|null $checked_pose where it hung then
 */
class Checkpoint extends Model
{
    /** @use HasFactory<CheckpointFactory> */
    use HasFactory;

    protected $fillable = ['mall_ref', 'checkpoint_code', 'public_slug', 'label', 'status', 'retired_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['retired_at' => 'datetime', 'checked_at' => 'datetime', 'checked_pose' => 'array'];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
