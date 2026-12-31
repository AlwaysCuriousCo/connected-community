<?php

namespace App\Notifications;

class RegistrationConfirmed extends RegistrationNotification
{
    protected function isNews(): bool
    {
        return false;
    }

    protected function subject(): string
    {
        return "You're registered: {$this->registration->event->title}";
    }

    protected function intro(): string
    {
        return 'You have a seat at **'.$this->registration->event->title.'**. Open the attached file to add the event to your calendar.';
    }
}
