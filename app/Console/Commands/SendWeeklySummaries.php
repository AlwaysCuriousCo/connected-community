<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Models\User;
use App\Notifications\WeeklySummary;
use App\Support\WeeklyDigest;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SendWeeklySummaries extends Command
{
    /** On the community's clock, so nobody hears from us at midnight. */
    private const FROM_HOUR = 8;

    protected $signature = 'digest:send';

    protected $description = 'On the chosen day of the week, email everyone a summary of what they may have missed';

    public function handle(): int
    {
        if (! Feature::WeeklyDigest->enabled() || now()->dayOfWeek !== WeeklyDigest::day() || now()->hour < self::FROM_HOUR) {
            return self::SUCCESS;
        }

        $isDue = fn (Builder $query) => $query->whereNull('digested_at')->orWhere('digested_at', '<', today());

        User::query()->reachable()->where($isDue)->eachById(function (User $user) use ($isDue): void {
            if (! $user->wantsEmailAbout(NotificationTopic::WeeklySummary)) {
                return;
            }

            DB::transaction(function () use ($user, $isDue): void {
                // Claimed first, so two runs cannot both write to someone.
                if (User::query()->whereKey($user)->where($isDue)->toBase()->update(['digested_at' => now()]) === 1) {
                    $user->notify(new WeeklySummary(max($user->digested_at ?? now()->subWeek(), now()->subWeeks(2))));
                }
            });
        });

        return self::SUCCESS;
    }
}
