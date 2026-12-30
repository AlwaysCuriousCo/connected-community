<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CoverImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * @template T of Event|Announcement
     *
     * @param  T  $model
     * @return T
     */
    private function withCover(Event|Announcement $model): Event|Announcement
    {
        $model->addMedia(UploadedFile::fake()->image('flyer.jpg', 2000, 1000))->toMediaCollection('cover');

        return $model;
    }

    public function test_event_covers_show_on_cards_and_the_event_page_with_a_link_preview(): void
    {
        $event = $this->withCover(Event::factory()->create(['title' => 'Bowl Turning', 'summary' => 'Turn a bowl.']));

        $this->assertStringContainsString('flyer-card.jpg', $event->coverUrl('card'));
        $this->get('/')->assertOk()->assertSee($event->coverUrl('card'));
        $this->get('/events')->assertOk()->assertSee($event->coverUrl('card'));
        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('<img', escape: false)
            ->assertSee('<meta property="og:title" content="Bowl Turning">', escape: false)
            ->assertSee('<meta property="og:description" content="Turn a bowl.">', escape: false)
            ->assertSee('<meta property="og:image" content="'.$event->coverUrl().'">', escape: false);
    }

    public function test_news_covers_show_on_cards_and_the_article_with_a_link_preview(): void
    {
        $news = $this->withCover(Announcement::factory()->create(['summary' => null, 'body' => '<p>Doors open</p><p>at six &amp; close at nine.</p>']));

        $this->get('/')->assertOk()->assertSee($news->coverUrl('card'));
        $this->get('/news')->assertOk()->assertSee($news->coverUrl('card'));
        $this->get(route('news.show', $news))
            ->assertOk()
            ->assertSee('<meta property="og:description" content="Doors open at six &amp; close at nine.">', escape: false)
            ->assertSee('<meta property="og:image" content="'.$news->coverUrl().'">', escape: false);
    }

    public function test_pages_without_a_cover_show_the_branded_fallback(): void
    {
        $event = Event::factory()->create();
        $news = Announcement::factory()->create();

        foreach (['/events', route('events.show', $event), '/news', route('news.show', $news)] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('bg-brand-50', escape: false)
                ->assertDontSee('og:image', escape: false);
        }
    }

    public function test_guests_never_get_the_cover_or_description_of_a_members_only_event(): void
    {
        $event = $this->withCover(Event::factory()->membersOnly()->create(['summary' => 'At 12 Secret Lane']));

        foreach (['/', '/events', route('events.show', $event)] as $url) {
            $this->get($url)->assertOk()->assertDontSee('flyer')->assertDontSee('Secret Lane');
        }
    }

    public function test_covers_uploaded_before_conversions_existed_use_the_original(): void
    {
        $event = $this->withCover(Event::factory()->create());
        $event->getFirstMedia('cover')->update(['generated_conversions' => []]);

        $this->assertStringEndsWith('/flyer.jpg', $event->fresh()->coverUrl('card'));
    }
}
