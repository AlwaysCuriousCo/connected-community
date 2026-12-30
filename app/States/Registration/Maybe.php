<?php

namespace App\States\Registration;

/** Might come to a drop-in event. Gets the reminder, holds no seat. */
class Maybe extends RegistrationState
{
    public static $name = 'maybe';

    public function label(): string
    {
        return 'Maybe';
    }

    public function wantsReminder(): bool
    {
        return true;
    }
}
