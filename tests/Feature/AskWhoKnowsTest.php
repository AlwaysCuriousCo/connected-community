<?php

namespace Tests\Feature;

use App\Enums\Delivery;
use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Enums\Role;
use App\Enums\TaxonomySubject;
use App\Livewire\PostEditor;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\PostType;
use App\Models\Taxonomy;
use App\Models\User;
use App\Notifications\QuestionAsked;
use App\Notifications\QuestionWaiting;
use App\Notifications\SkillQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class AskWhoKnowsTest extends TestCase
{
    use RefreshDatabase;

    private Taxonomy $skills;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Notification::fake();
        array_map(fn (Feature $feature) => $feature->switch(true), [Feature::Conversations, Feature::Posts, Feature::AskWhoKnows]);
        Feature::HoldFirstPosts->switch(false);
        RoleModel::findOrCreate(Role::CommunityManager->value);
        $this->skills = Taxonomy::factory()->create(['applies_to' => TaxonomySubject::Members]);
        $this->travelTo(now()->setTime(10, 0));
    }

    private function knows(string $skill): User
    {
        return tap(User::factory()->create())->syncTerms($this->skills, [$this->skills->termNamed($skill)->id]);
    }

    private function ask(string $title): Post
    {
        Livewire::actingAs(User::factory()->create())->test(PostEditor::class)
            ->set('type', PostType::query()->where('is_question', true)->value('id'))
            ->set(['title' => $title, 'body' => 'Help'])
            ->set('skill', $this->skills->termNamed('Turning')->id)
            ->call('save')->assertHasNoErrors();

        return Post::query()->latest('id')->first();
    }

    public function test_a_few_people_who_know_are_asked_in_turn_and_never_too_often(): void
    {
        $people = collect(range(1, 6))->map(fn (): User => $this->knows('Turning'));
        $refused = $this->knows('Turning');
        $refused->chooseDelivery(NotificationTopic::SkillQuestions, Delivery::Never);
        $other = $this->knows('Carving');

        $this->ask('First');
        $this->assertSame($people->take(5)->pluck('id')->all(), Notification::sent($people->first(), SkillQuestion::class)->first()->post->invites()->orderBy('user_id')->pluck('user_id')->all());

        $second = $this->ask('Second');
        $this->assertSame([$people->last()->id], $second->invites()->pluck('user_id')->all());
        Notification::assertNotSentTo([$refused, $other], SkillQuestion::class);
    }

    public function test_an_unanswered_question_is_followed_up_once(): void
    {
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $answered = $this->ask('Answered');
        $waiting = $this->ask('Waiting');
        Conversation::about($answered)->post(User::factory()->create(), 'Try this');
        Conversation::about($waiting)->post($waiting->author, 'Anyone?');
        $helper = $this->knows('Turning');

        $this->travel(25)->hours();
        $this->artisan('questions:follow-up');
        $this->artisan('questions:follow-up');

        Notification::assertSentToTimes($manager, QuestionWaiting::class, 1);
        Notification::assertSentTo($manager, fn (QuestionWaiting $sent): bool => $sent->post->is($waiting));
        Notification::assertSentToTimes($helper, SkillQuestion::class, 1);
    }

    public function test_the_day_starts_when_members_can_see_the_question(): void
    {
        Feature::HoldFirstPosts->switch(true);
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $question = $this->ask('First ever');

        $this->travel(25)->hours();
        $question->approve($manager);
        $this->artisan('questions:follow-up');
        Notification::assertNotSentTo($manager, QuestionWaiting::class);

        $suspended = User::factory()->create();
        $suspended->trust();
        Conversation::about($question)->post($suspended, 'Buy my glue');
        $suspended->suspend();
        $this->travel(25)->hours();
        $this->artisan('questions:follow-up');
        Notification::assertSentTo($manager, QuestionWaiting::class);
    }

    public function test_changing_what_a_post_is(): void
    {
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $types = PostType::query()->where(['is_greeting' => false, 'is_exchange' => false])->pluck('id', 'is_question');
        $post = Post::factory()->create(['post_type_id' => $types[0]]);
        $change = fn (int $type) => Livewire::actingAs($post->author)->test(PostEditor::class, ['post' => $post->fresh()])->set('type', $type)->set('skill', $this->skills->termNamed('Turning')->id)->call('save')->assertHasNoErrors();

        $change($types[1]);
        Notification::assertSentToTimes($manager, QuestionAsked::class, 1);
        $this->assertCount(1, $post->terms()->get());

        // The same when it changed while an organizer had hidden it.
        $hidden = Post::factory()->create(['post_type_id' => $types[0]]);
        $hidden->hide($manager);
        $hidden->update(['post_type_id' => $types[1]]);
        $hidden->fresh()->approve($manager);
        Notification::assertSentToTimes($manager, QuestionAsked::class, 2);

        $change($types[0]);
        $this->assertCount(0, $post->terms()->get());
    }
}
