<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Livewire\PostActions;
use App\Livewire\PostEditor;
use App\Models\Post;
use App\Models\PostType;
use App\Models\User;
use App\Support\MemberHome;
use App\Support\Navigation;
use App\Support\WeeklyDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ExchangeBoardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Notification::fake();
        array_map(fn (Feature $feature) => $feature->switch(true), [Feature::Conversations, Feature::Posts, Feature::Exchange, Feature::LivingHome, Feature::Messages]);
        Feature::HoldFirstPosts->switch(false);
    }

    public function test_something_is_on_the_board_until_it_is_taken_or_its_time_is_over(): void
    {
        [$author, $other] = User::factory()->count(2)->create(['directory_visible' => true]);
        $editor = Livewire::actingAs($author)->test(PostEditor::class, ['isExchange' => true])
            ->set(['title' => 'Planer, 12 inch', 'body' => 'Runs well', 'days' => 14, 'public' => true]);
        // The other kinds are not for here.
        $editor->set('type', PostType::query()->where('is_exchange', false)->value('id'))->call('save')->assertHasErrors('type');
        $editor->set('type', PostType::query()->where('name', 'For sale')->value('id'))->call('save')->assertHasNoErrors();
        $post = Post::query()->sole();

        $this->actingAs($other)->get(route('exchange.index'))->assertOk()->assertSee('Planer');
        $this->get(route('posts.show', $post))->assertOk()->assertSee(route('messages.create', $author));
        // Only there and in the summary, and never for visitors.
        $this->get(route('posts.index'))->assertDontSee('Planer');
        $this->assertCount(0, (new MemberHome($other))->recentPosts());
        $this->assertFalse($post->isOpenToEveryone());
        $summary = (new WeeklyDigest($other, now()->subWeek()))->sections();
        $this->assertArrayHasKey('On the exchange board', $summary);
        $this->assertArrayNotHasKey('New from members', $summary);

        Livewire::test(PostActions::class, ['post' => $post])->call('take')->assertForbidden();
        Livewire::actingAs($author)->test(PostActions::class, ['post' => $post])->call('take')->assertSee('Sold');
        $this->get(route('exchange.index'))->assertDontSee('Planer');

        Livewire::test(PostActions::class, ['post' => $post->fresh()])->call('putUp');
        $this->travel(29)->days();
        $this->actingAs($other)->get(route('exchange.index'))->assertSee('Planer');
        $this->travel(2)->days();
        $this->get(route('exchange.index'))->assertDontSee('Planer');
        $this->actingAs($author)->get(route('exchange.index'))->assertSee('No longer on the board')->assertSee('Planer');
    }

    public function test_waiting_for_review_does_not_use_up_its_time(): void
    {
        Feature::HoldFirstPosts->switch(true);
        $post = Post::factory()->forExchange()->create();
        $post->publishOrHold();
        $this->assertFalse(Post::query()->available()->whereNull('hidden_at')->exists());

        $this->travel(31)->days();
        $post->approve(User::factory()->create());

        $this->assertTrue($post->isAvailable());
        $this->actingAs($post->author)->get(route('posts.show', $post))->assertOk();
        $this->assertSame(['Exchange board'], Navigation::items()->where('current', true)->pluck('label')->all());
    }

    public function test_switching_it_off_closes_what_was_on_it(): void
    {
        $post = Post::factory()->forExchange()->create(['title' => 'Planer']);
        $this->actingAs(User::factory()->create())->get(route('posts.show', $post))->assertOk();

        Feature::Exchange->switch(false);

        $this->get(route('exchange.index'))->assertNotFound();
        $this->get(route('posts.show', $post))->assertNotFound();
        $this->get(route('posts.index'))->assertOk()->assertDontSee('Planer');
    }
}
