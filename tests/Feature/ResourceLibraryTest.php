<?php

namespace Tests\Feature;

use App\Enums\ResourceCategory;
use App\Enums\ResourceType;
use App\Enums\Role;
use App\Filament\Community\Resources\Library\Pages\CreateLibraryItem;
use App\Filament\Community\Resources\Library\Pages\EditLibraryItem;
use App\Filament\Community\Resources\Library\Pages\ListLibraryItems;
use App\Filament\Member\Resources\Library\Pages\CreateSharedFile;
use App\Filament\Member\Resources\Library\Pages\ListSharedFiles;
use App\Models\Event;
use App\Models\LibraryItem;
use App\Models\Membership;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class ResourceLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.resources' => 'local']);
        Storage::fake('local');
        Storage::fake('public');
        RoleModel::findOrCreate(Role::Admin->value);
        RoleModel::findOrCreate(Role::CommunityManager->value);
    }

    private function member(): User
    {
        return User::factory()->has(Membership::factory())->create();
    }

    private function manager(): User
    {
        return User::factory()->create()->assignRole(Role::CommunityManager);
    }

    private function pdf(string $name = 'slides.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function fileResource(array $attributes = []): LibraryItem
    {
        $resource = LibraryItem::factory()->file()->create(['title' => 'January Slides', ...$attributes]);
        $resource->addMedia($this->pdf())->toMediaCollection(LibraryItem::MEDIA_COLLECTION);

        return $resource->refresh();
    }

    public function test_the_library_lists_only_what_each_visitor_may_see(): void
    {
        LibraryItem::factory()->create(['title' => 'Public Guide']);
        LibraryItem::factory()->membersOnly()->create(['title' => 'Member Guide', 'url' => 'https://drive.example.com/secret']);
        LibraryItem::factory()->pending()->create(['title' => 'Unreviewed Guide']);

        $this->get('/resources')
            ->assertOk()
            ->assertSee('Public Guide')
            ->assertDontSee('Member Guide')
            ->assertDontSee('drive.example.com/secret')
            ->assertDontSee('Unreviewed Guide')
            ->assertSee('Sign in to see them');

        $this->actingAs($this->member())->get('/resources')
            ->assertSee('Public Guide')
            ->assertSee('Member Guide')
            ->assertDontSee('Unreviewed Guide')
            ->assertDontSee('Some resources are for members only.');
    }

    public function test_the_library_filters_by_category(): void
    {
        LibraryItem::factory()->create(['title' => 'A Link']);
        LibraryItem::factory()->create(['title' => 'A Reference', 'category' => ResourceCategory::Reference]);

        $this->get('/resources?category=reference')->assertSee('A Reference')->assertDontSee('A Link');
        $this->get('/resources?category=nonsense')->assertOk()->assertSee('A Link');
    }

    public function test_members_only_files_are_served_through_a_permission_check(): void
    {
        $resource = $this->fileResource(['is_public' => false]);

        $this->assertSame('local', $resource->file()->disk);
        Storage::disk('local')->assertExists($resource->file()->getPathRelativeToRoot());

        $this->get(route('resources.file', $resource))->assertNotFound();
        $this->actingAs(User::factory()->unverified()->create())->get(route('resources.file', $resource))->assertNotFound();

        $response = $this->actingAs($this->member())->get(route('resources.file', $resource))->assertOk();
        $this->assertStringContainsString('inline; filename=january-slides.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_guests_can_open_public_files(): void
    {
        $this->get(route('resources.file', $this->fileResource()))->assertOk();
    }

    public function test_pending_files_open_only_for_their_submitter_and_managers(): void
    {
        $submitter = User::factory()->create();
        $url = route('resources.file', $this->fileResource(['approved_at' => null, 'submitted_by' => $submitter->id]));

        $this->get($url)->assertNotFound();
        $this->actingAs($this->member())->get($url)->assertNotFound();
        $this->actingAs($submitter)->get($url)->assertOk();
        $this->actingAs($this->manager())->get($url)->assertOk();
    }

    public function test_links_have_no_file_route(): void
    {
        $this->get(route('resources.file', LibraryItem::factory()->create()))->assertNotFound();
    }

    public function test_a_member_drops_a_file_and_a_manager_approves_it(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->subWeek()]);
        $member = $this->member();

        Livewire::actingAs($member)
            ->test(CreateSharedFile::class)
            ->fillForm([
                'type' => ResourceType::File->value,
                'file' => $this->pdf(),
                'title' => 'Dovetail Slides',
                'category' => ResourceCategory::Slides->value,
                'event_id' => $event->id,
                'is_public' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $resource = LibraryItem::sole();
        $this->assertTrue($resource->submitter->is($member));
        $this->assertFalse($resource->isApproved());
        $this->assertSame('local', $resource->file()->disk);
        $this->get(route('events.show', $event))->assertOk()->assertDontSee('Dovetail Slides');

        Filament::setCurrentPanel('community');
        Livewire::actingAs($this->manager())
            ->test(ListLibraryItems::class)
            ->assertCanSeeTableRecords([$resource])
            ->callTableAction('approve', $resource);

        $this->assertTrue($resource->refresh()->isApproved());
        auth()->logout();
        $this->get('/resources')->assertSee('Dovetail Slides');
        $this->get(route('events.show', $event))->assertSee('Files and links')->assertSee('Dovetail Slides');
    }

    public function test_the_event_page_keeps_members_only_files_from_guests(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->subWeek()]);
        LibraryItem::factory()->membersOnly()->for($event)->create(['title' => 'Member Handout']);

        $this->get(route('events.show', $event))->assertOk()->assertDontSee('Member Handout')->assertDontSee('Files and links');
        $this->actingAs($this->member())->get(route('events.show', $event))->assertSee('Member Handout');
    }

    public function test_the_form_rejects_unsafe_uploads_and_links(): void
    {
        $form = Livewire::actingAs($this->member())->test(CreateSharedFile::class);

        $form->fillForm([
            'type' => ResourceType::File->value,
            'file' => UploadedFile::fake()->createWithContent('page.html', '<html><script>alert(1)</script></html>'),
            'title' => 'Bad file',
            'category' => ResourceCategory::Slides->value,
        ])->call('create')->assertHasFormErrors(['file']);

        $form->fillForm(['type' => ResourceType::Link->value, 'url' => 'javascript://example.com/%0aalert(1)'])
            ->call('create')->assertHasFormErrors(['url']);

        $this->assertSame(0, LibraryItem::count());
    }

    public function test_members_see_and_withdraw_only_their_own_pending_items(): void
    {
        $member = $this->member();
        $mine = LibraryItem::factory()->pending()->create(['submitted_by' => $member->id]);
        $published = LibraryItem::factory()->create(['submitted_by' => $member->id]);
        $theirs = LibraryItem::factory()->pending()->create(['submitted_by' => User::factory()->create()->id]);

        Livewire::actingAs($member)
            ->test(ListSharedFiles::class)
            ->assertCanSeeTableRecords([$mine, $published])
            ->assertCanNotSeeTableRecords([$theirs])
            ->assertTableActionHidden('withdraw', $published)
            ->callTableAction('withdraw', $mine);

        $this->assertModelMissing($mine);
    }

    public function test_what_a_manager_adds_goes_straight_into_the_library(): void
    {
        Filament::setCurrentPanel('community');

        Livewire::actingAs($this->manager())
            ->test(CreateLibraryItem::class)
            ->fillForm([
                'type' => ResourceType::Link->value,
                'url' => 'https://docs.google.com/document/d/abc',
                'title' => 'Shop Rules',
                'category' => ResourceCategory::Links->value,
                'is_public' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        auth()->logout();
        $this->get('/resources')->assertSee('Shop Rules')->assertSee('docs.google.com');
    }

    public function test_switching_a_file_to_a_link_removes_the_file(): void
    {
        $resource = $this->fileResource();
        $path = $resource->file()->getPathRelativeToRoot();
        Filament::setCurrentPanel('community');

        Livewire::actingAs($this->manager())
            ->test(EditLibraryItem::class, ['record' => $resource->getKey()])
            ->fillForm(['type' => ResourceType::Link->value, 'url' => 'https://example.com/slides'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($resource->refresh()->file());
        $this->assertSame('https://example.com/slides', $resource->openUrl());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_without_a_private_disk_the_library_takes_links_only(): void
    {
        config(['filesystems.resources' => null]);

        $form = Livewire::actingAs($this->member())->test(CreateSharedFile::class)
            ->assertFormFieldHidden('file')
            ->fillForm(['title' => 'A video', 'category' => ResourceCategory::Links->value, 'url' => 'https://example.com/video']);

        $form->fillForm(['type' => ResourceType::File->value])->call('create')->assertHasFormErrors(['type']);
        $form->fillForm(['type' => ResourceType::Link->value])->call('create')->assertHasNoFormErrors();
    }

    public function test_every_verified_account_sees_members_only_items_when_there_are_no_dues(): void
    {
        config(['community.membership' => 'account']);
        LibraryItem::factory()->membersOnly()->create(['title' => 'Member Guide']);

        $this->actingAs(User::factory()->unverified()->create())->get('/resources')->assertDontSee('Member Guide');
        $this->actingAs(User::factory()->create())->get('/resources')->assertSee('Member Guide');
    }

    public function test_uploads_wait_on_the_private_disk_when_none_is_configured(): void
    {
        $original = env('RESOURCES_DISK');
        unset($_SERVER['RESOURCES_DISK'], $_ENV['RESOURCES_DISK']);
        putenv('RESOURCES_DISK');

        try {
            $filesystems = require config_path('filesystems.php');
            $livewire = require config_path('livewire.php');
        } finally {
            if ($original !== null) {
                $_SERVER['RESOURCES_DISK'] = $_ENV['RESOURCES_DISK'] = $original;
                putenv("RESOURCES_DISK={$original}");
            }
        }

        $this->assertSame('local', $filesystems['resources']);
        $this->assertSame('local', $livewire['temporary_file_upload']['disk']);
    }

    public function test_uploads_up_to_the_same_size_pass_every_limit(): void
    {
        $this->assertContains('max:'.intdiv(config('media-library.max_file_size'), 1024), config('livewire.temporary_file_upload.rules'));
    }
}
