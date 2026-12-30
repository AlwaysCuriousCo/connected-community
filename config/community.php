<?php

/*
| Settings that differ from one community to the next. Read them with
| config(), never env(): env() returns null once the config is cached.
*/

return [

    /*
    | Who counts as a member. See App\Enums\MembershipMode.
    |
    | "paid"     an active membership record is required (dues are collected)
    | "account"  every verified account is a member (no dues)
    */
    'membership' => env('COMMUNITY_MEMBERSHIP', 'paid'),

    /*
    | The platform admin created by the first seed. Leave the password empty
    | outside local to have the admin choose one from an invitation email.
    */
    'admin' => [
        'name' => env('ADMIN_NAME', 'Platform Admin'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
