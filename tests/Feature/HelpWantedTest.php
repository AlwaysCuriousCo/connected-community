<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Community\Resources\Events\Pages\EditEvent;
use App\Filament\Community\Resources\Events\RelationManagers\HelpSlotsRelationManager;
use App\Livewire\HelpWanted;
use App\Models\Event;
use App\Models\HelpSlot;
use App\Models\User;
use App\Notifications\HelperNotice;
use App\Notifications\HelperWithdrew;
use App\Support\MemberHome;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class HelpWantedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Feature::HelpWanted->switch(true);
        RoleModel::findOrCreate(Role::CommunityManager->value);
    }

    public function test_a_member_takes_on_a_job_and_backs_out(): void
    {
        Notification::fake();
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $event = Event::factory()->create(['starts_at' => now()->addWeek()]);
        Filament::setCurrentPanel('community');
        Livewire::actingAs($manager)->test(HelpSlotsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->callTableAction('create', data: ['title' => 'Bring a jig', 'needed' => 1])->assertHasNoTableActionErrors();
        $slot = $event->helpSlots()->sole();

        [$sam, $kim] = User::factory()->count(2)->create();
        $this->assertCount(1, (new MemberHome($sam))->handsNeeded());
        Livewire::actingAs($sam)->test(HelpWanted::class, ['event' => $event])->call('claim', $slot->id)->assertHasNoErrors()->assertSee('You');
        Notification::assertSentTo($sam, HelperNotice::class);
        $this->assertCount(0, (new MemberHome($kim))->handsNeeded());

        // Only one was needed, also for somebody whose page still shows it open.
        Livewire::actingAs($kim)->test(HelpWanted::class, ['event' => $event])->call('claim', $slot->id)->assertHasErrors('help');
        Livewire::test(HelpWanted::class, ['event' => $event])->call('withdraw', $slot->id);
        $this->assertSame([$sam->id], $slot->offers()->pluck('user_id')->all());

        Livewire::actingAs($sam)->test(HelpWanted::class, ['event' => $event])->call('withdraw', $slot->id);
        $this->assertSame(0, $slot->offers()->count());
        Notification::assertSentTo($manager, HelperWithdrew::class);
        Notification::assertNotSentTo($kim, HelperNotice::class);
    }

    public function test_only_members_can_help_and_hidden_people_stay_unnamed(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->addWeek(), 'members_only' => false]);
        $slot = HelpSlot::factory()->for($event)->create(['needed' => 3]);
        $slot->assign(User::factory()->create(['name' => 'Hidden Helper', 'directory_visible' => false]));

        $this->get(route('events.show', $event))->assertOk()->assertSee($slot->title)->assertDontSee('A member');
        Livewire::test(HelpWanted::class, ['event' => $event])->call('claim', $slot->id)->assertForbidden();
        Livewire::actingAs(User::factory()->unverified()->create())->test(HelpWanted::class, ['event' => $event])->call('claim', $slot->id)->assertForbidden();
        Livewire::actingAs(User::factory()->create())->test(HelpWanted::class, ['event' => $event])->assertSee('A member')->assertDontSee('Hidden Helper');
    }

    public function test_helpers_hear_once_about_what_they_need_to_know(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->addWeek()]);
        $helper = User::factory()->create();
        $registered = User::factory()->create();
        $slots = HelpSlot::factory()->for($event)->count(2)->create(['needed' => 2]);
        $slots->each->assign($helper);
        $slots->first()->assign($registered);
        $event->update(['registration_open' => true]);
        $event->register($registered);

        Mail::getSymfonyTransport()->flush();
        $event->update(['starts_at' => now()->addDays(8)]);
        // One each, whatever they do there: the person with a seat hears as before.
        $this->assertEqualsCanonicalizing([$helper->email, $registered->email], $this->recipients());
        // Queued again by accident: they know already.
        $registered->notify(new HelperNotice($event, HelperNotice::CONFIRMED));
        $this->assertSame([], $this->recipients());

        $this->travelTo($event->starts_at->copy()->subHours(47));
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->assertEqualsCanonicalizing([$helper->email, $registered->email], $this->recipients());

        $this->assertFalse($event->canBeDeleted());
        $event->cancel('Snow');
        $this->assertEqualsCanonicalizing([$helper->email, $registered->email], $this->recipients());
    }

    public function test_a_helper_from_before_publishing_is_told_and_a_suspended_one_makes_room(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->addWeek(), 'published_at' => null]);
        $slot = HelpSlot::factory()->for($event)->create();
        [$first, $second] = User::factory()->count(2)->create();
        $slot->assign($first);
        $this->assertSame([], $this->recipients());

        $this->travel(1)->hours();
        $event->update(['published_at' => now()]);
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->assertSame([$first->email], $this->recipients());

        $first->suspend();
        $slot->fresh()->assign($second);
        $first->reinstate();
        $this->assertSame([$second->id], $slot->offers()->pluck('user_id')->all());
    }

    public function test_a_copy_of_an_event_has_its_jobs_but_not_its_helpers(): void
    {
        $slot = HelpSlot::factory()->for(Event::factory()->state(['starts_at' => now()->addWeek()]))->create();
        $slot->assign(User::factory()->create());

        $copy = $slot->event->duplicate(now()->addMonth());

        $this->assertSame([$slot->title], $copy->helpSlots->pluck('title')->all());
        $this->assertTrue($copy->helpOffers()->doesntExist());
    }

    /** @return array<int, string> */
    private function recipients(): array
    {
        $transport = Mail::getSymfonyTransport();
        $recipients = $transport->messages()->map(fn ($mail): string => $mail->getEnvelope()->getRecipients()[0]->getAddress())->all();
        $transport->flush();

        return $recipients;
    }
}
