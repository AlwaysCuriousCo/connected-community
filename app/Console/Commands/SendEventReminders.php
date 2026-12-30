<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Registration;
use App\Notifications\EventReminder;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use Illuminate\Console\Command;
use Throwable;

class SendEventReminders extends Command
{
    protected $signature = 'events:send-reminders';

    protected $description = 'Email everyone coming to an event that starts within a day, once per start time';

    /**
     * Only queues. EventReminder decides at the moment of sending whether the
     * person still needs it, so queueing someone twice does not email them twice.
     */
    public function handle(): int
    {
        $queued = 0;
        $failed = 0;

        Registration::query()
            ->whereState('state', [Confirmed::class, Maybe::class])
            ->whereHas('event', fn ($query) => $query
                ->published()
                ->whereNull('cancelled_at')
                ->where('starts_at', '>', now())
                ->where('starts_at', '<=', now()->addHours(Event::REMINDER_HOURS))
                ->where(fn ($query) => $query
                    ->whereNull('registrations.reminded_for')
                    ->orWhereColumn('registrations.reminded_for', '!=', 'events.starts_at')))
            ->with('user')
            ->eachById(function (Registration $registration) use (&$queued, &$failed): void {
                try {
                    $registration->user->notify(new EventReminder($registration));
                    $queued++;
                } catch (Throwable $exception) {
                    // One failure must not cost everyone after it their reminder.
                    report($exception);
                    $failed++;
                }
            });

        $this->info("Queued {$queued} reminder(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
