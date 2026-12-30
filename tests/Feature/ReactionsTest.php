<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Livewire\ConversationThread;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ReactionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tap_counts_once_can_be_taken_back_and_is_never_for_your_own_words(): void
    {
        config(['community.membership' => 'account']);
        Notification::fake();
        Feature::Conversations->switch(true);
        Feature::Posts->switch(true);
        Feature::HoldFirstPosts->switch(false);
        $author = User::factory()->create();
        $post = Post::factory()->for($author, 'author')->create();
        $comment = Conversation::about($post)->post($author, 'Mind the grain');
        $reader = User::factory()->create(['name' => 'Rae Reader']);

        Livewire::actingAs($reader)->test(ConversationThread::class, ['subject' => $post])
            ->assertDontSee('Helpful')->call('react', 'helpful', $comment->id)->assertForbidden();

        Feature::Reactions->switch(true);
        Livewire::test(ConversationThread::class, ['subject' => $post])
            ->call('react', 'helpful', $comment->id)
            ->call('react', 'would_come')
            ->call('react', 'would_come', $comment->id)
            ->call('react', 'nice_work')->call('react', 'nice_work');
        $this->assertSame([['helpful'], ['would_come']], [
            $comment->reactions()->pluck('kind')->map->value->all(),
            $post->reactions()->pluck('kind')->map->value->all(),
        ]);

        Livewire::actingAs($author)->test(ConversationThread::class, ['subject' => $post])
            ->assertSee('Rae Reader')
            ->call('react', 'helpful', $comment->id);
        $this->assertSame(1, $comment->reactions()->count());

        $post->delete();
        $this->assertDatabaseEmpty('reactions');
    }
}
