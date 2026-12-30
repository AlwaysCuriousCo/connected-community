<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Member\Auth\EditProfile;
use App\Filament\Member\Resources\Directory\Actions\ViewProfileAction;
use App\Filament\Member\Resources\Directory\Pages\ListDirectory;
use App\Models\Event;
use App\Models\Membership;
use App\Models\Post;
use App\Models\Registration;
use App\Models\Taxonomy;
use App\Models\User;
use App\Support\MemberProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_the_card_leaves_skills_to_the_profile_popup(): void
    {
        $skills = Taxonomy::where('slug', 'skills')->sole();
        $listed = User::factory()->create(['email' => 'robin-private@example.com', 'bio' => 'Bowls and spoons', 'directory_visible' => true]);
        $listed->terms()->attach($skills->termNamed('Marquetry'));
        $unlisted = User::factory()->create(['directory_visible' => false]);
        $this->actingAs($viewer = $this->member());

        Livewire::test(ListDirectory::class)
            ->assertDontSeeHtml('Everyone with Marquetry')
            ->mountTableAction(ViewProfileAction::NAME, $listed)
            ->assertMountedActionModalSee(['Marquetry', 'Bowls and spoons'])
            ->assertMountedActionModalDontSeeHtml('&lt;span')
            ->assertMountedActionModalDontSee('robin-private@example.com');

        $this->assertNull($unlisted->profileUrl($viewer));
        $this->assertNull($listed->profileUrl(User::factory()->create()));
        $this->get($listed->profileUrl($viewer))->assertOk();
    }

    public function test_the_popup_shows_only_what_the_viewer_could_find_elsewhere(): void
    {
        config(['community.membership' => 'account']);
        $listed = User::factory()->create(['directory_visible' => true]);
        $shown = Post::factory()->for($listed, 'author')->create(['title' => 'Walnut table']);
        Post::factory()->for($listed, 'author')->create(['title' => 'Held back'])->forceFill(['hidden_at' => now()])->save();
        $event = Event::factory()->create(['title' => 'Open shop night', 'starts_at' => now()->addWeek()]);
        Registration::factory()->for($event)->for($listed)->create();
        $viewer = User::factory()->create();

        $this->assertEmpty(MemberProfile::of($listed, $viewer)->posts());
        $this->assertEmpty(MemberProfile::of($listed, $viewer)->events());

        Feature::Conversations->switch(true);
        Feature::Posts->switch(true);
        Feature::Attendees->switch(true);

        $this->assertSame([$shown->id], MemberProfile::of($listed, $viewer)->posts()->modelKeys());
        $this->assertSame([$event->id], MemberProfile::of($listed, $viewer)->events()->modelKeys());
    }

    public function test_gallery_photos_are_added_in_the_profile_and_closed_to_outsiders(): void
    {
        config(['filesystems.resources' => 'local']);
        Storage::fake('local');
        $member = $this->member(['directory_visible' => true]);

        Livewire::actingAs($member)->test(EditProfile::class)
            ->fillForm(['photos' => [UploadedFile::fake()->image('bowl.jpg', 900, 600)]])
            ->call('save')
            ->assertHasNoFormErrors();

        $photo = $member->fresh()->getFirstMedia('photos');
        $this->assertSame('local', $photo->disk);
        $address = route('members.photo', [$member, $photo->id, 'small' => 1]);

        // Saving again without touching the photos keeps them.
        Livewire::test(EditProfile::class)->fillForm(['bio' => 'Bowls'])->call('save')->assertHasNoFormErrors();
        $this->assertCount(1, $member->fresh()->getMedia('photos'));

        $this->actingAs($this->member())->get($address)->assertOk();
        $this->actingAs(User::factory()->create())->get($address)->assertNotFound();
        $member->forceFill(['directory_visible' => false])->save();
        $this->actingAs($this->member())->get($address)->assertNotFound();
        $this->actingAs($member)->get($address)->assertOk();
        auth()->logout();
        $this->get($address)->assertNotFound();
    }
}
