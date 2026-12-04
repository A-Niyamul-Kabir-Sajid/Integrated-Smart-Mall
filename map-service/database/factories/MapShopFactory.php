<?php

namespace Database\Factories;

use App\Models\MapShop;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MapShop>
 */
class MapShopFactory extends Factory
{
    /**
     * Define the model's default state: a shop of the demo mall open every
     * day from 10:00 to 22:00 Dhaka time.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mall_id' => '9b0d6f4e-0000-4000-8000-000000000001',
            'shop_id' => (string) Str::uuid(),
            'name' => fake()->unique()->company(),
            'codes' => ['G-'.fake()->unique()->numberBetween(10, 99)],
            'schedule' => ['type' => 'daily', 'opens' => '10:00', 'closes' => '22:00'],
            'timezone' => 'Asia/Dhaka',
            'synced_version' => 1,
            'synced_at' => now(),
        ];
    }

    /**
     * A shop of another Smart Mall app mall.
     */
    public function ofMall(string $mallId): static
    {
        return $this->state(fn (): array => ['mall_id' => $mallId]);
    }

    /**
     * A shop without opening hours: closed.
     */
    public function withoutHours(): static
    {
        return $this->state(fn (): array => ['schedule' => null]);
    }
}
