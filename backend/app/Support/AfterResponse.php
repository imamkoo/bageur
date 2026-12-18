<?php

namespace App\Support;

use Closure;

/**
 * Menjalankan pekerjaan lambat setelah respons HTTP dikirim.
 *
 * Dipakai untuk notifikasi WhatsApp: pengguna tidak perlu menunggu panggilan
 * Green API (timeout sampai 20 detik) sebelum menerima kode pendaftaran.
 *
 * Di console (command/queue/test) tidak ada fase terminate HTTP, jadi callback
 * dijalankan langsung agar efeknya tetap terjadi.
 */
final class AfterResponse
{
    public static function run(Closure $callback): void
    {
        if (app()->runningInConsole()) {
            $callback();

            return;
        }

        defer($callback);
    }
}
