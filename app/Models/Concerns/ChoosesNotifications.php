<?php

namespace App\Models\Concerns;

use App\Enums\Delivery;
use App\Enums\NotificationTopic;
use Illuminate\Support\Facades\URL;

/**
 * A user's email choices, one per topic. Only choices they made are stored,
 * so a changed default reaches everyone who never picked.
 */
trait ChoosesNotifications
{
    protected function initializeChoosesNotifications(): void
    {
        $this->mergeCasts(['notification_choices' => 'array']);
    }

    public function deliveryFor(NotificationTopic $topic): Delivery
    {
        $chosen = $this->notification_choices[$topic->value] ?? '';

        // Weekly is no choice while there is no weekly summary.
        return isset($topic->choices()[$chosen]) ? Delivery::from($chosen) : $topic->defaultDelivery();
    }

    public function chooseDelivery(NotificationTopic $topic, Delivery $delivery): void
    {
        $this->forceFill(['notification_choices' => [...$this->notification_choices ?? [], $topic->value => $delivery->value]])->save();
    }

    /** Whether we may send this person an email of its own about this topic now. */
    public function wantsEmailAbout(NotificationTopic $topic): bool
    {
        return ! $this->isSuspended()
            && $this->hasVerifiedEmail()
            && $this->deliveryFor($topic) === ($topic === NotificationTopic::WeeklySummary ? Delivery::Weekly : Delivery::RightAway);
    }

    /** Signed, so the link works from an email without signing in. */
    public function notificationChoicesUrl(): string
    {
        return URL::signedRoute('notifications.choices', ['user' => $this]);
    }

    public function unsubscribeUrl(NotificationTopic $topic): string
    {
        return URL::signedRoute('notifications.unsubscribe', ['user' => $this, 'topic' => $topic]);
    }
}
