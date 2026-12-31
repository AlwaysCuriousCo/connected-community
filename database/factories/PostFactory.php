<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_type_id' => fn () => PostType::query()->where(['is_question' => false, 'is_exchange' => false])->value('id'),
            'user_id' => User::factory(),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
        ];
    }

    public function forExchange(): static
    {
        return $this->state(fn (): array => ['post_type_id' => PostType::query()->where('is_exchange', true)->value('id'), 'expires_at' => now()->addDays(Post::DAYS_UP)]);
    }

    public function question(): static
    {
        return $this->state(fn (): array => ['post_type_id' => PostType::query()->where('is_question', true)->value('id')]);
    }
}
