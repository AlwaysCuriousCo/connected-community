<?php

namespace App\Notifications;

use App\Enums\NotificationTopic;
use App\Models\Announcement;
use App\Models\PollAnswer;
use App\Models\User;
use App\Support\MailText;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;

class NewsPublished extends CommunityNotification
{
    /** @param  CarbonInterface|null  $sentAt  Which send this belongs to: the emailed_at it was claimed with. */
    public function __construct(public Announcement $announcement, public ?CarbonInterface $sentAt = null)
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

    /** Published again after being taken back halfway: only people it had not reached yet get it. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return parent::shouldSend($notifiable, $channel) && ! Cache::has($this->sentKey($notifiable, $channel));
    }

    public function afterSending(User $notifiable, string $channel, mixed $response): void
    {
        Cache::put($this->sentKey($notifiable, $channel), true, now()->addYear());
    }

    private function sentKey(User $notifiable, string $channel): string
    {
        return "news-sent:{$this->announcement->getKey()}:{$notifiable->getKey()}:{$channel}";
    }

    protected function isStillWanted(User $notifiable): bool
    {
        // Taken back before it went out. Let it be sent when it is published again.
        if (! $this->announcement->published_at?->isPast() || ! $this->announcement->email_members) {
            Announcement::query()->whereKey($this->announcement->getKey())->where('emailed_at', $this->sentAt)->update(['emailed_at' => null]);

            return false;
        }

        // Left over from a send that was taken back. The newer one reaches this person.
        if ($this->sentAt && ! $this->announcement->emailed_at?->equalTo($this->sentAt)) {
            return false;
        }

        return Announcement::published()->visibleTo($notifiable)->whereKey($this->announcement->getKey())->exists();
    }

    /** The whole item, so nobody has to leave their inbox to read it. */
    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        $message->line(MailText::html($this->announcement->body ?: e($this->announcement->summary)));

        if ($this->announcement->poll && $this->announcement->pollOpenTo($notifiable)) {
            $answers = $this->announcement->poll->answers->map(fn (PollAnswer $answer): string => '<li><a href="'
                .e($this->membersUrl(route('news.show', [$this->announcement, 'answer' => $answer->getKey()]).'#poll')).'">'.e($answer->label).'</a></li>');
            $message->line(MailText::html('<h2>'.e($this->announcement->poll->question).'</h2><ul>'.$answers->implode('').'</ul>'));
        }

        return $message->action('Read it on the site', $this->url($notifiable));
    }
}
