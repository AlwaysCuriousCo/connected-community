<?php

namespace App\Support;

use App\Enums\Feature;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Attended;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Who is coming to an event, as other members may see it: people listed in
 * the directory by name, everyone else only as a number.
 */
final readonly class Attendees
{
    private const NAMED = 12;

    /**
     * @param  Collection<int, User>  $people
     */
    private function __construct(public Collection $people, public int $going, public int $maybe) {}

    public static function shownTo(?User $viewer, Event $event): bool
    {
        return Feature::Attendees->enabled() && $viewer !== null && $viewer->isMember() && $event->detailsVisibleTo($viewer);
    }

    public static function of(Event $event): self
    {
        $in = fn (array $states): Builder => Registration::query()
            ->whereBelongsTo($event)
            ->whereState('state', $states)
            ->whereHas('user', fn (Builder $query) => $query->whereNull('suspended_at'));

        return new self(
            User::query()->inDirectory()
                ->whereHas('registrations', fn (Builder $query) => $query->whereBelongsTo($event)->whereState('state', [Confirmed::class, Attended::class]))
                ->with('media')
                ->orderBy('name')
                ->limit(self::NAMED)
                ->get(['users.id', 'users.name']),
            $in([Confirmed::class, Attended::class])->count(),
            $in([Maybe::class])->count(),
        );
    }

    /** "and 6 others", or null when everyone is named. */
    public function others(): ?string
    {
        $others = $this->going - $this->people->count();

        return match (true) {
            $others < 1 => null,
            $this->people->isEmpty() => "{$others} ".Str::plural('person', $others),
            default => "and {$others} ".Str::plural('other', $others),
        };
    }
}
