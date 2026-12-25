<?php

/**
 * Fungsi murni untuk deploy cPanel: pemetaan tujuan dan verifikasi tanda tangan.
 *
 * Dipisahkan dari handler supaya tes bisa memuat berkas ini langsung (tanpa
 * `eval()`, yang tidak sah bersama `declare(strict_types=1)`) dan tanpa
 * mengeksekusi alur request.
 *
 * Berkas ini tidak boleh melakukan I/O atau mengeluarkan output saat dimuat.
 */

declare(strict_types=1);

// Toleransi clock skew antara server dan runner GitHub.
const SIGNATURE_WINDOW_SECONDS = 600;

// Artefak deploy tidak boleh menimpa rahasia, state runtime, atau konfigurasi
// server. `.htaccess` root (routing SPA) TIDAK boleh tertimpa; sebaliknya
// `public/.htaccess` milik Laravel memang harus ikut ter-deploy.
const FORBIDDEN_PATHS = [
    '.env',
    'storage/',
    'bootstrap/cache/config.php',
    'php.ini',
    '.user.ini',
    '.htaccess',
];

// Shim dan handler tidak ikut diganti agar deploy tidak menimpa dirinya sendiri.
const FORBIDDEN_EXACT = [
    'public/cpanel-deploy.php',
];

const PUBLIC_PREFIX = 'public/';

// Target deploy. `backend` mengisi app root Laravel (`api/`), `web` mengisi
// docroot SPA. Tanpa pemisahan ini arsip SPA diekstrak ke `api/`, tempat
// `.htaccess` root me-rewrite semuanya ke front controller, sehingga
// `index.html` baru tidak pernah dilayani.
const DEPLOY_TARGETS = ['backend', 'web', 'apk'];

// Target `apk`: arsip berisi `<NAMA>-<versi>.apk` diekstrak ke docroot web di
// bawah `downloads/` agar APK dilayani langsung oleh server (bukan GitHub).
const APK_DOWNLOAD_DIR = 'downloads';

// Entri arsip SPA yang tidak boleh menimpa milik server/app.
const FORBIDDEN_WEB_PATHS = [
    'api',
    'storage',
    '.env',
    'php.ini',
    '.user.ini',
    '.htaccess',
];

/**
 * Petakan entri arsip SPA ke docroot web.
 *
 * Path yang mengandung `../`, absolut, atau masuk area terlarang (termasuk
 * seluruh isi `api/`) ditolak agar arsip SPA tidak pernah bisa menimpa kode
 * backend, rahasia, atau aturan routing server.
 *
 * @return array{0: string, 1: string}|null
 */
function resolve_web_destination(string $normalized, string $webRoot): ?array
{
    if ($normalized === '' || str_contains($normalized, '..') || str_starts_with($normalized, '/')) {
        return null;
    }

    foreach (FORBIDDEN_WEB_PATHS as $forbidden) {
        if ($normalized === $forbidden || str_starts_with($normalized, $forbidden)) {
            return null;
        }
    }

    return [$webRoot, $normalized];
}

/**
 * Petakan entri arsip APK ke docroot web (`downloads/<nama>.apk`).
 *
 * Hanya satu berkas `.apk` langsung di root arsip; path lain ditolak agar
 * arsip tidak bisa menulis ke lokasi lain.
 *
 * @return array{0: string, 1: string}|null
 */
function resolve_apk_destination(string $normalized, string $webRoot): ?array
{
    if ($normalized === ''
        || str_contains($normalized, '..')
        || str_contains($normalized, '/')
        || str_contains($normalized, '\\')
        || str_starts_with($normalized, '.')
        || strtolower(pathinfo($normalized, PATHINFO_EXTENSION)) !== 'apk') {
        return null;
    }

    return [$webRoot, APK_DOWNLOAD_DIR.'/'.$normalized];
}

/**
 * Petakan nama entri arsip ke (direktori tujuan, path relatif).
 *
 * @param  string  $entryDir  Docroot Laravel (`api/public`).
 * @param  string  $appRoot  App root Laravel (`api`).
 * @return array{0: string, 1: string}|null null bila entri tidak boleh ditulis
 */
