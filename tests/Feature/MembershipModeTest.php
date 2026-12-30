<?php

namespace Tests\Feature;

use App\Enums\MembershipMode;
use App\Enums\Role;
use App\Models\Event;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Page;
use App\Models\User;
use App\States\Registration\Confirmed;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_mode_needs_an_active_membership(): void
    {
        config(['community.membership' => 'paid']);
        $member = User::factory()->create();
        Membership::factory()->for($member)->create();

        $this->assertTrue($member->isMember());
        $this->assertFalse(User::factory()->create()->isMember());
    }

    public function test_account_mode_makes_every_verified_account_a_member(): void
    {
        config(['community.membership' => 'account']);
        $event = Event::factory()->membersOnly()->create();
        $unverified = User::factory()->unverified()->create();

        $this->assertTrue($event->register(User::factory()->create())->state->equals(Confirmed::class));
        $this->assertFalse($unverified->isMember());
        $this->assertStringContainsString('Verify your email', $event->ineligibilityReason($unverified));
    }

    public function test_an_unknown_mode_falls_back_to_paid(): void
    {
        config(['community.membership' => 'acount']);

        $this->assertSame(MembershipMode::Paid, MembershipMode::current());
        $this->assertFalse(User::factory()->create()->isMember());
    }

    public function test_account_mode_turns_off_plans_and_finance(): void
    {
        config(['community.membership' => 'account']);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(0, MembershipPlan::count());

        MembershipPlan::factory()->create(['name' => 'Shop plan']);
        Page::factory()->create(['slug' => 'join', 'blocks' => [['type' => 'plans', 'data' => ['key' => 'p', 'heading' => 'Pick a plan']]]]);
        $this->get('/join')->assertOk()->assertDontSee('Pick a plan')->assertDontSee('Shop plan');

        $admin = User::factory()->create()->assignRole(Role::Admin);
        $this->actingAs($admin)->get('/finance')->assertForbidden();
        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->get('/admin/membership-plans')->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole(Role::Treasurer))->get('/admin')->assertForbidden();
    }
}
