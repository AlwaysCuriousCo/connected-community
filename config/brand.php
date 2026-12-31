<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Brand images
    |--------------------------------------------------------------------------
    |
    | Paths under public/. The logo carries its own white fill, so the same
    | file works on light and dark backgrounds. Many mail apps do not show SVG,
    | so emails use a PNG copy: export it again whenever the logo changes.
    |
    */

    'logo' => 'images/brand/logo.svg',

    'email_logo' => 'images/brand/logo-email.png',

    'icon' => 'images/brand/icon.svg',

    // The icon as PNG on a full square, for a phone's home screen. Some phones cut off the
    // corners, so the drawing keeps clear of the edges.
    'app_icons' => [
        '192x192' => 'images/brand/app-192.png',
        '512x512' => 'images/brand/app-512.png',
    ],

    /*
    |--------------------------------------------------------------------------
    | Panel colours
    |--------------------------------------------------------------------------
    |
    | The navy and forest palettes from resources/css/app.css, for the Filament
    | panels. Change both places together; BrandTest fails if they differ.
    |
    */

    'colors' => [
        'brand' => [
            50 => '#f2f6fb',
            100 => '#e1eaf5',
            200 => '#c5d6ea',
            300 => '#9bb8d9',
            400 => '#6a92c1',
            500 => '#4672a6',
            600 => '#2b5080',
            700 => '#1f3b61',
            800 => '#1a304e',
            900 => '#14253d',
            950 => '#0c1727',
        ],
        'forest' => [
            50 => '#f1f7f2',
            100 => '#deecdf',
            200 => '#bfd9c3',
            300 => '#93bd9b',
            400 => '#629b6e',
            500 => '#417d4f',
            600 => '#2f643c',
            700 => '#265031',
            800 => '#204029',
            900 => '#1a3522',
            950 => '#0d1d12',
        ],
    ],

];
