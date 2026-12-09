<?php

namespace Database\Factories;

use App\Modules\ChatbotRag\Models\WordGroup;
use App\Modules\MallShopDirectory\Models\Mall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WordGroup>
 */
class WordGroupFactory extends Factory
{
    protected $model = WordGroup::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mall_id' => Mall::factory(),
            'words' => ['sky court', 'food court'],
        ];
    }
}
