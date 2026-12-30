<?php

namespace App\Notifications;

use App\Enums\NotificationTopic;
use App\Models\Comment;
use App\Models\User;
use App\Support\EmailReply;
use App\Support\MailText;
use App\Support\ReplyAddress;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class CommentPosted extends CommunityNotification
{
    public function __construct(public Comment $comment, public bool $isMention = false)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return match (true) {
            $this->isPrivate() => NotificationTopic::Messages,
            $this->isMention => NotificationTopic::Mentions,
            default => NotificationTopic::Conversations,
        };
    }

    protected function title(User $notifiable): string
    {
        if ($this->isPrivate()) {
            return "{$this->authorName()} sent you a message";
        }

        $verb = $this->isMention ? 'mentioned you in' : 'wrote in';

        return "{$this->authorName()} {$verb} {$this->comment->conversation->subject->conversationTitle()}";
    }

    protected function excerpt(User $notifiable): ?string
    {
        // The bell also shows while an admin uses the site as this person.
        if ($this->isPrivate()) {
            return null;
        }

        return Str::limit($this->comment->body, 140) ?: 'Shared a photo';
    }

    protected function url(User $notifiable): string
    {
        return $this->membersUrl($this->comment->url());
    }

    /** Privacy follows the record, and people can stop following while this waits. */
    protected function isStillWanted(User $notifiable): bool
    {
        $conversation = $this->comment->conversation;

        return $conversation->isOpenTo($notifiable)
            && $this->comment->isShownTo($notifiable)
            && ($this->isMention || $conversation->participants()->whereKey($notifiable)->wherePivotNotNull('muted_at')->doesntExist());
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        $photos = $this->comment->getMedia('photos')->count();

        $message->line("**{$this->authorName()}** wrote:");

        if ($this->comment->body !== '') {
            $message->line(MailText::plain($this->comment->body));
        }

        if ($photos) {
            $message->line($photos === 1 ? 'With a photo.' : "With {$photos} photos.");
        }

        $conversation = $this->comment->conversation;

        if (ReplyAddress::isAvailable() && ! $conversation->isLocked()) {
            $message
                ->replyTo(ReplyAddress::for($conversation, $notifiable))
                ->line(EmailReply::MARKER.' '.($this->isPrivate() ? $this->authorName() : 'everyone in the conversation').', or use the button.');
        }

        return $message->action('Read and answer', $this->url($notifiable));
    }

    private function isPrivate(): bool
    {
        return $this->comment->conversation->subject->conversationIsPrivate();
    }

    private function authorName(): string
    {
        return $this->comment->author->name ?? 'A former member';
    }
}
