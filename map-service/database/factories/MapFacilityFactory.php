<?php

namespace Database\Factories;

use App\Models\MapFacility;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MapFacility>
 */
class MapFacilityFactory extends Factory
{
    /**
     * Define the model's default state: an open toilet on floor G of the demo mall.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mall_id' => '9b0d6f4e-0000-4000-8000-000000000001',
            'facility_id' => (string) Str::uuid(),
            'name' => 'Toilets '.fake()->unique()->numberBetween(1, 999),
            'facility_type' => 'toilet',
            'floor_code' => 'G',
            'is_accessible' => true,
            'status' => 'open',
            'location_note' => null,
            'synced_version' => 1,
            'synced_at' => now(),
        ];
    }

    /**
     * A facility of another Smart Mall app mall.
     */
    public function ofMall(string $mallId): static
    {
        return $this->state(fn (): array => ['mall_id' => $mallId]);
    }

    /**
     * A facility closed for now.
     */
    public function temporarilyClosed(): static
    {
        return $this->state(fn (): array => ['status' => 'temporarily_closed']);
    }
}