function resolve_destination(string $normalized, string $entryDir, string $appRoot): ?array
{
    if ($normalized === '' || str_contains($normalized, '..') || str_starts_with($normalized, '/')) {
        return null;
    }

    foreach (FORBIDDEN_PATHS as $forbidden) {
        if ($normalized === $forbidden || str_starts_with($normalized, $forbidden)) {
            return null;
        }
    }

    foreach (FORBIDDEN_EXACT as $blocked) {
        if ($normalized === $blocked) {
            return null;
        }
    }

    if ($normalized === 'public') {
        return null; // direktori, bukan berkas
    }

    if (str_starts_with($normalized, PUBLIC_PREFIX)) {
        return [$entryDir, substr($normalized, strlen(PUBLIC_PREFIX))];
    }

    return [$appRoot, $normalized];
}

/**
 * Entri yang sebelumnya di-deploy tetapi tidak ada lagi di arsip baru.
 *
 * Hanya entri yang dulu ditulis oleh deploy yang boleh dihapus: file milik
 * server (`.env`, `storage/`, upload) tidak pernah masuk daftar ini. Tanpa
 * pembersihan ini, file yang di-rename/dihapus di repo (mis. widget yang
 * di-rename saat migrasi Mitra) tertinggal di server dan tetap dimuat.
 *
 * @param  array<int, string>  $previous
 * @param  array<int, string>  $current
 * @return array<int, string>
 */
function stale_entries(array $previous, array $current): array
{
    $currentSet = [];
    foreach ($current as $entry) {
        $currentSet[(string) $entry] = true;
    }

    $stale = [];
    foreach ($previous as $entry) {
        $entry = (string) $entry;
        if ($entry === '' || isset($currentSet[$entry]) || isset($stale[$entry])) {
            continue;
        }
        $stale[$entry] = true;
    }

    return array_keys($stale);
}

/**
 * Verifikasi tanda tangan HMAC.
 *
 * @return array{ok: bool, reason: string}
 */
function verify_signature(
    string $secret,
    string $timestamp,
    string $nonce,
    string $archiveSha,
    string $signature,
    string $nonceDir,
    ?int $now = null
): array {
    if ($secret === '') {
        return ['ok' => false, 'reason' => 'server secret missing'];
    }
    if ($signature === '' || $nonce === '' || $timestamp === '') {
        return ['ok' => false, 'reason' => 'missing signature'];
    }
    if (! ctype_digit($timestamp)) {
        return ['ok' => false, 'reason' => 'bad timestamp'];
    }

    $now = $now ?? time();
    if (abs($now - (int) $timestamp) > SIGNATURE_WINDOW_SECONDS) {
        return ['ok' => false, 'reason' => 'expired'];
    }

    $expected = hash_hmac('sha256', $timestamp.':'.$nonce.':'.$archiveSha, $secret);
    if (! hash_equals($expected, strtolower($signature))) {
        return ['ok' => false, 'reason' => 'bad signature'];
    }

    // Nonce sekali pakai: replay dalam jendela waktu tetap ditolak meski
    // tanda tangan sah. File penanda berumur sama dengan jendela waktu.
    if (! is_dir($nonceDir)
        && ! mkdir($nonceDir, 0o700, true)
        && ! is_dir($nonceDir)) {
        return ['ok' => false, 'reason' => 'nonce store unavailable'];
    }

    foreach (glob($nonceDir.'/*') ?: [] as $stale) {
        if (is_file($stale) && filemtime($stale) < $now - SIGNATURE_WINDOW_SECONDS * 2) {
            @unlink($stale);
        }
    }

    $marker = $nonceDir.'/'.hash('sha256', $nonce);
    // `x` gagal bila file sudah ada -> atomik, tanpa race antar request paralel.
    $handle = @fopen($marker, 'x');
    if ($handle === false) {
        return ['ok' => false, 'reason' => 'replayed nonce'];
    }
    fclose($handle);
    @chmod($marker, 0o600);

    return ['ok' => true, 'reason' => 'ok'];
}
