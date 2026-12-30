<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Community\Resources\Moderation\ModerationResource;
use App\Filament\Community\Resources\Moderation\Pages\ListModerationCases;
use App\Livewire\ConversationThread;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\ModerationCase;
use App\Models\User;
use App\Notifications\CommentPosted;
use App\Notifications\ReviewNeeded;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Feature::Conversations->switch(true);
        RoleModel::findOrCreate(Role::CommunityManager->value);
        $this->manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $this->event = Event::factory()->create();
    }

    public function test_a_first_post_waits_for_approval_and_then_reaches_everyone(): void
    {
        Notification::fake();
        $newcomer = User::factory()->create();
        $this->event->register($member = User::factory()->create());

        $this->thread($newcomer)->set('body', 'Hello from me')->call('post')->assertSee(['Hello from me', 'Waiting for review']);
        $this->thread($member)->assertDontSee('Hello from me');
        Notification::assertNotSentTo($member, CommentPosted::class);
        Notification::assertSentToTimes($this->manager, ReviewNeeded::class, 1);

        // A second one does not send a second email while the first still waits.
        $this->thread($newcomer)->set('body', 'And another')->call('post');
        Notification::assertSentToTimes($this->manager, ReviewNeeded::class, 1);

        Filament::setCurrentPanel('community');
        Livewire::actingAs($this->manager)->test(ListModerationCases::class)
            ->assertCountTableRecords(2)
            ->callTableAction('approve', ModerationCase::query()->first());

        $this->thread($member)->assertSee('Hello from me')->assertDontSee('And another');
        Notification::assertSentToTimes($member, CommentPosted::class, 1);
        $this->thread($newcomer->fresh())->set('body', 'Third time')->call('post');
        $this->thread($member)->assertSee('Third time');
    }

    public function test_a_report_keeps_what_was_said_and_hiding_settles_it(): void
    {
        $comment = $this->comment($author = User::factory()->create(), 'Something rude');
        $reporter = User::factory()->create();

        $this->thread($reporter)->set('reporting', $comment->id)->set('report', 'Not nice')->call('sendReport')->assertSee('An organizer will look at it');
        $this->thread($reporter)->set('reporting', $comment->id)->call('sendReport');
        $comment->update(['body' => 'Something kind']);

        $case = ModerationCase::query()->sole();
        $this->assertSame(['Something rude', 'Not nice'], [$case->excerpt, $case->note]);

        $this->thread($reporter)->call('hide', $comment->id)->assertForbidden();
        $this->thread($this->manager)->call('hide', $comment->id);
        $this->assertNotNull($case->fresh()->resolved_at);
        $this->thread($reporter)->assertDontSee('Something kind');
        $this->thread($author)->assertSee(['Something kind', 'Hidden by an organizer']);
    }

    public function test_suspending_someone_hides_what_they_wrote(): void
    {
        $this->comment($author = User::factory()->create(), 'Buy my watches');
        $author->suspend();

        $this->thread(User::factory()->create())->assertDontSee('Buy my watches');
        $this->thread($this->manager)->assertSee('Buy my watches');
    }

    public function test_only_community_managers_open_the_queue(): void
    {
        $this->actingAs(User::factory()->create());
        $this->assertFalse(ModerationResource::canAccess());
        $this->actingAs($this->manager);
        $this->assertTrue(ModerationResource::canAccess());
    }

    private function comment(User $author, string $body): Comment
    {
        $author->trust();

        return Conversation::about($this->event)->post($author, $body);
    }

    private function thread(User $user): Testable
    {
        return Livewire::actingAs($user)->test(ConversationThread::class, ['subject' => $this->event->fresh()]);
    }
}
