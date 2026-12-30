<?php

namespace App\Notifications;

use App\Enums\NotificationTopic;
use App\Filament\Community\Resources\Events\EventResource;
use App\Models\HelpSlot;
use App\Models\User;
use App\Support\EventTimes;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To the organizers of an event, when somebody they counted on cannot come.
 */
class HelperWithdrew extends CommunityNotification
{
    public function __construct(public HelpSlot $slot, public User $helper)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::Helpers;
    }

    /** Not when they changed their mind again, or somebody else took it already. */
    protected function isStillWanted(User $notifiable): bool
    {
        return $this->slot->event->isExpected()
            && ! $this->slot->isFull()
            && $this->slot->offers->doesntContain('user_id', $this->helper->getKey())
            && $notifiable->managesLocation($this->slot->event->location_id);
    }

    protected function title(User $notifiable): string
    {
        return "{$this->helper->name} can't help at {$this->slot->event->title}";
    }

    protected function excerpt(User $notifiable): ?string
    {
        return "Open again: {$this->slot->title}";
    }

    protected function url(User $notifiable): string
    {
        return EventResource::getUrl('edit', ['record' => $this->slot->event], panel: 'community');
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        return $message
            ->line(MailText::plain("They were going to do this: {$this->slot->title}. It is open again on the event page."))
            ->line('**When:** '.EventTimes::for($this->slot->event, $notifiable)->short())
            ->action('See who is helping', $this->url($notifiable));
    }
}
