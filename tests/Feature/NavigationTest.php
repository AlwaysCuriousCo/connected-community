<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Community\Resources\Pages\Pages\CreatePage;
use App\Filament\Community\Resources\Pages\Pages\EditPage;
use App\Models\Page;
use App\Models\User;
use App\Support\Navigation;
use Database\Seeders\SponsorsPageSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_pages_follow_the_built_in_sections_in_menu_order(): void
    {
        Page::factory()->create(['title' => 'Join', 'show_in_nav' => true, 'nav_order' => 20]);
        Page::factory()->create(['title' => 'Sponsors', 'show_in_nav' => true, 'nav_order' => 10]);
        Page::factory()->create(['title' => 'Unlisted']);
        Page::factory()->draft()->create(['title' => 'Draft', 'show_in_nav' => true]);
        Page::factory()->create(['title' => 'Scheduled', 'show_in_nav' => true, 'published_at' => now()->addDay()]);

        $labels = Navigation::items()->pluck('label')->reject('Resources')->values()->all();

        $this->assertSame(['Events', 'News', 'Sponsors', 'Join'], $labels);
    }

    public function test_resources_appears_after_news_once_its_route_exists(): void
    {
        if (! Route::has('resources.index')) {
            Route::get('/resources', fn () => '')->name('resources.index');
            Route::getRoutes()->refreshNameLookups();
        }

        Page::factory()->create(['title' => 'Sponsors', 'show_in_nav' => true]);

        $this->assertSame(['Events', 'News', 'Resources', 'Sponsors'], Navigation::items()->pluck('label')->all());
    }

    public function test_desktop_and_mobile_menus_both_link_the_page_and_mark_it_current(): void
    {
        $page = Page::factory()->create(['title' => 'Sponsors', 'show_in_nav' => true]);

        $html = $this->get($page->url())->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'href="'.$page->url().'" ') - substr_count($html, 'rel="canonical" href="'.$page->url().'" '));
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    public function test_guest_only_pages_leave_the_menu_after_sign_in(): void
    {
        Page::factory()->create(['title' => 'Join', 'show_in_nav' => true, 'nav_guests_only' => true]);

        $this->assertContains('Join', Navigation::items()->pluck('label'));

        $this->actingAs(User::factory()->create());

        $this->assertNotContains('Join', Navigation::items()->pluck('label'));
    }

    public function test_editors_add_a_page_to_the_menu_and_copies_stay_out_of_it(): void
    {
        $this->actingAsEditor();

        Livewire::test(CreatePage::class)
            ->fillForm(['title' => 'Sponsors', 'slug' => 'sponsors', 'status' => 'published', 'published_at' => now(), 'show_in_nav' => true])
            ->fillForm(['nav_order' => 5, 'nav_guests_only' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $page = Page::firstWhere('slug', 'sponsors');
        $this->assertTrue($page->show_in_nav);
        $this->assertSame(5, $page->nav_order);
        $this->assertTrue($page->nav_guests_only);

        Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])->callAction('replicate')->assertHasNoErrors();

        $this->assertFalse(Page::firstWhere('slug', 'copy-of-sponsors')->show_in_nav);
    }

    public function test_the_sponsors_seeder_drafts_a_page_with_links_and_keeps_later_edits(): void
    {
        $this->seed(SponsorsPageSeeder::class);

        $page = Page::firstWhere('slug', 'sponsors');
        $this->assertFalse($page->isPublished());

        $page->update(['status' => 'published', 'published_at' => now()->subMinute(), 'title' => 'Our sponsors']);
        $this->seed(SponsorsPageSeeder::class);

        $this->get('/sponsors')->assertOk()
            ->assertSee('Our sponsors')
            ->assertSee('href="https://www.woodcraft.com/pages/store/richmond"', false)
            ->assertSee('href="https://alwayscurious.co"', false);
    }

    public function test_gallery_images_link_out_and_can_show_the_whole_logo(): void
    {
        Storage::fake('public');
        $this->actingAsEditor();

        $image = fn () => [UploadedFile::fake()->image('logo.png', 600, 200)];

        Livewire::test(CreatePage::class)
            ->fillForm([
                'title' => 'Logos', 'slug' => 'logos', 'status' => 'published', 'published_at' => now(),
                'blocks' => [['type' => 'gallery', 'data' => ['key' => 'g', 'fit' => 'contain', 'items' => [
                    ['key' => 'linked', 'image' => $image(), 'alt' => 'Linked', 'link' => 'HTTPS://example.com/sponsor'],
                    ['key' => 'plain', 'image' => $image(), 'alt' => 'Plain'],
                ]]]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $page = Page::firstWhere('slug', 'logos');

        $this->get('/logos')->assertOk()
            ->assertSee('object-contain', false)
            ->assertSee('href="HTTPS://example.com/sponsor"  target="_blank"', false)
            ->assertSee('src="'.$page->blockMedia('plain')->first()->getUrl().'"', false)
            ->assertSee('href="'.$page->blockMedia('plain')->first()->getUrl().'"', false);
    }

    private function actingAsEditor(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('community'));
        RoleModel::findOrCreate(Role::CommunityManager->value);
        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager));
    }
}
