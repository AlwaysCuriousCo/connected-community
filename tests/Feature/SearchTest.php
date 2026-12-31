<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Livewire\PostEditor;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Group;
use App\Models\LibraryItem;
use App\Models\Post;
use App\Models\PostType;
use App\Models\PrivateConversation;
use App\Models\User;
use App\Support\SiteSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Notification::fake();
        array_map(fn (Feature $feature) => $feature->switch(! in_array($feature, [Feature::FinancePanel, Feature::HoldFirstPosts], true)), Feature::cases());
    }

    public function test_everyone_finds_only_what_they_may_see(): void
    {
        [$member, $other, $insider] = User::factory()->count(3)->create(['directory_visible' => true, 'welcomed_at' => now()]);
        $hidden = User::factory()->create(['name' => 'Dana Dovetail', 'directory_visible' => false]);
        Event::factory()->create(['title' => 'Dovetail evening', 'members_only' => true]);
        Event::factory()->create(['title' => 'Members night', 'members_only' => true, 'body' => '<p>We cut a dovetail</p>']);
        Event::factory()->create(['title' => 'Dovetail draft', 'published_at' => null]);
        Announcement::factory()->create(['title' => 'Dovetail news', 'is_public' => false, 'published_at' => now()->subHour()]);
        $post = Post::factory()->create(['title' => 'My first dovetail']);
        Post::factory()->create(['title' => 'Rude dovetail'])->forceFill(['hidden_at' => now()])->save();
        Conversation::about($post)->post($member, 'A sharp dovetail saw helps');
        $group = Group::factory()->private()->create(['name' => 'Bench builders']);
        $group->admit($insider);
        Conversation::about($group)->post($insider, 'The dovetail plan is secret');
        LibraryItem::factory()->for($group)->create(['title' => 'Dovetail plans', 'is_public' => true, 'approved_at' => now()]);
        Conversation::about(PrivateConversation::start($member, $other, 'Private dovetail'))->post($other, 'More dovetail');

        $this->assertSame(['Events' => ['Dovetail evening']], $this->found(null, 'dovetail'));
        $this->assertEqualsCanonicalizing([
            'Dovetail evening', 'Members night', 'My first dovetail', 'My first dovetail', 'Dovetail news',
        ], array_merge(...array_values($this->found($other, 'DOVETAIL'))));
        $this->assertContains('Dovetail plans', $this->found($insider, 'dovetail')['Resources']);
        $this->assertContains('Bench builders', $this->found($insider, 'dovetail')['Conversations']);

        // Every word has to be there, and signs with a meaning in a query have none here.
        $this->assertSame([], $this->found($other, 'dovetail zebra'));
        $this->assertSame([], $this->found($other, '%%'));

        $this->assertArrayNotHasKey('People', $this->found($member, $hidden->name));
        $this->actingAs($member)->get(route('search', ['q' => $other->name]))->assertOk()->assertSee('People')->assertSee($other->name);
    }

    public function test_a_question_that_was_asked_before_comes_up_while_writing(): void
    {
        $answered = Post::factory()->question()->create(['title' => 'Glue line keeps opening on oak']);
        $answered->solve();
        Post::factory()->question()->create(['title' => 'Which oak for a table?']);

        Livewire::actingAs(User::factory()->create())->test(PostEditor::class)
            ->set('type', PostType::query()->where('is_question', true)->value('id'))
            ->set('title', 'Why does my glue line open?')
            ->assertSee('Glue line keeps opening on oak')
            ->assertDontSee('Which oak');
    }

    /** @return array<string, array<int, string>> */
    private function found(?User $user, string $text): array
    {
        return array_map(fn ($rows): array => $rows->pluck('title')->all(), (new SiteSearch($user, $text))->sections());
    }
}
