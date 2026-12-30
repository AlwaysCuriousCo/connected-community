<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Livewire\ConversationThread;
use App\Livewire\PostActions;
use App\Livewire\PostEditor;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\User;
use App\Notifications\CommentPosted;
use App\Notifications\QuestionAsked;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class PostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account', 'filesystems.resources' => 'local']);
        Storage::fake('local');
        Notification::fake();
        Feature::Conversations->switch(true);
        Feature::Posts->switch(true);
        Feature::HoldFirstPosts->switch(false);
        RoleModel::findOrCreate(Role::CommunityManager->value);
    }

    public function test_a_member_posts_and_changes_it_and_only_members_see_it(): void
    {
        $author = User::factory()->create();
        Livewire::actingAs($author)->test(PostEditor::class)
            ->set(['title' => 'Walnut table', 'body' => 'Finished at last', 'photos' => [UploadedFile::fake()->image('table.jpg', 900, 600)]])
            ->call('save')
            ->assertHasNoErrors();

        $post = Post::query()->sole();
        $photo = $post->getFirstMedia('photos');
        $this->get(route('posts.show', $post))->assertOk()->assertSee('Finished at last');
        $this->get(route('posts.photo', [$post, $photo->id, 'small' => 1]))->assertOk();

        Livewire::test(PostEditor::class, ['post' => $post])->set('title', 'Oak table')->set('removed', [$photo->id])->call('save')->assertHasNoErrors();
        $this->assertSame(['Oak table', 0], [$post->fresh()->title, $post->fresh()->getMedia('photos')->count()]);

        $this->actingAs(User::factory()->create())->get(route('posts.index'))->assertOk()->assertSee('Oak table');
        Livewire::test(PostEditor::class, ['post' => $post])->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create())->get(route('posts.show', $post))->assertNotFound();
        auth()->logout();
        $this->get(route('posts.index'))->assertRedirect();
    }

    public function test_a_question_reaches_managers_and_its_author_marks_the_answer(): void
    {
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $post = Post::factory()->question()->create(['title' => 'Glue will not hold']);
        $post->publishOrHold();
        Notification::assertSentTo($manager, QuestionAsked::class);

        $answer = Conversation::about($post)->post($helper = User::factory()->create(), 'Try more clamps');
        Notification::assertSentTo($post->author, CommentPosted::class);

        Livewire::actingAs($helper)->test(ConversationThread::class, ['subject' => $post])->call('toggleAnswer', $answer->id)->assertForbidden();
        Livewire::actingAs($post->author)->test(ConversationThread::class, ['subject' => $post])->call('toggleAnswer', $answer->id);
        $this->assertSame($answer->id, $post->fresh()->answer_id);

        $this->get(route('posts.index', ['open' => 1]))->assertDontSee('Glue will not hold');
        Livewire::test(PostActions::class, ['post' => $post->fresh()])->call('toggleSolved');
        $this->get(route('posts.index', ['open' => 1]))->assertSee('Glue will not hold');
    }

    public function test_a_held_or_hidden_post_and_its_conversation_are_closed_to_members(): void
    {
        Feature::HoldFirstPosts->switch(true);
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $member = User::factory()->create();
        $post = Post::factory()->create();
        $post->publishOrHold();

        $this->actingAs($member)->get(route('posts.show', $post))->assertNotFound();
        $this->assertFalse(Conversation::about($post)->isOpenTo($member));

        Livewire::actingAs($manager)->test(PostActions::class, ['post' => $post])->call('approve');
        $this->actingAs($member)->get(route('posts.show', $post))->assertOk();
        Livewire::test(PostActions::class, ['post' => $post])->call('hide')->assertForbidden();
        Livewire::test(PostActions::class, ['post' => $post])->call('remove')->assertForbidden();
    }

    public function test_deleting_a_post_leaves_nothing_behind(): void
    {
        $post = Post::factory()->create();
        $photo = UploadedFile::fake()->image('table.jpg', 900, 600);
        $post->addPhoto($photo->getPathname());
        $comment = Conversation::about($post)->post(User::factory()->create(), 'Lovely');
        $comment->report($reporter = User::factory()->create(), 'Spam');
        $post->report($reporter, 'Spam');

        Livewire::actingAs($post->author)->test(PostActions::class, ['post' => $post])->call('remove');

        foreach (['posts', 'conversations', 'comments', 'media', 'moderation_cases'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
    }
}
