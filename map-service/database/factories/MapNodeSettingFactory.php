<?php

namespace Database\Factories;

use App\Models\MallMap;
use App\Models\MapNodeSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MapNodeSetting>
 */
class MapNodeSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mall_map_id' => MallMap::factory(),
            'node_code' => 'E-G-'.fake()->unique()->numberBetween(100, 999),
            'hidden' => false,
            'when_closed' => 'hide',
            'schedule' => null,
        ];
    }

    public function hidden(): static
    {
        return $this->state(['hidden' => true]);
    }
}
