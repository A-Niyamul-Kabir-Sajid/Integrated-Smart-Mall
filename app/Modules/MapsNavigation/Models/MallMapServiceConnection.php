<?php

namespace App\Modules\MapsNavigation\Models;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Enums\MapServiceConnectionStatus;
use Database\Factories\MallMapServiceConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Per-mall map-service connection setting owned by MapsNavigation.
 *
 * The raw API key is encrypted at rest using Laravel's encryption (APP_KEY) and
 * excluded from serialization. A separate safe key_identifier is stored for display.
 *
 * @property string $connection_id
 * @property string $mall_id
 * @property MapServiceConnectionStatus $status
 * @property string|null $api_key_encrypted
 * @property string|null $key_identifier
 * @property string|null $key_label
 * @property list<string>|null $verified_abilities
 * @property string|null $remote_mall_id
 * @property list<string>|null $allowed_origins
 * @property Carbon|null $key_expires_at
 * @property Carbon|null $last_verified_at
 * @property string|null $last_check_status
 * @property string|null $last_check_message
 * @property string|null $published_map_name
 * @property list<array{id: string, name: string, status: string, mall_ref: string|null, floor_codes: list<string>, is_shop_editor: bool, can_configure: bool}>|null $accessible_maps
 * @property int $version
 * @property Carbon|null $disconnected_at
 * @property string|null $updated_by_user_id
 */
#[Table(name: 'mall_map_service_connections', key: 'connection_id')]
#[Fillable([
    'mall_id',
    'status',
    'api_key_encrypted',
    'key_identifier',
    'key_label',
    'verified_abilities',
    'remote_mall_id',
    'allowed_origins',
    'key_expires_at',
    'last_verified_at',
    'last_check_status',
    'last_check_message',
    'published_map_name',
    'accessible_maps',
    'version',
    'disconnected_at',
    'updated_by_user_id',
])]
#[Hidden(['api_key_encrypted'])]
#[UseFactory(MallMapServiceConnectionFactory::class)]
class MallMapServiceConnection extends Model
{
    /** @use HasFactory<MallMapServiceConnectionFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MapServiceConnectionStatus::class,
            'api_key_encrypted' => 'encrypted',
            'verified_abilities' => 'array',
            'allowed_origins' => 'array',
            'accessible_maps' => 'array',
            'key_expires_at' => 'datetime',
            'last_verified_at' => 'datetime',
            'disconnected_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function isConnected(): bool
    {
        return $this->status === MapServiceConnectionStatus::Connected && filled($this->api_key_encrypted);
    }

    public function isDisconnected(): bool
    {
        return $this->status === MapServiceConnectionStatus::Disconnected;
    }

    /**
     * @return BelongsTo<Mall, $this>
     */
    public function mall(): BelongsTo
    {
        return $this->belongsTo(Mall::class, 'mall_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
