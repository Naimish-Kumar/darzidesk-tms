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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL') . '/auth/google/callback'),
        // Comma-separated OAuth client IDs (web, Android, iOS) accepted as the "aud" of mobile ID tokens.
        'client_ids' => env('GOOGLE_ALLOWED_CLIENT_IDS', ''),
    ],

    'apple' => [
        // Comma-separated Apple Services IDs / bundle IDs accepted as the "aud" of Sign in with Apple tokens.
        'client_ids' => env('APPLE_ALLOWED_CLIENT_IDS', ''),
    ],

    'whatsapp' => [
        // Meta webhook verification handshake: must equal the "Verify token" set in the Meta app dashboard.
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        // Meta App Secret, used to check the X-Hub-Signature-256 header of webhook POSTs.
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        // Outgoing auto-send (App\Services\WhatsAppSender): none (default, never sends), log, cloud, twilio.
        'driver' => env('WHATSAPP_DRIVER', 'none'),
        // WhatsApp Cloud API (Meta): permanent access token + the sender's phone number ID.
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v19.0'),
    ],

    // Twilio WhatsApp sender (WHATSAPP_DRIVER=twilio). Per-shop Twilio SMS keeps using the shop settings.
    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),
    ],

    'msg91' => [
        'auth_key' => env('MSG91_AUTH_KEY'),
        'widget_id' => env('MSG91_WIDGET_ID'),
        'widget_token' => env('MSG91_WIDGET_TOKEN'),
        'template_id' => env('MSG91_TEMPLATE_ID'),
        'sender_id' => env('MSG91_SENDER_ID', 'DARZID'),
        'test_mode' => filter_var(env('MSG91_TEST_MODE', false), FILTER_VALIDATE_BOOLEAN),
    ],

];
