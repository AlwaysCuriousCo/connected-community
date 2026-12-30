<?php

namespace App\Events;

use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\RegistrationState;
use App\States\Registration\Waitlisted;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Auth;
use Storyfeed\Contracts\PublishesToFeed;
use Storyfeed\Facades\Storyfeed;
use Storyfeed\PendingActivity;

/**
 * Someone registered, or their registration moved to another state.
 */
class RegistrationChanged implements PublishesToFeed, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Registration $registration, public ?RegistrationState $from = null) {}

    /**
     * Attendance is left out: it is ticked off for a whole room at a time.
     */
    public function toFeedActivity(): ?PendingActivity
    {
        $member = $this->registration->user;
        $event = $this->registration->event;
        $to = $this->registration->state;

        // Whoever is signed in only freed the seat; the waitlist moved by itself.
        if ($this->from instanceof Waitlisted && $to instanceof Confirmed) {
            return Storyfeed::activity()->anonymously()->action('promote', $member)->to($event);
        }

        $verb = match ($to::class) {
            Confirmed::class => 'register',
            Waitlisted::class => 'waitlist',
            Cancelled::class => 'cancel',
            default => null,
        };

        if ($verb === null) {
            return null;
        }

        $actor = Auth::user();

        return $actor instanceof User && $actor->isNot($member)
            ? Storyfeed::activity()->by($actor)->action($verb, $member)->to($event)
            : Storyfeed::activity()->by($member)->action($verb, $event);
    }
}
