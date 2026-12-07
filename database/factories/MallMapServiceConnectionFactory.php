<?php

namespace Database\Factories;

use App\Modules\MallShopDirectory\Models\Mall;
use App\Modules\MapsNavigation\Enums\MapServiceConnectionStatus;
use App\Modules\MapsNavigation\Models\MallMapServiceConnection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MallMapServiceConnection>
 */
class MallMapServiceConnectionFactory extends Factory
{
    protected $model = MallMapServiceConnection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $plain = 'ism_'.Str::random(40);

        return [
            'mall_id' => Mall::factory(),
            'status' => MapServiceConnectionStatus::Connected,
            'api_key_encrypted' => $plain,
            'key_identifier' => substr($plain, 0, 12).'••••',
            'key_label' => 'Demo Mall Key',
            'verified_abilities' => ['maps:read', 'shops:sync'],
            'remote_mall_id' => null,
            'allowed_origins' => ['http://127.0.0.1:8000'],
            'key_expires_at' => null,
            'last_verified_at' => now(),
            'last_check_status' => 'ready',
            'last_check_message' => 'Key accepted. Visitor map is ready.',
            'published_map_name' => 'Main Map',
            'version' => 1,
            'disconnected_at' => null,
            'updated_by_user_id' => null,
        ];
    }

    public function disconnected(): static
    {
        return $this->state(fn (): array => [
            'status' => MapServiceConnectionStatus::Disconnected,
            'api_key_encrypted' => null,
            'key_identifier' => null,
            'key_label' => null,
            'verified_abilities' => null,
            'remote_mall_id' => null,
            'allowed_origins' => null,
            'key_expires_at' => null,
            'last_verified_at' => null,
            'last_check_status' => null,
            'last_check_message' => null,
            'published_map_name' => null,
            'disconnected_at' => now(),
        ]);
    }
}
