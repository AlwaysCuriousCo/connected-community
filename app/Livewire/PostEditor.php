<?php

namespace App\Livewire;

use App\Enums\Feature;
use App\Livewire\Concerns\UploadsPhotos;
use App\Models\Post;
use App\Models\PostType;
use App\Models\User;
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

    private const PER_HOUR = 6;

    #[Locked]
    public ?Post $post = null;

    public ?int $type = null;

    public string $title = '';

    public string $body = '';

    /** @var array<int, int> */
    public array $removed = [];

    public function mount(): void
    {
        $this->writer();

        if ($this->post) {
            $this->fill($this->post->only('title', 'body'));
        }

        $this->type = $this->post->post_type_id ?? $this->types->firstWhere('id', request()->integer('type'))->id ?? $this->types->first()?->id;
    }

    /**
     * @return Collection<int, PostType>
     */
    #[Computed]
    public function types(): Collection
    {
        return PostType::query()->orderedByPreference()
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->post?->post_type_id))
            ->get();
    }

    public function save(): void
    {
        $user = $this->writer();
        $kept = $this->post?->getMedia('photos')->whereNotIn('id', $this->removed)->count() ?? 0;

        $this->validate([
            'type' => ['required', Rule::in($this->types->modelKeys())],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:10000'],
            ...$this->photoRules($kept),
        ], $this->photoMessages(), ['body' => 'text']);

        $limit = "post:{$user->getKey()}";

        if (! $this->post && RateLimiter::tooManyAttempts($limit, self::PER_HOUR)) {
            throw ValidationException::withMessages(['title' => 'That is a lot at once. Please wait a while.']);
        }

        $isNew = $this->post === null;
        $post = DB::transaction(function () use ($user, $isNew): Post {
            $post = $this->post ?? (new Post)->author()->associate($user);
            $post->fill(['title' => trim($this->title), 'body' => trim($this->body), 'post_type_id' => $this->type]);

            if (! $isNew && $post->isDirty(['title', 'body'])) {
                $post->edited_at = now();
            }

            $post->save();
            $post->getMedia('photos')->whereIn('id', $this->removed)->each->delete();

            foreach ($this->photoPaths() as $path) {
                $post->addPhoto($path);
            }

            if ($isNew) {
                $post->publishOrHold();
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
        abort_unless($user !== null && Feature::Posts->enabled() && ($this->post ? $this->post->isOpenTo($user) && $this->post->isBy($user) : $user->canTakePart()), 403);

        return $user;
    }
}
