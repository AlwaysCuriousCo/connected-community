<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Registration;
use App\Notifications\EventReminder;
use App\States\Registration\Confirmed;
use Illuminate\Console\Command;
use Throwable;

class SendEventReminders extends Command
{
    protected $signature = 'events:send-reminders';

    protected $description = 'Email everyone with a seat at an event that starts within a day, once each';

    public function handle(): int
    {
        $sent = 0;
        $failed = 0;

        Registration::query()
            ->whereNull('reminded_at')
            ->whereState('state', Confirmed::class)
            ->whereHas('event', fn ($query) => $query
                ->published()
                ->where('starts_at', '>', now())
                ->where('starts_at', '<=', now()->addHours(Event::REMINDER_HOURS)))
            ->with(['event', 'user'])
            ->eachById(function (Registration $registration) use (&$sent, &$failed): void {
                try {
                    $sent += (int) $this->remind($registration);
                } catch (Throwable $exception) {
                    // One bad address must not cost everyone after it their reminder.
                    report($exception);
                    $failed++;
                }
            });

        $this->info("Queued {$sent} reminder(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Claim the row before queueing, so overlapping runs cannot email twice,
     * and release it when queueing fails, so the next run tries again.
     */
    private function remind(Registration $registration): bool
    {
        $claimed = Registration::query()
            ->whereKey($registration->getKey())
            ->whereNull('reminded_at')
            ->update(['reminded_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        try {
            $registration->user->notify(new EventReminder($registration));
        } catch (Throwable $exception) {
            Registration::query()->whereKey($registration->getKey())->update(['reminded_at' => null]);

            throw $exception;
        }

        return true;
    }
}
