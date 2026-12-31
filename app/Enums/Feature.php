<?php

namespace App\Enums;

use App\Models\Setting;
use Filament\Support\Contracts\HasLabel;

/**
 * Parts of the site an admin can switch on and off under Admin > Features.
 *
 * To add one: add a case with its label, description and default. Then ask
 * Feature::Thing->enabled() where it shows, and put the "feature:thing"
 * middleware on its routes. New features that change what members see start
 * off, so a deployment never surprises a community.
 */
enum Feature: string implements HasLabel
{
    case Directory = 'directory';
    case FinancePanel = 'finance_panel';
    case Attendees = 'attendees';
    case EventRecaps = 'event_recaps';
    case HelpWanted = 'help_wanted';
    case ActivityFeed = 'activity_feed';
    case Conversations = 'conversations';
    case Posts = 'posts';
    case AskWhoKnows = 'ask_who_knows';
    case Exchange = 'exchange';
    case Reactions = 'reactions';
    case Polls = 'polls';
    case Groups = 'groups';
    case Search = 'search';
    case Messages = 'messages';
    case Welcome = 'welcome';
    case LivingHome = 'living_home';
    case HoldFirstPosts = 'hold_first_posts';
    case WeeklyDigest = 'weekly_digest';
    case CommunityHealth = 'community_health';
    case PhoneNotifications = 'phone_notifications';

    public function getLabel(): string
    {
        return match ($this) {
            self::Directory => 'Member directory',
            self::FinancePanel => 'Create separate finance control panel',
            self::Attendees => 'Who is going',
            self::EventRecaps => 'Event follow-ups',
            self::HelpWanted => 'Help at events',
            self::ActivityFeed => 'Activity on the member dashboard',
            self::Conversations => 'Conversations',
            self::Posts => 'Show, tell and ask',
            self::AskWhoKnows => 'Ask the people who know',
            self::Exchange => 'Exchange board',
            self::Reactions => 'Reactions',
            self::Polls => 'Polls',
            self::Groups => 'Groups',
            self::Search => 'Search',
            self::Messages => 'Messages between members',
            self::Welcome => 'Welcome new members',
            self::LivingHome => 'Living home page',
            self::HoldFirstPosts => 'Review first posts',
            self::WeeklyDigest => 'Weekly summary',
            self::CommunityHealth => 'What needs you',
            self::PhoneNotifications => 'App and phone notifications',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Directory => 'Members can look up other members who chose to be listed.',
            self::FinancePanel => 'Plans and memberships move to their own panel at /finance. While this is off, they are part of this admin panel, where treasurers see nothing else.'
                .(MembershipMode::chargesDues() ? '' : ' It makes no difference now, because this community does not collect dues.'),
            self::Attendees => 'Members see who is coming on each event page, and can answer Going or Maybe to drop-in events. Only people listed in the directory are named.',
            self::EventRecaps => 'The morning after an event, people who came are invited to share photos and what they learned, and the presenter is asked for slides.',
            self::HelpWanted => 'An event can list what it needs, such as a presenter, a jig or a set-up crew. Members take something on and are reminded two days before.',
            self::ActivityFeed => 'Members see new events, news, resources and members on their dashboard, and who is going when that is switched on. Only people listed in the directory are named, and each member sees only what is open to them.',
            self::Conversations => 'Members can talk about each event, news item and resource, with photos and mentions. Only people who can see the page itself can read what is said there.',
            self::Posts => 'Members post what they made or learned, or ask for help, with photos. Only members see it. The kinds of post are under Post types.',
            self::AskWhoKnows => 'A question can name the skills it is about. A few members who listed one are invited to answer, taking turns. If nobody has after a day, a few more are asked and community managers are told.',
            self::Exchange => 'Members offer and look for tools, material and other things. Each stays up for a while or until it is marked as taken. The site handles no money. The kinds are under Post types.',
            self::Reactions => "One tap on a comment or post says Nice work, Helpful or I'd come to this. Members see who tapped.",
            self::Polls => 'A news item, private message, event or post can ask one question, and members answer with a tap. Names can be left out.',
            self::Groups => 'Project teams and interest groups with their own people, conversation, files and events. They are open to all members or private. Community managers start them under Programs.',
            self::Search => 'One search box for events, news, resources, conversations and people. Everyone finds only what they may see. Someone who writes a question sees similar ones first.',
            self::Messages => 'Members can write to someone in the directory. It arrives by email, and neither sees the other\'s address. Only the two of them can read it, and anyone can turn it off or block someone.',
            self::Welcome => 'New members see three quick steps: about you, say hello, and a first event. One volunteer is asked to greet each of them, and someone who did nothing gets one friendly email after a week. Choose the volunteers under Settings.',
            self::LivingHome => 'Signed-in members see new conversations, questions they could answer, recent posts and who is coming next. Visitors see the posts whose authors chose to show them to everyone.',
            self::HoldFirstPosts => 'The first thing a new person writes waits until a community manager approves it. People who came to an event, pay dues or were approved before post right away.',
            self::WeeklyDigest => 'One email a week with what is coming up, news, open questions and new members. Nobody gets one in a quiet week. Choose the day under Settings.',
            self::CommunityHealth => 'The first thing on the Community dashboard is a short list of what to act on, such as questions without a reply, new members nobody greeted and events with few sign-ups. Only community managers see it.',
            self::PhoneNotifications => 'Members can put the site on their home screen like an app, and choose to get notifications there. It costs nothing per message. Emails stay as they are.',
        };
    }

    public function enabledByDefault(): bool
    {
        return match ($this) {
            self::Directory, self::HoldFirstPosts, self::CommunityHealth => true,
            default => false,
        };
    }

    /** A feature this one is built on. It is off whenever that one is. */
    public function requires(): ?self
    {
        return match ($this) {
            self::AskWhoKnows, self::Exchange => self::Posts,
            self::Posts, self::Reactions, self::Messages, self::Groups, self::HoldFirstPosts => self::Conversations,
            default => null,
        };
    }

    public function enabled(): bool
    {
        return $this->isSwitchedOn() && ($this->requires()?->enabled() ?? true);
    }

    /** The switch itself, whatever the feature it depends on is set to. */
    public function isSwitchedOn(): bool
    {
        return (bool) Setting::get($this->settingKey(), $this->enabledByDefault());
    }

    public function switch(bool $on): void
    {
        Setting::set($this->settingKey(), $on);
    }

    private function settingKey(): string
    {
        return "feature.{$this->value}";
    }
}
