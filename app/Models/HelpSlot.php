<?php

namespace App\Models;

use App\Enums\Feature;
use App\Notifications\HelperNotice;
use App\Notifications\HelperWithdrew;
use Database\Factories\HelpSlotFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A job at an event that members can take on, such as "Bring a jig".
 */
#[Fillable(['title', 'note', 'needed', 'sort_order'])]
class HelpSlot extends Model
{
    /** @use HasFactory<HelpSlotFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'needed' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Who does it. Suspended people do not count.
     *
     * @return HasMany<HelpOffer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(HelpOffer::class)->standing()->orderBy('id');
    }

    /**
     * Still looking for somebody.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('needed', '>', HelpOffer::query()->standing()->selectRaw('count(*)')->whereColumn('help_slot_id', 'help_slots.id'));
    }

    /**
     * Open jobs at events in the next two months that this person could take on, the soonest first.
     *
     * @return Builder<self>
     */
    public static function openFor(User $user): Builder
    {
        return static::query()->open()
            ->select('help_slots.*')
            ->join('events', 'events.id', '=', 'help_slots.event_id')
            // Only members, or those with a seat, are asked to help.
            ->unless(Feature::HelpWanted->enabled() && $user->canTakePart(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->whereHas('event', fn (Builder $query) => $query->published()
                ->whereNull('cancelled_at')
                ->whereBetween('starts_at', [now(), now()->addMonths(2)]))
            ->whereDoesntHave('offers', fn (Builder $query) => $query->whereBelongsTo($user))
            ->with('event')
            ->orderBy('events.starts_at')->orderBy('help_slots.sort_order')->orderBy('help_slots.id');
    }

    public function url(): string
    {
        return route('events.show', $this->event).'#help';
    }

    public function isFull(): bool
    {
        return $this->offers->count() >= $this->needed;
    }

    /**
     * Take the job, or give it to somebody. Who may is up to the caller.
     *
     * @throws DomainException when it is taken already
     */
    public function assign(User $user): void
    {
        $isNew = DB::transaction(function () use ($user): bool {
            // One at a time, so two people cannot both get the last place.
            $slot = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if ($slot->offers()->whereBelongsTo($user)->exists()) {
                return false;
            }

            if ($slot->isFull()) {
                throw new DomainException('Somebody was just before you. Thank you all the same.');
            }

            $slot->offers()->create(['user_id' => $user->getKey()]);

            return true;
        });

        $this->unsetRelation('offers');

        if ($isNew && $this->event->isExpected()) {
            $user->notify(new HelperNotice($this->event, HelperNotice::CONFIRMED));
        }
    }

    /** The organizers hear when somebody backs out, and not when they arrange it themselves. */
    public function release(User $user, bool $tellOrganizers = false): void
    {
        $wasTheirs = $this->offers()->whereBelongsTo($user)->delete() > 0;
        $this->unsetRelation('offers');

        if ($wasTheirs && $tellOrganizers && $this->event->isExpected()) {
            $this->event->organizers()->each(fn (User $organizer) => $organizer->notify(new HelperWithdrew($this, $user)));
        }
    }
}
