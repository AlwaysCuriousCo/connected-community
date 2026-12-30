<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class PresenterSlidesRequest extends EventRecapInvite
{
    protected function title(User $notifiable): string
    {
        return "Thank you for {$this->event->title}";
    }

    protected function excerpt(User $notifiable): ?string
    {
        return 'Could you share your slides or notes?';
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        return $message
            ->line("Thank you for leading **{$this->event->title}**.")
            ->line('Could you share your slides, notes or drawings? They go on the event page, so people can look things up later.')
            ->action('Share your slides', $this->url($notifiable));
    }
}
