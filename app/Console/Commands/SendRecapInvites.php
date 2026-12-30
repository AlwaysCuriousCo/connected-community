<?php

namespace App\Console\Commands;

use App\Enums\Feature;
use App\Models\Event;
use App\Models\Registration;
use App\Notifications\EventRecapInvite;
use App\Notifications\PresenterSlidesRequest;
use App\States\Registration\Attended;
use App\States\Registration\Confirmed;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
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

        // Up to three days back, in case the scheduler was down or attendance is taken late.
        Event::query()->published()->past()
            ->where(fn (Builder $query) => $query
                ->whereBetween('ends_at', [today()->subDays(3), today()->subSecond()])
                ->orWhere(fn (Builder $query) => $query->whereNull('ends_at')->whereBetween('starts_at', [today()->subDays(3), today()->subSecond()])))
            ->with('presenter')
            ->get()
            ->each($this->invite(...));

        return self::SUCCESS;
    }

    /**
     * People checked in, also those checked in after the first run. If nobody
     * is by then, everyone who had a seat.
     */
    private function invite(Event $event): void
    {
        DB::transaction(function () use ($event): void {
            $isFirstRun = Event::query()->whereKey($event)->whereNull('recap_invited_at')->toBase()->update(['recap_invited_at' => now()]) === 1;

            if ($event->presenter && $this->claimSlidesRequest($event)) {
                $event->presenter->notify(new PresenterSlidesRequest($event));
            }

            $attended = $event->registrations()->whereState('state', Attended::class);

            if ($isFirstRun && $attended->doesntExist()) {
                $attended = $event->registrations()->whereState('state', Confirmed::class);
            }

            $attended->whereNull('recap_invited_at')->with('user')->eachById(function (Registration $registration) use ($event): void {
                $claimed = Registration::query()->whereKey($registration)->whereNull('recap_invited_at')->toBase()->update(['recap_invited_at' => now()]) === 1;

                if ($claimed && ! $registration->user->is($event->presenter)) {
                    $registration->user->notify(new EventRecapInvite($event));
                }
            });
        });
    }

    /** False when this presenter was already asked. */
    private function claimSlidesRequest(Event $event): bool
    {
        return Event::query()->whereKey($event)
            ->where(fn (Builder $query) => $query->whereNull('slides_asked_of')->orWhere('slides_asked_of', '!=', $event->presenter_id))
            ->toBase()
            ->update(['slides_asked_of' => $event->presenter_id]) === 1;
    }
}
