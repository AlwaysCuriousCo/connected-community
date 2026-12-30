<?php

namespace App\Listeners;

use App\Events\MemberJoined;
use App\Support\Welcome;

class AssignGreeter
{
    public function handle(MemberJoined $event): void
    {
        Welcome::assignGreeter($event->member);
    }
}
