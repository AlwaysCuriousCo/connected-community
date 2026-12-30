<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Member\Resources\Directory\Pages\ListDirectory;
use App\Models\Membership;
use App\Models\Taxonomy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class MemberDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private function createRoles(): void
    {
        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value);
        }
    }

    private function member(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        Membership::factory()->for($user)->create();

        return $user;
    }

    public function test_only_verified_unsuspended_members_who_opted_in_are_listed(): void
    {
        $listed = User::factory()->create(['directory_visible' => true]);
        $hidden = [
            User::factory()->create(['directory_visible' => false]),
            User::factory()->unverified()->create(['directory_visible' => true]),
            User::factory()->suspended()->create(['directory_visible' => true]),
        ];

        $this->actingAs($this->member());

        Livewire::test(ListDirectory::class)
            ->assertCanSeeTableRecords([$listed])
            ->assertCanNotSeeTableRecords($hidden);
    }

    public function test_email_addresses_never_reach_the_page(): void
    {
        User::factory()->create(['name' => 'Robin Turner', 'email' => 'robin-private@example.com', 'directory_visible' => true]);

        $this->actingAs($this->member())->get('/member/directory')
            ->assertOk()
            ->assertSee('Robin Turner')
            ->assertDontSee('robin-private@example.com');
    }

    public function test_the_directory_is_for_members_and_staff(): void
    {
        $this->createRoles();

        $this->actingAs(User::factory()->create())->get('/member/directory')->assertForbidden();
        $this->actingAs($this->member())->get('/member/directory')->assertOk();
        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager))->get('/member/directory')->assertOk();
    }

    public function test_members_can_be_filtered_by_skill(): void
    {
        $skills = Taxonomy::where('slug', 'skills')->sole();
        $cnc = User::factory()->create(['directory_visible' => true]);
        $cnc->terms()->attach($skills->termNamed('CNC'));
        $carver = User::factory()->create(['directory_visible' => true]);
        $carver->terms()->attach($skills->termNamed('Carving'));

        $this->actingAs($this->member());

        Livewire::test(ListDirectory::class)
            ->assertSee('All skills')
            ->filterTable('taxonomy_skills', [$skills->termNamed('CNC')->id])
            ->assertCanSeeTableRecords([$cnc])
            ->assertCanNotSeeTableRecords([$carver])
            ->resetTableFilters()
            ->searchTable('carving')
            ->assertCanSeeTableRecords([$carver])
            ->assertCanNotSeeTableRecords([$cnc]);
    }
}
