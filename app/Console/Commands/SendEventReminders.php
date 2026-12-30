<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventReminder;
use App\Notifications\HelperNotice;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use Illuminate\Console\Command;
use Throwable;

class SendEventReminders extends Command
{
    protected $signature = 'events:send-reminders';

    protected $description = 'Email everyone coming to an event that starts within a day, and helpers a day earlier, once per start time';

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

        // Whoever helps hears earlier. HelperNotice skips those who were reminded already.
        Event::query()->published()->upcoming()
            ->whereNull('cancelled_at')
            ->where('starts_at', '<=', now()->addHours(Event::HELP_REMINDER_HOURS))
            ->get()
            ->each(function (Event $event) use (&$queued, &$failed): void {
                User::query()->whereIn('id', $event->helpOffers()
                    ->where(fn ($query) => $query->whereNull('reminded_for')->orWhere('reminded_for', '!=', $event->starts_at))
                    ->select('help_offers.user_id'))
                    ->eachById(function (User $user) use ($event, &$queued, &$failed): void {
                        try {
                            $user->notify(new HelperNotice($event, HelperNotice::REMINDER));
                            $queued++;
                        } catch (Throwable $exception) {
                            report($exception);
                            $failed++;
                        }
                    });
            });

        $this->info("Queued {$queued} reminder(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
