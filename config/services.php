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

    // apitxt.com OTP text messages (same gateway and .env keys as taksh-admin).
    'apitxt' => [
        'base_url' => env('APITXT_BASE_URL', 'https://apitxt.com/api'),
        'authkey' => env('APITXT_AUTHKEY'),
        'country_code' => env('APITXT_COUNTRY_CODE', '91'),
        'timeout' => (int) env('APITXT_TIMEOUT', 36),
    ],

    // Place search / reverse lookup for the address map (OpenStreetMap Nominatim). Keep the contact e-mail set: their usage policy asks for it.
    'nominatim' => [
        'base_url' => env('NOMINATIM_BASE_URL', 'https://nominatim.openstreetmap.org'),
        'contact' => env('NOMINATIM_CONTACT', 'customersupport@takshallinone.in'),
        'country' => env('NOMINATIM_COUNTRY', 'in'),
        'timeout' => (int) env('NOMINATIM_TIMEOUT', 8),
    ],

    // Google Places for the address search, India only. No key: the search above is used.
    'google_places' => [
        'key' => env('GOOGLE_PLACES_API_KEY'),
        'base_url' => env('GOOGLE_PLACES_BASE_URL', 'https://maps.googleapis.com/maps/api/place'),
        'timeout' => (int) env('GOOGLE_PLACES_TIMEOUT', 8),
    ],

    // Search by photo. No key: the camera button is not shown.
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'vision_model' => env('OPENAI_VISION_MODEL') ?: env('OPENAI_HSN_MODEL') ?: 'gpt-5.4-nano',
    ],

    // The new order WhatsApp to the shop (apitxt, the same approved templates as taksh-admin). Sent only when APITXT_PROJECT_REF_ID is set.
    'whatsapp' => [
        'endpoint' => env('APITXT_ENDPOINT', 'https://apitxt.com/api/sendWA'),
        'project_ref_id' => env('APITXT_PROJECT_REF_ID'),
        'template' => env('APITXT_TEMPLATE_NAME', 'vendor_order_receive_notification'),
        'fallback_template' => env('APITXT_FALLBACK_TEMPLATE_NAME', 'order_notification'),
        'copy_numbers' => array_filter(array_map('trim', explode(',', (string) env('WHATSAPP_ORDER_COPY_NUMBERS', '')))),
    ],

    // Meta Conversions API: used for what the admin has not filled in on Settings > Meta SDK (the saved token can only be read here when
    // this site has taksh-admin's APP_KEY).
    'meta' => [
        'capi_enabled' => env('META_CAPI_ENABLED'),
        'dataset_id' => env('META_DATASET_ID'),
        'capi_token' => env('META_CAPI_TOKEN'),
        'test_event_code' => env('META_TEST_EVENT_CODE'),
    ],

    // Razorpay (same keys as taksh-admin). There is no mock mode on the website: a signature is always really verified.
    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'timeout' => (int) env('RAZORPAY_TIMEOUT', 20),
        // Refund a paid online order through Razorpay when the customer cancels it. Off by default: until it is switched on a
        // cancelled paid order keeps its `paid` status and is flagged for a manual refund.
        'refund_on_cancel' => env('RAZORPAY_REFUND_ON_CANCEL', false),
    ],

];
