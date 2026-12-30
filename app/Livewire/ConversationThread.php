<?php

namespace App\Livewire;

use App\Enums\Feature;
use App\Enums\ReactionKind;
use App\Livewire\Concerns\UploadsPhotos;
use App\Models\Comment;
use App\Models\Concerns\HasReactions;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * The conversation about one record, below it on its page.
 */
class ConversationThread extends Component
{
    use UploadsPhotos;

    private const PAGE = 20;

    #[Locked]
    public Model $subject;

    #[Locked]
    public int $shown = self::PAGE;

    public string $body = '';

    /** @var array<int, int> */
    public array $mentions = [];

    public ?int $editing = null;

    public string $edit = '';

    public ?int $reporting = null;

    public string $report = '';

    /** Links in emails name a comment, which may be further back than the first page. */
    public function mount(): void
    {
        $linked = request()->integer('comment');

        if ($linked && $this->subject->conversation) {
            $this->shown = max($this->shown, $this->subject->conversation->comments()->where('id', '>=', $linked)->count());
        }
    }

    public function post(): void
    {
        $user = $this->reader();
        $this->validate([
            'body' => ['required_without:photos', 'string', 'max:'.Comment::MAX_LENGTH],
            'mentions.*' => ['integer'],
            ...$this->photoRules(),
        ], [
            'body.required_without' => 'Write something first.',
            ...$this->photoMessages(),
        ]);

        try {
            $comment = Conversation::about($this->subject)->post($user, $this->body, $this->mentions, $this->photoPaths());
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['body' => $exception->getMessage()]);
        }

        $this->shown++;
        $this->reset('body', 'mentions', 'photos');
        $this->subject->unsetRelation('conversation');

