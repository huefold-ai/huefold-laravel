<?php

return [
    // https://huefold.com/api/platform/v1
    'base_url' => env('HUEFOLD_BASE_URL', 'https://huefold.com/api/platform/v1'),

    // A secret key (hf_live_… / hf_test_…) from Settings → Developers → API keys. Server side only.
    'api_key' => env('HUEFOLD_API_KEY'),

    // Seconds to wait for an answer, and how often a safe request is tried again after a
    // rate limit, a gateway error or a network error (GET, PUT, DELETE, or a POST with an
    // idempotency key).
    'timeout' => (int) env('HUEFOLD_TIMEOUT', 30),
    'retries' => (int) env('HUEFOLD_RETRIES', 2),

    // "Connect with HueFold" (HueFold\Laravel\Connect): your users sign in to HueFold and let
    // your app work in their own account. Register the app under Settings → Developers → Apps.
    'connect' => [
        'issuer' => env('HUEFOLD_ISSUER', 'https://www.huefold.com'),
        'client_id' => env('HUEFOLD_CLIENT_ID'),
        // Only when your app has a secret. Server side only.
        'client_secret' => env('HUEFOLD_CLIENT_SECRET'),
        // One of the redirect addresses you registered, exactly as registered.
        'redirect_uri' => env('HUEFOLD_REDIRECT_URI'),
        // What to ask for; a person grants at most what their workspace role allows.
        'scopes' => ['designs:read', 'designs:write', 'templates:read', 'renders:read', 'renders:write', 'brand:read'],
    ],

    // From Settings → Developers → Sites: the signing secret (whsec_…) and the verification line.
    'site_secret' => env('HUEFOLD_SITE_SECRET'),
    'site_verification' => env('HUEFOLD_SITE_VERIFICATION'),

    // Where HueFold posts deliveries. Give HueFold this address as the site's receive address.
    'webhook_path' => env('HUEFOLD_WEBHOOK_PATH', 'huefold/webhooks'),

    // Refuse deliveries signed longer ago than this (replays).
    'tolerance_seconds' => 300,

    // <x-huefold::editor>: leave empty to serve the editor's files from the package's own route, or
    // give the folder they are published to (php artisan vendor:publish --tag=huefold-editor), or a CDN.
    'editor' => [
        'asset_url' => env('HUEFOLD_EDITOR_ASSET_URL'),
    ],

    // <x-huefold::autopilot article="post">: HueFold writes the fields of your own article form.
    // `php artisan huefold:autopilot-config "App\Models\Post"` prints a starting block.
    'autopilot' => [
        // Who may call it: your own login. The article's `can` is checked as well.
        'middleware' => ['web', 'auth'],
        // How many times one person may press Write in 24 hours; null for no limit of your own.
        'daily_runs' => 100,
        'articles' => [
            // 'post' => [
            //     'model' => App\Models\Post::class,
            //     'can' => 'create',          // policy ability; false allows any signed-in person
            //     'site' => 'A blog with practical guides for home cooks.',
            //     'language' => 'en',
            //     'text_model' => null,       // null: HueFold's default text model
            //     'fields' => [
            //         'title' => ['type' => 'title'],
            //         'slug' => ['type' => 'slug', 'from' => 'title'],
            //         'content' => ['type' => 'html'],
            //         'meta_description' => ['type' => 'meta_description', 'max' => 160],
            //     ],
            //     'relations' => [
            //         'categories' => ['label' => 'name', 'pick' => 2],
            //     ],
            //     // Optional: the picture, for the file input with this name.
            //     'image' => ['field' => 'thumbnail', 'width' => 1200, 'height' => 675, 'max_kb' => 2000, 'style' => 'Natural photo.'],
            //     // Optional: "Check article" (needs the content-checks:run permission).
            //     'url' => '/blog/{slug}',
            //     // Optional: lets `php artisan huefold:article` save new articles, as drafts with these values.
            //     'draft' => ['published_at' => null],
            // ],
        ],
    ],
];
