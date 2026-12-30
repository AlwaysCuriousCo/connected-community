<?php

namespace Tests\Feature;

use App\Enums\Feature;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_colours_match_the_stylesheet(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        foreach (config('brand.colors') as $name => $shades) {
            foreach ($shades as $shade => $hex) {
                $this->assertStringContainsString("--color-{$name}-{$shade}: {$hex};", $css);
            }
        }
    }

    public function test_brand_images_exist_and_the_favicon_is_not_empty(): void
    {
        $this->assertFileExists(public_path(config('brand.logo')));
        $this->assertFileExists(public_path(config('brand.email_logo')));
        $this->assertFileExists(public_path(config('brand.icon')));
        $this->assertFileExists(public_path('apple-touch-icon.png'));
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
    }

    public function test_public_pages_show_the_logo(): void
    {
        $this->get('/')->assertOk()->assertSee(asset(config('brand.logo')), false);
    }

    public function test_emails_show_the_community_name_and_logo(): void
    {
        config(['app.name' => 'Oak & Ash Guild']);

        $html = (string) (new MailMessage)->line('Hello')->render();

        $this->assertStringContainsString(asset(config('brand.email_logo')), $html);
        $this->assertStringContainsString('Oak &amp; Ash Guild', $html);
    }

    #[DataProvider('panels')]
    public function test_every_panel_shows_the_logo_and_its_own_name(string $panel): void
    {
        Feature::FinancePanel->switch(true);

        $this->get(Filament::getPanel($panel)->getLoginUrl())
            ->assertOk()
            ->assertSee(asset(config('brand.logo')), false)
            ->assertSee(asset(config('brand.icon')), false)
            ->assertSee(Filament::getPanel($panel)->getBrandName());
    }

    public function test_member_and_community_panels_use_the_palette(): void
    {
        $this->assertSame(config('brand.colors.brand'), Filament::getPanel('member')->getColors()['primary']);
        $this->assertSame(config('brand.colors.forest'), Filament::getPanel('community')->getColors()['primary']);
    }

    /** @return array<int, array{string}> */
    public static function panels(): array
    {
        return [['admin'], ['community'], ['finance'], ['member']];
    }
}
