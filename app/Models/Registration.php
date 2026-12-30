<?php

namespace App\Models;

use App\Events\RegistrationChanged;
use App\States\Registration\Cancelled;
use App\States\Registration\RegistrationState;
use App\States\Registration\Waitlisted;
use Database\Factories\RegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\ModelStates\HasStates;

#[Fillable(['event_id', 'user_id', 'state', 'paid_at', 'reminded_for'])]
class Registration extends Model
{
    /** @use HasFactory<RegistrationFactory> */
    use HasFactory, HasStates;

    protected function casts(): array
    {
        return [
            'state' => RegistrationState::class,
            'paid_at' => 'datetime',
            'reminded_for' => 'datetime',
            'informed_of' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::created(fn (self $registration) => RegistrationChanged::dispatch($registration));

        static::updated(function (self $registration): void {
            if ($registration->wasChanged('state')) {
                RegistrationChanged::dispatch($registration, $registration->getOriginal('state'));
            }
        });
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * On a waitlist and able to move up. Suspended members are passed over.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function waitingInLine(Builder $query): void
    {
        $query->whereState('state', Waitlisted::class)
            ->whereHas('user', fn (Builder $query) => $query->whereNull('suspended_at'));
    }

    /**
     * Cancel and hand a freed seat to the next person on the waitlist.
     */
    public function cancel(): void
    {
        DB::transaction(function (): void {
            // A drop-in event has no seats to pass on.
            $freesSeat = $this->state->holdsSeat() && ! $this->event->isDropIn();
            $this->state->transitionTo(Cancelled::class);

            if ($freesSeat) {
                $this->event->promoteFromWaitlist();
            }
        });
    }
}
