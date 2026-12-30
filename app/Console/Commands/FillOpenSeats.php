<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\States\Registration\Waitlisted;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Seats usually go to the waitlist the moment they open. This catches seats
 * added before an event's scheduled publish time, when nothing is saved.
 */
class FillOpenSeats extends Command
{
    protected $signature = 'events:fill-seats';

    protected $description = 'Give free seats at published events to people on the waitlist';

    public function handle(): int
    {
        Event::query()->published()->upcoming()
            ->whereNull('cancelled_at')
            ->whereHas('registrations', fn ($query) => $query->whereState('state', Waitlisted::class))
            ->pluck('id')
            ->each(fn (int $id) => DB::transaction(fn () => Event::query()->lockForUpdate()->find($id)?->promoteFromWaitlist()));

        return self::SUCCESS;
    }
}
