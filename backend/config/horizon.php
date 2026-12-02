<?php

use Illuminate\Support\Str;

return [

    'domain' => env('HORIZON_DOMAIN'),

    'path' => env('HORIZON_PATH', 'horizon'),

    'use' => 'default',

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug(env('APP_NAME', 'awakai'), '_').'_horizon:'
    ),

    'middleware' => ['web', 'auth:sanctum'],

    'waits' => [
        'redis:default' => 60,
        'redis:queue:publish-instagram' => 60,
        'redis:queue:publish-facebook' => 60,
        'redis:queue:publish-youtube' => 120,
        'redis:queue:publish-tiktok' => 60,
        'redis:queue:publish-linkedin' => 60,
        'redis:queue:publish-telegram' => 30,
        'redis:queue:publish-x' => 60,
        'redis:queue:publish-pinterest' => 60,
        'redis:queue:media-processing' => 300,
        'redis:media-clipping' => 600,
        'redis:ai-automation' => 180,
    ],

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    'silenced' => [
        //
    ],

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    'fast_termination' => false,

    'memory_limit' => 128,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Configuration
    |--------------------------------------------------------------------------
    */

    'defaults' => [
        'supervisor-publishing' => [
            'connection' => 'redis',
            'queue' => [
                'queue:publish-instagram',
                'queue:publish-facebook',
                'queue:publish-youtube',
                'queue:publish-tiktok',
                'queue:publish-linkedin',
                'queue:publish-telegram',
                'queue:publish-x',
                'queue:publish-pinterest',
            ],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'maxProcesses' => 10,
            'minProcesses' => 2,
            'maxTime' => 0,
            'maxJobs' => 0,
            'memory' => 128,
            'tries' => 5,
            'timeout' => 180,
            'nice' => 0,
        ],
        'supervisor-media' => [
            'connection' => 'redis',
            'queue' => ['media-processing', 'queue:media-processing', 'media-clipping'],
            'balance' => 'simple',
            'maxProcesses' => 4,
            'minProcesses' => 1,
            'memory' => 512,
            'timeout' => 900,
            'tries' => 3,
        ],
        'supervisor-default' => [
            'connection' => 'redis',
            'queue' => ['default', 'ai-automation'],
            'balance' => 'simple',
            'maxProcesses' => 3,
            'minProcesses' => 1,
            'memory' => 256,
            'tries' => 3,
            'timeout' => 300,
        ],
    ],

    'environments' => [
        'production' => [
            'supervisor-publishing' => [
                'maxProcesses' => 20,
                'minProcesses' => 4,
            ],
            'supervisor-media' => [
                'maxProcesses' => 8,
                'minProcesses' => 2,
            ],
            'supervisor-default' => [
                'maxProcesses' => 5,
                'minProcesses' => 2,
            ],
        ],

        'local' => [
            'supervisor-publishing' => [
                'maxProcesses' => 3,
            ],
            'supervisor-media' => [
                'maxProcesses' => 2,
            ],
            'supervisor-default' => [
                'maxProcesses' => 1,
            ],
        ],
    ],
];
