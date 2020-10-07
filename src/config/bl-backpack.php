<?php

return [
    // schema folders
    'schema_folders' => [
        'default' => 'app/Schema/Admin',
        // add additional prefixes here
        //'api.enduser' => 'app/Schema/EndUser',
    ],
    'menu' => [
        'sections' => [
            [
                'name' => 'main',
                'label' => 'Main'
            ],
            [
                'name' => 'tenant',
                'label' => 'System'
            ]
        ]
    ]
];
