<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Models\Group;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To somebody who was let into a group, or added to it.
 */
class GroupJoined extends CommunityNotification
{
    public function __construct(public Group $group)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::Groups;
    }

    protected function isStillWanted(User $notifiable): bool
    {
        return Feature::Groups->enabled() && $this->group->hasMember($notifiable);
    }

    protected function title(User $notifiable): string
    {
        return "You are in {$this->group->name}";
    }

    protected function url(User $notifiable): string
    {
        return $this->membersUrl(route('groups.show', $this->group));
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        if ($this->group->description) {
            $message->line(MailText::plain($this->group->description));
        }

        return $message
            ->line('You hear about it when somebody writes there. You can stop that, or leave, on its page.')
            ->action('Open the group', $this->url($notifiable));
    }
}
