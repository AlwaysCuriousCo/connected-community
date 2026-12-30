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

];
