<?php

namespace App\Models;

use App\Enums\CredentialType;
use App\Enums\Feature;
use App\Enums\MembershipMode;
use App\Enums\Role;
use App\Notifications\EventCancelled;
use App\Notifications\EventChanged;
use App\Notifications\HelperNotice;
use App\Notifications\MovedUpFromWaitlist;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationNotification;
use App\Notifications\WaitlistJoined;
use App\States\Registration\Attended;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use App\States\Registration\Waitlisted;
use App\Support\MemberFeed;
use Carbon\CarbonInterface;
use Database\Factories\EventFactory;
use DomainException;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Storyfeed\Concerns\InteractsWithFeed;
use Storyfeed\Contracts\Feedable;
use Storyfeed\FeedContext;
use Storyfeed\FeedMedia;

#[Fillable(['title', 'slug', 'summary', 'body', 'starts_at', 'ends_at', 'location_id', 'capacity', 'price_cents', 'members_only', 'requires_safety_class', 'registration_open', 'stream_url', 'published_at', 'presenter_id', 'group_id'])]
class Event extends Model implements Feedable, HasMedia
{
    /** @use HasFactory<EventFactory> */
    use Concerns\AnnouncesPublishing, Concerns\HasConversation, Concerns\HasCover, Concerns\HasPoll, Concerns\HasTerms, HasFactory, InteractsWithFeed;

    /** Pages of their own at /events/…, so no event can have these. */
    public const RESERVED_SLUGS = ['past', 'subscribe'];

    /**
     * How long before the start the reminder email goes out.
     */
    public const REMINDER_HOURS = 24;

