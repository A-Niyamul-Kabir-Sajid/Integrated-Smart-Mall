<?php

namespace Database\Factories;

use App\Models\MallSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MallSetting>
 */
class MallSettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mall_ref' => 'demo-mall',
            'qr_background' => '#fff4d6',
        ];
    }
}
