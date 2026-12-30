<?php

namespace Tests\Feature;

use App\Enums\Delivery;
use App\Enums\NotificationTopic;
use App\Enums\Role;
use App\Filament\Community\Resources\Announcements\Pages\EditAnnouncement;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\NewsPublished;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class NewsEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_marked_news_is_emailed_once_when_it_is_published(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $suspended = User::factory()->suspended()->create();
        $marked = Announcement::factory()->create(['email_members' => true, 'published_at' => now()->addHour()]);
        Announcement::factory()->create();

        $this->artisan('news:send-emails');
        Notification::assertNothingSent();

        $this->travel(2)->hours();
        $this->artisan('news:send-emails');
        $this->artisan('news:send-emails');

        Notification::assertSentTimes(NewsPublished::class, 1);
        Notification::assertSentTo($member, fn (NewsPublished $sent): bool => $sent->announcement->is($marked));
        Notification::assertNotSentTo([$unverified, $suspended], NewsPublished::class);
    }

    public function test_news_taken_back_before_it_went_out_is_sent_when_published_again(): void
    {
        config(['queue.default' => 'database']);
        User::factory()->create();
        $news = Announcement::factory()->create(['email_members' => true]);

        $this->artisan('news:send-emails');
        $news->update(['published_at' => null]);
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 1024]);
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());

        $news->fresh()->update(['published_at' => now()]);
        $this->artisan('news:send-emails');
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 1024]);
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
    }

    public function test_news_taken_back_halfway_reaches_everyone_once(): void
    {
        config(['queue.default' => 'database']);
        $people = User::factory(3)->create();
        $news = Announcement::factory()->create(['email_members' => true]);
        $work = fn (array $options) => $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 1024, ...$options]);

        $this->artisan('news:send-emails');
        $work(['--max-jobs' => 2]);
        $news->update(['published_at' => null]);
        $work([]);
        $news->fresh()->update(['published_at' => now()]);
        $this->artisan('news:send-emails');
        $work([]);

        $this->assertEqualsCanonicalizing($people->pluck('email')->all(), Mail::mailer()->getSymfonyTransport()->messages()
            ->map(fn ($message) => $message->getOriginalMessage()->getTo()[0]->getAddress())->all());
        $this->assertSame([1, 1, 1], $people->map(fn (User $user): int => $user->notifications()->count())->all());
    }

    public function test_turning_the_email_off_stops_what_is_still_waiting_to_go_out(): void
    {
        config(['queue.default' => 'database']);
        User::factory(2)->create();
        $news = Announcement::factory()->create(['email_members' => true]);
        $this->artisan('news:send-emails');

        $news->update(['email_members' => false]);
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 1024]);

        $this->assertEmpty(Mail::mailer()->getSymfonyTransport()->messages());
        $this->assertNull($news->fresh()->emailed_at);
    }

    public function test_the_email_carries_the_whole_item_without_anything_unsafe(): void
    {
        User::factory()->create();
        User::factory()->create()->chooseDelivery(NotificationTopic::News, Delivery::Never);
        Announcement::factory()->create([
            'email_members' => true,
            'body' => "<p>Bring <strong>jigs</strong></p>\n\n<h2>Parking</h2><script>alert(1)</script>",
        ]);

        $this->artisan('news:send-emails');

        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $html = $messages->first()->getOriginalMessage()->getHtmlBody();
        $this->assertMatchesRegularExpression('~<strong[^>]*>jigs</strong>~', $html);
        $this->assertMatchesRegularExpression('~<h2[^>]*>Parking</h2>~', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
    }

    public function test_a_preview_goes_only_to_the_editor_and_does_not_use_up_the_send(): void
    {
        RoleModel::findOrCreate(Role::CommunityManager->value);
        $editor = User::factory()->create()->assignRole(Role::CommunityManager);
        User::factory()->create();
        $draft = Announcement::factory()->create(['email_members' => true, 'published_at' => null, 'title' => 'Bench night']);

        Filament::setCurrentPanel('community');
        Livewire::actingAs($editor)
            ->test(EditAnnouncement::class, ['record' => $draft->getRouteKey()])
            ->assertSee('Goes to 2 people')
            ->callAction('preview');

        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame('[Preview] Bench night', $messages->first()->getOriginalMessage()->getSubject());
        $this->assertSame($editor->email, $messages->first()->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertNull($draft->fresh()->emailed_at);
    }
}
