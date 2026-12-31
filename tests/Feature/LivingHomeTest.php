<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\TaxonomySubject;
use App\Livewire\PostEditor;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Post;
use App\Models\PrivateConversation;
use App\Models\Taxonomy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LivingHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        array_map(fn (Feature $feature) => $feature->switch(true), [Feature::LivingHome, Feature::Conversations, Feature::Posts, Feature::Messages]);
        Feature::HoldFirstPosts->switch(false);
    }

    public function test_a_member_sees_what_is_going_on_and_nothing_that_is_closed_to_them(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create(['directory_visible' => true]);
        Announcement::factory()->create(['title' => 'Members-only news', 'is_public' => false, 'published_at' => now()->subHour()]);
        Conversation::about(Event::factory()->create(['title' => 'Dovetail class']))->post($other, 'Bring a saw');
        Conversation::about($draft = Event::factory()->create())->post($other, 'About a draft');
        $draft->update(['published_at' => null]);
        PrivateConversation::start($member, $other, 'Between us');
        Post::factory()->create(['title' => 'A hidden post'])->forceFill(['hidden_at' => now()])->save();

        $skills = Taxonomy::factory()->create(['applies_to' => TaxonomySubject::Members]);
        $member->syncTerms($skills, [$turning = $skills->termNamed('Turning')->id]);
        Post::factory()->question()->create(['title' => 'About my lathe'])->terms()->attach($turning);
        Post::factory()->question()->create(['title' => 'About paint']);

        $this->actingAs($member)->get('/')->assertOk()
            ->assertSee(['Members-only news', 'Bring a saw', 'You know about this'])
            ->assertSeeInOrder(['About my lathe', 'About paint'])
            ->assertDontSee(['About a draft', 'Between us', 'A hidden post']);

        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee(['Members-only news', 'Bring a saw', 'About paint']);
    }

    public function test_visitors_see_only_posts_their_authors_made_public(): void
    {
        $this->actingAs($author = User::factory()->create());
        Livewire::test(PostEditor::class)->set(['title' => 'Walnut table', 'body' => 'My first', 'public' => true])->call('save')->assertHasNoErrors();
        $public = Post::query()->sole();
        Conversation::about($public)->post($author, 'A secret about it');
        $private = Post::factory()->create(['title' => 'Only for members']);
        auth()->logout();

        $this->get('/')->assertSee('Walnut table')->assertDontSee('Only for members');
        $this->get(route('posts.show', $public))->assertOk()->assertSee('My first')->assertDontSee('A secret about it');
        $this->get(route('posts.show', $private))->assertRedirect();
        $this->get('/posts/999')->assertRedirect();

        $author->suspend();
        $this->get(route('posts.show', $public))->assertRedirect();
        $author->reinstate();
        Feature::LivingHome->switch(false);
        $this->get(route('posts.show', $public))->assertRedirect();
    }
}
