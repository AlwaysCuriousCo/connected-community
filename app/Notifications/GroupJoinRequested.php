<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Models\Group;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * To the leaders of a private group.
 */
class GroupJoinRequested extends CommunityNotification
{
    public function __construct(public Group $group, public User $person)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::Groups;
    }

    /** Another leader may have answered already. */
    protected function isStillWanted(User $notifiable): bool
    {
        return Feature::Groups->enabled() && $this->group->isLedBy($notifiable) && $this->group->requests()->whereKey($this->person)->exists();
    }

    protected function title(User $notifiable): string
    {
        return "{$this->person->name} asks to join {$this->group->name}";
    }

    protected function url(User $notifiable): string
    {
        return $this->membersUrl(route('groups.show', $this->group));
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        return $message
            ->line(MailText::plain("{$this->person->name} would like to join {$this->group->name}. They can read what is there once you let them in."))
            ->action('Answer', $this->url($notifiable));
    }
}
