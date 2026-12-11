<?php

declare(strict_types=1);

/*
| Only the keys that differ from inertia-laravel's defaults; the package
| merges the rest. Our pages live in resources/js/Pages (capital P).
*/

return [
    'pages' => [
        'ensure_pages_exist' => false,
        'paths' => [
            resource_path('js/Pages'),
        ],
        'extensions' => ['vue', 'ts'],
    ],

    'testing' => [
        'ensure_pages_exist' => true,
    ],
];
