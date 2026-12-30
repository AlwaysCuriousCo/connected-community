<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * Somebody answered by email and nobody will see it. Goes to the address on
 * the account, whoever sent the reply.
 */
class ReplyNotPosted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $reason) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(User $notifiable): bool
    {
        return ! $notifiable->isSuspended();
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your reply was not posted')
            ->greeting("Hi {$notifiable->name},")
            ->line('We received a reply to one of our emails, but could not add it to the conversation.')
            ->line($this->reason)
            ->line('You can always answer on the site, with the button in the email you replied to.')
            ->withSymfonyMessage(fn (Email $email) => $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-replied'));
    }
}
