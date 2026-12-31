<?php

namespace App\Livewire;

use App\Enums\Feature;
use App\Enums\TaxonomySubject;
use App\Filament\Forms\PollFields;
use App\Livewire\Concerns\UploadsPhotos;
use App\Models\Post;
use App\Models\PostType;
use App\Models\Taxonomy;
use App\Models\User;
use App\Support\SiteSearch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Writing a post, or changing one's own.
 */
class PostEditor extends Component
{
    use UploadsPhotos;

    public const MAX_SKILLS = 3;

    private const PER_HOUR = 6;

    /** How long something can be on the exchange board. */
    public const DAYS = [14 => '2 weeks', Post::DAYS_UP => '1 month', 90 => '3 months'];

    #[Locked]
    public ?Post $post = null;

    /** For the exchange board. Its kinds and the other ones do not mix. */
    #[Locked]
    public bool $isExchange = false;

    public int $days = Post::DAYS_UP;

    public ?int $type = null;

    public string $title = '';

    public string $body = '';

    public bool $public = false;

    public string $pollQuestion = '';

    public string $pollAnswers = '';

    public bool $pollMultiple = false;

    public bool $pollAnonymous = false;

    /** @var array<int, int> */
    public array $removed = [];

    /** What a question is about: ids of terms members describe themselves with. */
    public array $skills = [];

    public ?int $skill = null;

    public function mount(): void
    {
        $this->isExchange = $this->post->type->is_exchange ?? $this->isExchange;
        $this->writer();

        if ($this->post) {
            $this->fill([...$this->post->only('title', 'body'), 'public' => $this->post->is_public, 'skills' => $this->post->terms->modelKeys()]);
        }

        if ($poll = $this->post?->poll) {
            $this->fill(['pollQuestion' => $poll->question, 'pollAnswers' => $poll->answers->pluck('label')->implode("\n"), 'pollMultiple' => $poll->is_multiple, 'pollAnonymous' => $poll->is_anonymous]);
        }

        $this->type = $this->post->post_type_id ?? $this->types->firstWhere('id', request()->integer('type'))->id ?? $this->types->first()?->id;
    }

    /**
     * @return Collection<int, PostType>
     */
    #[Computed]
    public function types(): Collection
    {
        return PostType::query()->where('is_exchange', $this->isExchange)->orderedByPreference()
            ->where(fn ($query) => $query->where(['is_active' => true, 'is_greeting' => false])->orWhere('id', $this->post?->post_type_id))
            ->get();
    }

    /**
     * Grouped by taxonomy. Empty when this is not a question or nobody would be asked.
     *
     * @return Collection<int, Taxonomy>
     */
    #[Computed]
    public function taxonomies(): Collection
    {
        if (! Feature::AskWhoKnows->enabled() || ! $this->types->firstWhere('id', $this->type)?->is_question) {
            return collect();
        }

        return Taxonomy::for(TaxonomySubject::Members)->load('terms')->filter(fn (Taxonomy $taxonomy): bool => $taxonomy->terms->isNotEmpty());
    }

    /**
     * Maybe somebody asked this before.
     *
     * @return Collection<int, Post>
     */
    #[Computed]
    public function similar(): Collection
    {
        return $this->post === null && $this->types->firstWhere('id', $this->type)?->is_question
            ? SiteSearch::similarQuestions($this->writer(), $this->title)
            : collect();
    }

    public function updatedSkill(?int $id): void
    {
        if ($id && count($this->skills) < self::MAX_SKILLS) {
            $this->skills = array_values(array_unique([...$this->skills, $id]));
        }

        $this->skill = null;
    }

    public function dropSkill(int $id): void
    {
        $this->skills = array_values(array_diff($this->skills, [$id]));
    }

    public function save(): void
    {
        $user = $this->writer();
        $kept = $this->post?->getMedia('photos')->whereNotIn('id', $this->removed)->count() ?? 0;

        $this->validate([
            'type' => ['required', Rule::in($this->types->modelKeys())],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:10000'],
            'days' => ['required', Rule::in(array_keys(self::DAYS))],
            'pollQuestion' => ['nullable', 'string', 'max:200'],
            'pollAnswers' => ['exclude_if:pollQuestion,', PollFields::enoughAnswers()()],
            ...$this->photoRules($kept),
        ], $this->photoMessages(), ['body' => 'text']);

        $limit = "post:{$user->getKey()}";

        if (! $this->post && RateLimiter::tooManyAttempts($limit, self::PER_HOUR)) {
            throw ValidationException::withMessages(['title' => 'That is a lot at once. Please wait a while.']);
        }

        $isNew = $this->post === null;
        $post = DB::transaction(function () use ($user, $isNew): Post {
            // Read again, because an organizer can hide or show it while someone edits.
            $post = $isNew ? (new Post)->author()->associate($user) : Post::query()->lockForUpdate()->findOrFail($this->post->getKey());
            $post->fill(['title' => trim($this->title), 'body' => trim($this->body), 'post_type_id' => $this->type]);

            if ($isNew && $this->isExchange) {
                $post->expires_at = now()->addDays($this->days);
            }

            if (Feature::LivingHome->enabled() && ! $this->isExchange) {
                $post->is_public = $this->public;
            }

            if (! $isNew && $post->isDirty(['title', 'body'])) {
                $post->edited_at = now();
            }

            $post->unsetRelation('type')->save();
            $post->getMedia('photos')->whereIn('id', $this->removed)->each->delete();

            foreach ($this->photoPaths() as $path) {
                $post->addPhoto($path);
            }

            if (Feature::Polls->enabled() && ! $this->isExchange) {
                $post->setPoll($this->pollQuestion, $this->pollAnswers, $this->pollMultiple, $this->pollAnonymous);
            }

            if (! $post->type->is_question) {
                $post->terms()->detach();
            } elseif ($this->taxonomies->isNotEmpty()) {
                $post->terms()->sync($this->taxonomies->pluck('terms')->collapse()->whereIn('id', $this->skills)->take(self::MAX_SKILLS)->pluck('id')->all());
            }

            $post->unsetRelation('terms');

            if ($isNew) {
                $post->publishOrHold();
            } elseif ($post->type->is_question && ! $post->isHidden() && ! $post->asked_at) {
                // It was something else before.
                $post->announce();
            } elseif ($post->invites()->doesntExist()) {
                $post->askWhoKnows();
            }

            return $post;
        });

        if ($isNew) {
            RateLimiter::hit($limit, 3600);
        }

        $this->redirect($post->url(), navigate: true);
    }

    public function render(): View
    {
        return view('livewire.post-editor');
    }

    /** Asked again when saving: access can end while the page is open. */
    private function writer(): User
    {
        $user = auth()->user();
        abort_unless($user !== null && ($this->isExchange ? Feature::Exchange : Feature::Posts)->enabled() && $user->canTakePart(), 403);
        // Not found, so nobody learns that a hidden post exists.
        abort_unless($this->post === null || ($this->post->isOpenTo($user) && $this->post->isBy($user)), 404);

        return $user;
    }
}
