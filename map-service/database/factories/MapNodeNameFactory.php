<?php

namespace Database\Factories;

use App\Models\MallMap;
use App\Models\MapNodeName;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A name for a node of a map's graph; give it a node code the map has.
 *
 * @extends Factory<MapNodeName>
 */
class MapNodeNameFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mall_map_id' => MallMap::factory(),
            'node_code' => 'G-N0001',
            'name' => fake()->randomElement(['Atrium centre', 'Food court corner', 'Fountain', 'Escalator landing']),
        ];
    }
}
