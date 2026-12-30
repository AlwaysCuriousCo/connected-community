<?php

namespace Database\Seeders;

use App\Enums\AnnouncementType;
use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Credential;
use App\Models\Event;
use App\Models\LibraryItem;
use App\Models\Location;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\Page;
use App\Models\Taxonomy;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local demo content. Never runs outside the local environment.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->isLocal() || Event::query()->exists()) {
            return;
        }

        $hall = Location::factory()->public()->create(['name' => 'Meeting Hall', 'address' => '123 Main St']);
        $shop = Location::factory()->public()->create([
            'name' => 'Guild Workshop',
            'address' => '45 Park Rd',
            'description' => 'Our shared shop, with a lathe room, a bench room and parking behind the building.',
            'links' => [['type' => 'website', 'url' => 'https://example.com'], ['type' => 'instagram', 'url' => 'https://instagram.com/example']],
            'contact_phone' => '(555) 010-0123',
            'contact_email' => 'shop@example.com',
            'public_details' => ['description', 'links', 'contact_email'],
        ]);
        User::factory()->create(['name' => 'Lee Location', 'email' => 'location@example.com'])
            ->managedLocations()->attach($shop);

        // The demo shows paid memberships, so it needs plans in either mode.
        $this->call(MembershipPlanSeeder::class);

        $basic = MembershipPlan::where('slug', 'basic')->firstOrFail();

        User::factory()->create(['name' => 'Casey Community', 'email' => 'community@example.com'])
            ->assignRole(Role::CommunityManager);
        User::factory()->create(['name' => 'Taylor Treasurer', 'email' => 'treasurer@example.com'])
            ->assignRole(Role::Treasurer);

        $member = User::factory()->create(['name' => 'Morgan Member', 'email' => 'member@example.com', 'directory_visible' => true]);
        $skills = Taxonomy::where('slug', 'skills')->firstOrFail();
        $member->terms()->attach([$skills->termNamed('CNC')->id, $skills->termNamed('Woodturning')->id]);
        Membership::factory()->for($member)->for($basic, 'plan')->create();
        Credential::factory()->for($member)->create();

        User::factory(12)->create()->each(function (User $user) use ($basic): void {
            Membership::factory()->for($user)->for($basic, 'plan')->create();
        });

        Event::factory()->inCategory('meeting')->create([
            'title' => 'Monthly Membership Meeting',
            'starts_at' => now()->addDays(8)->setTime(18, 45),
            'location_id' => $hall->id,
            'registration_open' => false,
        ]);

        Event::factory()->withCapacity(8)->inCategory('class')->create([
            'title' => 'Beginners Woodworking Class',
            'starts_at' => now()->addDays(4)->setTime(9, 0),
            'ends_at' => now()->addDays(4)->setTime(15, 0),
            'location_id' => $shop->id,
            'price_cents' => 4000,
            'requires_safety_class' => true,
        ]);

        Event::factory()->membersOnly()->inCategory('open_shop')->create([
            'title' => 'Open Shop',
            'starts_at' => now()->addDays(10)->setTime(9, 0),
            'location_id' => $shop->id,
        ]);

        Event::factory()->withCapacity(20)->inCategory('service')->create([
            'title' => 'Toy Program Build Day',
            'starts_at' => now()->addDays(15)->setTime(10, 0),
            'location_id' => $shop->id,
        ]);

        Announcement::factory()->create(['title' => 'December Newsletter', 'slug' => 'december-newsletter', 'type' => AnnouncementType::Newsletter]);
        Announcement::factory(3)->create();

        LibraryItem::factory()->create(['title' => 'Wood movement calculator']);
        LibraryItem::factory()->membersOnly()->create(['title' => 'Shop rules and tool list']);
        LibraryItem::factory()->pending()->create(['title' => 'Finishing notes', 'submitted_by' => $member->id]);

        Page::factory()->create([
            'title' => 'Join the guild',
            'slug' => 'join',
            'show_in_nav' => true,
            'nav_order' => 20,
            'nav_guests_only' => true,
            'excerpt' => 'Membership, shop access and how to get started.',
            'blocks' => [
                ['type' => 'hero', 'data' => ['key' => 'join-hero', 'eyebrow' => 'Membership', 'title' => 'Make things with your neighbours', 'subtitle' => 'Classes, open shop nights and community service builds.', 'align' => 'center', 'buttons' => [['label' => 'See events', 'url' => '/events', 'style' => 'solid']]]],
                ['type' => 'stats', 'data' => ['key' => 'join-stats', 'style' => 'tiles', 'items' => [['label' => 'Members', 'value' => '180', 'suffix' => '+'], ['label' => 'Classes a year', 'value' => '40'], ['label' => 'Toys donated', 'value' => '1,200']]]],
                ['type' => 'plans', 'data' => ['key' => 'join-plans', 'heading' => 'Become a member', 'cta_label' => 'Join']],
                ['type' => 'accordion', 'data' => ['key' => 'join-faq', 'items' => [['question' => 'Do I need experience?', 'answer' => '<p>No. Start with a safety class and we will take it from there.</p>'], ['question' => 'Can kids come?', 'answer' => '<p>Yes, with a guardian waiver.</p>']]]],
            ],
        ]);

        $this->call(SponsorsPageSeeder::class);
        Page::where('slug', 'sponsors')->update(['status' => 'published', 'published_at' => now()]);
    }
}
