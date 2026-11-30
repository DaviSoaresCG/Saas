<?php

return [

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

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'stripe' => [
        'monthly' => env('STRIPE_MONTHLY_PRICE_ID'),
        'yearly'  => env('STRIPE_YEARLY_PRICE_ID'),
        'longest' => env('STRIPE_LONGEST_PRICE_ID'),
    ],

    'mercadopago' => [
        'access_token' => env('MERCADO_PAGO_ACCESS_TOKEN'),
        'public_key' => env('MERCADO_PAGO_PUBLIC_KEY'),
    ],

    'asaas' => [
        'env' => env('ASAAS_ENV', 'sandbox'),
        'api_key' => env('ASAAS_ENV', 'sandbox') === 'production'
            ? env('ASAAS_API_TOKEN')
            : (env('ASAAS_SANDBOX_API_TOKEN') ?: env('ASAAS_API_TOKEN')),
        'webhook_token' => env('ASAAS_ENV', 'sandbox') === 'production'
            ? env('ASAAS_WEBHOOK_TOKEN')
            : (env('ASAAS_SANDBOX_WEBHOOK_TOKEN') ?: env('ASAAS_WEBHOOK_TOKEN')),
        'base_url' => env('ASAAS_ENV', 'sandbox') === 'production'
            ? 'https://api.asaas.com/v3'
            : 'https://sandbox.asaas.com/api/v3',
    ],

    'treg' => [
        'token' => env('TREG_TOKEN'),
        'base_url' => env('TREG_BASE_URL', 'https://treg.to'),
        'default_max_cost_usd' => (float) env('TREG_DEFAULT_MAX_COST_USD', 0.02),
    ],

    'brasilapi' => [
        'base_url' => env('BRASILAPI_BASE_URL', 'https://brasilapi.com.br'),
    ],

];
