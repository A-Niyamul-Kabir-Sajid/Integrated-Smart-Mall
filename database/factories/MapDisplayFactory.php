<?php

namespace Database\Factories;

use App\Modules\AccountsAccess\Models\User;
use App\Modules\MallOwnerAdmin\Enums\MapDisplayKind;
use App\Modules\MallOwnerAdmin\Models\MapDisplay;
use App\Modules\MallShopDirectory\Models\Mall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MapDisplay>
 */
class MapDisplayFactory extends Factory
{
    protected $model = MapDisplay::class;

    /**
     * An advertisement shown all the time, without a picture.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mall_id' => Mall::factory(),
            'kind' => MapDisplayKind::Advertisement,
            'text' => 'Sale '.fake()->unique()->numberBetween(1, 9999),
            'subtitle' => '',
            'picture_path' => null,
            'schedule' => null,
            'hidden' => false,
            'created_by_user_id' => User::factory(),
        ];
    }

    /**
     * Removed in mall administration.
     */
    public function removed(): static
    {
        return $this->state(fn (): array => ['removed_at' => now()]);
    }
}
