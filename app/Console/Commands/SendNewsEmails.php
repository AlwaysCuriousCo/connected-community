<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use Illuminate\Console\Command;

/**
 * Runs every minute rather than when an item is saved, so news scheduled for
 * later goes out the same way as news published now.
 */
class SendNewsEmails extends Command
{
    protected $signature = 'news:send-emails';

    protected $description = 'Email members the news marked for it that has just been published';

    public function handle(): int
    {
        $sent = Announcement::query()->dueForEmail()->get()
            ->filter(fn (Announcement $announcement): bool => $announcement->emailMembers())
            ->count();

        $this->info("Sent {$sent} news item(s).");

        return self::SUCCESS;
    }
}
