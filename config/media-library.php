<?php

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
];
