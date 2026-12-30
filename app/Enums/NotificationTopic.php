<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Kinds of activity people choose how to hear about. Emails about an event
 * someone signed up for are not here: those are part of having a seat.
 */
enum NotificationTopic: string implements HasLabel
{
    case News = 'news';
    case OrganizerMessages = 'organizer_messages';
    case EventRecaps = 'event_recaps';
    case Mentions = 'mentions';
    case Conversations = 'conversations';

    public function getLabel(): string
    {
        return match ($this) {
            self::News => 'News and newsletters',
            self::OrganizerMessages => 'Messages from organizers',
            self::EventRecaps => 'After an event',
            self::Mentions => 'Mentions',
            self::Conversations => 'Conversations you follow',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::News => 'When organizers send news that is also on the public site.',
            self::OrganizerMessages => 'When they write to members only, or to a list you are on.',
            self::EventRecaps => 'The next day, an invitation to share photos and what you learned.',
            self::Mentions => 'When someone names you with @.',
            self::Conversations => 'When someone writes where you did, or about an event you signed up for.',
        };
    }

    public function defaultDelivery(): Delivery
    {
        return match ($this) {
            self::News, self::OrganizerMessages, self::EventRecaps, self::Mentions, self::Conversations => Delivery::RightAway,
        };
    }

    /** Topics that can happen on this site as it is set up now. */
    public function isAvailable(): bool
    {
        return match ($this) {
            self::EventRecaps => Feature::EventRecaps->enabled(),
            self::Mentions, self::Conversations => Feature::Conversations->enabled(),
            default => true,
        };
    }

    /**
     * @return list<self>
     */
    public static function available(): array
    {
        return array_values(array_filter(self::cases(), fn (self $topic): bool => $topic->isAvailable()));
    }
}
