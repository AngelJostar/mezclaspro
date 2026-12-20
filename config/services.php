<?php

return [

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_AGENT_MODEL', 'gpt-4.1-mini'),
        'prefer_environment' => env('OPENAI_PREFER_ENVIRONMENT', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'dr_sam' => [
        'webhook_url' => env('DR_SAM_WEBHOOK_URL'),
        'webhook_secret' => env('DR_SAM_WEBHOOK_SECRET'),
        'timeout' => (int) env('DR_SAM_WEBHOOK_TIMEOUT', 5),
        'connect_timeout' => (int) env('DR_SAM_WEBHOOK_CONNECT_TIMEOUT', 3),
        'webhook_max_attempts' => (int) env('DR_SAM_WEBHOOK_MAX_ATTEMPTS', 8),
    ],

    'purchase_orders' => [
        'api_url' => env('PURCHASE_ORDERS_API_URL'),
        'token' => env('PURCHASE_ORDERS_API_TOKEN'),
        'supplier_buyer_id' => (int) env('PURCHASE_ORDERS_SUPPLIER_BUYER_ID', 0),
        'link_private_key' => env('PURCHASE_ORDERS_LINK_PRIVATE_KEY', storage_path('app/private/farmasoma-link-signing.pem')),
        'timeout' => (int) env('PURCHASE_ORDERS_API_TIMEOUT', 10),
        'connect_timeout' => (int) env('PURCHASE_ORDERS_API_CONNECT_TIMEOUT', 3),
    ],

];
