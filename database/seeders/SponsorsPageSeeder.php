<?php

namespace Database\Seeders;

use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Drafts the guild's sponsors page for an editor to check and publish:
 *
 *     php artisan db:seed --class=SponsorsPageSeeder
 *
 * Leaves an existing page alone, so it never overwrites edits.
 */
class SponsorsPageSeeder extends Seeder
{
    public function run(): void
    {
        Page::firstOrCreate(['slug' => 'sponsors'], [
            'title' => 'Sponsors',
            'excerpt' => 'The businesses that support our guild.',
            'status' => 'draft',
            'show_in_nav' => true,
            'nav_order' => 10,
            'blocks' => [
                ['type' => 'text', 'data' => ['key' => 'sponsors-intro', 'content' => '<p>These businesses help keep the guild running. Please support them.</p>']],
                ['type' => 'cards', 'data' => ['key' => 'sponsors-cards', 'cards' => [
                    [
                        'key' => 'sponsors-woodcraft',
                        'heading' => 'Woodcraft of Richmond',
                        'description' => 'Host of our monthly meetings.',
                        'media_type' => 'icon',
                        'icon' => 'wrench-screwdriver',
                        'media_position' => 'top',
                        'cta_label' => 'Visit Woodcraft',
                        'cta_url' => 'https://www.woodcraft.com/pages/store/richmond',
                    ],
                    [
                        'key' => 'sponsors-always-curious',
                        'heading' => 'Always Curious',
                        'description' => 'Built this website for the guild.',
                        'media_type' => 'icon',
                        'icon' => 'globe-alt',
                        'media_position' => 'top',
                        'cta_label' => 'Visit Always Curious',
                        'cta_url' => 'https://alwayscurious.co',
                    ],
                ]]],
            ],
        ]);
    }
}
