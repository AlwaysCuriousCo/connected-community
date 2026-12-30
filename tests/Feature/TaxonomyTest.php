<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TaxonomySubject;
use App\Filament\Admin\Resources\Taxonomies\Pages\ManageTaxonomies;
use App\Filament\Community\Pages\ManageTerms;
use App\Filament\Community\Resources\Events\Pages\CreateEvent;
use App\Filament\Community\Resources\Events\Pages\EditEvent;
use App\Filament\Member\Auth\EditProfile;
use App\Filament\Member\Resources\Directory\Pages\ListDirectory;
use App\Models\Event;
use App\Models\Taxonomy;
use App\Models\Term;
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

class TaxonomyTest extends TestCase
{
    use RefreshDatabase;

    private function skills(): Taxonomy
    {
        return Taxonomy::where('slug', 'skills')->sole();
    }

    private function categories(): Taxonomy
    {
        return Taxonomy::where('slug', 'category')->sole();
    }

    private function signInAs(Role $role, string $panel): User
    {
        foreach (Role::cases() as $case) {
            RoleModel::findOrCreate($case->value);
        }

        $user = User::factory()->create()->assignRole($role);
        $this->actingAs($user);
        Filament::setCurrentPanel($panel);

        return $user;
    }

    public function test_existing_skills_and_event_categories_carry_over_and_can_roll_back(): void
    {
        $migration = require database_path('migrations/2026_12_30_220000_create_taxonomies_and_terms_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('terms'));

        $member = User::factory()->create();
        $skillId = DB::table('skills')->insertGetId(['name' => 'Spoon carving', 'normalized_name' => 'spooncarving']);
        DB::table('skill_user')->insert([
            ['skill_id' => $skillId, 'user_id' => $member->id],
            ['skill_id' => DB::table('skills')->where('name', 'CNC')->value('id'), 'user_id' => $member->id],
        ]);
        $event = ['starts_at' => now(), 'title' => 'Any'];
        DB::table('events')->insert([
            ['slug' => 'one', 'category' => 'open_shop', ...$event],
            ['slug' => 'two', 'category' => 'class', ...$event],
        ]);

        $migration->up();

        $this->assertSame(['CNC', 'Spoon carving'], $member->terms()->pluck('name')->all());
        $this->assertSame(['open_shop'], Event::where('slug', 'one')->sole()->terms->pluck('slug')->all());
        $this->assertSame(['Class'], Event::where('slug', 'two')->sole()->terms->pluck('name')->all());

        $member->syncTerms($this->skills(), [$this->skills()->termNamed('Welding')->id]);
        Event::where('slug', 'one')->sole()->syncTerms($this->categories(), [$this->categories()->termNamed('Social')->id]);

        $migration->down();

        $this->assertSame(['Welding'], DB::table('skill_user')->join('skills', 'skills.id', '=', 'skill_id')->where('user_id', $member->id)->pluck('name')->all());
        $this->assertSame(['social', 'class'], DB::table('events')->orderBy('id')->pluck('category')->all());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function spellingsOfCnc(): array
    {
        return ['lower case' => ['cnc'], 'mixed case' => ['Cnc'], 'spaced' => [' C N C '], 'punctuated' => ['C.N.C.']];
    }

    #[DataProvider('spellingsOfCnc')]
    public function test_spelling_variants_find_the_same_term(string $spelling): void
    {
        $count = Term::count();

        $this->assertSame('CNC', $this->skills()->termNamed($spelling)->name);
        $this->assertSame($count, Term::count());
    }

    public function test_long_names_fit_and_a_reused_name_gets_its_own_slug(): void
    {
        $this->assertSame(255, strlen($this->skills()->termNamed(str_repeat('ß', 200))->normalized_name));

        $this->skills()->termNamed('CNC')->update(['name' => 'Computer routing']);

        $this->assertSame('cnc', $this->skills()->termNamed('Computer routing')->slug);
        $this->assertSame('cnc-2', $this->skills()->termNamed('CNC')->slug);
    }

    public function test_a_member_can_pick_a_skill_and_propose_a_new_one(): void
    {
        $member = User::factory()->create();
        $other = Taxonomy::factory()->create();
        $kept = $other->termNamed('Kept');
        $member->terms()->attach($kept);
        $this->actingAs($member);

        Livewire::test(EditProfile::class)
            ->fillForm(['taxonomy_skills' => [$this->skills()->termNamed('CNC')->id]])
            ->callAction(TestAction::make('createOption')->schemaComponent('taxonomy_skills'), ['name' => 'Bowl  turning'])
            ->assertHasNoFormErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(['CNC', 'Bowl turning', 'Kept'], $member->terms()->pluck('name')->all());
    }

    public function test_members_cannot_add_terms_or_pick_from_another_taxonomy_where_the_admin_says_no(): void
    {
        $this->skills()->update(['members_can_add' => false]);
        $member = User::factory()->create();
        $this->actingAs($member);

        Livewire::test(EditProfile::class)
            ->assertActionDoesNotExist(TestAction::make('createOption')->schemaComponent('taxonomy_skills'))
            ->fillForm(['taxonomy_skills' => [$this->categories()->terms()->value('id')]])
            ->call('save')
            ->assertHasFormErrors(['taxonomy_skills.0']);

        $this->assertSame(0, $member->terms()->count());
    }

    public function test_only_admins_configure_taxonomies_and_community_managers_keep_the_terms(): void
    {
        $this->signInAs(Role::CommunityManager, 'community');
        $this->get('/admin/taxonomies')->assertForbidden();
        $this->get('/community/taxonomies/skills')->assertOk()->assertSee('Event categories');
        $this->get('/community/taxonomies/nonsense')->assertNotFound();

        $this->signInAs(Role::Admin, 'community');
        $this->get('/admin/taxonomies')->assertOk();
        $this->get('/community/taxonomies/category')->assertOk();

        $this->signInAs(Role::Treasurer, 'community');
        $this->get('/community/taxonomies/skills')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/community/taxonomies/skills')->assertForbidden();
    }

    public function test_a_new_event_taxonomy_reaches_the_event_form_and_the_public_filter(): void
    {
        $this->signInAs(Role::Admin, 'admin');

        Livewire::test(ManageTaxonomies::class)
            ->callAction('create', ['name' => 'Page', 'singular_name' => 'Page', 'slug' => 'page', 'applies_to' => 'events'])
            ->assertHasFormErrors(['slug'])
            ->fillForm(['name' => 'Skill levels', 'singular_name' => 'Skill level', 'slug' => 'level'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $level = Taxonomy::where('slug', 'level')->sole();
        $this->assertSame(TaxonomySubject::Events, $level->applies_to);

        $this->signInAs(Role::CommunityManager, 'community');

        Livewire::test(ManageTerms::class, ['taxonomy' => $level])
            ->callAction(TestAction::make('create')->table(), ['name' => 'Beginner'])
            ->assertHasNoFormErrors();

        $form = Livewire::test(CreateEvent::class)
            ->fillForm(['title' => 'Intro Night', 'starts_at' => now()->addDay(), 'price_cents' => 0, 'published_at' => now()->subHour()])
            ->call('create')
            ->assertHasFormErrors(['taxonomy_category' => 'required']);

        $form->fillForm([
            'taxonomy_category' => $this->categories()->termNamed('Class')->id,
            'taxonomy_level' => [$level->termNamed('Beginner')->id],
        ])->call('create')->assertHasNoFormErrors();

        Event::factory()->inCategory('class')->create(['title' => 'Expert Night']);

        $this->assertSame(['Class', 'Beginner'], Event::where('title', 'Intro Night')->sole()->terms->pluck('name')->all());
        $this->get('/events?category=class&level=beginner')->assertSee('Intro Night')->assertDontSee('Expert Night');
    }

    public function test_hiding_empty_terms_leaves_only_filters_that_find_something(): void
    {
        $this->signInAs(Role::Admin, 'admin');
        Event::factory()->inCategory('class')->create();
        Event::factory()->inCategory('social')->create(['published_at' => null]);
        $offered = fn (string $url) => $this->get($url)->viewData('taxonomies')->flatMap->terms->pluck('slug')->all();

        $this->assertContains('social', $offered('/events'));

        Livewire::test(ManageTaxonomies::class)
            ->callAction(TestAction::make('edit')->table($this->categories()), ['hide_empty' => true])
            ->assertHasNoFormErrors();

        $this->assertSame(['class'], $offered('/events'));
        $this->assertEqualsCanonicalizing(['class', 'social'], $offered('/events?category=social'));
    }

    public function test_the_directory_hides_skills_only_unlisted_members_have(): void
    {
        $this->skills()->update(['hide_empty' => true]);
        [$listed, $unlisted] = [$this->skills()->termNamed('CNC'), $this->skills()->termNamed('Carving')];
        User::factory()->create(['directory_visible' => true])->terms()->attach($listed);
        User::factory()->create(['directory_visible' => false])->terms()->attach($unlisted);
        $this->signInAs(Role::Admin, 'member');

        $options = fn ($page): array => $page->instance()->getTable()->getFilter('taxonomy_skills')->getOptions();

        $this->assertSame([$listed->id => 'CNC'], $options(Livewire::test(ListDirectory::class)));
        $this->assertCount(2, $options(Livewire::test(ListDirectory::class)->filterTable('taxonomy_skills', [$unlisted->id])));
    }

    public function test_changing_an_events_category_replaces_it(): void
    {
        $this->signInAs(Role::CommunityManager, 'community');
        $event = Event::factory()->inCategory('class')->create();

        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
            ->assertSchemaStateSet(['taxonomy_category' => $this->categories()->termNamed('Class')->id])
            ->fillForm(['taxonomy_category' => $this->categories()->termNamed('Social')->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(['Social'], $event->terms()->pluck('name')->all());
    }

    public function test_pick_one_is_refused_while_someone_has_several(): void
    {
        $member = User::factory()->create();
        $member->terms()->attach([$this->skills()->termNamed('CNC')->id, $this->skills()->termNamed('Carving')->id]);
        $this->signInAs(Role::Admin, 'admin');

        Livewire::test(ManageTaxonomies::class)
            ->callAction(TestAction::make('edit')->table($this->skills()), ['multiple' => false])
            ->assertHasFormErrors(['multiple']);

        $member->syncTerms($this->skills(), [$this->skills()->termNamed('CNC')->id]);

        Livewire::test(ManageTaxonomies::class)
            ->callAction(TestAction::make('edit')->table($this->skills()), ['multiple' => false])
            ->assertHasNoFormErrors();
    }

    public function test_merging_moves_members_without_duplicating_them(): void
    {
        $keep = $this->skills()->termNamed('CNC');
        $duplicate = $this->skills()->termNamed('CNC routing');
        $both = User::factory()->create();
        $both->terms()->attach([$keep->id, $duplicate->id]);
        $one = User::factory()->create();
        $one->terms()->attach($duplicate);
        $this->signInAs(Role::CommunityManager, 'community');

        Livewire::test(ManageTerms::class, ['taxonomy' => $this->skills()])
            ->callAction(TestAction::make('merge')->table($duplicate), ['target' => $keep->id])
            ->assertHasNoFormErrors()
            ->assertNotified('Skills merged');

        $this->assertModelMissing($duplicate);
        $this->assertEqualsCanonicalizing([$both->id, $one->id], $keep->users()->pluck('users.id')->all());
    }

    public function test_a_term_cannot_be_renamed_to_match_another(): void
    {
        $this->signInAs(Role::CommunityManager, 'community');
        $other = $this->skills()->termNamed('Something else');

        Livewire::test(ManageTerms::class, ['taxonomy' => $this->skills()])
            ->callAction(TestAction::make('edit')->table($other), ['name' => 'c n c'])
            ->assertHasFormErrors(['name']);
    }

    public function test_deleting_a_term_or_a_record_leaves_no_links_behind(): void
    {
        $this->signInAs(Role::CommunityManager, 'community');
        $term = $this->categories()->termNamed('Class');
        $event = Event::factory()->inCategory('class')->create(['title' => 'Still here']);
        $member = User::factory()->create();
        $member->terms()->attach($this->skills()->termNamed('CNC'));

        Livewire::test(ManageTerms::class, ['taxonomy' => $this->categories()])
            ->callAction(TestAction::make('delete')->table($term));
        $member->delete();

        $this->assertDatabaseEmpty('termables');
        $this->get(route('events.show', $event))->assertOk()->assertSee('Still here');
    }
}
