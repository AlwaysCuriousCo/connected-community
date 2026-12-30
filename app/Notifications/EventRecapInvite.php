<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Filament\Member\Resources\Library\SharedFileResource;
use App\Models\Event;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class EventRecapInvite extends CommunityNotification
{
    public function __construct(public Event $event)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::EventRecaps;
    }

    protected function isStillWanted(User $notifiable): bool
    {
        return Feature::EventRecaps->enabled() && $this->event->published_at?->isPast() && ! $this->event->isCancelled();
    }

    protected function title(User $notifiable): string
    {
        return "How was {$this->event->title}?";
    }

    protected function excerpt(User $notifiable): ?string
    {
        return 'Share a photo or one thing you learned.';
    }

    protected function url(User $notifiable): string
    {
        if (Feature::Conversations->enabled()) {
            return $this->membersUrl(route('events.show', $this->event).'#conversation');
        }

        return SharedFileResource::getUrl('create', ['event' => $this->event->getKey()], panel: 'member');
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        return $message
            ->line("Thanks for coming to **{$this->event->title}**.")
            ->line('Did you take a photo, or learn one thing worth passing on? Add it to the event page, for everyone who was there and everyone who missed it.')
            ->action('Share a photo or a tip', $this->url($notifiable));
    }
}
