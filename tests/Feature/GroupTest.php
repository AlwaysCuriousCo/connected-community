<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Community\Resources\Groups\Pages\CreateGroup;
use App\Filament\Community\Resources\Groups\Pages\EditGroup;
use App\Livewire\ConversationThread;
use App\Livewire\GroupPeople;
use App\Models\Conversation;
use App\Models\Group;
use App\Models\LibraryItem;
use App\Models\User;
use App\Notifications\CommentPosted;
use App\Notifications\GroupJoined;
use App\Notifications\GroupJoinRequested;
use App\Support\MemberLists;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class GroupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        array_map(fn (Feature $feature) => $feature->switch(true), [Feature::Groups, Feature::Conversations]);
        Feature::HoldFirstPosts->switch(false);
        RoleModel::findOrCreate(Role::CommunityManager->value);
    }

    public function test_a_manager_starts_a_group_and_its_leader_lets_people_in(): void
    {
        Notification::fake();
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        [$leader, $asks] = User::factory()->count(2)->create();
        Filament::setCurrentPanel('community');
        Livewire::actingAs($manager)->test(CreateGroup::class)
            ->fillForm(['name' => 'Community Build', 'is_private' => true, 'leaders' => [$leader->id]])
            ->call('create')->assertHasNoFormErrors();
        $group = Group::query()->sole();
        Notification::assertSentTo($leader, GroupJoined::class);

        Livewire::actingAs($asks)->test(GroupPeople::class, ['group' => $group])->call('join')->call('admit', $asks->id)->assertForbidden();
        $this->assertFalse($group->hasMember($asks));
        Notification::assertSentTo($leader, GroupJoinRequested::class);

        Livewire::actingAs($leader)->test(GroupPeople::class, ['group' => $group])->assertSee($asks->name)->call('admit', $asks->id);
        $this->assertTrue($group->hasMember($asks));
        Notification::assertSentTo($asks, GroupJoined::class);

        // Someone else leads it now, and the first leader stays in it.
        Livewire::actingAs($manager)->test(EditGroup::class, ['record' => $group->getRouteKey()])
            ->fillForm(['leaders' => [$asks->id]])->call('save')->assertHasNoFormErrors();
        $this->assertSame([false, true, true], [$group->isLedBy($leader), $group->hasMember($leader), $group->isLedBy($asks)]);
    }

    public function test_what_is_in_a_private_group_stays_there(): void
    {
        Notification::fake();
        $group = Group::factory()->private()->create();
        [$in, $out] = User::factory()->count(2)->create();
        $group->admit($in);
        // Asking is not being in it.
        $group->join($out);
        Conversation::about($group)->post($in, 'The key is under the mat');
        $file = LibraryItem::factory()->for($group)->create(['submitted_by' => $out->id, 'title' => 'Secret plans', 'is_public' => true, 'approved_at' => now()]);

        $this->actingAs($out)->get(route('groups.index'))->assertSee($group->name);
        $this->get(route('groups.show', $group))->assertOk()->assertDontSee('under the mat')->assertDontSee('Secret plans')->assertDontSee($in->name);
        $this->get(route('resources.index'))->assertDontSee('Secret plans');
        $this->get(route('resources.show', $file))->assertNotFound();
        Livewire::test(ConversationThread::class, ['subject' => $group])->set('body', 'Hi')->call('post')->assertForbidden();
        Notification::assertNotSentTo($out, CommentPosted::class);
        $this->assertNotContains("group:{$group->id}", MemberLists::keysFor($out));

        $this->actingAs($in)->get(route('groups.show', $group))->assertSee('under the mat')->assertSee('Secret plans');

        $group->remove($in);
        $this->get(route('groups.show', $group))->assertDontSee('under the mat');
        $group->delete();
        $this->get(route('resources.index'))->assertDontSee('Secret plans');
    }

    public function test_every_member_reads_an_open_group_and_writes_after_joining(): void
    {
        Notification::fake();
        $group = Group::factory()->create();
        $first = User::factory()->create();
        $group->join($first);
        Conversation::about($group)->post($first, 'Who has a lathe?');

        $member = User::factory()->create();
        $this->actingAs($member)->get(route('groups.show', $group))->assertSee('Who has a lathe?')->assertSee('Join to write here');
        Livewire::test(ConversationThread::class, ['subject' => $group])->set('body', 'I do')->call('post')->assertHasErrors('body');
        $group->join($member);
        Livewire::test(ConversationThread::class, ['subject' => $group])->set('body', 'I do')->call('post')->assertHasNoErrors();
        Notification::assertSentTo($first, CommentPosted::class);

        $this->actingAs(User::factory()->unverified()->create())->get(route('groups.show', $group))->assertForbidden();
    }
}
