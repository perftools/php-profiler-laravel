<?php

use Xhgui\Profiler\Profiler;

// https://github.com/perftools/php-profiler#config
return [
    // Enable or disable the profiler
    'enabled' => env('XHGUI_ENABLED', false),

    // Xhgui Profiler options
    // https://github.com/perftools/php-profiler#savers
    'save.handler' => env('XHGUI_SAVE_HANDLER', Profiler::SAVER_FILE),

    // https://github.com/perftools/php-profiler#file-saver
    'save.handler.file' => [
        // Appends jsonlines formatted data to this path
        'filename' => env('XHGUI_SAVE_FILE', storage_path('logs/xhgui/profile.jsonl')),
    ],

    'profiler.exclude-env' => [
        // Don't leak APP_KEY
        'APP_KEY',
        // This would always be there for Laravel Octane, so useless
        'APP_RUNNING_IN_CONSOLE',
    ],
];
