<?php

namespace Database\Factories;

use App\Enums\TaxonomySubject;
use App\Models\Taxonomy;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Taxonomy>
 */
class TaxonomyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 1_000_000);

        return [
            'name' => "Topics {$number}",
            'singular_name' => "Topic {$number}",
            'slug' => "topics-{$number}",
            'applies_to' => TaxonomySubject::Members,
        ];
    }

    public function forEvents(): static
    {
        return $this->state(fn (): array => ['applies_to' => TaxonomySubject::Events]);
    }
}
