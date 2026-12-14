<?php

return [
    'ai_provider' => env('AI_PROVIDER', 'openai'),
    'ai_timeout' => (int) env('AI_TIMEOUT', 120),
    'fallback_heuristic' => filter_var(env('AI_FALLBACK_HEURISTIC', true), FILTER_VALIDATE_BOOLEAN),

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

    'docusign' => [
        'sandbox_simulation' => filter_var(env('DOCUSIGN_SANDBOX_SIMULATION', true), FILTER_VALIDATE_BOOLEAN),
        'base_url' => env('DOCUSIGN_BASE_URL', 'https://demo.docusign.net/restapi'),
        'account_id' => env('DOCUSIGN_ACCOUNT_ID'),
        'access_token' => env('DOCUSIGN_ACCESS_TOKEN'),
        'webhook_secret' => env('DOCUSIGN_WEBHOOK_SECRET', 'clauseai-webhook-secret-key'),
    ],

    'clause_categories' => [
        'Termination',
        'Indemnity',
        'Liability',
        'Payment',
        'Confidentiality',
        'Intellectual Property',
        'Governing Law',
        'Dispute Resolution',
        'Force Majeure',
        'Other',
    ],

    'contract_types' => [
        'NDA',
        'Service Agreement',
        'Employment',
        'Lease',
        'Vendor',
        'Other',
    ],
];
