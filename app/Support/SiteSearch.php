<?php

namespace App\Support;

use App\Enums\Feature;
use App\Models\Announcement;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Group;
use App\Models\LibraryItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\PrivateConversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Everything on the site that has these words in it, as far as this person
 * may see it. Private messages are never searched. To add a section, add a
 * method that returns rows, through the same scopes its own page uses, and
 * name it in sections().
 */
final readonly class SiteSearch
{
    public const PER_SECTION = 6;

    private const MAX_WORDS = 6;

    /** Words that say nothing about what a question is about. */
    private const FILLER = ['about', 'advice', 'anybody', 'anyone', 'best', 'could', 'does', 'from', 'have', 'help', 'know', 'make', 'need', 'please', 'question', 'should', 'some', 'somebody', 'someone', 'that', 'their', 'there', 'this', 'want', 'what', 'when', 'where', 'which', 'will', 'with', 'would', 'your'];

    /** @var array<int, string> */
    private array $words;

    public function __construct(private ?User $user, string $text)
    {
        $this->words = array_slice(self::wordsIn($text), 0, self::MAX_WORDS);
    }

    public function isEmpty(): bool
    {
        return $this->words === [];
    }

    /**
     * Only the sections with something in them. One row more than PER_SECTION means there is more.
     *
     * @return array<string, Collection<int, array{title: string, url: string, detail: string}>>
     */
    public function sections(): array
    {
        if ($this->isEmpty()) {
            return [];
        }

        return array_filter([
            'Events' => $this->events(),
            'Posts and questions' => $this->posts(),
            'Exchange board' => $this->exchange(),
            'Conversations' => $this->comments(),
            'News' => $this->news(),
            'Resources' => $this->resources(),
            'Groups' => $this->groups(),
            'People' => $this->people(),
            'Pages' => $this->pages(),
        ], fn (Collection $rows): bool => $rows->isNotEmpty());
    }

    /**
     * Questions that look like the one somebody is writing, answered ones first.
     *
     * @return Collection<int, Post>
     */
    public static function similarQuestions(User $user, string $title, ?Post $except = null): Collection
    {
        $words = array_filter(self::wordsIn($title), fn (string $word): bool => mb_strlen($word) >= 4 && ! in_array($word, self::FILLER, true));
        $score = fn (Post $post): int => count(array_filter($words, fn (string $word): bool => str_contains(mb_strtolower($post->title), $word)));

        if ($words === [] || ! Feature::Search->enabled()) {
            return collect();
        }

        return Post::query()->shownTo($user)
            ->whereNull('hidden_at')
            ->whereKeyNot($except?->getKey())
            ->whereRelation('type', 'is_question', true)
            ->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->orWhereLike('title', "%{$word}%");
                }
            })
            ->latest('id')
            ->limit(50)
            ->get()
            // One word in common is not much when there are several.
            ->filter(fn (Post $post): bool => $score($post) >= min(2, count($words)))
            ->sortByDesc(fn (Post $post): array => [$score($post), $post->solved_at !== null, $post->id])
            ->take(3)
            ->values()
            ->toBase();
    }

    /** Everyone sees the title of a members-only event, but not what it says. */
    private function events(): Collection
    {
        $open = Event::query()->withDetailsVisibleTo($this->user)->select('id');

        return $this->rows(
            Event::query()->published()->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $this->matching($query, ['title']))
                ->orWhere(fn (Builder $query) => $this->matching($query, ['title', 'summary', 'body'])->whereIn('id', $open)))
                ->orderByDesc('starts_at'),
            fn (Event $event): array => [
                $event->title,
                route('events.show', $event),
                EventTimes::for($event, $this->user)->short().($event->isCancelled() ? ', cancelled' : ''),
            ],
        );
    }

    private function posts(): Collection
    {
        $query = $this->takesPart() && Feature::Posts->enabled()
            ? Post::query()->shownTo($this->user, $this->user->managesCommunity())->ordinary()
            : Post::query()->openToEveryone();

        return $this->rows($this->matching($query, ['title', 'body'])->with('type')->latest('id'), fn (Post $post): array => [
            $post->title,
            $post->url(),
            $post->type->name.($post->solved_at ? ', solved' : '').'. '.$this->excerpt($post->body),
        ]);
    }

    private function exchange(): Collection
    {
        if (! $this->takesPart() || ! Feature::Exchange->enabled()) {
            return collect();
        }

        return $this->rows($this->matching(Post::query()->shownTo($this->user)->available(), ['title', 'body'])->with('type')->latest('id'), fn (Post $post): array => [
            $post->title, $post->url(), "{$post->type->name}. {$this->excerpt($post->body)}",
        ]);
    }

    private function comments(): Collection
    {
        if (! $this->user || ! Feature::Conversations->enabled()) {
            return collect();
        }

        $newestOfEach = $this->matching(Comment::query()->shownTo($this->user), ['body'])
            ->whereRelation('conversation', 'subject_type', '!=', (new PrivateConversation)->getMorphClass())
            ->groupBy('conversation_id')
            ->selectRaw('max(id)');

        return Comment::query()->whereIn('id', $newestOfEach)
            ->with(['conversation.subject', 'author'])
            // Some may be closed to this person, so look on until there are enough, within reason.
            ->lazyByIdDesc(50)
            ->take(500)
            ->filter(fn (Comment $comment): bool => $comment->conversation->isOpenTo($this->user))
            ->take(self::PER_SECTION + 1)
            ->map(fn (Comment $comment): array => $this->row(
                $comment->conversation->subject->conversationTitle(),
                $comment->url(),
                ($comment->author->name ?? 'A former member').': '.$this->excerpt($comment->body),
            ))
            ->values()
            ->collect();
    }

    private function news(): Collection
    {
        return $this->rows(
            $this->matching(Announcement::query()->published()->visibleTo($this->user), ['title', 'summary', 'body'])->latest('published_at'),
            fn (Announcement $news): array => [$news->title, route('news.show', $news), $this->excerpt("{$news->summary} {$news->body}")],
        );
    }

    private function resources(): Collection
    {
        return $this->rows(
            $this->matching(LibraryItem::query()->visibleTo($this->user), ['title', 'description'])->latest('approved_at'),
            fn (LibraryItem $item): array => [$item->title, $item->openUrl(), $this->excerpt($item->description)],
        );
    }

    private function groups(): Collection
    {
        if (! $this->takesPart() || ! Feature::Groups->enabled()) {
            return collect();
        }

        return $this->rows(
            $this->matching(Group::query(), ['name', 'description'])->orderBy('name'),
            fn (Group $group): array => [$group->name, route('groups.show', $group), $this->excerpt($group->description)],
        );
    }

    /** By name or by what they listed, such as a skill. */
    private function people(): Collection
    {
        if (! $this->user?->canSeeDirectory()) {
            return collect();
        }

        $query = User::query()->inDirectory();

        foreach ($this->words as $word) {
            $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$word}%")
                ->orWhereLike('location', "%{$word}%")
                ->orWhereHas('terms', fn (Builder $query) => $query->whereLike('terms.name', "%{$word}%")));
        }

        return $this->rows($query->with('terms')->orderBy('name'), fn (User $person): array => [
            $person->name,
            $person->profileUrl($this->user),
            implode(', ', array_filter([$person->location, ...$person->terms->pluck('name')->take(5)])),
        ]);
    }

    private function pages(): Collection
    {
        return $this->rows(
            $this->matching(Page::query()->published()->where('noindex', false), ['title', 'excerpt', 'meta_description'])->orderBy('title'),
            fn (Page $page): array => [$page->title, route('pages.show', $page), $this->excerpt($page->excerpt ?? $page->meta_description)],
        );
    }

    private function takesPart(): bool
    {
        return (bool) $this->user?->canTakePart();
    }

    /**
     * Every word is somewhere in these columns.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string>  $columns
     * @return Builder<TModel>
     */
    private function matching(Builder $query, array $columns): Builder
    {
        foreach ($this->words as $word) {
            $query->where(function (Builder $query) use ($columns, $word): void {
                foreach ($columns as $column) {
                    $query->orWhereLike($column, "%{$word}%");
                }
            });
        }

        return $query;
    }

    /**
     * @param  callable(Model): array{string, string, string}  $describe
     * @return Collection<int, array{title: string, url: string, detail: string}>
     */
    private function rows(Builder $query, callable $describe): Collection
    {
        return $query->limit(self::PER_SECTION + 1)->get()->map(fn (Model $model): array => $this->row(...$describe($model)))->toBase();
    }

    /**
     * @return array{title: string, url: string, detail: string}
     */
    private function row(string $title, string $url, string $detail): array
    {
        return ['title' => $title, 'url' => $url, 'detail' => trim($detail)];
    }

    /** The part around the first word that is in it. */
    private function excerpt(?string $text): string
    {
        // A space for each tag, so the words on both sides stay apart.
        $text = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $text))));

        foreach ($this->words as $word) {
            if ($excerpt = Str::excerpt($text, $word, ['radius' => 70])) {
                return $excerpt;
            }
        }

        return Str::limit($text, 140);
    }

    /**
     * @return array<int, string>
     */
    private static function wordsIn(string $text): array
    {
        // No signs that mean something in a search, such as %.
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\'’-]*/u', mb_strtolower(mb_substr($text, 0, 200)), $matches);

        return array_values(array_unique(array_filter($matches[0], fn (string $word): bool => mb_strlen($word) >= 2)));
    }
}
