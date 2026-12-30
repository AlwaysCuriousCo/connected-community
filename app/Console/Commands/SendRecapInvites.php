<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventRecapInvite;
use App\Notifications\PresenterSlidesRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendRecapInvites extends Command
{
    /** On the community's clock, so nobody hears from us at midnight. */
    private const FROM_HOUR = 9;

    protected $signature = 'events:invite-recaps';

    protected $description = 'The morning after an event, ask the people who came for photos and the presenter for slides';

    public function handle(): int
    {
        if (! Feature::EventRecaps->enabled() || now()->hour < self::FROM_HOUR) {
            return self::SUCCESS;
        }

        // Up to three days back, in case the scheduler was down. Older ones have lost their moment.
        Event::query()->published()->past()
            ->where('starts_at', '<', today())
            ->where('starts_at', '>=', today()->subDays(3))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '<', now()))
            ->whereNull('recap_invited_at')
            ->with('presenter')
            ->get()
            ->each($this->invite(...));

        return self::SUCCESS;
    }

    private function invite(Event $event): void
    {
        DB::transaction(function () use ($event): void {
            if (Event::query()->whereKey($event)->whereNull('recap_invited_at')->toBase()->update(['recap_invited_at' => now()]) !== 1) {
                return;
            }

            $event->presenter?->notify(new PresenterSlidesRequest($event));

            $event->peopleWhoCame()
                ->reject(fn (User $user): bool => $user->is($event->presenter))
                ->each(fn (User $user) => $user->notify(new EventRecapInvite($event)));
        });
    }
}
