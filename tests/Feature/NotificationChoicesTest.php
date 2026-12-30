<?php

namespace Tests\Feature;

use App\Enums\Delivery;
use App\Enums\NotificationTopic;
use App\Filament\Member\Auth\EditProfile;
use App\Models\User;
use App\Notifications\CommunityNotification;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationChoicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bell_always_rings_and_the_email_follows_the_choice(): void
    {
        $user = User::factory()->create();
        $user->notify($this->notification());

        $user->chooseDelivery(NotificationTopic::News, Delivery::Never);
        $user->notify($this->notification());
        User::factory()->unverified()->create()->notify($this->notification());
        User::factory()->suspended()->create()->notify($this->notification());

        $emails = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $emails);
        $headers = $emails->first()->getOriginalMessage()->getHeaders();
        $this->assertStringContainsString('/unsubscribe/', $headers->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $headers->get('List-Unsubscribe-Post')->getBodyAsString());
        $this->assertSame(2, $user->notifications()->count());
        $this->assertDatabaseCount('notifications', 3);
    }

    public function test_one_click_unsubscribe_needs_the_signed_link_and_a_post(): void
    {
        $user = User::factory()->create();
        $url = $user->unsubscribeUrl(NotificationTopic::News);

        $this->post(route('notifications.unsubscribe', [$user, 'news']))->assertForbidden();
        $this->get($url)->assertOk();
        $this->assertSame(Delivery::RightAway, $user->fresh()->deliveryFor(NotificationTopic::News));

        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertSame(Delivery::Never, $user->fresh()->deliveryFor(NotificationTopic::News));

        $this->post($user->notificationChoicesUrl(), ['choices' => ['news' => 'right_away']])->assertRedirect();
        $this->assertSame(Delivery::RightAway, $user->fresh()->deliveryFor(NotificationTopic::News));
    }

    public function test_opening_a_notification_reads_it_and_only_its_owner_can(): void
    {
        $user = User::factory()->create();
        $user->notify($this->notification('<b>Tools</b> & more'));
        $id = $user->notifications()->value('id');

        $this->actingAs(User::factory()->create())->get(route('notifications.open', $id))->assertNotFound();

        $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('<b>Tools</b> & more');
        $this->get('/member')->assertOk();
        $this->get(route('notifications.open', $id))->assertRedirect(route('news.index'));
        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_members_set_the_same_choices_in_their_profile(): void
    {
        $user = User::factory()->create();

        Filament::setCurrentPanel('member');
        $profile = Livewire::actingAs($user)->test(EditProfile::class)->assertSee('What we email you');

        $profile->call('save')->assertHasNoErrors();
        $this->assertNull($user->fresh()->notification_choices);

        $profile->fillForm(['delivery_news' => 'never'])->call('save')->assertHasNoErrors();
        $this->assertSame(Delivery::Never, $user->fresh()->deliveryFor(NotificationTopic::News));
    }

    private function notification(string $title = 'Shop news'): CommunityNotification
    {
        return new SampleNews($title);
    }
}

class SampleNews extends CommunityNotification
{
    public function __construct(private string $text)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::News;
    }

    protected function title(User $notifiable): string
    {
        return $this->text;
    }

    protected function url(User $notifiable): string
    {
        return route('news.index');
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        return $message->line('Hello');
    }
}
