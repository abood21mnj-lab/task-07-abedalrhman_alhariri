<?php

namespace Database\Factories;

use App\Models\Dentist;
use App\Models\DentistWorkingSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DentistWorkingSchedule>
 */
class DentistWorkingScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dentist_id' => Dentist::factory(),
            'weekday' => 1,
            'starts_at' => '09:00',
            'ends_at' => '17:00',
        ];
    }
}
