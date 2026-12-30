<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\PageEditor;
use App\Models\Page;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

/** Editing a page's content from the public site. */
class PageEditorTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        RoleModel::findOrCreate(Role::Treasurer->value);
        RoleModel::findOrCreate(Role::CommunityManager->value);
        $this->manager = User::factory()->create()->assignRole(Role::CommunityManager);
    }

    public function test_only_people_who_manage_pages_are_offered_the_editor(): void
    {
        $this->page();
        $member = User::factory()->create();
        $treasurer = User::factory()->create()->assignRole(Role::Treasurer);

        $this->get('/about')->assertOk()->assertDontSeeLivewire(PageEditor::class)->assertDontSee('edit-block', false);

        foreach ([$member, $treasurer] as $user) {
            $this->actingAs($user)->get('/about')->assertOk()->assertDontSeeLivewire(PageEditor::class)->assertDontSee('edit-block', false);
        }

        $this->actingAs($this->manager)->get('/about')->assertOk()->assertSeeLivewire(PageEditor::class)->assertSee('edit-block', false);
    }

    public function test_an_editor_left_open_stops_working_when_the_role_is_taken_away(): void
    {
        $page = $this->page();
        $editor = Livewire::actingAs($this->manager)->test(PageEditor::class, ['page' => $page])
            ->mountAction('editPage')
            ->fillForm(['title' => 'Changed']);

        $this->manager->removeRole(Role::CommunityManager);
        $this->actingAs($this->manager->fresh());
        $editor->callMountedAction();

        $this->assertSame('About', $page->fresh()->title);
    }

    public function test_the_whole_page_can_be_edited(): void
    {
        $page = $this->page();

        Livewire::actingAs($this->manager)->test(PageEditor::class, ['page' => $page])
            ->callAction('editPage', ['title' => 'About us', 'blocks' => [['type' => 'text', 'data' => ['key' => 'new', 'content' => '<p>Only this</p>']]]])
            ->assertHasNoErrors()
            ->assertRedirect($page->url());

        $page->refresh();
        $this->assertSame('About us', $page->title);
        $this->assertSame(['new'], Page::blockKeys($page->blocks));
        $this->assertSame('published', $page->status);
    }

    public function test_editing_a_block_inside_a_section_leaves_the_rest_alone(): void
    {
        $page = $this->page();
        $page->addMedia(UploadedFile::fake()->image('a.jpg'))->withCustomProperties(['block' => 'photo'])->toMediaCollection(Page::MEDIA_COLLECTION);

        $editor = Livewire::actingAs($this->manager)->test(PageEditor::class, ['page' => $page])
            ->mountAction('editBlock', ['key' => 'nested']);

        // Someone else changes another block while this one is open.
        $page->update(['blocks' => Page::replaceBlock($page->blocks, 'intro', ['type' => 'heading', 'data' => ['key' => 'intro', 'text' => 'Theirs', 'level' => 'h2']])]);

        $item = array_key_first($editor->get('mountedActions.0.data.blocks'));
        $editor->set("mountedActions.0.data.blocks.{$item}.data.text", 'Mine')
            ->callMountedAction()
            ->assertHasNoErrors()
            ->assertRedirect($page->url());

        $page->refresh();
        $this->assertSame('Theirs', Page::findBlock($page->blocks, 'intro')['data']['text']);
        $this->assertSame('Mine', Page::findBlock($page->blocks, 'nested')['data']['text']);
        $this->assertCount(1, $page->blockMedia('photo'));
    }

    public function test_an_image_can_be_replaced_from_its_own_block(): void
    {
        $page = $this->page();
        $old = $page->addMedia(UploadedFile::fake()->image('old.jpg'))->withCustomProperties(['block' => 'photo'])->toMediaCollection(Page::MEDIA_COLLECTION);

        $editor = Livewire::actingAs($this->manager)->test(PageEditor::class, ['page' => $page])
            ->mountAction('editBlock', ['key' => 'photo']);
        $item = array_key_first($editor->get('mountedActions.0.data.blocks'));
        $editor->set("mountedActions.0.data.blocks.{$item}.data.image", [])
            ->set("mountedActions.0.data.blocks.{$item}.data.image", [UploadedFile::fake()->image('new.png')])
            ->callMountedAction()
            ->assertHasNoErrors();

        $photos = $page->fresh()->blockMedia('photo');
        $this->assertCount(1, $photos);
        $this->assertNotSame($old->id, $photos->first()->id);
    }

    public function test_a_block_deleted_meanwhile_is_not_brought_back(): void
    {
        $page = $this->page();
        $editor = Livewire::actingAs($this->manager)->test(PageEditor::class, ['page' => $page])
            ->mountAction('editBlock', ['key' => 'intro']);

        $page->update(['blocks' => []]);
        $editor->callMountedAction()->assertNoRedirect();

        $this->assertSame([], $page->fresh()->blocks);
    }

    /** Livewire refuses fields nested deeper than config/livewire.php allows. */
    public function test_a_list_in_a_tab_in_a_section_can_be_edited(): void
    {
        $list = '<ul><li><p>One</p><ul><li><p>Two</p></li></ul></li></ul>';
        $page = Page::factory()->create(['blocks' => [['type' => 'section', 'data' => ['key' => 's', 'columns' => [
            ['type' => 'column', 'data' => ['key' => 'c', 'width' => 'full', 'blocks' => [
                ['type' => 'tabs', 'data' => ['key' => 't', 'tabs' => [['label' => 'Rules', 'content' => $list]]]],
            ]]],
        ]]]]]);

        $editor = Livewire::actingAs($this->manager)->test(PageEditor::class, ['page' => $page])->mountAction('editPage');
        $paths = array_keys(Arr::dot($editor->get('mountedActions.0.data.blocks')), 'Two', true);
        $this->assertCount(1, $paths);

        $editor->set("mountedActions.0.data.blocks.{$paths[0]}", 'Changed')->callMountedAction()->assertHasNoErrors();

        $this->assertStringContainsString('Changed', json_encode($page->fresh()->blocks));
    }

    private function page(): Page
    {
        return Page::factory()->create(['title' => 'About', 'slug' => 'about', 'blocks' => [
            ['type' => 'heading', 'data' => ['key' => 'intro', 'text' => 'Hello', 'level' => 'h2']],
            ['type' => 'image', 'data' => ['key' => 'photo', 'alt' => 'A shop']],
            ['type' => 'section', 'data' => ['key' => 'section', 'columns' => [
                ['type' => 'column', 'data' => ['key' => 'column', 'width' => 'full', 'blocks' => [
                    ['type' => 'heading', 'data' => ['key' => 'nested', 'text' => 'Inside', 'level' => 'h3']],
                ]]],
            ]]],
        ]]);
    }
}
