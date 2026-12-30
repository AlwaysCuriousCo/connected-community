<?php

use App\Support\MediaUrlGenerator;

/*
| Only the keys we change; the package fills in the rest.
|
| Uploads follow the app's default disk when it is a cloud disk, so attaching
| a bucket is enough to keep them across deployments. The private "local"
| disk cannot serve images, so local development uses "public".
*/

$default = env('FILESYSTEM_DISK', 'local');

return [
    'disk_name' => env('MEDIA_DISK', $default === 'local' ? 'public' : $default),

    // Images still load if the bucket turns out to be private.
    'url_generator' => MediaUrlGenerator::class,

    // Presentations full of photos run past the default 10 MB. Keep the
    // upload rule in config/livewire.php at the same size.
    'max_file_size' => 1024 * 1024 * 50,
];
