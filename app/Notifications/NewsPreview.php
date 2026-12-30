<?php

namespace App\Notifications;

use App\Models\User;

/** What members would get, sent to the person writing it, published or not. */
class NewsPreview extends NewsPublished
{
    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return true;
    }

    protected function title(User $notifiable): string
    {
        return '[Preview] '.parent::title($notifiable);
    }
}
