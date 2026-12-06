<?php

namespace Database\Factories;

use App\Models\MapDisplay;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MapDisplay>
 */
class MapDisplayFactory extends Factory
{
    /**
     * Define the model's default state: an advertisement of the demo mall, always shown, without a picture.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mall_id' => '9b0d6f4e-0000-4000-8000-000000000001',
            'display_id' => (string) Str::uuid(),
            'kind' => 'advertisement',
            'text' => 'Sale '.fake()->unique()->numberBetween(1, 999),
            'subtitle' => '',
            'picture_path' => null,
            'picture_sha256' => null,
            'schedule' => null,
            'hidden' => false,
            'synced_version' => 1,
            'synced_at' => now(),
        ];
    }

    /**
     * A display of another Smart Mall app mall.
     */
    public function ofMall(string $mallId): static
    {
        return $this->state(fn (): array => ['mall_id' => $mallId]);
    }

    /**
     * A shop sign.
     */
    public function shopSign(): static
    {
        return $this->state(fn (): array => ['kind' => 'shop_sign']);
    }
}
