<?php

// Only what differs from the package; the rest is merged in from its own config.
return [

    // Presentations full of photos run past the default 10 MB. Keep the
    // upload rule in config/livewire.php at the same size.
    'max_file_size' => 1024 * 1024 * 50,

];
