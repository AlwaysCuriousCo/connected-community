<?php

namespace App\Notifications;

use App\Enums\NotificationTopic;
use App\Models\Post;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

class QuestionAsked extends CommunityNotification
{
    public function __construct(public Post $post)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::Conversations;
    }

    protected function title(User $notifiable): string
    {
        return ($this->post->author->name ?? 'A former member')." asks: {$this->post->title}";
    }

    protected function excerpt(User $notifiable): ?string
    {
        return Str::limit($this->post->body, 140);
    }

    protected function url(User $notifiable): string
    {
        return $this->membersUrl($this->post->url());
    }

    protected function isStillWanted(User $notifiable): bool
    {
        return $this->post->solved_at === null && $this->post->isOpenTo($notifiable);
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        return $message
            ->line(MailText::plain($this->post->body))
            ->action('Read and answer', $this->url($notifiable));
    }
}
