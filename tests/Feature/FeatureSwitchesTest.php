<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Admin\Pages\ManageFeatures;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class FeatureSwitchesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_switches_a_feature_off_and_it_disappears(): void
    {
        config(['community.membership' => 'account']);
        Route::get('/switch/test', fn () => 'here')->middleware('feature:directory');
        RoleModel::findOrCreate(Role::Admin->value);
        $member = User::factory()->create();

        $this->actingAs($member)->get('/member/directory')->assertOk();
        $this->get('/switch/test')->assertOk();

        Filament::setCurrentPanel('admin');
        Livewire::actingAs(User::factory()->create()->assignRole(Role::Admin))
            ->test(ManageFeatures::class)
            ->assertSet('data.directory', true)
            ->set('data.directory', false)
            ->call('save');

        $this->assertFalse(Feature::Directory->enabled());
        $this->actingAs($member)->get('/member/directory')->assertForbidden();
        $this->get('/switch/test')->assertNotFound();
    }

    public function test_only_admins_reach_the_switches(): void
    {
        RoleModel::findOrCreate(Role::CommunityManager->value);

        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager))
            ->get('/admin/features')
            ->assertForbidden();
    }
}
