<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "You have an account": lets a new user choose their own password. Sent
 * immediately rather than queued, so staff see at once when it fails.
 */
class UserInvitation extends Notification
{
    public function __construct(public string $url, public int $expiresInDays) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $community = config('app.name');

        return (new MailMessage)
            ->subject("Your {$community} account is ready")
            ->greeting("Hi {$notifiable->name},")
            ->line("An account has been set up for you at {$community}. Choose a password to sign in, see your events and edit your profile.")
            ->action('Choose your password', $this->url)
            ->line("This link works for {$this->expiresInDays} days. After that, ask us to send a new one.")
            ->line('If you were not expecting this, you can ignore this email.');
    }
}
