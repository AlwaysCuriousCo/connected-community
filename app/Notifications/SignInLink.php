<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\SignIn;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Queued, so the page answers equally fast when there is no such account. */
class SignInLink extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $url) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your sign-in link for '.config('app.name'))
            ->greeting("Hi {$notifiable->name},")
            ->line('Press the button to sign in. No password needed.')
            ->action('Sign in', $this->url)
            ->line('The link works once, for '.SignIn::LINK_MINUTES.' minutes. If you did not ask for it, you can ignore this email.');
    }
}
