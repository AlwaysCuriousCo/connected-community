<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\CommunityNotification;
use App\Support\WebPush;

/**
 * A community notification on someone's phone. Tapping it opens the same
 * thing as the bell, and marks it as read there.
 */
class PushChannel
{
    public function send(User $notifiable, CommunityNotification $notification): void
    {
        ['title' => $title, 'body' => $body] = $notification->toPush($notifiable);

        // The id is the same one the bell has.
        WebPush::send($notifiable, $title, $body, route('notifications.open', $notification->id));
    }
}
