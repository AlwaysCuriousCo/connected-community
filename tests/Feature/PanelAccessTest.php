<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    /**
     * @return array<string, array{0: ?Role, 1: list<string>}>
     */
    public static function rolesAndPanels(): array
    {
        return [
            'member' => [null, ['member']],
            'community manager' => [Role::CommunityManager, ['member', 'community']],
            'treasurer' => [Role::Treasurer, ['member', 'finance']],
            'admin' => [Role::Admin, ['member', 'community', 'finance', 'admin']],
        ];
    }

    /**
     * @param  list<string>  $allowed
     */
    #[DataProvider('rolesAndPanels')]
    public function test_each_role_reaches_only_its_panels(?Role $role, array $allowed): void
    {
        $user = User::factory()->create();

        if ($role) {
            $user->assignRole($role);
        }

        foreach (['member', 'community', 'finance', 'admin'] as $panel) {
            $this->actingAs($user)
                ->get("/{$panel}")
                ->assertStatus(in_array($panel, $allowed, true) ? 200 : 403);
        }
    }

    /**
     * One case per page load: Filament boots a single panel per request.
     *
     * @return array<string, array{0: ?Role, 1: string, 2: array<string, string>}>
     */
    public static function userMenuLinks(): array
    {
        $labels = ['member' => 'My account', 'community' => 'Community panel', 'finance' => 'Finance panel', 'admin' => 'Admin panel'];
        $cases = [];

        foreach (self::rolesAndPanels() as $name => [$role, $allowed]) {
            foreach ($allowed as $current) {
                $others = array_diff($allowed, [$current]);
                $cases["{$name} in the {$current} panel"] = [$role, $current, array_intersect_key($labels, array_flip($others))];
            }
        }

        return $cases;
    }

    /**
     * @param  array<string, string>  $expected
     */
    #[DataProvider('userMenuLinks')]
    public function test_the_user_menu_links_to_the_other_panels_a_role_can_reach(?Role $role, string $current, array $expected): void
    {
        $user = User::factory()->create();

        if ($role) {
            $user->assignRole($role);
        }

        $this->actingAs($user)->get("/{$current}")->assertOk();

        $links = collect(Filament::getPanel($current)->getUserMenuItems())
            ->filter(fn (Action $item): bool => str_starts_with($item->getName(), 'panel-'))
            ->mapWithKeys(fn (Action $item): array => [$item->getUrl() => $item->getLabel()])
            ->sortKeys()
            ->all();

        $this->assertSame(
            collect($expected)->mapWithKeys(fn (string $label, string $panel): array => [url("/{$panel}") => $label])->sortKeys()->all(),
            $links,
        );
    }

    public function test_the_user_menu_renders_panel_links_only_for_staff(): void
    {
        $this->actingAs(User::factory()->create())->get('/member')->assertOk()->assertDontSee('Community panel');

        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager))->get('/member')
            ->assertOk()
            ->assertSee('Community panel')
            ->assertDontSee(['Finance panel', 'Admin panel']);
    }

    public function test_guests_are_sent_to_the_panel_login(): void
    {
        $this->get('/member')->assertRedirect('/member/login');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_unverified_members_must_verify_their_email(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get('/member')
            ->assertRedirect();
    }
}
