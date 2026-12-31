<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Community\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DuplicateEventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-30 12:00');
    }

    public function test_the_table_action_creates_a_draft_a_month_on(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(Role::Admin));
        Filament::setCurrentPanel('community');
        $event = Event::factory()->withCapacity(30)->inCategory('meeting')->create([
            'title' => 'Guild Meeting',
            'starts_at' => '2027-01-12 18:30',
            'ends_at' => '2027-01-12 20:30',
        ]);
        $event->register(User::factory()->create());

        Livewire::test(ListEvents::class)
            ->mountAction(TestAction::make('duplicate')->table($event))
            ->assertSchemaStateSet(['title' => 'Guild Meeting', 'starts_at' => '2027-02-09 18:30'])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Draft created for Tuesday, February 9, 2027');

        $copy = Event::query()->latest('id')->first();

        $this->assertSame('guild-meeting-2027-02-09', $copy->slug);
        $this->assertSame('2027-02-09 20:30', $copy->ends_at->format('Y-m-d H:i'));
        $this->assertNull($copy->published_at);
        $this->assertSame(0, $copy->registrations()->count());
        $this->assertSame(['Meeting'], $copy->terms->pluck('name')->all());
        $this->assertSame(
            $event->fresh()->only(['location_id', 'capacity', 'summary', 'body', 'registration_open']),
            $copy->only(['location_id', 'capacity', 'summary', 'body', 'registration_open']),
        );
    }

    public function test_the_cover_is_copied_to_its_own_file(): void
    {
        Storage::fake('public');
        $event = Event::factory()->create();
        $event->addMedia(UploadedFile::fake()->image('flyer.jpg'))->toMediaCollection('cover');

        $event->setPoll('Snacks?', "Yes\nNo", closesAt: $event->starts_at->copy()->subDays(2));

        $copy = $event->duplicate(Date::parse('2027-02-09 18:30'));

        $this->assertTrue($copy->poll->closes_at->equalTo($copy->starts_at->copy()->subDays(2)));
        $soon = $event->duplicate(now()->addDay());
        $this->assertTrue($soon->poll->closes_at->equalTo($soon->starts_at));
        $event->delete();

        $path = $copy->fresh()->getFirstMedia('cover')->getPathRelativeToRoot();
        Storage::disk('public')->assertExists($path);
    }

    public function test_copies_on_the_same_day_get_their_own_address(): void
    {
        $event = Event::factory()->create(['title' => 'Open Shop', 'starts_at' => '2027-01-09 09:00']);

        $this->assertSame('open-shop-2027-01-09-2', $event->duplicate(Date::parse('2027-01-09 13:00'))->slug);
        $this->assertSame('open-shop-2027-01-09-3', $event->duplicate(Date::parse('2027-01-09 16:00'))->slug);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function monthlyDates(): array
    {
        return [
            'second Tuesday' => ['2027-01-12 18:30', '2027-02-09 18:30'],
            'fifth Sunday falls back to the last' => ['2027-01-31 14:00', '2027-02-28 14:00'],
            'an old event skips to a future month' => ['2025-03-11 18:30', '2027-01-12 18:30'],
        ];
    }

    #[DataProvider('monthlyDates')]
    public function test_the_suggested_date_keeps_the_weekday_pattern(string $from, string $expected): void
    {
        $event = Event::factory()->make(['starts_at' => $from]);

        $this->assertSame($expected, $event->nextMonthlyDate()->format('Y-m-d H:i'));
    }
}
