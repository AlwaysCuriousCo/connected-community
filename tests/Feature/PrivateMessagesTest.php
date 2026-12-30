<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Livewire\ConversationThread;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\ModerationCase;
use App\Models\PrivateConversation;
use App\Models\User;
use App\Notifications\CommentPosted;
use App\Support\Impersonation;
use App\Support\ReplyAddress;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class PrivateMessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $sam;

    private User $kim;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Feature::Conversations->switch(true);
        Feature::Messages->switch(true);
        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value);
        }
        Notification::fake();

        [$this->sam, $this->kim, $this->manager] = User::factory(3)->create(['directory_visible' => true]);
        $this->manager->assignRole(Role::CommunityManager);
    }

    public function test_a_message_arrives_by_email_without_showing_either_address(): void
    {
        config(['services.resend.reply_domain' => 'reply.test', 'services.resend.webhook_secret' => 'whsec_x']);
        $this->actingAs($this->sam)->post(route('messages.store', $this->kim), ['body' => 'Is your lathe for sale?'])->assertRedirect(route('messages.show', PrivateConversation::query()->sole()));

        // A newcomer's private message is not held for review, and no organizer hears of it.
        Notification::assertNothingSentTo([$this->sam, $this->manager]);
        Notification::assertSentTo($this->kim, function (CommentPosted $notification): bool {
            $mail = $notification->toMail($this->kim);
            $html = (string) $mail->render();

            $this->assertStringContainsString('Is your lathe for sale?', $html);
            $this->assertStringNotContainsString($this->sam->email, $html);
            $this->assertSame(ReplyAddress::for(Conversation::query()->sole(), $this->kim), $mail->replyTo[0][0]);
            // The bell shows while an admin uses the site as Kim.
            $this->assertStringNotContainsString('lathe', json_encode($notification->toDatabase($this->kim)));

            return $notification->shouldSend($this->kim, 'mail');
        });

        $this->actingAs($this->kim)->get(route('messages.index'))->assertOk()->assertSee($this->sam->name)->assertSee('Is your lathe for sale?');
    }

    public function test_nobody_else_can_read_it(): void
    {
        $private = PrivateConversation::start($this->sam, $this->kim, 'Between us');

        $this->actingAs($this->manager)->get(route('messages.show', $private))->assertNotFound();
        $this->get(route('messages.index'))->assertDontSee('Between us');
        Livewire::test(ConversationThread::class, ['subject' => $private])->assertDontSee('Between us')->set('body', 'Hi')->call('post')->assertForbidden();

        // Nor an admin using the site as one of them.
        $admin = User::factory()->create()->assignRole(Role::Admin);
        $this->actingAs($admin);
        Impersonation::start($this->kim);
        $this->get(route('messages.show', $private))->assertNotFound();
        $this->get(route('messages.index'))->assertForbidden();
    }

    public function test_who_can_be_written_to(): void
    {
        $refuses = function (User $from, User $to): void {
            try {
                PrivateConversation::start($from, $to, 'Hi');
                $this->fail('That should have been refused.');
            } catch (DomainException) {
                $this->assertDatabaseCount('comments', 0);
            }
        };

        $refuses($this->sam, User::factory()->create(['directory_visible' => true, 'accepts_messages' => false]));
        $refuses($this->sam, User::factory()->create(['directory_visible' => false]));
        $refuses(User::factory()->unverified()->create(), $this->kim);
        $this->kim->blockedUsers()->attach($this->sam);
        $refuses($this->sam, $this->kim);
        $refuses($this->kim, $this->sam);
        $this->actingAs($this->sam)->get(route('messages.create', $this->kim))->assertOk()->assertSee('is not taking messages')->assertDontSee('Your message');
    }

    public function test_someone_new_cannot_write_to_everybody(): void
    {
        $people = User::factory(3)->create(['directory_visible' => true]);
        PrivateConversation::start($this->sam, $people[0], 'Hi');
        PrivateConversation::start($this->sam, $people[1], 'Hi');

        PrivateConversation::start($this->sam, $people[0], 'Hi again');

        $this->expectException(DomainException::class);
        PrivateConversation::start($this->sam, $people[2], 'Hi');
    }

    public function test_blocking_stops_both_from_writing_until_it_is_undone(): void
    {
        $private = PrivateConversation::start($this->sam, $this->kim, 'Hi');
        $this->actingAs($this->kim)->post(route('messages.block', $this->sam));

        Livewire::actingAs($this->sam)->test(ConversationThread::class, ['subject' => $private])->set('body', 'Hello?')->call('post')->assertHasErrors('body')
            ->call('startEdit', Comment::query()->sole()->id)->assertForbidden();
        $this->assertDatabaseCount('comments', 1);

        $this->actingAs($this->kim)->post(route('messages.unblock', $this->sam));
        Conversation::about($private->fresh())->post($this->sam, 'Sorry about that');
        $this->assertDatabaseCount('comments', 2);
    }

    public function test_organizers_see_a_reported_message_and_can_hide_it(): void
    {
        $private = PrivateConversation::start($this->sam, $this->kim, 'Something nasty');
        $comment = Comment::query()->sole();
        Livewire::actingAs($this->kim)->test(ConversationThread::class, ['subject' => $private])->set('reporting', $comment->id)->call('sendReport');

        $this->assertSame('Something nasty', ModerationCase::query()->sole()->excerpt);
        $this->actingAs($this->manager)->get('/community/review')->assertOk();
        $comment->hide($this->manager);
        Livewire::actingAs($this->kim)->test(ConversationThread::class, ['subject' => $private->fresh()])->assertDontSee('Something nasty');
        $this->get(route('messages.index'))->assertOk()->assertDontSee('Something nasty');
    }
}
