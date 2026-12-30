<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Filament\Community\Resources\Members\MemberResource;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To one greeter, about one new member. It waits an hour, so it can say
 * what they filled in about themselves.
 */
class MemberToWelcome extends CommunityNotification
{
    public function __construct(public User $member)
    {
        parent::__construct();
        $this->delay(now()->addHour());
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::MembersToWelcome;
    }

    protected function isStillWanted(User $notifiable): bool
    {
        return Feature::Welcome->enabled() && ! $this->member->isSuspended();
    }

    protected function title(User $notifiable): string
    {
        return "{$this->member->name} just joined";
    }

    protected function excerpt(User $notifiable): ?string
    {
        return 'It is your turn to say hello.';
    }

    protected function url(User $notifiable): string
    {
        return match (true) {
            $this->member->takesMessagesFrom($notifiable) => $this->membersUrl(route('messages.create', $this->member)),
            $notifiable->managesCommunity() => MemberResource::getUrl(panel: 'community'),
            default => route('filament.member.pages.dashboard'),
        };
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        $message->line(MailText::plain("{$this->member->name} just joined, and it is your turn to say hello. People who hear from someone in their first week are much more likely to come to an event."));

        if ($this->member->terms->isNotEmpty()) {
            $message->line(MailText::plain('They listed: '.$this->member->terms->pluck('name')->join(', ', ' and ').'.'));
        }

        return $this->member->takesMessagesFrom($notifiable)
            ? $message->line('Two lines are enough: who you are, and which event you would start with.')->action('Say hello', $this->url($notifiable))
            : $message->line('Look out for them at the next event, and introduce them to someone.')->action('Open the site', $this->url($notifiable));
    }
}
