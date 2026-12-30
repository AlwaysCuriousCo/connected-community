<?php

namespace App\Notifications;

use App\Models\User;

/**
 * To community managers, once, when nobody has answered for a day.
 */
class QuestionWaiting extends QuestionAsked
{
    protected function title(User $notifiable): string
    {
        return "Still no answer: {$this->post->title}";
    }
}
