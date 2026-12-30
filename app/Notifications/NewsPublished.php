<?php

namespace App\Notifications;

use App\Enums\NotificationTopic;
use App\Models\Announcement;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class NewsPublished extends CommunityNotification
{
    public function __construct(public Announcement $announcement)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return $this->announcement->topic();
    }

    protected function title(User $notifiable): string
    {
        return $this->announcement->title;
    }

    protected function excerpt(User $notifiable): ?string
    {
        return $this->announcement->summary;
    }

    protected function url(User $notifiable): string
    {
        $url = route('news.show', $this->announcement);

        return $this->announcement->is_public ? $url : $this->membersUrl($url);
    }

    protected function isStillWanted(User $notifiable): bool
    {
        // Taken back before it went out. Let it be sent when it is published again.
        if (! $this->announcement->published_at?->isPast()) {
            Announcement::query()->whereKey($this->announcement->getKey())->update(['emailed_at' => null]);

            return false;
        }

        return Announcement::published()->visibleTo($notifiable)->whereKey($this->announcement->getKey())->exists();
    }

    /** The whole item, so nobody has to leave their inbox to read it. */
    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        return $message
            ->line(MailText::html($this->announcement->body ?: e($this->announcement->summary)))
            ->action('Read it on the site', $this->url($notifiable));
    }
}
