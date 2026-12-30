<?php

use App\Models\Announcement;
use App\Models\Event;
use App\Models\LibraryItem;
use App\Models\User;
use Storyfeed\Facades\Story;
use Storyfeed\Grouping\Group;

/*
|--------------------------------------------------------------------------
| Feed Definitions
|--------------------------------------------------------------------------
|
| What each story says in the feed on the Community dashboard. The events
| in app/Events that implement PublishesToFeed decide when one is recorded.
| Icons are Heroicon names. Keep only definitions here.
|
*/

foreach ([Event::class => 'events', Announcement::class => 'announcements'] as $model => $plural) {
    Story::for($model)->group(function () use ($plural) {
        Story::verb('publish')->icon('megaphone')
            ->headline(':actor published :object')
            ->anonymousHeadline(':object was published')
            ->grouped(Group::repeat()->headline(":actor published :count {$plural}"));
        Story::verb('schedule')->icon('clock')
            ->headline(':actor scheduled :object to be published')
            ->anonymousHeadline(':object was scheduled to be published')
            ->grouped(Group::repeat()->headline(":actor scheduled :count {$plural} to be published"));
    });
}

// Members acting for themselves: the event is the object.
Story::for(Event::class)->group(function () {
    Story::verb('register')->icon('ticket')->headline(':actor registered for :object')
        ->grouped(Group::repeat()->headline(':actor registered for :count events'));
    Story::verb('waitlist')->icon('queue-list')->headline(':actor joined the waitlist for :object')
        ->grouped(Group::repeat()->headline(':actor joined the waitlist for :count events'));
    Story::verb('cancel')->icon('x-circle')->headline(':actor cancelled a registration for :object')
        ->grouped(Group::repeat()->headline(':actor cancelled :count registrations'));
});

// Staff acting for a member: the member is the object, the event the target.
Story::for(User::class)->group(function () {
    Story::verb('register')->icon('ticket')->headline(':actor registered :object for :target')
        ->grouped(Group::repeat()->headline(':actor registered :count people for :target'));
    Story::verb('waitlist')->icon('queue-list')->headline(':actor added :object to the waitlist for :target')
        ->grouped(Group::repeat()->headline(':actor added :count people to the waitlist for :target'));
    Story::verb('cancel')->icon('x-circle')->headline(":actor cancelled :object's registration for :target")
        ->grouped(Group::repeat()->headline(':actor cancelled :count registrations for :target'));
    Story::verb('promote')->icon('arrow-up-circle')
        ->headline(':object moved off the waitlist for :target')
        ->anonymousHeadline(':object moved off the waitlist for :target')
        ->grouped(Group::repeat()->headline(':count people moved off the waitlist for :target'));
});

Story::for(LibraryItem::class)->group(function () {
    Story::verb('submit')->icon('inbox-arrow-down')
        ->headline(':actor shared :object for review')
        ->anonymousHeadline(':object was shared for review')
        ->grouped(Group::repeat()->headline(':actor shared :count resources for review'));
    Story::verb('approve')->icon('folder-plus')
        ->headline(':actor added :object to the library')
        ->anonymousHeadline(':object was added to the library')
        ->grouped(Group::repeat()->headline(':actor added :count resources to the library'));
});

Story::verb('join')->icon('user-plus')->headline(':actor joined the community');

// Any other group: a plain sentence that names no type.
Story::fallback()->grouped(
    Group::repeat()->headline(':actor made :count updates[ for :target]'),
    Group::byObject()->headline(':count updates to :object'),
    Group::byTargets()->headline(':actor made :count updates across :targets'),
    Group::byActors()->headline(':actors made :count updates[ for :target]'),
    Group::byActorsOnTarget()->headline(':actors made :count updates for :target'),
);
