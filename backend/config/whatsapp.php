<?php

return [
    /*
    |--------------------------------------------------------------------------
    | WhatsApp Notifications
    |--------------------------------------------------------------------------
    |
    | Untuk mode demo / sandbox Green API, Anda bisa mengaktifkan notifikasi
    | lalu mengarahkan semua pesan ke satu nomor uji lewat WHATSAPP_TEST_TO.
    | Ini membantu menghemat jatah chat unik bulanan.
    |
    */
    'enabled' => filter_var(env('WHATSAPP_NOTIFICATIONS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    // Driver pengirim: green_api (default) atau meta (WhatsApp Cloud API resmi).
    'driver' => env('WHATSAPP_DRIVER', 'green_api'),

    'test_to' => env('WHATSAPP_TEST_TO'),

    'registration_success' => [
        'enabled' => filter_var(env('WHATSAPP_REGISTRATION_SUCCESS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'payment_success' => [
        'enabled' => filter_var(env('WHATSAPP_PAYMENT_SUCCESS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'proof_qr' => [
        'secret' => env('WHATSAPP_PROOF_QR_SECRET'),
    ],

    // Email tiket pendaftaran (kode + QR) lewat queue; batasi laju kirim agar
    // tidak menabrak kuota per menit SMTP hosting.
    'proof_email' => [
        'throttle_per_minute' => (int) env('WHATSAPP_PROOF_EMAIL_THROTTLE_PER_MINUTE', 60),
    ],

    'event' => [
        'schedule' => env('EVENT_SCHEDULE'),
        'location' => env('EVENT_LOCATION'),
    ],

    'green_api' => [
        'url' => env('GREEN_API_URL'),
        'id_instance' => env('GREEN_API_ID_INSTANCE'),
        'api_token' => env('GREEN_API_TOKEN_INSTANCE'),
        'timeout' => (int) env('GREEN_API_TIMEOUT', 20),
        'verify_ssl' => filter_var(env('GREEN_API_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN),
        'cainfo' => env('GREEN_API_CAINFO'),
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Cloud API resmi Meta (Reverse OTP)
    |--------------------------------------------------------------------------
    |
    | business_phone: nomor WhatsApp Business resmi program (format 62…),
    | dipakai untuk tautan wa.me pada alur Reverse OTP.
    | verify_token & app_secret: verifikasi webhook Meta (GET + X-Hub-Signature-256).
    | phone_number_id & access_token: untuk membalas pesan konfirmasi (opsional).
    |
    */
    'meta' => [
        'business_phone' => env('WHATSAPP_META_BUSINESS_PHONE'),
        'phone_number_id' => env('WHATSAPP_META_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_META_ACCESS_TOKEN'),
        'app_secret' => env('WHATSAPP_META_APP_SECRET'),
        'verify_token' => env('WHATSAPP_META_VERIFY_TOKEN'),
        'api_version' => env('WHATSAPP_META_API_VERSION', 'v21.0'),
        'timeout' => (int) env('WHATSAPP_META_TIMEOUT', 20),
        'confirm_reply_enabled' => filter_var(env('WHATSAPP_META_CONFIRM_REPLY_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'reverse_otp' => [
        'ttl_minutes' => (int) env('WHATSAPP_REVERSE_OTP_TTL_MINUTES', 10),
        'cooldown_seconds' => (int) env('WHATSAPP_REVERSE_OTP_COOLDOWN_SECONDS', 15),
    ],
];
