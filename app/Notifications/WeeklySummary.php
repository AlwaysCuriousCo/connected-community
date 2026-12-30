<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Models\User;
use App\Support\MailText;
use App\Support\WeeklyDigest;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Collection;

/**
 * Only ever an email: everything in it is on the site already.
 */
class WeeklySummary extends CommunityNotification
{
    public function __construct(public CarbonInterface $since)
    {
        parent::__construct();
    }

    public function topic(): NotificationTopic
    {
        return NotificationTopic::WeeklySummary;
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    protected function title(User $notifiable): string
    {
        return 'This week at '.config('app.name');
    }

    protected function url(User $notifiable): string
    {
        return route('home');
    }

    /** A quiet week is no reason to write. */
    protected function isStillWanted(User $notifiable): bool
    {
        return Feature::WeeklyDigest->enabled() && $this->sections($notifiable) !== [];
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        foreach ($this->sections($notifiable) as $heading => $rows) {
            $message->line(MailText::html('<h2>'.e($heading).'</h2><ul>'.$rows->map(fn (array $row): string => '<li><a href="'.e($this->membersUrl($row['url'])).'">'.e($row['title']).'</a>'
                .($row['detail'] === '' ? '' : '<br>'.e($row['detail'])).'</li>')->implode('').'</ul>'));
        }

        return $message->action('Open the site', $this->url($notifiable));
    }

    /**
     * @return array<string, Collection<int, array{title: string, url: string, detail: string}>>
     */
    private function sections(User $user): array
    {
        return (new WeeklyDigest($user, $this->since))->sections();
    }
}
