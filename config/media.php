<?php

return [
    // Source disk for legacy images only. New uploads use the database.
    'disk' => env('MEDIA_DISK', 'public'),
];
