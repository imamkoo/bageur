<?php

namespace App\Services\Midtrans;

use App\Exceptions\MidtransConfigurationException;
use Midtrans\Config;

final class MidtransConfigurator
{
    public static function apply(): void
    {
        Config::$serverKey = (string) config('midtrans.server_key');
        Config::$clientKey = (string) config('midtrans.client_key');
        Config::$isProduction = (bool) config('midtrans.is_production');
    }

    /**
     * Pastikan kunci Midtrans terisi sebelum memanggil gateway. Bila kosong,
     * Midtrans akan menolak request (HTTP 401) dan semua klien melaporkannya
     * sebagai "gagal menghubungi penyedia" — menyesatkan. Lempar exception
     * khusus konfigurasi supaya pesan dan statusnya menjadi jelas.
     */
    public static function assertConfigured(): void
    {
        if (config('midtrans.server_key') === '' || config('midtrans.client_key') === '') {
            throw new MidtransConfigurationException(
                'Konfigurasi pembayaran (Midtrans) belum lengkap. Hubungi panitia.'
            );
        }
    }

    /**
     * Opsi verify untuk klien HTTP Guzzle (sertifikat / dev tanpa CA bundle).
     */
    public static function guzzleVerify(): bool|string
    {
        if (! (bool) config('midtrans.verify_ssl')) {
            return false;
        }

        $caInfo = config('midtrans.cainfo');
        if (is_string($caInfo) && $caInfo !== '' && is_readable($caInfo)) {
            return $caInfo;
        }

        return true;
    }
}
