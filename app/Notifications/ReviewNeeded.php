<?php

namespace App\Notifications;

use App\Enums\CaseReason;
use App\Enums\NotificationTopic;
use App\Filament\Community\Resources\Moderation\ModerationResource;
use App\Models\ModerationCase;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Something is waiting in a review queue that was empty before.
 */
class ReviewNeeded extends CommunityNotification
{
    public function __construct(public ModerationCase $case)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::Reviews;
    }

    protected function title(User $notifiable): string
    {
        $author = $this->case->subject->author->name ?? 'a former member';

        return $this->case->reason === CaseReason::FirstPost
            ? "First post from {$author} is waiting for you"
            : "Something {$author} wrote was reported";
    }

    protected function excerpt(User $notifiable): ?string
    {
        return Str::limit($this->case->excerpt, 140);
    }

    protected function url(User $notifiable): string
    {
        return ModerationResource::getUrl(panel: 'community');
    }

    protected function isStillWanted(User $notifiable): bool
    {
        return $this->case->resolved_at === null && $notifiable->managesCommunity();
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        $message->line($this->case->reason === CaseReason::FirstPost
            ? 'Nobody else can see it until you approve it. After that, this person can post right away.'
            : 'It is still shown until you decide.');

        if ($this->case->note) {
            $message->line('**Why it was reported:** '.MailText::plain($this->case->note));
        }

        return $message
            ->line(MailText::plain($this->case->excerpt))
            ->line('You get no more of these emails until you have cleared the list.')
            ->action('Review it', $this->url($notifiable));
    }
}
