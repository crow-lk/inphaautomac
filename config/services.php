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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'crowdesk' => [
        'purchase_token' => env('CROWDESK_PURCHASE_TOKEN'),
        'base_url' => env('CROWDESK_API_URL', 'https://crowdesk.crowdemo.com/api/v1'),
        'token' => env('CROWDESK_API_TOKEN'),
        'send_endpoint' => env('CROWDESK_SMS_SEND_ENDPOINT', '/sms/send'),
        'sender_id' => env('CROWDESK_SMS_SENDER_ID', 'Inpha Auto'),
        'sms_driver' => env('CROWDESK_SMS_DRIVER', 'crowdesk'),
        'sandbox_packages' => [
            ['id' => 1, 'name' => '1000 SMS', 'sms_count' => 1000, 'price' => 1800, 'currency' => 'LKR', 'validity_days' => null, 'description' => 'SMS notification package with 1000 SMS.'],
            ['id' => 2, 'name' => '2000 SMS', 'sms_count' => 2000, 'price' => 3600, 'currency' => 'LKR', 'validity_days' => null, 'description' => null],
        ],
    ],
    'payhere' => ['mode' => env('PAYHERE_MODE', 'link')],
];
