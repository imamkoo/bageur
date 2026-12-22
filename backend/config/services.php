<?php

return [
    'hub' => [
        'url' => env('HUB_URL', 'http://hub.test'),
        'key_id' => env('HUB_KEY_ID'),
        'secret' => env('HUB_SECRET'),
        'program' => env('HUB_PROGRAM', 'bageur'),
        // Kota program: dipakai untuk mengurutkan katalog kampus (yang sekota dulu).
        'city' => env('HUB_CITY', 'Depok'),
        // Token for the deploy pipeline's migrate hook. Empty disables the
        // endpoint entirely (404) instead of accepting an empty token.
        'maintenance_token' => env('DEPLOY_MAINTENANCE_TOKEN', ''),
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

    /*
    |--------------------------------------------------------------------------
    | Katalog saran sekolah (referensi luar)
    |--------------------------------------------------------------------------
    |
    | Digunakan oleh command `school:sync` dan SchoolSuggestionSeeder. Kode
    | provinsi memakai format referensi Kemendikbud pada API direktori
    | nasional (Jawa Barat = 020000, DKI Jakarta = 010000).
    |
    */
    // Sumber katalog saran sekolah untuk `school:sync` (Open Data daerah,
    // inventaris lokal, dan API direktori nasional digabung lalu dedupe NPSN).
    'school_sources' => [
        'province_code' => env('SCHOOL_SOURCES_PROVINSI_CODE', '020000'),
        'city' => env('SCHOOL_SOURCES_CITY', 'Kota Bandung'),
        'national_api_url' => env('SCHOOL_DIRECTORY_API_URL', 'https://api-sekolah-indonesia.vercel.app'),
        'per_page' => (int) env('SCHOOL_DIRECTORY_PER_PAGE', 1000),
        'max_pages' => (int) env('SCHOOL_SOURCES_MAX_PAGES', 50),
        'open_data' => [
            'SD' => env(
                'OPEN_DATA_BANDUNG_SD_URL',
                'https://opendata.bandung.go.id/api/bigdata/dinas_pendidikan/sekolah_dasar_di_kota_bandung?download=csv'
            ),
            'SMP' => env(
                'OPEN_DATA_BANDUNG_SMP_URL',
                'https://opendata.bandung.go.id/api/bigdata/dinas_pendidikan/sekolah_menengah_pertama_di_kota_bandung?download=csv'
            ),
        ],
        'local_json' => null,
    ],

    // Katalog masjid: DMI sebagai sumber utama, SIMAS hanya untuk kecamatan
    // yang tidak tercakup DMI (dipakai oleh gemma449/Kabupaten Sumedang).
    'mosque_sources' => [
        'dmi' => [
            'province' => env('MOSQUE_DMI_PROVINCE', '9'),
            'scope_cities' => ['Kota Bandung', 'Bandung'],
            'district_aliases' => [],
            'district_overrides' => [],
            'delay_ms' => (int) env('MOSQUE_DMI_DELAY_MS', 250),
            'retries' => (int) env('MOSQUE_DMI_RETRIES', 3),
            'retry_delay_ms' => (int) env('MOSQUE_DMI_RETRY_DELAY_MS', 1000),
            'timeout' => (int) env('MOSQUE_DMI_TIMEOUT', 30),
        ],
    ],

    // Daftar masjid resmi Kota Bandung (Open Data).
    'bandung_mosque_source' => [
        'url' => env(
            'OPEN_DATA_BANDUNG_MASJID_URL',
            'https://opendata.bandung.go.id/api/bigdata/sekretariat_daerah/daftar_masjid_di_kota_bandung?download=csv'
        ),
    ],

];
