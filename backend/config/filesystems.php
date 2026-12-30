<?php

return [
    'disks' => [
        // Merged over the framework defaults. "serve" would expose GET/PUT storage/{path}
        // routes; files are only ever returned by authenticated controllers.
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
        ],
    ],
];
