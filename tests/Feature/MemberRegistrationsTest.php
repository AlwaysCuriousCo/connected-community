<?php

namespace Tests\Feature;

use App\Filament\Member\Resources\Registrations\Pages\ListRegistrations;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Waitlisted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MemberRegistrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_opens_on_upcoming_confirmed_registrations(): void
    {
        $member = User::factory()->create();
        $upcoming = Registration::factory()->for($member)->for(Event::factory())->create();
        $waitlisted = Registration::factory()->for($member)->for(Event::factory())->create(['state' => Waitlisted::class]);
        $past = Registration::factory()->for($member)->for(Event::factory()->state(['starts_at' => now()->subWeek()]))->create();

        $this->actingAs($member);

        Livewire::test(ListRegistrations::class)
            ->assertCanSeeTableRecords([$upcoming])
            ->assertCanNotSeeTableRecords([$waitlisted, $past])
            ->removeTableFilters()
            ->assertCanSeeTableRecords([$upcoming, $waitlisted, $past]);
    }
}
