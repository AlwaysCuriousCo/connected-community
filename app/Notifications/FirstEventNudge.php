<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Filament\Member\Pages\Welcome as WelcomePage;
use App\Models\Event;
use App\Models\User;
use App\Support\EventTimes;
use App\Support\MailText;
use App\Support\Welcome;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Once, to somebody who joined a week ago and has not done anything yet.
 */
class FirstEventNudge extends CommunityNotification
{
    public function topic(): NotificationTopic
    {
        return NotificationTopic::OrganizerMessages;
    }

    protected function isStillWanted(User $notifiable): bool
    {
        return Feature::Welcome->enabled() && ! $notifiable->registrations()->exists() && Event::query()->suggestedToNewcomers($notifiable)->exists();
    }

    protected function title(User $notifiable): string
    {
        return 'A good first evening at '.config('app.name');
    }

    protected function excerpt(User $notifiable): ?string
    {
        return 'You joined a week ago. Come and meet people.';
    }

    protected function url(User $notifiable): string
    {
        return Welcome::isDue($notifiable) ? $this->membersUrl(WelcomePage::getUrl(panel: 'member')) : route('events.index');
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        $message->line('You joined a week ago, and we would like to meet you. Nobody expects you to know anything or anyone yet.');

        foreach (Event::query()->suggestedToNewcomers($notifiable)->get() as $event) {
            $message->line(MailText::html('<a href="'.e(route('events.show', $event)).'">'.e($event->title).'</a><br>'.e(EventTimes::for($event, $notifiable)->short())));
        }

        return $message->action('Pick a first step', $this->url($notifiable));
    }
}
