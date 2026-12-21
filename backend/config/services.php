<?php

return [
    'hub' => [
        'url' => env('HUB_URL', 'http://hub.test'),
        'key_id' => env('HUB_KEY_ID'),
        'secret' => env('HUB_SECRET'),
        'program' => env('HUB_PROGRAM', 'bageur'),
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
    | Direktori sekolah (referensi luar)
    |--------------------------------------------------------------------------
    |
    | Data diisi lewat SchoolSuggestionSeeder — sama seperti wilayah (EMSIFA)
    | dan universitas (Hipolabs). Kode provinsi memakai format referensi
    | Kemendikbud pada API tersebut (DKI Jakarta = 010000).
    |
    */
    'school_directory' => [
        'url' => env('SCHOOL_DIRECTORY_API_URL', 'https://api-sekolah-indonesia.vercel.app'),
        'provinsi_kode' => env('SCHOOL_DIRECTORY_PROVINSI_KODE', '010000'),
        'per_page' => (int) env('SCHOOL_DIRECTORY_PER_PAGE', 100),
        'pause_ms' => (int) env('SCHOOL_DIRECTORY_PAUSE_MS', 50),
    ],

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

    // Sumber resmi Open Data Kota Bandung (per kecamatan, NPSN, koordinat).
    'bandung_school_sources' => [
        'SD' => env(
            'OPEN_DATA_BANDUNG_SD_URL',
            'https://opendata.bandung.go.id/api/bigdata/dinas_pendidikan/sekolah_dasar_di_kota_bandung?download=csv'
        ),
        'SMP' => env(
            'OPEN_DATA_BANDUNG_SMP_URL',
            'https://opendata.bandung.go.id/api/bigdata/dinas_pendidikan/sekolah_menengah_pertama_di_kota_bandung?download=csv'
        ),
    ],

    // Daftar masjid resmi Kota Bandung (Open Data).
    'bandung_mosque_source' => [
        'url' => env(
            'OPEN_DATA_BANDUNG_MASJID_URL',
            'https://opendata.bandung.go.id/api/bigdata/sekretariat_daerah/daftar_masjid_di_kota_bandung?download=csv'
        ),
    ],

    // API Data Sekolah Indonesia (apiindonesia.id) — dipakai untuk jenjang
    // yang tidak tersedia di Open Data Bandung (mis. SMA/SMK).
    'indonesia_school_api' => [
        'url' => env('INDONESIA_SCHOOL_API_URL', 'https://use.apiindonesia.id/api/v1/sekolah'),
        'key' => env('INDONESIA_SCHOOL_API_KEY'),
        'regency_id' => env('INDONESIA_SCHOOL_REGENCY_ID', '3273'), // Kota Bandung
    ],

];
