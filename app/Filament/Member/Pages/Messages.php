<?php

namespace App\Filament\Member\Pages;

use App\Enums\Feature;
use App\Filament\Member\Resources\Directory\DirectoryResource;
use App\Livewire\MessageThread;
use App\Models\Comment;
use App\Models\PrivateConversation;
use App\Models\User;
use App\Support\Impersonation;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/**
 * Members writing to each other: everyone they wrote with beside the
 * conversation that is open. "?conversation=" opens one, and "?to=" starts
 * one with a member, or opens the one the two already have.
 */
class Messages extends Page
{
    private const PAGE = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $slug = 'messages';

    protected ?string $subheading = 'Private messages between you and other members. Nobody sees your email address.';

    protected string $view = 'filament.member.messages.index';

    #[Url(history: true)]
    public ?string $conversation = null;

    #[Url(history: true)]
    public ?string $to = null;

    public string $body = '';

    #[Locked]
    public int $shown = self::PAGE;

    /** An admin using the site as someone does not get to read their messages. */
    public static function canAccess(): bool
    {
        return Feature::Messages->enabled() && ! Impersonation::isActive() && (bool) auth()->user()?->hasVerifiedEmail();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = PrivateConversation::unreadMessages(auth()->user())->count();

        return match (true) {
            $count === 0 => null,
            $count > 99 => '99+',
            default => (string) $count,
        };
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Unread messages';
    }

    public function mount(): void
    {
        if ($this->to !== null && $existing = PrivateConversation::between($this->user(), $this->person())) {
            $this->conversation = (string) $existing->getKey();
        }

        if ($this->conversation !== null) {
            $this->to = null;
        }
    }

    /** Access can end while the page is open. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('find')
                ->label('Find a member')
                ->icon(Heroicon::OutlinedMagnifyingGlass)
                ->color('gray')
                ->visible(fn (): bool => DirectoryResource::canAccess())
                ->url(fn (): string => DirectoryResource::getUrl()),
        ];
    }

    public function open(int $id): void
    {
        $this->reset('to', 'body');
        $this->conversation = (string) $id;
        $this->refreshBadge();
    }

    public function close(): void
    {
        $this->reset('to', 'body', 'conversation');
    }

    public function showMore(): void
    {
        $this->shown += self::PAGE;
    }

    /** The first message to someone. */
    public function send(): void
    {
        $person = $this->person();
        $this->validate(['body' => ['required', 'string', 'max:'.Comment::MAX_LENGTH]], [], ['body' => 'message']);

        try {
            $private = PrivateConversation::start($this->user(), $person, $this->body);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['body' => $exception->getMessage()]);
        }

        $this->open($private->getKey());
    }

    public function block(): void
    {
        $other = $this->openConversation()?->otherThan($this->user());
        abort_if($other === null, 404);

        $this->user()->blockedUsers()->syncWithoutDetaching([$other->getKey()]);
    }

    public function unblock(int $id): void
    {
        $this->user()->blockedUsers()->detach($id);
    }

    /** Also what makes the page show a message that was just sent in its list. */
    #[On(MessageThread::CHANGED)]
    public function refreshBadge(): void
    {
        $this->dispatch('refresh-sidebar');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = $this->user();
        $open = $this->openConversation();
        // Before counting: what is open is read.
        $open?->conversation?->markReadBy($user);
        $conversations = PrivateConversation::query()->including($user)->withLatestMessageFor($user)->limit($this->shown + 1)->get();
        $person = $open === null && $this->to !== null ? $this->person() : null;

        return [
            'user' => $user,
            'open' => $open,
            'other' => $open?->otherThan($user),
            'person' => $person,
            'takesMessages' => (bool) $person?->takesMessagesFrom($user),
            'conversations' => $conversations->take($this->shown),
            'hasMore' => $conversations->count() > $this->shown,
            'unread' => PrivateConversation::unreadMessages($user)->groupBy('conversation_id')->selectRaw('conversation_id, count(*) as unread')->pluck('unread', 'conversation_id'),
            'blocked' => $user->blockedUsers()->orderBy('name')->get(),
        ];
    }

    private function openConversation(): ?PrivateConversation
    {
        if ($this->conversation === null) {
            return null;
        }

        $private = PrivateConversation::query()->findOrFail((int) $this->conversation);
        abort_unless($private->conversationOpenTo($this->user()), 404);

        return $private;
    }

    /** The same answer as for someone who does not exist, so nobody finds out who has an account. */
    private function person(): User
    {
        $person = User::query()->findOrFail((int) $this->to);
        abort_unless($person->canBeFoundBy($this->user()) || PrivateConversation::between($this->user(), $person) !== null, 404);

        return $person;
    }

    private function user(): User
    {
        return auth()->user();
    }
}
