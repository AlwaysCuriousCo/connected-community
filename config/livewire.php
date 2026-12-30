<?php

// Only what differs from the package; the rest is merged in from its own config.
return [

    'temporary_file_upload' => [
        // Files wait here before they are saved, so members-only ones need the
        // private disk too. Same fallback as "resources" in config/filesystems.php.
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK', env('RESOURCES_DISK', env('APP_ENV', 'production') === 'production' ? null : 'local')),
        'rules' => ['required', 'file', 'max:51200'], // 50 MB, as in config/media-library.php
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

    // Livewire allows 10 levels, which rejects every edit to formatted text in
    // the page builder: a list in a tab in a section column is over 30 deep.
    // These replace the package's whole payload list, so all are repeated.
    'payload' => [
        'max_size' => 1024 * 1024,
        'max_nesting_depth' => 50,
        'max_calls' => 50,
        'max_components' => 200,
    ],

];
