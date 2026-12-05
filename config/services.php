<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    'bsc' => [
        'chain_id' => (int) env('BSC_CHAIN_ID', 56),
        'rpc_url' => env('BSC_RPC_URL', 'https://bsc-dataseed.bnbchain.org'),
        'explorer_api_url' => env('BSC_EXPLORER_API_URL') ?: 'https://bsc-mainnet.nodereal.io/v1',
        'explorer_api_key' => env('NODEREAL_API_KEY') ?: env('BSC_EXPLORER_API_KEY', ''),
    ],

    'ankr' => [
        'multichain_url' => env('ANKR_MULTICHAIN_URL') ?: 'https://rpc.ankr.com/multichain',
        'api_key' => env('ANKR_API_KEY', ''),
    ],

    'trongrid' => [
        'url' => env('TRONGRID_URL') ?: 'https://api.trongrid.io',
        'api_key' => env('TRONGRID_API_KEY', ''),
    ],

];
