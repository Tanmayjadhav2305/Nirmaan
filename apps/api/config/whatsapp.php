<?php

return [
    'enabled' => (bool) env('WHATSAPP_ENABLED', false),
    'token' => env('WHATSAPP_TOKEN'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN', 'nirmaan-verify'),
    'app_secret' => env('WHATSAPP_APP_SECRET'),
    'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
    'templates' => [
        'complaint_resolved' => env('WHATSAPP_TPL_COMPLAINT_RESOLVED', 'complaint_resolved_confirm'),
        'follow_up_reminder' => env('WHATSAPP_TPL_FOLLOW_UP', 'booking_follow_up_reminder'),
    ],
];
