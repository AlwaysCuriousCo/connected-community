<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Livewire\ConversationThread;
use App\Models\Announcement;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\LibraryItem;
use App\Models\User;
use App\Notifications\CommentPosted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Feature::Conversations->switch(true);
        Feature::HoldFirstPosts->switch(false);
    }

    public function test_members_talk_on_events_news_and_resources_and_guests_are_asked_to_sign_in(): void
    {
        $member = User::factory()->create();

        foreach ([Event::factory()->create(), Announcement::factory()->create(['is_public' => true]), LibraryItem::factory()->create(['approved_at' => now(), 'is_public' => true])] as $subject) {
            Livewire::actingAs($member)->test(ConversationThread::class, ['subject' => $subject])->set('body', 'What should I bring?')->call('post')->assertHasNoErrors();
            $this->get($subject->conversationUrl())->assertOk()->assertSee('What should I bring?');

            auth()->logout();
            $this->get($subject->conversationUrl())->assertOk()->assertDontSee('What should I bring?')->assertSee('to read and join the conversation');
        }

        Feature::Conversations->switch(false);
        $this->actingAs($member)->get(route('events.show', Event::query()->sole()))->assertDontSee('What should I bring?');
    }

    public function test_names_link_to_the_profiles_of_people_in_the_directory_only(): void
    {
        Feature::HoldFirstPosts->switch(false);
        [$listed, $unlisted] = [User::factory()->create(['directory_visible' => true]), User::factory()->create(['directory_visible' => false])];
        $event = Event::factory()->create();
        Conversation::about($event)->post($listed, 'Hello');
        Conversation::about($event)->post($unlisted, 'Hi');

        $this->actingAs($unlisted)->get(route('events.show', $event))
            ->assertSee($listed->profileUrl($unlisted))
            ->assertSee($unlisted->name)
            ->assertDontSee("tableActionRecord={$unlisted->id}", false);
    }

    public function test_a_conversation_is_as_private_as_its_page(): void
    {
        $member = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $draft = Event::factory()->draft()->create();
        $membersOnly = Event::factory()->create(['members_only' => true]);

        Livewire::actingAs($member)->test(ConversationThread::class, ['subject' => $draft])->set('body', 'Hello')->call('post')->assertForbidden();
        Livewire::actingAs($unverified)->test(ConversationThread::class, ['subject' => $membersOnly])->set('body', 'Hello')->call('post')->assertForbidden();
        $this->assertDatabaseCount('comments', 0);
    }

    public function test_people_signed_up_people_who_wrote_and_the_first_time_managers_hear_about_it(): void
    {
        Notification::fake();
        RoleModel::findOrCreate(Role::CommunityManager->value);
        [$author, $seated, $muted, $stranger] = User::factory(4)->create();
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $event = Event::factory()->create();
        $event->register($seated);
        $event->register($muted);
        $conversation = Conversation::about($event);
        $conversation->mute($muted);

        $conversation->post($author, 'First');
        Notification::assertSentTo([$seated, $manager], CommentPosted::class);
        Notification::assertNotSentTo([$author, $muted, $stranger], CommentPosted::class);

        $conversation->post($seated, 'Second');
        Notification::assertSentToTimes($author, CommentPosted::class, 1);
        Notification::assertSentToTimes($manager, CommentPosted::class, 1);
    }

    public function test_a_mention_reaches_listed_people_and_never_reveals_unlisted_ones(): void
    {
        Notification::fake();
        $author = User::factory()->create();
        $listed = User::factory()->create(['name' => 'Lena Listed', 'directory_visible' => true]);
        $private = User::factory()->create(['name' => 'Lena Private']);
        $shorter = User::factory()->create(['name' => 'Len', 'directory_visible' => true]);
        $thread = Livewire::actingAs($author)->test(ConversationThread::class, ['subject' => Event::factory()->create()]);

        $thread->call('people', 'lena')->assertReturned([['id' => $listed->id, 'name' => 'Lena Listed']]);
        $thread->set('body', 'Ask @Lena Listed or @Lena Private <script>')->set('mentions', [$listed->id, $private->id, $shorter->id])->call('post')
            ->assertSeeHtml('<strong>@Lena Listed</strong> or @Lena Private &lt;script&gt;');

        Notification::assertSentTo($listed, fn (CommentPosted $sent): bool => $sent->isMention);
        Notification::assertNotSentTo([$private, $shorter], CommentPosted::class);
    }

    public function test_photos_are_redrawn_and_only_served_to_people_who_can_read_the_conversation(): void
    {
        Storage::fake('local');
        config(['filesystems.resources' => 'local']);
        $member = User::factory()->create();
        $event = Event::factory()->create(['members_only' => true]);

        Livewire::actingAs($member)->test(ConversationThread::class, ['subject' => $event])
            ->set('photos', [UploadedFile::fake()->image('bench.png', 2400, 1200)])
            ->call('post')
            ->assertHasNoErrors();

        $comment = Comment::query()->sole();
        $photo = $comment->getFirstMedia('photos');
        $this->assertSame('image/jpeg', $photo->mime_type);
        $this->assertSame([1600, 800], array_slice(getimagesize($photo->getPath()), 0, 2));

        $this->get(route('comments.photo', [$comment, $photo->id]))->assertOk();
        $this->actingAs(User::factory()->unverified()->create())->get(route('comments.photo', [$comment, $photo->id]))->assertNotFound();
        auth()->logout();
        $this->get(route('comments.photo', [$comment, $photo->id]))->assertNotFound();

        $event->delete();
        $this->assertDatabaseEmpty('media');
    }

    public function test_only_the_author_edits_and_only_the_author_or_a_manager_deletes(): void
    {
        RoleModel::findOrCreate(Role::CommunityManager->value);
        [$author, $other] = User::factory(2)->create();
        $event = Event::factory()->create();
        $comment = Conversation::about($event)->post($author, 'Frist');

        $as = fn (User $user) => Livewire::actingAs($user)->test(ConversationThread::class, ['subject' => $event->fresh()]);
        $as($other)->call('startEdit', $comment->id)->assertForbidden();
        $as($other)->call('remove', $comment->id)->assertForbidden();
        $as($other)->call('toggleLock')->assertForbidden();
        $as($author)->call('startEdit', $comment->id)->set('edit', 'First')->call('saveEdit')->assertSee(['First', 'edited']);

        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $as($manager)->call('remove', $comment->id)->call('toggleLock');
        $this->assertDatabaseEmpty('comments');
        $as($other)->set('body', 'Too late')->call('post')->assertHasErrors('body');
    }

    public function test_a_queued_email_is_dropped_when_the_page_becomes_private(): void
    {
        $event = Event::factory()->create();
        $event->register($seated = User::factory()->create());
        $comment = Conversation::about($event)->post(User::factory()->create(), 'Hello');
        $email = new CommentPosted($comment);

        $this->assertTrue($email->shouldSend($seated, 'mail'));
        $this->assertStringContainsString("comment%3D{$comment->id}", $email->toMail($seated)->actionUrl);

        $event->update(['published_at' => null]);
        $this->assertFalse((new CommentPosted($comment->fresh()))->shouldSend($seated, 'mail'));
    }

    public function test_a_message_to_certain_people_has_no_conversation(): void
    {
        $member = User::factory()->create();
        $message = Announcement::factory()->create(['is_public' => false]);
        $message->setLists(["user:{$member->id}"], []);

        $this->actingAs($member)->get(route('news.show', $message))->assertOk()->assertDontSee('Start the conversation');
        $this->assertFalse(Conversation::about($message->fresh())->isOpenTo($member));

        // To everyone but one person says nothing about who that is.
        $message->setLists([], ['user:'.User::factory()->create()->id]);
        $this->assertTrue(Conversation::about($message->fresh())->isOpenTo($member));
    }

    public function test_a_guest_with_a_seat_cannot_search_the_directory(): void
    {
        User::factory()->create(['name' => 'Lena Listed', 'directory_visible' => true]);
        $event = Event::factory()->create();
        $event->register($guest = User::factory()->create());
        config(['community.membership' => 'paid']);

        Livewire::actingAs($guest)->test(ConversationThread::class, ['subject' => $event])->call('people', 'lena')->assertReturned([]);
    }
}