    /** Earlier for helpers, who may have something to prepare or bring. */
    public const HELP_REMINDER_HOURS = 48;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'capacity' => 'integer',
            'price_cents' => 'integer',
            'members_only' => 'boolean',
            'requires_safety_class' => 'boolean',
            'registration_open' => 'boolean',
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'recap_invited_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            $event->slug ??= static::uniqueSlug(Str::slug($event->title.' '.$event->starts_at->format('Y-m-d')));
        });

        static::updated(function (self $event): void {
            if (! $event->isExpected()) {
                return;
            }

            // First, so "you have a seat" is the email these people get, and it already has any new time or place.
            if ($event->wasChanged(['capacity', 'published_at'])) {
                DB::transaction(fn () => static::query()->lockForUpdate()->findOrFail($event->getKey())->promoteFromWaitlist());
            }

            if ($event->wasChanged(EventChanged::DETAILS)) {
                $before = Arr::map(array_flip(EventChanged::DETAILS), fn (int $index, string $detail): mixed => $event->getRawOriginal($detail));

                $event->peopleExpectingIt()->eachById(
                    fn (Registration $registration) => $registration->user->notify(new EventChanged($registration, $before)),
                );
                $event->tellHelpers(HelperNotice::CHANGED, $before);
            }
        });
    }

    /** The slug, suffixed -2, -3… when another event already has it. */
    private static function uniqueSlug(string $base): string
    {
        $slug = $base;

        for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Where the story feed links to. */
    public static function feedMedia(FeedContext $context): ?FeedMedia
    {
        return FeedMedia::make($context->feed() === MemberFeed::name()
            ? route('events.show', $context->routeKey())
            : route('filament.community.resources.events.edit', ['record' => $context->routeKey()]));
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Who is leading or presenting, when that is a member.
     *
     * @return BelongsTo<User, $this>
     */
    public function presenter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'presenter_id');
    }

    /**
     * The group it is for. That does not change who can see the event.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Jobs members can take on.
     *
     * @return HasMany<HelpSlot, $this>
     */
    public function helpSlots(): HasMany
    {
        return $this->hasMany(HelpSlot::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Who took them on.
     *
     * @return HasManyThrough<HelpOffer, HelpSlot, $this>
     */
    public function helpOffers(): HasManyThrough
    {
        return $this->hasManyThrough(HelpOffer::class, HelpSlot::class);
    }

    /** Whether this person may take on a job. */
    public function helpOpenTo(User $user): bool
    {
        return Feature::HelpWanted->enabled()
            && $this->isExpected()
            && ! $user->isSuspended()
            && $this->conversationOpenTo($user);
    }

    /**
     * Email the helpers. The news people with a seat get anyway is not sent twice.
     *
     * @param  array<string, mixed>  $before
     */
    private function tellHelpers(string $about, array $before = []): void
    {
        $hearAnyway = $this->peopleExpectingIt()->pluck('user_id');

        // They know the new details from the other email. Those who never heard that they are helping still need to.
        HelpOffer::query()
            ->whereIn('id', $this->helpOffers()->select('help_offers.id'))
            ->whereIn('user_id', $hearAnyway)
            ->whereNotNull('informed_of')
            ->update(['informed_of' => json_encode((new HelperNotice($this, $about))->after)]);

        User::query()
            ->whereIn('id', $this->helpOffers()->select('help_offers.user_id'))
            ->whereNotIn('id', $hearAnyway)
            ->eachById(fn (User $user) => $user->notify(new HelperNotice($this, $about, $before)));
    }

    /**
     * Everyone who manages this event and can get email.
     *
     * @return Collection<int, User>
     */
    public function organizers(): Collection
    {
        return User::query()->reachable()->withRole(Role::panels()['community'])->get()
            ->merge($this->location ? $this->location->managers()->reachable()->get() : []);
    }

    /**
     * @return HasMany<LibraryItem, $this>
     */
    public function resources(): HasMany
    {
        return $this->hasMany(LibraryItem::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->where('starts_at', '>=', now())->orderBy('starts_at');
    }

    /**
     * The next few that this new person can still get into: with a free seat, or just by coming along.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function suggestedToNewcomers(Builder $query, User $user): void
    {
        $query->published()->upcoming()
            ->whereNull('cancelled_at')
            ->withDetailsVisibleTo($user)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $dropIn) => $dropIn->where('registration_open', false)->whereNull('capacity'))
                ->orWhere(fn (Builder $open) => $open
                    ->where('registration_open', true)
                    ->unless($user->hasValidCredential(CredentialType::SafetyClass), fn (Builder $query) => $query->where('requires_safety_class', false))
                    ->where(fn (Builder $query) => $query->whereNull('capacity')->orWhere('capacity', '>', Registration::query()
                        ->selectRaw('count(*)')
                        ->whereColumn('event_id', 'events.id')
                        // A free seat goes to whoever is waiting.
                        ->where(fn (Builder $query) => $query->whereState('state', [Confirmed::class, Attended::class])->orWhere->waitingInLine())))))
            ->limit(3);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Published, still to come and going ahead, so people are counting on it. */
    public function isExpected(): bool
    {
        return ! $this->isCancelled() && $this->published_at?->isPast() && $this->starts_at->isFuture();
    }

    /** Deleting tells nobody, so not while people are waiting for the event, also when it is unpublished. */
    public function canBeDeleted(): bool
    {
        return $this->isCancelled() || $this->starts_at->isPast() || ($this->peopleExpectingIt()->doesntExist() && $this->helpOffers()->doesntExist());
    }

    /**
     * Took place already, the latest first.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function past(Builder $query): void
    {
        $query->where('starts_at', '<', now())->whereNull('cancelled_at')->latest('starts_at');
    }

    /**
     * Everyone with a seat, a waitlist spot or a "maybe".
     *
     * @return HasMany<Registration, $this>
     */
    public function peopleExpectingIt(): HasMany
    {
        return $this->registrations()->whereState('state', [Confirmed::class, Waitlisted::class, Maybe::class])->with('user');
    }

    /**
     * Call the event off and tell everyone who expected it. The page stays,
     * so people who follow an old link find out too.
     */
    public function cancel(?string $note = null): void
    {
        if (! $this->isExpected()) {
            return;
        }

        DB::transaction(function () use ($note): void {
            $this->forceFill(['cancelled_at' => now(), 'cancellation_note' => $note])->save();

            $this->peopleExpectingIt()->eachById(
                fn (Registration $registration) => $registration->user->notify(new EventCancelled($registration)),
            );
            $this->tellHelpers(HelperNotice::CANCELLED);
        });
    }

    /**
     * The next upcoming date on the same monthly pattern, such as the second
     * Tuesday at 6:30 PM. A fifth weekday falls back to the month's last.
     */
    public function nextMonthlyDate(): CarbonInterface
    {
        $week = (int) ceil($this->starts_at->day / 7);
        $month = $this->starts_at->copy()->startOfMonth();

        do {
            $month = $month->addMonth();
            $date = $month->copy()->nthOfMonth($week, $this->starts_at->dayOfWeek)
                ?: $month->copy()->lastOfMonth($this->starts_at->dayOfWeek);
            $date = $date->setTimeFrom($this->starts_at);
        } while ($date->isPast());

        return $date;
    }

    /**
     * A draft copy on a new date with everything else kept: the length, place,
     * categories, registration settings, jobs and cover, but not who signed up.
     */
    public function duplicate(CarbonInterface $startsAt, ?string $title = null): self
    {
        return DB::transaction(function () use ($startsAt, $title): self {
            // Read fresh so counts selected by a table query are not copied as columns.
            $copy = static::query()->findOrFail($this->getKey())->replicate(['slug', 'published_at', 'cancelled_at', 'cancellation_note', 'recap_invited_at', 'slides_asked_of']);
            $copy->title = $title ?? $this->title;
            $copy->starts_at = $startsAt;
            $copy->ends_at = $this->ends_at ? $startsAt->copy()->add($this->starts_at->diff($this->ends_at)) : null;
            $copy->save();
            $copy->terms()->attach($this->terms()->pluck('terms.id'));
            $this->helpSlots->each(fn (HelpSlot $slot) => $slot->replicate()->event()->associate($copy)->save());

            if ($this->poll) {
                // As long before the new date as before this one, or if that is too soon, when it starts.
                $closesAt = $this->poll->closes_at ? $startsAt->copy()->sub($this->poll->closes_at->diff($this->starts_at)) : null;
                $copy->setPoll($this->poll->question, $this->poll->answers->pluck('label')->implode("\n"), $this->poll->is_multiple, $this->poll->is_anonymous, $closesAt?->isPast() ? $startsAt : $closesAt);
            }

            $this->getFirstMedia('cover')?->copy($copy, 'cover');

            return $copy;
        });
    }

    public function priceLabel(): string
    {
        return $this->price_cents > 0 ? Number::currency($this->price_cents / 100) : 'Free';
    }

    public function seatsTaken(): int
    {
        return $this->registrations()->whereState('state', [Confirmed::class, Attended::class])->count();
    }

    public function seatsRemaining(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->seatsTaken());
    }

    public function hasSeatAvailable(): bool
    {
        return $this->capacity === null || $this->seatsRemaining() > 0;
    }

    public function conversationTitle(): string
    {
        return $this->title;
    }

    public function conversationUrl(): string
    {
        return route('events.show', $this);
    }

    /** From when it is published, and on after the event. Also for people with a seat who are not members. */
    public function conversationOpenTo(User $user): bool
    {
        return $this->published_at?->isPast()
            && $user->hasVerifiedEmail()
            && ($this->isOpenTo($user) || $user->managesLocation($this->location_id));
    }

    public function conversationManagedBy(User $user): bool
    {
        return $user->managesLocation($this->location_id);
    }

    /** Everyone signed up, the helpers and the presenter. */
    public function conversationFollowerIds(): QueryBuilder
    {
        return User::query()
            ->whereKey($this->presenter_id)
            ->orWhereIn('id', $this->registrations()
                ->whereState('state', [Confirmed::class, Waitlisted::class, Maybe::class, Attended::class])
                ->select('user_id'))
            ->orWhereIn('id', $this->helpOffers()->select('help_offers.user_id'))
            ->select('id');
    }

    /** Free seats go to the waitlist first, so there must be more seats than people waiting. */
    public function hasSeatForNewcomer(): bool
    {
        return $this->capacity === null || $this->seatsRemaining() > $this->waitingInLine()->count();
    }

    /**
     * Whether this user may see what the event involves and the live stream
     * link. Guests only get the title and date of a members-only event.
     */
    public function detailsVisibleTo(?User $user): bool
    {
        return ! $this->members_only || $this->isOpenTo($user);
    }

    /**
     * Whether there is a location and this user may see it. An open event at
     * a private location does not tell guests where it is.
     */
    public function locationVisibleTo(?User $user): bool
    {
        return $this->location !== null
            && ((! $this->members_only && $this->location->is_public) || $this->isOpenTo($user));
    }

    /**
     * Members see everything. Anyone holding a seat or helping keeps access if their
     * membership lapses, and never needed one for an open event.
     */
    private function isOpenTo(?User $user): bool
    {
        return $user !== null && ($user->isMember() || $this->registrations()
            ->whereBelongsTo($user)
            ->whereState('state', [Confirmed::class, Attended::class])
            ->exists() || $this->helpOffers()->whereBelongsTo($user)->exists());
    }

    /**
     * The events detailsVisibleTo() says yes to, for lists that would
     * otherwise give away where a members-only event is.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withDetailsVisibleTo(Builder $query, ?User $user): void
    {
        if ($user?->isMember()) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where('members_only', false)
            ->when($user, fn (Builder $query) => $query->orWhereHas('registrations', fn (Builder $registrations) => $registrations
                ->whereBelongsTo($user)
                ->whereState('state', [Confirmed::class, Attended::class])))
            ->when($user, fn (Builder $query) => $query->orWhereHas('helpOffers', fn (Builder $offers) => $offers->whereBelongsTo($user))));
    }

    /**
     * Why this user cannot register, or null when they can.
     */
    public function ineligibilityReason(User $user): ?string
    {
        return match (true) {
            $user->isSuspended() => 'Your account is suspended. Contact us to have it restored.',
            $this->isCancelled() => 'This event is cancelled.',
            ! $this->registration_open => 'Registration is closed for this event.',
            $this->starts_at->isPast() => 'This event has already started.',
            $this->members_only && ! $user->isMember() => MembershipMode::chargesDues()
                ? 'This event is for members. Join or renew to register.'
                : 'This event is for members. Verify your email address to register.',
            $this->requires_safety_class && ! $user->hasValidCredential(CredentialType::SafetyClass) => 'Complete the safety class before registering for this event.',
            default => null,
        };
    }

    /**
     * Take a seat, or a waitlist spot when the event is full. Registering
     * again while already registered returns the existing registration.
     *
     * @throws DomainException when the user is not eligible
     */
    public function register(User $user): Registration
    {
        if ($reason = $this->ineligibilityReason($user)) {
            throw new DomainException($reason);
        }

        return DB::transaction(function () use ($user): Registration {
            // ponytail: row lock serialises seat counting on MySQL; SQLite ignores it (fine for tests/local).
            $event = static::query()->lockForUpdate()->findOrFail($this->getKey());
            // Whoever is already waiting goes before someone new.
            $event->promoteFromWaitlist();
            $registration = $event->registrations()->firstOrNew(['user_id' => $user->getKey()]);

            // "Maybe" is from when the event was still drop-in, so registering replaces it.
            if ($registration->exists && ! $registration->state->equals(Cancelled::class, Maybe::class)) {
                return $registration;
            }

            $target = $event->hasSeatForNewcomer() ? Confirmed::class : Waitlisted::class;

            if (! $registration->exists) {
                $registration->state = $target;
                $registration->save();
                $event->confirmSeat($registration, RegistrationConfirmed::class);

                return $registration;
            }

            // Rejoining goes to the back of the waitlist queue.
            $registration->created_at = now();
            $registration->state->transitionTo($target);
            $event->confirmSeat($registration, RegistrationConfirmed::class);

            return $registration;
        });
    }

    /** No registration and no seat limit: people just come along. */
    public function isDropIn(): bool
    {
        return ! $this->registration_open && $this->capacity === null;
    }

    /** Whether its page asks "Going" or "Maybe". */
    public function asksWhoIsGoing(): bool
    {
        return $this->isDropIn() && Feature::Attendees->enabled();
    }

    /**
     * Say you are going, or might, to a drop-in event. Answering again
     * changes the answer. No email goes out now, only the usual reminder.
     *
     * @throws DomainException when the user cannot come
     */
    public function rsvp(User $user, bool $maybe = false): Registration
    {
        $reason = match (true) {
            ! $this->isDropIn() => 'This event takes registrations.',
            $user->isSuspended() => 'Your account is suspended. Contact us to have it restored.',
            $this->isCancelled() => 'This event is cancelled.',
            $this->starts_at->isPast() => 'This event has already started.',
            ! $this->detailsVisibleTo($user) => 'This event is for members.',
            default => null,
        };

        if ($reason) {
            throw new DomainException($reason);
        }

        $answer = $maybe ? Maybe::class : Confirmed::class;
        $registration = $this->registrations()->createOrFirst(['user_id' => $user->getKey()], ['state' => $answer]);

        // Someone already checked in stays checked in.
        if (! $registration->state->equals($answer, Attended::class)) {
            $registration->state->transitionTo($answer);
        }

        return $registration;
    }

    /**
     * Fill free seats from the waitlist, first come first served. Suspended
     * members keep their place in line but are passed over. Not before the
     * event is published: nobody is emailed then, so they would never hear.
     */
    public function promoteFromWaitlist(): void
    {
        while (! $this->isCancelled() && $this->published_at?->isPast() && $this->hasSeatAvailable()) {
            $next = $this->waitingInLine()->oldest()->first();

            if ($next === null) {
                return;
            }

            $next->state->transitionTo(Confirmed::class);
            $this->confirmSeat($next, MovedUpFromWaitlist::class);
        }
    }

    /**
     * @return HasMany<Registration, $this>
     */
    private function waitingInLine(): HasMany
    {
        return $this->registrations()->waitingInLine();
    }

    public function startsWithinReminderWindow(): bool
    {
        return $this->starts_at->isFuture() && $this->starts_at->lte(now()->addHours(self::REMINDER_HOURS));
    }

    /**
     * Email someone who just got a seat or a waitlist spot, and start their reminder afresh in
     * case they had the seat before.
     *
     * @param  class-string<RegistrationNotification>  $notification
     */
    protected function confirmSeat(Registration $registration, string $notification): void
    {
        if ($registration->state->equals(Waitlisted::class)) {
            $registration->user->notify(new WaitlistJoined($registration));

            return;
        }

        $registration->update(['reminded_for' => null]);

        $registration->user->notify(new $notification($registration));
    }
}
