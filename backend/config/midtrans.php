<?php

return [
    'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
    'client_key' => env('MIDTRANS_CLIENT_KEY'),
    'server_key' => env('MIDTRANS_SERVER_KEY'),
    'signature_secret_key' => env('MIDTRANS_SIGNATURE_SECRET_KEY'),
    'is_production' => filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN),
    /**
     * URL webhook yang dikirim di payload Snap (`callbacks.notification_url`).
     *
     * Tanpa ini, transaksi yang dibuat lewat Snap API mengirim notifikasi ke
     * endpoint default Midtrans (`<snap-base>/snap/v1/notification`), bukan ke
     * backend kita — terukur 2026-11-21 pada akun Sandbox. Dashboard
     * Midtrans hanya berlaku untuk transaksi yang dibuat lewat UI mereka.
     */
    'notification_url' => env('MIDTRANS_NOTIFICATION_URL'),
    /** Halaman yang dibuka pembeli setelah pembayaran selesai (`callbacks.finish`). */
    'finish_redirect_url' => env('MIDTRANS_FINISH_REDIRECT_URL'),
    /**
     * Set true di production. Di Mac/Homebrew kadang file CA bundle hilang sehingga cURL error
     * "error adding trust anchors from file" — sementara bisa false hanya di lokal.
     */
    'verify_ssl' => filter_var(env('MIDTRANS_SSL_VERIFY', true), FILTER_VALIDATE_BOOLEAN),
    /** Path opsional ke cacert.pem (mis. unduh dari https://curl.se/ca/cacert.pem). */
    'cainfo' => env('MIDTRANS_CAINFO'),
    /**
     * Umur sesi Snap (menit) untuk pendaftaran tanpa tenggat komunitas. Dipakai
     * sebagai `expiry` transaksi di Midtrans sekaligus masa berlaku token yang
     * disimpan, supaya tidak ada token hidup untuk order yang sudah kedaluwarsa.
     */
    'snap_expiry_minutes' => (int) env('MIDTRANS_SNAP_EXPIRY_MINUTES', 60),
    /**
     * Lama menunggu lock penerbitan token per registrasi (detik). Permintaan
     * kedua menunggu request pertama selesai lalu memakai token yang sama.
     */
    'snap_lock_wait_seconds' => (int) env('MIDTRANS_SNAP_LOCK_WAIT_SECONDS', 20),
];
