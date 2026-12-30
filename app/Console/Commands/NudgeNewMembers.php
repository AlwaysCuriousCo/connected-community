<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Post;
use App\Models\User;
use App\Notifications\FirstEventNudge;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NudgeNewMembers extends Command
{
    protected $signature = 'members:nudge';

    protected $description = 'Write once to people who joined a week ago and have not signed up for or written anything';

    public function handle(): int
    {
        // On the community's clock, so nobody hears from us at night. Without an event there is nothing to invite them to.
        if (! Feature::Welcome->enabled() || now()->hour < 8 || now()->hour >= 20 || Event::query()->suggestedToNewcomers()->doesntExist()) {
            return self::SUCCESS;
        }

        User::query()->reachable()
            ->whereNull('nudged_at')
            ->whereBetween('email_verified_at', [now()->subWeeks(2), now()->subWeek()])
            ->whereDoesntHave('registrations')
            ->whereDoesntHave('roles')
            ->whereNotIn('id', Post::query()->whereNotNull('user_id')->select('user_id'))
            ->whereNotIn('id', Comment::query()->whereNotNull('user_id')->select('user_id'))
            ->eachById(fn (User $user) => DB::transaction(function () use ($user): void {
                if (User::query()->whereKey($user)->whereNull('nudged_at')->toBase()->update(['nudged_at' => now()]) === 1) {
                    $user->notify(new FirstEventNudge);
                }
            }));

        return self::SUCCESS;
    }
}
