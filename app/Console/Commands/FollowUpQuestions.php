<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Enums\Role;
use App\Models\Post;
use App\Models\User;
use App\Notifications\QuestionWaiting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FollowUpQuestions extends Command
{
    protected $signature = 'questions:follow-up';

    protected $description = 'When nobody answered a question for a day, ask a few more people and tell the community managers';

    public function handle(): int
    {
        // On the community's clock, so nobody hears from us at night.
        if (! Feature::AskWhoKnows->enabled() || now()->hour < 8 || now()->hour >= 20) {
            return self::SUCCESS;
        }

        Post::query()
            ->whereRelation('type', 'is_question', true)
            ->whereNull(['solved_at', 'hidden_at', 'asked_again_at'])
            ->whereBetween('asked_at', [now()->subWeek(), now()->subDay()])
            ->whereDoesntHave('author', fn ($query) => $query->whereNotNull('suspended_at'))
            ->whereDoesntHave('conversation.comments', fn ($query) => $query
                ->whereNull('hidden_at')
                ->whereColumn('comments.user_id', '!=', 'posts.user_id')
                // Other members do not see what a suspended person wrote.
                ->whereDoesntHave('author', fn ($query) => $query->whereNotNull('suspended_at')))
            ->eachById(fn (Post $post) => DB::transaction(function () use ($post): void {
                if (Post::query()->whereKey($post)->whereNull('asked_again_at')->toBase()->update(['asked_again_at' => now()]) !== 1) {
                    return;
                }

                $post->askWhoKnows();
                User::query()->reachable()->withRole(Role::panels()['community'])
                    ->whereKeyNot($post->user_id)
                    ->eachById(fn (User $user) => $user->notify(new QuestionWaiting($post)));
            }));

        return self::SUCCESS;
    }
}
