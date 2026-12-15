<?php

return [
    // Your Meta app (Tech Provider). Each business's own token comes from Embedded Signup.
    'app_id' => env('META_APP_ID'),
    'app_secret' => env('META_APP_SECRET'),
    'embedded_signup_config_id' => env('META_EMBEDDED_SIGNUP_CONFIG_ID'),
    'graph_version' => env('META_GRAPH_VERSION', 'v26.0'),

    // Token you choose; Meta sends it back when you register the webhook URL.
    'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),

    // 6-digit two-step verification PIN set when registering a business's number.
    'registration_pin' => env('WHATSAPP_REGISTRATION_PIN', '000000'),

    // Meta's per-type upload limits, in kilobytes, and accepted MIME types.
    'media' => [
        'document' => ['max_kb' => 100 * 1024, 'mimes' => ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'text/plain']],
        'image' => ['max_kb' => 5 * 1024, 'mimes' => ['image/jpeg', 'image/png']],
        'video' => ['max_kb' => 16 * 1024, 'mimes' => ['video/mp4', 'video/3gpp']],
        'audio' => ['max_kb' => 16 * 1024, 'mimes' => ['audio/aac', 'audio/amr', 'audio/mpeg', 'audio/mp4', 'audio/ogg']],
    ],
];
