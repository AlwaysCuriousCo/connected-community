<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Community\Resources\Skills\Pages\ManageSkills;
use App\Filament\Member\Auth\EditProfile;
use App\Filament\Member\Resources\Directory\Pages\ListDirectory;
use App\Models\Membership;
use App\Models\Skill;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $cnc = User::factory()->create(['directory_visible' => true]);
        $cnc->skills()->attach(Skill::named('CNC'));
        $carver = User::factory()->create(['directory_visible' => true]);
        $carver->skills()->attach(Skill::named('Carving'));

        $this->actingAs($this->member());

        Livewire::test(ListDirectory::class)
            ->filterTable('skills', [Skill::named('CNC')->id])
            ->assertCanSeeTableRecords([$cnc])
            ->assertCanNotSeeTableRecords([$carver]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function spellingsOfCnc(): array
    {
        return ['lower case' => ['cnc'], 'mixed case' => ['Cnc'], 'spaced' => [' C N C '], 'punctuated' => ['C.N.C.']];
    }

    #[DataProvider('spellingsOfCnc')]
    public function test_spelling_variants_find_the_same_skill(string $spelling): void
    {
        $count = Skill::count();

        $this->assertSame('CNC', Skill::named($spelling)->name);
        $this->assertSame($count, Skill::count());
    }

    public function test_the_matching_key_always_fits_its_column(): void
    {
        $this->assertSame(255, strlen(Skill::named(str_repeat('ß', 200))->normalized_name));
    }

    public function test_a_member_can_pick_a_skill_and_propose_a_new_one(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member);
        $cnc = Skill::named('CNC');

        Livewire::test(EditProfile::class)
            ->fillForm(['skills' => [$cnc->id]])
            ->callAction(TestAction::make('createOption')->schemaComponent('skills'), ['name' => 'Bowl  turning'])
            ->assertHasNoFormErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(['CNC', 'Bowl turning'], $member->skills()->pluck('name')->all());
    }

    public function test_merging_moves_members_without_duplicating_them(): void
    {
        $keep = Skill::named('CNC');
        $duplicate = Skill::named('CNC routing');
        $both = User::factory()->create();
        $both->skills()->attach([$keep->id, $duplicate->id]);
        $one = User::factory()->create();
        $one->skills()->attach($duplicate);

        $this->createRoles();
        Filament::setCurrentPanel('community');
        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager));

        Livewire::test(ManageSkills::class)
            ->callAction(TestAction::make('merge')->table($duplicate), ['target' => $keep->id])
            ->assertHasNoFormErrors()
            ->assertNotified('Skills merged');

        $this->assertModelMissing($duplicate);
        $this->assertEqualsCanonicalizing([$both->id, $one->id], $keep->users()->pluck('users.id')->all());
    }

    public function test_a_skill_cannot_be_renamed_to_match_another(): void
    {
        $this->createRoles();
        Filament::setCurrentPanel('community');
        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager));
        Skill::named('CNC');
        $other = Skill::factory()->create();

        Livewire::test(ManageSkills::class)
            ->callAction(TestAction::make('edit')->table($other), ['name' => 'c n c'])
            ->assertHasFormErrors(['name']);
    }

    public function test_existing_free_text_skills_are_converted(): void
    {
        $migration = require database_path('migrations/2026_12_30_150000_create_skills_table.php');
        $migration->down();
        $this->assertTrue(Schema::hasColumn('users', 'skills'));

        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['skills' => 'cnc, Wood Turning; Spoon carving, CNC,']);
        $migration->up();

        $this->assertEqualsCanonicalizing(['CNC', 'Woodturning', 'Spoon carving'], $user->skills()->pluck('name')->all());
    }
}
