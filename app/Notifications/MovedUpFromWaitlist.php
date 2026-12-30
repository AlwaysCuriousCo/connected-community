<?php

namespace App\Notifications;

class MovedUpFromWaitlist extends RegistrationNotification
{
    protected function subject(): string
    {
        return "You have a seat: {$this->registration->event->title}";
    }

    protected function intro(): string
    {
        return 'A seat opened up at **'.$this->registration->event->title.'** and you are off the waitlist. Open the attached file to add the event to your calendar.';
    }
}
