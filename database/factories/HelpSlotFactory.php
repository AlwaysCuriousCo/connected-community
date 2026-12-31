<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\HelpSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HelpSlot>
 */
class HelpSlotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'title' => fake()->sentence(3),
            'needed' => 1,
        ];
    }
}
