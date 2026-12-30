<?php

namespace App\Enums;

use App\Models\User;
use App\Support\Welcome;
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
    case Messages = 'messages';
    case Groups = 'groups';
    case SkillQuestions = 'skill_questions';
    case MembersToWelcome = 'members_to_welcome';
    case Reviews = 'reviews';
    case Helpers = 'helpers';
    case WeeklySummary = 'weekly_summary';

    public function getLabel(): string
    {
        return match ($this) {
            self::News => 'News and newsletters',
            self::OrganizerMessages => 'Messages from organizers',
            self::EventRecaps => 'After an event',
            self::Mentions => 'Mentions',
            self::Conversations => 'Conversations you follow',
            self::Messages => 'Messages from members',
            self::Groups => 'Joining groups',
            self::SkillQuestions => 'Questions about your skills',
            self::MembersToWelcome => 'New members to welcome',
            self::Reviews => 'Posts to review',
            self::Helpers => 'Helpers who drop out',
            self::WeeklySummary => 'Weekly summary',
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
            self::Messages => 'When another member writes to you.',
            self::Groups => 'When you are let into a group, or somebody asks to join one you lead. What people write there is under Conversations.',
            self::SkillQuestions => 'When a member is stuck on something in your profile. At most one every three days. Choose no email and we never ask you.',
            self::MembersToWelcome => 'When someone joins and it is your turn to say hello.',
            self::Helpers => 'When somebody who would help at one of your events no longer can.',
            self::Reviews => 'When a first post or a report is waiting for an organizer.',
            self::WeeklySummary => 'One email a week with what is coming up and what you may have missed. Without it, nothing you chose to get weekly is emailed.',
        };
    }

    public function defaultDelivery(): Delivery
    {
        return match ($this) {
            self::News, self::OrganizerMessages, self::EventRecaps, self::Mentions, self::Conversations, self::Messages, self::Groups, self::SkillQuestions, self::MembersToWelcome, self::Reviews, self::Helpers => Delivery::RightAway,
            self::WeeklySummary => Delivery::Weekly,
        };
    }

    /**
     * The ways to hear about it, with what to call them.
     *
     * @return array<string, string>
     */
    public function choices(): array
    {
        $choices = match (true) {
            $this === self::WeeklySummary => [Delivery::Weekly, Delivery::Never],
            // For these a week later is too late.
            $this === self::Reviews, $this === self::Helpers, $this === self::MembersToWelcome, $this === self::Messages, $this === self::Groups, $this === self::EventRecaps, ! Feature::WeeklyDigest->enabled() => [Delivery::RightAway, Delivery::Never],
            default => [Delivery::RightAway, Delivery::Weekly, Delivery::Never],
        };

        if ($this !== self::WeeklySummary && Feature::PhoneNotifications->enabled()) {
            $choices = [Delivery::RightAway, Delivery::Phone, ...array_diff_key($choices, [0 => true])];
        }

        return collect($choices)->mapWithKeys(fn (Delivery $delivery): array => [
            $delivery->value => $this === self::WeeklySummary && $delivery === Delivery::Weekly ? 'Email me every week' : $delivery->getLabel(),
        ])->all();
    }

    /** Topics that can happen on this site as it is set up now. */
    public function isAvailable(): bool
    {
        return match ($this) {
            self::EventRecaps => Feature::EventRecaps->enabled(),
            self::Mentions, self::Conversations, self::Reviews => Feature::Conversations->enabled(),
            self::Messages => Feature::Messages->enabled(),
            self::Groups => Feature::Groups->enabled(),
            self::SkillQuestions => Feature::AskWhoKnows->enabled(),
            self::MembersToWelcome => Feature::Welcome->enabled(),
            self::Helpers => Feature::HelpWanted->enabled(),
            self::WeeklySummary => Feature::WeeklyDigest->enabled(),
            default => true,
        };
    }

    /**
     * The choices this person has.
     *
     * @return list<self>
     */
    public static function availableTo(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $topic): bool => $topic->isAvailable()
            && ($topic !== self::Reviews || $user->managesCommunity())
            && ($topic !== self::Helpers || $user->managesEvents())
            && ($topic !== self::MembersToWelcome || Welcome::greeters()->contains($user))));
    }
}
