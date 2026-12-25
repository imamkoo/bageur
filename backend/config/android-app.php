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

    // URL APK yang di-host langsung di server sendiri (docroot web, diunggah
    // job android CircleCI). `{version}` diganti versi release terbaru.
    // Kosongkan untuk kembali memakai unduhan GitHub.
    'local_apk_url' => env(
        'ANDROID_APP_LOCAL_APK_URL',
        'https://bageur.followtheline.id/downloads/BAGEUR-{version}.apk'
    ),

    // Direktori fisik APK lokal di server (docroot web, satu tingkat di atas
    // app root Laravel). URL lokal hanya dipakai bila berkasnya benar-benar ada
    // sehingga unduhan tetap aman saat APK baru belum selesai diunggah.
    'local_apk_dir' => env('ANDROID_APP_LOCAL_APK_DIR', base_path('../downloads')),

    // Sumber otomatis: release terbaru dari GitHub.
    // GITHUB_RELEASE_TOKEN opsional: menaikkan rate limit GitHub dan dipakai
    // server untuk memproksi unduhan APK. Tanpa token, repo publik tetap
    // terbaca dan APK diunduh lewat URL rilis publik.
    'github_repo' => env('ANDROID_APP_GITHUB_REPO', 'imamkoo/bageur'),
    'github_token' => env('GITHUB_RELEASE_TOKEN'),
    'cache_ttl' => (int) env('ANDROID_APP_CACHE_TTL', 600),
];
