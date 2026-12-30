<?php

namespace Tests\Feature;

use App\Enums\Delivery;
use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Post;
use App\Models\User;
use App\Notifications\WeeklySummary;
use App\Support\WeeklyDigest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WeeklyDigestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Feature::WeeklyDigest->switch(true);
        Feature::Conversations->switch(true);
        Feature::Posts->switch(true);
        Feature::HoldFirstPosts->switch(false);
        $this->travelTo(Carbon::parse('2027-02-04 08:05')); // a Thursday
    }

    public function test_it_goes_out_once_on_its_day_to_people_who_want_it_and_only_when_something_happened(): void
    {
        Notification::fake();
        $reader = User::factory()->create();
        User::factory()->create()->chooseDelivery(NotificationTopic::WeeklySummary, Delivery::Never);
        User::factory()->unverified()->create();
        $event = Event::factory()->create(['starts_at' => now()->addDays(3)]);

        $this->travel(-1)->days();
        $this->artisan('digest:send');
        Notification::assertNothingSent();

        $this->travel(1)->days();
        $this->artisan('digest:send');
        $this->artisan('digest:send');
        Notification::assertSentTimes(WeeklySummary::class, 1);

        $event->cancel();
        $this->assertFalse((new WeeklySummary(now()))->shouldSend($reader, 'mail'));
    }

    public function test_it_holds_what_someone_chose_to_get_weekly_and_only_what_they_may_see(): void
    {
        $reader = User::factory()->create();
        $reader->chooseDelivery(NotificationTopic::Conversations, Delivery::Weekly);
        $writer = User::factory()->create(['name' => 'Wes "Oak" Writer']);
        $event = Event::factory()->create(['title' => 'Bench <b>Night</b>', 'starts_at' => now()->addDays(3)]);
        $event->register($reader);
        Mail::mailer()->getSymfonyTransport()->flush();

        Conversation::about($event)->post($writer, 'Bring clamps');
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());

        Post::factory()->question()->for($writer, 'author')->create(['title' => 'Which glue?']);
        Post::factory()->for($writer, 'author')->create(['title' => 'Held back', 'hidden_at' => now()]);
        $private = Announcement::factory()->create(['title' => 'Managers only', 'is_public' => false, 'published_at' => now()->subHour()]);
        $private->setLists(['user:'.$writer->id], []);
        Announcement::factory()->create(['title' => 'Long ago', 'published_at' => now()->subMonth()]);

        $titles = collect((new WeeklyDigest($reader, now()->subWeek()))->sections())->map->pluck('title')->map->all();
        $this->assertEquals(['For you' => ['Wes "Oak" Writer wrote in Bench <b>Night</b>'], 'Coming up' => ['Bench <b>Night</b>'], 'Can you help?' => ['Which glue?']], $titles->except('Say hello to')->all());

        $html = (string) (new WeeklySummary(now()->subWeek()))->toMail($reader)->render();
        $this->assertStringContainsString('Bench &lt;b&gt;Night&lt;/b&gt;', $html);
    }

    public function test_choosing_weekly_falls_back_to_right_away_when_there_is_no_summary(): void
    {
        $user = User::factory()->create();
        $this->post($user->notificationChoicesUrl(), ['choices' => ['news' => 'weekly', 'weekly_summary' => 'right_away']])->assertRedirect();
        $this->assertSame([Delivery::Weekly, Delivery::Weekly], [$user->fresh()->deliveryFor(NotificationTopic::News), $user->fresh()->deliveryFor(NotificationTopic::WeeklySummary)]);

        Feature::WeeklyDigest->switch(false);
        $this->assertTrue($user->fresh()->wantsEmailAbout(NotificationTopic::News));
    }
}
