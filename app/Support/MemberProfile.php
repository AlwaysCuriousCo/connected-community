<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\TaxonomySubject;
use App\Filament\Member\Resources\Directory\DirectoryResource;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Post;
use App\Models\Taxonomy;
use App\Models\Term;
use App\Models\User;
use App\States\Registration\Confirmed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * What one member may read about another who is listed in the directory. Each
 * part follows the rules, and the switch, of the page it comes from.
 */
final readonly class MemberProfile
{
    private const RECENT = 5;

    private function __construct(public User $member, private User $viewer) {}

    /** Only for people in the directory: check that first, or use User::profileUrl(). */
    public static function of(User $member, User $viewer): self
    {
        return new self($member, $viewer);
    }

    /**
     * Their terms by taxonomy, each linking to everyone else with it where
     * the directory can be filtered by that taxonomy.
     *
     * @return Collection<int, array{label: string, terms: Collection<int, array{name: string, url: ?string}>}>
     */
    public function termGroups(): Collection
    {
        return Taxonomy::for(TaxonomySubject::Members)
            ->toBase()
            ->map(fn (Taxonomy $taxonomy): array => [
                'label' => $taxonomy->fieldLabel(),
                'terms' => $this->member->termsIn($taxonomy)->toBase()->map(fn (Term $term): array => [
                    'name' => $term->name,
                    'url' => $taxonomy->show_in_filters
                        ? DirectoryResource::getUrl('index', ['filters' => ["taxonomy_{$taxonomy->slug}" => ['values' => [$term->getKey()]]]], panel: 'member')
                        : null,
                ]),
            ])
            ->filter(fn (array $group): bool => $group['terms']->isNotEmpty())
            ->values();
    }

    /**
     * The photos they chose for their profile, then those from their posts.
     *
     * @return array<int, array{url: string, small: string, caption: ?string, link: ?string}>
     */
    public function photos(): array
    {
        $fromPosts = $this->posts()
            ->flatMap(fn (Post $post): Collection => $post->getMedia('photos')->toBase()->map(fn (Media $photo): array => [
                'url' => route('posts.photo', [$post, $photo->id]),
                'small' => route('posts.photo', [$post, $photo->id, 'small' => 1]),
                'caption' => $post->title,
                'link' => $post->url(),
            ]));

        return [...self::ownPhotos($this->member), ...$fromPosts];
    }

    /**
     * @return array<int, array{url: string, small: string, caption: null, link: null}>
     */
    public static function ownPhotos(User $member): array
    {
        return $member->getMedia('photos')->toBase()->map(fn (Media $photo): array => [
            'url' => route('members.photo', [$member, $photo->id]),
            'small' => route('members.photo', [$member, $photo->id, 'small' => 1]),
            'caption' => null,
            'link' => null,
        ])->values()->all();
    }

    /**
     * What they showed, told or asked most recently.
     *
     * @return EloquentCollection<int, Post>
     */
    public function posts(): EloquentCollection
    {
        return once(fn (): EloquentCollection => $this->readablePosts(fn (Builder $query) => $query->whereBelongsTo($this->member, 'author')));
    }

    /**
     * Questions their comment solved.
     *
     * @return EloquentCollection<int, Post>
     */
    public function solved(): EloquentCollection
    {
        return once(fn (): EloquentCollection => $this->readablePosts(fn (Builder $query) => $query
            ->where('user_id', '!=', $this->member->getKey())
            ->whereIn('answer_id', Comment::query()->where('user_id', $this->member->getKey())->whereNull('hidden_at')->select('id'))));
    }

    /**
     * Where the viewer could meet them next.
     *
     * @return EloquentCollection<int, Event>
     */
    public function events(): EloquentCollection
    {
        // The same rule as Attendees::shownTo(), for several events at once.
        if (! Feature::Attendees->enabled() || ! $this->viewer->isMember()) {
            return new EloquentCollection;
        }

        return once(fn (): EloquentCollection => Event::query()
            ->published()->upcoming()->withDetailsVisibleTo($this->viewer)
            ->whereNull('cancelled_at')
            ->whereHas('registrations', fn (Builder $query) => $query->whereBelongsTo($this->member)->whereState('state', Confirmed::class))
            ->limit(self::RECENT)
            ->get());
    }

    /**
     * Hidden posts stay out for everyone: a profile is not where they are reviewed.
     *
     * @param  callable(Builder<Post>): mixed  $which
     * @return EloquentCollection<int, Post>
     */
    private function readablePosts(callable $which): EloquentCollection
    {
        if (! Feature::Posts->enabled() || ! $this->viewer->canTakePart()) {
            return new EloquentCollection;
        }

        return Post::query()->shownTo($this->viewer)
            ->ordinary()
            ->whereNull('hidden_at')
            ->tap($which)
            ->with(['type', 'media'])
            ->latest('id')
            ->limit(self::RECENT)
            ->get();
    }
}
