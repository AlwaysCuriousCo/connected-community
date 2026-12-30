<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Models\User;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Collection;

/**
 * To someone who listed what a question is about.
 */
class SkillQuestion extends QuestionAsked
{
    public function topic(): NotificationTopic
    {
        return NotificationTopic::SkillQuestions;
    }

    protected function isStillWanted(User $notifiable): bool
    {
        return Feature::AskWhoKnows->enabled()
            && $this->sharedSkills($notifiable)->isNotEmpty()
            && parent::isStillWanted($notifiable);
    }

    protected function compose(MailMessage $message, User $notifiable): MailMessage
    {
        $skills = $this->sharedSkills($notifiable)->join(', ', ' and ');

        return parent::compose($message->line(MailText::plain("You listed {$skills} in your profile, so you may know this. We only ask a few people, and a short answer is fine.")), $notifiable);
    }

    /**
     * @return Collection<int, string>
     */
    private function sharedSkills(User $user): Collection
    {
        return $this->post->terms->whereIn('id', $user->terms->modelKeys())->pluck('name');
    }
}
