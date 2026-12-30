<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Models\Comment;
use App\Models\Event;
use App\Models\LibraryItem;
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
        // On the community's clock, so nobody hears from us at night.
        if (! Feature::Welcome->enabled() || now()->hour < 8 || now()->hour >= 20) {
            return self::SUCCESS;
        }

        User::query()->reachable()
            ->whereNull('nudged_at')
            ->whereBetween('email_verified_at', [now()->subMonth(), now()->subWeek()])
            ->whereDoesntHave('registrations')
            ->whereDoesntHave('roles')
            ->whereNotIn('id', Post::query()->whereNotNull('user_id')->select('user_id'))
            ->whereNotIn('id', Comment::query()->whereNotNull('user_id')->select('user_id'))
            ->whereNotIn('id', LibraryItem::query()->whereNotNull('submitted_by')->select('submitted_by'))
            ->eachById(fn (User $user) => DB::transaction(function () use ($user): void {
                // Without an event there is nothing to invite them to yet. Another one may come within the month.
                if (Event::query()->suggestedToNewcomers($user)->doesntExist()) {
                    return;
                }

                if (User::query()->whereKey($user)->whereNull('nudged_at')->toBase()->update(['nudged_at' => now()]) === 1) {
                    $user->notify(new FirstEventNudge);
                }
            }));

        return self::SUCCESS;
    }
}
