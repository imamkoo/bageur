<?php

return [
    // Versi APK Android terbaru yang ditampilkan pada notifikasi update di aplikasi.
    // Dipakai sebagai fallback bila GitHub Releases tidak dapat dibaca.
    // Biarkan kosong untuk menonaktifkan notifikasi.
    'latest_version' => env('ANDROID_APP_LATEST_VERSION'),

    // URL unduhan APK untuk versi terbaru tersebut (fallback).
    'apk_url' => env('ANDROID_APP_APK_URL'),

    // Catatan rilis singkat (opsional) yang ditampilkan di notifikasi.
    'notes' => env('ANDROID_APP_NOTES'),

    // Sumber otomatis: release terbaru dari GitHub.
    // GITHUB_RELEASE_TOKEN opsional: menaikkan rate limit GitHub dan dipakai
    // server untuk memproksi unduhan APK. Tanpa token, repo publik tetap
    // terbaca dan APK diunduh lewat URL rilis publik.
    'github_repo' => env('ANDROID_APP_GITHUB_REPO', 'imamkoo/bageur'),
    'github_token' => env('GITHUB_RELEASE_TOKEN'),
    'cache_ttl' => (int) env('ANDROID_APP_CACHE_TTL', 600),
];