        if ($comment->isHidden()) {
            session()->flash('conversation', 'Thank you. An organizer reads the first post from everyone new, and then it shows here.');
        }
    }

    public function showEarlier(): void
    {
        $this->shown += self::PAGE;
    }

    public function startEdit(int $id): void
    {
        $this->edit = $this->ownComment($id)->body;
        $this->editing = $id;
    }

    public function saveEdit(): void
    {
        $comment = $this->ownComment((int) $this->editing);
        $this->validate(['edit' => [$comment->hasMedia('photos') ? 'nullable' : 'required', 'string', 'max:'.Comment::MAX_LENGTH]], [], ['edit' => 'comment']);

        $comment->fill(['body' => trim($this->edit)]);

        if ($comment->isDirty()) {
            $comment->forceFill(['edited_at' => now()])->save();
        }

        $this->reset('editing', 'edit');
    }

    public function remove(int $id): void
    {
        $comment = $this->comment($id);
        abort_unless($comment->isBy($this->reader()) || $this->manages(), 403);

        $comment->delete();
    }

    public function hide(int $id): void
    {
        abort_unless($this->manages(), 403);
        $this->comment($id)->hide($this->reader());
    }

    public function approve(int $id): void
    {
        abort_unless($this->manages(), 403);
        $this->comment($id)->approve($this->reader());
    }

    /** Pinned comments also show at the top, for answers everyone needs. */
    public function togglePin(int $id): void
    {
        abort_unless($this->manages(), 403);
        $comment = $this->comment($id);
        $comment->forceFill(['pinned_at' => $comment->pinned_at ? null : now()])->save();
    }

    /** On a question: this comment solved it, or not after all. */
    public function toggleAnswer(int $id): void
    {
        abort_unless($this->subject instanceof Post && $this->subject->canBeSolvedBy($this->reader()), 403);
        $comment = $this->comment($id);

        $this->subject->answer_id === $comment->getKey() ? $this->subject->reopen() : $this->subject->solve($comment);
        $this->dispatch('post-solved');
    }

    public function sendReport(): void
    {
        $this->validate(['report' => ['nullable', 'string', 'max:1000']]);
        $this->comment((int) $this->reporting)->report($this->reader(), $this->report);

        $this->reset('reporting', 'report');
        session()->flash('conversation', 'Thank you. An organizer will look at it.');
    }

    /** To a comment, or to the page's own subject when no comment is given. */
    public function react(string $kind, ?int $commentId = null): void
    {
        $user = $this->reader();
        $target = $commentId === null ? $this->subject : $this->comment($commentId);
        abort_unless($this->hasReactions() && in_array(HasReactions::class, class_uses_recursive($target), true), 403);

        $target->react($user, ReactionKind::from($kind));
    }

    public function toggleFollowing(): void
    {
        $conversation = Conversation::about($this->subject);
        $user = $this->reader();

        $conversation->isFollowedBy($user) ? $conversation->mute($user) : $conversation->follow($user);
    }

    public function toggleLock(): void
    {
        abort_unless($this->manages(), 403);

        $conversation = Conversation::about($this->subject);
        $conversation->forceFill(['locked_at' => $conversation->isLocked() ? null : now()])->save();
        $this->subject->unsetRelation('conversation');
    }

    /**
     * Suggestions while typing @.
     *
     * @return array<int, array{id: int, name: string}>
     */
    #[Renderless]
    public function people(string $search): array
    {
        $user = $this->reader();

        return $this->aboutSubject()->mentionable($user)
            ->whereKeyNot($user)
            ->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
            ->orderBy('name')
            ->limit(6)
            ->get(['id', 'name'])
            ->map(fn (User $person): array => ['id' => $person->id, 'name' => $person->name])
            ->all();
    }

    public function render(): View
    {
        $user = auth()->user();
        $conversation = $this->aboutSubject();
        $isOpen = $user !== null && $conversation->isOpenTo($user);
        $isManager = $isOpen && $this->subject->conversationManagedBy($user);
        $comments = fn () => $conversation->comments()->when($isOpen, fn ($query) => $query->shownTo($user, $isManager), fn ($query) => $query->whereNull('hidden_at'));
        $count = $comments()->count();
        $hasReactions = $this->hasReactions();

        return view('livewire.conversation-thread', [
            'user' => $user,
            'isOpen' => $isOpen,
            'count' => $count,
            'comments' => $isOpen
                ? $comments()->with(['author.media', 'media', 'cases', ...$hasReactions ? ['reactions.user:id,name'] : []])->latest('id')->limit($this->shown)->get()->reverse()
                : collect(),
            'pinned' => $isOpen ? $comments()->with('author')->where(fn ($query) => $query->whereNotNull('pinned_at')->when($this->subject instanceof Post, fn ($query) => $query->orWhere('id', $this->subject->answer_id)))->whereNull('hidden_at')->oldest('id')->get() : collect(),
            'hasReactions' => $hasReactions,
            'canReactToSubject' => $hasReactions && $isOpen && in_array(HasReactions::class, class_uses_recursive($this->subject), true),
            'isPrivate' => $this->subject->conversationIsPrivate(),
            'canWrite' => $isOpen && $this->subject->conversationTakesWritingFrom($user),
            'isLocked' => $conversation->isLocked(),
            'isManager' => $isManager,
            'isFollowing' => $isOpen && $conversation->isFollowedBy($user),
            'canMarkAnswer' => $isOpen && $this->subject instanceof Post && $this->subject->canBeSolvedBy($user),
            'answerId' => $this->subject instanceof Post ? $this->subject->answer_id : null,
        ]);
    }

    /** The stored conversation, or an empty one that is only saved once someone writes. */
    private function aboutSubject(): Conversation
    {
        return ($this->subject->conversation ?? new Conversation)->setRelation('subject', $this->subject);
    }

    /** Asked again on every action: access can end while the page is open. */
    private function reader(): User
    {
        $user = auth()->user();
        abort_unless($user !== null && $this->aboutSubject()->isOpenTo($user), 403);

        return $user;
    }

    /** Not between two people: thanks there are not for others to count. */
    private function hasReactions(): bool
    {
        return Feature::Reactions->enabled() && ! $this->subject->conversationIsPrivate();
    }

    private function manages(): bool
    {
        return $this->subject->conversationManagedBy($this->reader());
    }

    private function comment(int $id): Comment
    {
        return $this->aboutSubject()->comments()->shownTo($this->reader(), $this->manages())->findOrFail($id);
    }

    private function ownComment(int $id): Comment
    {
        $comment = $this->comment($id);
        abort_unless($comment->isBy($this->reader()) && $this->subject->conversationTakesWritingFrom($this->reader()), 403);

        return $comment;
    }
}
