<?php

namespace Database\Factories;

use App\Enums\ResourceCategory;
use App\Enums\ResourceType;
use App\Models\LibraryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An approved, public link. Attach media for a file.
 *
 * @extends Factory<LibraryItem>
 */
class LibraryItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->sentence(3),
            'description' => fake()->sentence(),
            'category' => ResourceCategory::Links,
            'type' => ResourceType::Link,
            'url' => 'https://example.com/'.fake()->unique()->slug(2),
            'is_public' => true,
            'approved_at' => now()->subDay(),
        ];
    }

    public function membersOnly(): static
    {
        return $this->state(fn (): array => ['is_public' => false]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['approved_at' => null]);
    }

    public function file(): static
    {
        return $this->state(fn (): array => [
            'category' => ResourceCategory::Slides,
            'type' => ResourceType::File,
            'url' => null,
        ]);
    }
}
