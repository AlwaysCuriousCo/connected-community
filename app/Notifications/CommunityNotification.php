<?php

namespace App\Notifications;

use App\Enums\NotificationTopic;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

/**
 * The one path for telling people what happens in the community. It always
 * rings the bell. It emails those who chose email for the topic, with a way
 * to stop, and shows on the phones where people switched that on.
 */
abstract class CommunityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    /** Mail services have bad moments, and nothing sends these again later. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    /** Subclasses with their own constructor call this one. */
    public function __construct()
    {
        $this->afterCommit();
    }

    abstract public function topic(): NotificationTopic;

    /** One line: the email's subject and the bell's text. */
    abstract protected function title(User $notifiable): string;

    /** Where the bell and the email's button lead. */
    abstract protected function url(User $notifiable): string;

    /** For pages only members can open: signs them in first when they need to. */
    protected function membersUrl(string $url): string
    {
        return route('sign-in', ['next' => Str::after($url, url(''))]);
    }

    /** Add the content to an email that already has its subject and greeting. */
    abstract protected function compose(MailMessage $message, User $notifiable): MailMessage;

    /** A short extract shown under the title in the bell. */
    protected function excerpt(User $notifiable): ?string
    {
        return null;
    }

    /** Checked again when the queue gets to it: is this still true and still theirs to see? */
    protected function isStillWanted(User $notifiable): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return [
            'database',
            ...$notifiable->wantsEmailAbout($this->topic()) ? ['mail'] : [],
            ...$notifiable->wantsPushAbout($this->topic()) ? [PushChannel::class] : [],
        ];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return ! $notifiable->isSuspended()
            && match ($channel) {
                'mail' => $notifiable->wantsEmailAbout($this->topic()),
                PushChannel::class => $notifiable->wantsPushAbout($this->topic()),
                default => true,
            }
        && $this->isStillWanted($notifiable);
    }

    /**
     * @return array{title: string, body: string|null}
     */
    public function toPush(User $notifiable): array
    {
        return ['title' => $this->title($notifiable), 'body' => $this->excerpt($notifiable)];
    }

    /**
     * In Filament's format, so the panels' own bell shows the same list.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        $url = $this->url($notifiable);

        return [
            ...FilamentNotification::make()
                ->title(e($this->title($notifiable)))
                ->body(($excerpt = $this->excerpt($notifiable)) === null ? null : e($excerpt))
                ->actions([Action::make('open')->label('Open')->url($url)->markAsRead()])
                ->getDatabaseMessage(),
            'url' => $url,
            // For the weekly summary, which picks out the topics someone gets there.
            'topic' => $this->topic()->value,
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $unsubscribe = $notifiable->unsubscribeUrl($this->topic());

        $message = (new MailMessage)
            ->subject($this->title($notifiable))
            ->greeting("Hi {$notifiable->name},");

        return $this->compose($message, $notifiable)
            ->line("You get these emails because you hear about \"{$this->topic()->getLabel()}\". [Change what we email you]({$notifiable->notificationChoicesUrl()}) or [stop these emails]({$unsubscribe}).")
            // Mail apps show their own "Unsubscribe" button from these (RFC 8058).
            ->withSymfonyMessage(function (Email $email) use ($unsubscribe): void {
                $email->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>");
                $email->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
