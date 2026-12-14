<?php

return [
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
    ],
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
    ],
    'docusign' => [
        'base_url' => env('DOCUSIGN_BASE_URL'),
        'account_id' => env('DOCUSIGN_ACCOUNT_ID'),
        'access_token' => env('DOCUSIGN_ACCESS_TOKEN'),
    ],
];
